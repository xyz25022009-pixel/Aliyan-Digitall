<?php
require __DIR__ . '/lib.php';
db();
$hasAdmin = (bool)val('SELECT COUNT(*) FROM admins');
$me = admin();
$p = is_string($_GET['p'] ?? null) ? $_GET['p'] : 'home';

if (!$me) {
    if (check_post()) {
        $user = post('username', 40); $pass = (string)($_POST['password'] ?? ''); $key = 'a:' . ($_SERVER['REMOTE_ADDR'] ?? '');
        if (locked($key)) go('admin.php', 'Too many wrong attempts. Try after 15 minutes.', 'err');
        if (!captcha_ok()) go('admin.php', 'Wrong captcha.', 'err');
        if (!$hasAdmin) {
            if (SETUP_KEY === '' || SETUP_KEY === 'CHANGE-THIS-SECRET') go('admin.php', 'First change SETUP_KEY in config.php.', 'err');
            if (!hash_equals(SETUP_KEY, post('key', 100))) { fail($key); go('admin.php', 'Wrong setup key.', 'err'); }
            if ($user === '' || strlen($pass) < 10) go('admin.php', 'Admin password must be at least 10 characters.', 'err');
            q('INSERT INTO admins(username,pass) VALUES(?,?)', [$user, password_hash($pass, PASSWORD_DEFAULT)]);
            go('admin.php', 'Admin account created. Please log in.');
        }
        $a = one('SELECT * FROM admins WHERE username=?', [$user]);
        if (!$a || !password_verify($pass, $a['pass'])) { fail($key); go('admin.php', 'Wrong User ID or password.', 'err'); }
        session_regenerate_id(true); $_SESSION['admin'] = $a['id']; go('admin.php');
    }
    page_top('Admin', public_nav());
    echo '<main class="narrow"><section><h2>' . ($hasAdmin ? 'Admin Login' : 'Create Admin Account (first time only)') . '</h2><form method="post">' . csrf();
    if (!$hasAdmin) echo '<label>Setup key (from config.php)<input type="password" name="key" required></label>';
    echo '<label>Admin User ID<input name="username" required></label><label>Password<input type="password" name="password" required></label>' . captcha_field() . '<button>' . ($hasAdmin ? 'Login' : 'Create') . '</button></form></section></main>';
    page_end(); exit;
}

if (check_post()) {
    $do = post('do'); $id = (int)post('id'); $remark = post('remark', 1000);
    $status = ['approve'=>'approved','reject'=>'rejected','send_back'=>'sent_back'][post('action')] ?? null;
    if ($do === 'registration') {
        if (!$status) go('admin.php?p=reg');
        if ($status !== 'approved' && $remark === '') go('admin.php?p=reg', 'Write a remark for Send Back or Reject.', 'err');
        q("UPDATE customers SET status=?, remark=? WHERE id=? AND status IN ('pending','sent_back')", [$status, $remark, $id]);
        go('admin.php?p=reg', 'Registration ' . LABELS[$status] . '.');
    }
    $back = "admin.php?p=app&id=$id";
    $a = in_array($do, ['payreq','action','cert'], true) ? one('SELECT * FROM applications WHERE id=?', [$id]) : null;
    if ($do === 'payreq' && $a) {
        if (!in_array($a['status'], ['submitted','payment_requested'], true)) go($back, 'Payment cannot be requested now.', 'err');
        $amt = (float)post('amount'); $qr = incoming('qr');
        if ($amt <= 0) go($back, 'Enter the amount.', 'err');
        if ($err = file_problem($qr, IMG)) go($back, $err, 'err');
        if ($qr) { $qid = save_file($qr[0], null, null, 'qr'); q("INSERT OR REPLACE INTO settings VALUES('qr',?)", [$qid]); }
        else $qid = val("SELECT v FROM settings WHERE k='qr'");
        if (!$qid) go($back, 'Upload your payment QR image.', 'err');
        q("UPDATE applications SET amount=?,qr=?,status='payment_requested',updated=? WHERE id=?", [$amt, $qid, now(), $id]);
        go($back, 'Payment request sent to customer.');
    }
    if ($do === 'action' && $a && $status) {
        if (in_array($a['status'], ['approved','rejected'], true)) go($back, 'This application is already closed.', 'err');
        if ($status !== 'approved' && $remark === '') go($back, 'Write a remark for Send Back or Reject.', 'err');
        if ($status === 'approved' && $a['status'] !== 'payment_submitted' && post('nopay') !== '1') go($back, 'Payment is not received yet. Tick "No payment needed" to approve without payment.', 'err');
        q('UPDATE applications SET status=?,remark=?,updated=? WHERE id=?', [$status, $remark, now(), $id]);
        go($back, 'Application ' . LABELS[$status] . '.');
    }
    if ($do === 'cert' && $a) {
        $f = incoming('certificate');
        if ($a['status'] !== 'approved' || !$f) go($back, 'Choose the certificate PDF.', 'err');
        if ($err = file_problem($f, ['application/pdf'])) go($back, $err, 'err');
        q('UPDATE applications SET certificate=?,updated=? WHERE id=?', [save_file($f[0], (int)$a['customer_id'], $id, 'certificate'), now(), $id]);
        go($back, 'Certificate sent to customer.');
    }
    if ($do === 'reset') {
        $c = one('SELECT * FROM customers WHERE mobile=?', [post('mobile', 15)]);
        if (!$c) go('admin.php?p=reset', 'No customer with that mobile number.', 'err');
        $tmp = bin2hex(random_bytes(5));
        q('UPDATE customers SET pass=?, must_change=1 WHERE id=?', [password_hash($tmp, PASSWORD_DEFAULT), $c['id']]);
        q('DELETE FROM attempts WHERE k=?', ['c:' . $c['mobile']]);
        go('admin.php?p=reset', 'Temporary password for ' . $c['name'] . ': ' . $tmp . ' (customer must change it after login). Verify the customer before sharing it.');
    }
    if ($do === 'notice' && ($b = post('body', 1000)) !== '') { q('INSERT INTO notices(body,created) VALUES(?,?)', [$b, now()]); go('admin.php?p=notice', 'Notice published.'); }
    if ($do === 'delnotice') { q('DELETE FROM notices WHERE id=?', [$id]); go('admin.php?p=notice', 'Notice removed.'); }
    if ($do === 'service' && post('name') !== '') {
        q('INSERT INTO services(category,name,fee,docs) VALUES(?,?,?,?)', [post('category', 60) ?: 'Other', post('name', 80), max(0, (float)post('fee')), post('docs', 300)]);
        go('admin.php?p=service', 'Service added.');
    }
    if ($do === 'delservice') { q('UPDATE services SET active=0 WHERE id=?', [$id]); go('admin.php?p=service', 'Service removed.'); }
    if ($do === 'chat' && ($b = post('body', 1000)) !== '') {
        if (val('SELECT COUNT(*) FROM customers WHERE id=?', [$id])) q("INSERT INTO messages(customer_id,sender,body,created) VALUES(?,'admin',?,?)", [$id, $b, now()]);
        go("admin.php?p=chat&id=$id");
    }
    go('admin.php');
}

$open = "status IN ('submitted','payment_requested','payment_submitted','sent_back')";
$nReg = (int)val("SELECT COUNT(*) FROM customers WHERE status='pending'");
$nMsg = (int)val("SELECT COUNT(*) FROM messages WHERE sender='customer' AND seen=0");
page_top('Admin', '<span>Admin: ' . e($me['username']) . '</span><form method="post" action="index.php">' . csrf() . '<input type="hidden" name="do" value="logout"><button class="light">Logout</button></form>');
echo '<main class="cols"><aside class="menu">';
foreach (['home'=>'Dashboard','reg'=>'Approve Registration' . ($nReg ? " ($nReg)" : ''),'customers'=>'Registered Customers','reset'=>'Reset Customer Password','apps'=>'Applications','prev'=>'Previous Applications','chat'=>'Customer Chat' . ($nMsg ? " ($nMsg)" : ''),'notice'=>'Type Notice','service'=>'Add Service'] as $k => $l)
    echo '<a class="' . ($p === $k ? 'on' : '') . '" href="admin.php?p=' . $k . '">' . e($l) . '</a>';
echo '</aside><div class="grow">';

function app_table(array $rows): void {
    echo '<div class="scroll"><table><tr><th>Reference No</th><th>Customer</th><th>Service</th><th>Date</th><th>Status</th><th>Remark</th><th></th></tr>';
    foreach ($rows as $a) echo '<tr><td>' . e($a['ref']) . '</td><td>' . e($a['name']) . '<br>' . e($a['mobile']) . '</td><td>' . e($a['service']) . '</td><td>' . e(substr($a['created'], 0, 10)) . '</td><td>' . badge($a['status']) . '</td><td>' . e($a['remark']) . '</td><td><a class="btn" href="admin.php?p=app&amp;id=' . $a['id'] . '">Open</a></td></tr>';
    if (!$rows) echo '<tr><td colspan="7">Nothing here.</td></tr>';
    echo '</table></div>';
}
$join = 'SELECT a.*, c.name, c.mobile FROM applications a JOIN customers c ON c.id=a.customer_id';
$actions = '<div class="row"><button name="action" value="send_back" class="brown">Send Back</button><button name="action" value="approve" class="green">Approve</button><button name="action" value="reject" class="red">Reject</button></div>';

if ($p === 'reg') {
    echo '<h2>Approve Registration</h2>';
    $rows = all("SELECT * FROM customers WHERE status='pending' ORDER BY id");
    if (!$rows) echo '<section><p>No pending registrations.</p></section>';
    foreach ($rows as $c) echo '<section class="reg"><img class="photo" src="file.php?id=' . (int)$c['photo'] . '" alt="Customer photo"><div><p><strong>' . e($c['ref']) . '</strong><br>' . e($c['name']) . '<br>' . e($c['mobile']) . '<br>' . e($c['email']) . '<br>' . e($c['district']) . '</p></div>
      <details><summary class="btn">Action</summary><form method="post">' . csrf() . '<input type="hidden" name="do" value="registration"><input type="hidden" name="id" value="' . $c['id'] . '"><label>Remark<textarea name="remark" rows="3"></textarea></label>' . $actions . '</form></details></section>';
} elseif ($p === 'customers') {
    $s = mb_substr(trim((string)($_GET['q'] ?? '')), 0, 60); $like = "%$s%";
    echo '<section><h2>Registered Customers</h2><form method="get"><input type="hidden" name="p" value="customers"><label>Search by name, mobile or reference no<input name="q" value="' . e($s) . '"></label><button>Search</button></form><div class="scroll"><table><tr><th>Photo</th><th>Reference No</th><th>Full name</th><th>Mobile</th><th>District</th><th>Status</th></tr>';
    foreach (all('SELECT * FROM customers WHERE name LIKE ? OR mobile LIKE ? OR ref LIKE ? ORDER BY id DESC LIMIT 200', [$like, $like, $like]) as $c)
        echo '<tr><td><img class="thumb" src="file.php?id=' . (int)$c['photo'] . '" alt=""></td><td>' . e($c['ref']) . '</td><td>' . e($c['name']) . '</td><td>' . e($c['mobile']) . '</td><td>' . e($c['district']) . '</td><td>' . badge($c['status']) . '</td></tr>';
    echo '</table></div></section>';
} elseif ($p === 'reset') {
    echo '<section><h2>Reset Customer Password</h2><form method="post">' . csrf() . '<input type="hidden" name="do" value="reset"><label>Customer mobile number<input name="mobile" required></label><button>Create temporary password</button></form></section>';
} elseif ($p === 'apps') {
    echo '<section><h2>Applications</h2>'; app_table(all("$join WHERE a.$open ORDER BY a.updated DESC")); echo '</section>';
} elseif ($p === 'prev') {
    $s = mb_substr(trim((string)($_GET['q'] ?? '')), 0, 60); $like = "%$s%";
    echo '<section><h2>Previous Applications</h2><form method="get"><input type="hidden" name="p" value="prev"><label>Search by reference no or mobile<input name="q" value="' . e($s) . '"></label><button>Search</button></form>';
    app_table(all("$join WHERE a.status IN ('approved','rejected') AND (a.ref LIKE ? OR c.mobile LIKE ?) ORDER BY a.updated DESC LIMIT 200", [$like, $like])); echo '</section>';
} elseif ($p === 'app' && ($a = one("$join WHERE a.id=?", [(int)($_GET['id'] ?? 0)]))) {
    $hid = fn(string $do) => csrf() . '<input type="hidden" name="do" value="' . $do . '"><input type="hidden" name="id" value="' . $a['id'] . '">';
    echo '<section><h2>' . e($a['ref']) . '</h2><p>' . badge($a['status']) . '<br>Customer: ' . e($a['name']) . ' · ' . e($a['mobile']) . '<br>Service: ' . e($a['service']) . '<br>Details: ' . nl2br(e($a['details'])) . '</p><p><strong>Documents</strong></p><ul>';
    foreach (all("SELECT * FROM files WHERE application_id=? AND kind='document'", [$a['id']]) as $f) echo '<li><a target="_blank" href="file.php?id=' . $f['id'] . '">' . e($f['original']) . '</a></li>';
    echo '</ul></section>';
    if (in_array($a['status'], ['submitted','payment_requested'], true))
        echo '<section><h2>Send Payment Request</h2><form method="post" enctype="multipart/form-data">' . $hid('payreq') . '<label>Amount (₹)<input type="number" name="amount" min="1" step="0.01" value="' . e($a['amount']) . '" required></label><label>Payment QR image (leave empty to use the last one)<input type="file" name="qr" accept="image/jpeg,image/png"></label><button>Send to Customer</button></form></section>';
    if ($a['utr']) echo '<section><h2>Payment</h2><p>Amount: ₹' . e($a['amount']) . '<br>UTR: ' . e($a['utr']) . '<br><a target="_blank" href="file.php?id=' . (int)$a['screenshot'] . '">View screenshot</a></p><p class="flash err">Check the money in your bank account before approving.</p></section>';
    if (!in_array($a['status'], ['approved','rejected'], true))
        echo '<section><h2>Action</h2><form method="post">' . $hid('action') . '<label>Remark<textarea name="remark" rows="3">' . e($a['remark']) . '</textarea></label><label class="check"><input type="checkbox" name="nopay" value="1"> No payment needed for this application</label>' . $actions . '</form></section>';
    if ($a['status'] === 'approved') {
        echo '<section><h2>Upload Certificate</h2>';
        if ($a['certificate']) echo '<p><a target="_blank" href="file.php?id=' . $a['certificate'] . '">Uploaded certificate</a> (upload again to replace)</p>';
        echo '<form method="post" enctype="multipart/form-data">' . $hid('cert') . '<label>Certificate issued by the department (PDF)<input type="file" name="certificate" accept=".pdf" required></label><button class="green">Send Certificate</button></form></section>';
    }
} elseif ($p === 'chat') {
    $cid = (int)($_GET['id'] ?? 0);
    if ($cid) q("UPDATE messages SET seen=1 WHERE customer_id=? AND sender='customer'", [$cid]);
    echo '<section><h2>Customer Chat</h2>';
    $list = all("SELECT c.id, c.name, c.mobile, SUM(m.sender='customer' AND m.seen=0) n, MAX(m.id) last FROM messages m JOIN customers c ON c.id=m.customer_id GROUP BY c.id ORDER BY last DESC");
    if (!$list) echo '<p>No messages yet.</p>';
    foreach ($list as $c) echo '<a class="card" href="admin.php?p=chat&amp;id=' . $c['id'] . '"><strong>' . e($c['name']) . ($c['n'] ? ' (' . $c['n'] . ' new)' : '') . '</strong><span>' . e($c['mobile']) . '</span></a>';
    echo '</section>';
    if ($cid && ($c = one('SELECT * FROM customers WHERE id=?', [$cid]))) {
        echo '<section><h2>' . e($c['name']) . '</h2><div class="chat">';
        foreach (all('SELECT * FROM messages WHERE customer_id=? ORDER BY id', [$cid]) as $m) echo '<div class="msg ' . ($m['sender'] === 'admin' ? 'mine' : '') . '">' . nl2br(e($m['body'])) . '<div class="small">' . e(date('d M, h:i A', strtotime($m['created']))) . '</div></div>';
        echo '</div><form method="post">' . csrf() . '<input type="hidden" name="do" value="chat"><input type="hidden" name="id" value="' . $cid . '"><label>Your reply<input name="body" required></label><button>Reply</button></form></section>';
    }
} elseif ($p === 'notice') {
    echo '<section><h2>Type Notice</h2><form method="post">' . csrf() . '<input type="hidden" name="do" value="notice"><label>Notice<textarea name="body" rows="4" required></textarea></label><button>Publish Notice</button></form></section>';
    foreach (all('SELECT * FROM notices ORDER BY id DESC') as $n) echo '<section><p>' . nl2br(e($n['body'])) . '</p><form method="post">' . csrf() . '<input type="hidden" name="do" value="delnotice"><input type="hidden" name="id" value="' . $n['id'] . '"><button class="red">Remove</button></form></section>';
} elseif ($p === 'service') {
    echo '<section><h2>Add Service</h2><form method="post">' . csrf() . '<input type="hidden" name="do" value="service"><label>Department<input name="category"></label><label>Service name<input name="name" required></label><label>Fee (₹, optional)<input type="number" name="fee" min="0" step="0.01"></label><label>Documents required<input name="docs"></label><button class="green">Add Service</button></form></section><section><h2>Current Services</h2>';
    foreach (all('SELECT * FROM services WHERE active=1 ORDER BY category,name') as $s) echo '<form method="post" class="line">' . csrf() . '<input type="hidden" name="do" value="delservice"><input type="hidden" name="id" value="' . $s['id'] . '"><span>' . e($s['category'] . ' · ' . $s['name']) . '</span><button class="red">Remove</button></form>';
    echo '</section>';
} else {
    echo '<div class="stats">';
    foreach ([['Total Applications',''],['Approved',"WHERE status='approved'"],['Pending',"WHERE $open"],['Rejected',"WHERE status='rejected'"]] as [$l, $w])
        echo '<div><b>' . (int)val("SELECT COUNT(*) FROM applications $w") . '</b>' . $l . '</div>';
    echo '<div><b>' . $nReg . '</b>New Registrations</div></div>';
}
echo '</div></main>';
page_end();
