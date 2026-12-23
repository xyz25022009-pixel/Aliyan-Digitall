<?php
require __DIR__ . '/config.php';
date_default_timezone_set('Asia/Kolkata');
ini_set('display_errors', '0');

$https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax', 'secure' => $https, 'path' => '/']);
session_start();
header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');

const DISTRICTS = ['Ahmednagar','Akola','Amravati','Beed','Bhandara','Buldhana','Chandrapur','Chhatrapati Sambhajinagar','Dharashiv','Dhule','Gadchiroli','Gondia','Hingoli','Jalgaon','Jalna','Kolhapur','Latur','Mumbai City','Mumbai Suburban','Nagpur','Nanded','Nandurbar','Nashik','Palghar','Parbhani','Pune','Raigad','Ratnagiri','Sangli','Satara','Sindhudurg','Solapur','Thane','Wardha','Washim','Yavatmal'];
const LABELS = ['pending'=>'Pending','approved'=>'Approved','rejected'=>'Rejected','sent_back'=>'Sent Back',
  'submitted'=>'Submitted','payment_requested'=>'Payment Requested','payment_submitted'=>'Payment Under Check'];

function db(): PDO {
    static $pdo;
    if ($pdo) return $pdo;
    if (!is_dir(DATA_DIR . '/uploads')) mkdir(DATA_DIR . '/uploads', 0750, true);
    if (!file_exists(DATA_DIR . '/.htaccess')) file_put_contents(DATA_DIR . '/.htaccess', "Require all denied\n");
    $pdo = new PDO('sqlite:' . DATA_DIR . '/portal.sqlite');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->exec('PRAGMA busy_timeout=5000');
    $pdo->exec("
    CREATE TABLE IF NOT EXISTS admins(id INTEGER PRIMARY KEY, username TEXT UNIQUE, pass TEXT);
    CREATE TABLE IF NOT EXISTS customers(id INTEGER PRIMARY KEY, ref TEXT, name TEXT, mobile TEXT UNIQUE, email TEXT, district TEXT, pass TEXT, photo INTEGER, status TEXT DEFAULT 'pending', remark TEXT DEFAULT '', must_change INTEGER DEFAULT 0, created TEXT);
    CREATE TABLE IF NOT EXISTS services(id INTEGER PRIMARY KEY, category TEXT, name TEXT, fee REAL DEFAULT 0, docs TEXT DEFAULT '', active INTEGER DEFAULT 1);
    CREATE TABLE IF NOT EXISTS applications(id INTEGER PRIMARY KEY, ref TEXT, customer_id INTEGER, service TEXT, details TEXT, status TEXT, remark TEXT DEFAULT '', amount REAL, qr INTEGER, utr TEXT, screenshot INTEGER, certificate INTEGER, created TEXT, updated TEXT);
    CREATE TABLE IF NOT EXISTS files(id INTEGER PRIMARY KEY, customer_id INTEGER, application_id INTEGER, kind TEXT, stored TEXT, original TEXT, mime TEXT, created TEXT);
    CREATE TABLE IF NOT EXISTS notices(id INTEGER PRIMARY KEY, body TEXT, created TEXT);
    CREATE TABLE IF NOT EXISTS messages(id INTEGER PRIMARY KEY, customer_id INTEGER, sender TEXT, body TEXT, seen INTEGER DEFAULT 0, created TEXT);
    CREATE TABLE IF NOT EXISTS attempts(k TEXT, at INTEGER);
    CREATE TABLE IF NOT EXISTS settings(k TEXT PRIMARY KEY, v TEXT);
    ");
    if (!$pdo->query('SELECT COUNT(*) FROM services')->fetchColumn()) {
        $st = $pdo->prepare('INSERT INTO services(category,name,docs) VALUES(?,?,?)');
        foreach ([
          ['Revenue','Income Certificate','Identity proof, address proof, income proof'],
          ['Revenue','Caste Certificate','Identity proof, address proof, caste proof'],
          ['Revenue','Domicile Certificate','Identity proof, residence proof'],
          ['Land Record','7/12 and 8A Extract','Survey / Gat number details'],
          ['Food and Civil Supplies','Ration Card','Identity proof, address proof, family photo'],
          ['Labour','Shop Act Registration','Identity proof, shop address proof, shop photo'],
          ['Identity','PAN Card','Identity proof, address proof, photo'],
          ['Other','Other Service','Related documents'],
        ] as $s) $st->execute($s);
    }
    return $pdo;
}
function q(string $sql, array $p = []): PDOStatement { $s = db()->prepare($sql); $s->execute($p); return $s; }
function one(string $sql, array $p = []) { return q($sql, $p)->fetch(); }
function all(string $sql, array $p = []): array { return q($sql, $p)->fetchAll(); }
function val(string $sql, array $p = []) { return q($sql, $p)->fetchColumn(); }

function e($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function now(): string { return date('Y-m-d H:i:s'); }
function post(string $k, int $max = 500): string { $v = $_POST[$k] ?? ''; return is_string($v) ? mb_substr(trim($v), 0, $max) : ''; }
function go(string $url, string $msg = '', string $type = 'ok'): void {
    if ($msg !== '') $_SESSION['flash'] = [$msg, $type];
    header('Location: ' . $url); exit;
}
function csrf(): string {
    $_SESSION['csrf'] ??= bin2hex(random_bytes(16));
    return '<input type="hidden" name="csrf" value="' . $_SESSION['csrf'] . '">';
}
function check_post(): bool {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') return false;
    if (empty($_POST) && !empty($_SERVER['CONTENT_LENGTH'])) go($_SERVER['REQUEST_URI'], 'Files are too large. Upload smaller files.', 'err');
    if (empty($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], (string)($_POST['csrf'] ?? ''))) go($_SERVER['REQUEST_URI'], 'Page expired, please try again.', 'err');
    return true;
}
function captcha_field(): string {
    $a = random_int(1, 9); $b = random_int(1, 9); $_SESSION['captcha'] = $a + $b;
    return "<label>Captcha: $a + $b = ?<input name=\"captcha\" inputmode=\"numeric\" required></label>";
}
function captcha_ok(): bool {
    $ok = isset($_SESSION['captcha']) && post('captcha') === (string)$_SESSION['captcha'];
    unset($_SESSION['captcha']); return $ok;
}
/** true when too many failures for this key in the last 15 minutes */
function locked(string $k): bool {
    q('DELETE FROM attempts WHERE at < ?', [time() - 900]);
    return val('SELECT COUNT(*) FROM attempts WHERE k=?', [$k]) >= 6;
}
function fail(string $k): void { q('INSERT INTO attempts VALUES(?,?)', [$k, time()]); }

/** Turns a (multi) file input into a list */
function incoming(string $field): array {
    if (empty($_FILES[$field])) return [];
    $f = $_FILES[$field]; $out = [];
    foreach ((array)$f['name'] as $i => $name) {
        $err = ((array)$f['error'])[$i];
        if ($err === UPLOAD_ERR_NO_FILE) continue;
        $out[] = ['name' => $name, 'tmp' => ((array)$f['tmp_name'])[$i], 'error' => $err, 'size' => ((array)$f['size'])[$i]];
    }
    return $out;
}
/** Returns an error message, or null if every file is acceptable */
function file_problem(array $files, array $types): ?string {
    foreach ($files as $f) {
        if ($f['error'] !== UPLOAD_ERR_OK || $f['size'] > MAX_FILE_MB * 1048576) return 'Each file must be under ' . MAX_FILE_MB . ' MB.';
        if (!in_array((new finfo(FILEINFO_MIME_TYPE))->file($f['tmp']), $types, true))
            return in_array('application/pdf', $types, true) ? (count($types) === 1 ? 'Only PDF files are allowed.' : 'Only JPG, PNG or PDF files are allowed.') : 'Only JPG or PNG images are allowed.';
    }
    return null;
}
const IMG = ['image/jpeg', 'image/png'];
const DOC = ['image/jpeg', 'image/png', 'application/pdf'];
function save_file(array $f, ?int $cid, ?int $aid, string $kind): int {
    db();
    $stored = bin2hex(random_bytes(20));
    if (!move_uploaded_file($f['tmp'], DATA_DIR . '/uploads/' . $stored)) throw new RuntimeException('Upload failed');
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file(DATA_DIR . '/uploads/' . $stored);
    q('INSERT INTO files(customer_id,application_id,kind,stored,original,mime,created) VALUES(?,?,?,?,?,?,?)',
      [$cid, $aid, $kind, $stored, mb_substr(basename($f['name']), 0, 120), $mime, now()]);
    return (int)db()->lastInsertId();
}

function admin(): ?array { return isset($_SESSION['admin']) ? (one('SELECT * FROM admins WHERE id=?', [$_SESSION['admin']]) ?: null) : null; }
function customer(): ?array {
    if (!isset($_SESSION['cust'])) return null;
    return one("SELECT * FROM customers WHERE id=? AND status='approved'", [$_SESSION['cust']]) ?: null;
}
function badge(string $s): string { return '<span class="badge ' . e($s) . '">' . e(LABELS[$s] ?? $s) . '</span>'; }
function district_options(string $sel = ''): string {
    $h = '<option value="">Select district</option>';
    foreach (DISTRICTS as $d) $h .= '<option' . ($d === $sel ? ' selected' : '') . '>' . e($d) . '</option>';
    return $h;
}

function page_top(string $title, string $nav = ''): void {
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>'
      . e($title . ' - ' . SITE_NAME) . '</title><link rel="stylesheet" href="assets/style.css"></head><body>';
    echo '<header><div class="brand"><svg width="52" height="52" viewBox="0 0 68 68" aria-hidden="true"><circle cx="34" cy="34" r="34" fill="#0b3d91"/><rect x="13" y="17" width="42" height="28" rx="3" fill="#fff"/><path d="M27 52H41M34 45V52" stroke="#fff" stroke-width="4"/><g fill="none" stroke="#c2410c" stroke-width="2.5"><circle cx="34" cy="31" r="10"/><ellipse cx="34" cy="31" rx="4.5" ry="10"/><path d="M24 31H44"/></g></svg>'
      . '<div><a class="title" href="index.php">' . e(SITE_NAME) . '</a><div class="small">Privately run service centre. This is not an official government website.</div></div></div>';
    echo '<div class="right">';
    if (KENDRA_ID !== '') echo '<div class="kendra"><img src="assets/kendra-logo.png" alt="Maha e-Seva Kendra logo"><div class="small">Maha e-Seva Kendra<br>ID: ' . e(KENDRA_ID) . '</div></div>';
    echo '</div></header>';
    if ($nav !== '') echo "<nav>$nav</nav>";
    if (!empty($_SESSION['flash'])) { [$m, $t] = $_SESSION['flash']; unset($_SESSION['flash']); echo '<div class="flash ' . e($t) . '">' . e($m) . '</div>'; }
}
function page_end(): void { echo '<footer>' . e(CONTACT) . '</footer></body></html>'; }
function public_nav(): string {
    return '<a href="index.php">Home</a><a href="index.php#services">Services</a><a href="index.php#track">Track Application</a><a href="customer.php?p=chat">Chat with Admin</a><a href="index.php?p=login">Login</a><a href="index.php?p=register">Register</a><a href="admin.php">Admin Login</a>';
}
