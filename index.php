<?php
require __DIR__ . '/lib.php';
$p = is_string($_GET['p'] ?? null) ? $_GET['p'] : 'home';

if (check_post()) {
    $do = post('do');
    if ($do === 'register' || $do === 'resubmit') {
        $old = null;
        if ($do === 'resubmit') {
            $old = one("SELECT * FROM customers WHERE id=? AND status='sent_back'", [$_SESSION['fix'] ?? 0]);
            if (!$old) go('index.php?p=login', 'Please log in again.', 'err');
        }
        $back = $old ? 'index.php?p=status' : 'index.php?p=register';
        $name = post('name', 80); $mobile = post('mobile', 15); $email = post('email', 120); $district = post('district', 60); $pass = (string)($_POST['password'] ?? '');
        $_SESSION['form'] = compact('name', 'mobile', 'email', 'district');
        $photo = incoming('photo');
        if ($name === '' || !preg_match('/^[6-9]\d{9}$/', $mobile)) go($back, 'Enter your name and a valid 10 digit mobile number.', 'err');
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) go($back, 'Email is not valid.', 'err');
        if (!in_array($district, DISTRICTS, true)) go($back, 'Select your district.', 'err');
        if (!$old && strlen($pass) < 8) go($back, 'Password must be at least 8 characters.', 'err');
        if (!$old && !$photo) go($back, 'Upload your passport size photo.', 'err');
        if ($err = file_problem($photo, IMG)) go($back, $err, 'err');
        if (!$old && !captcha_ok()) go($back, 'Wrong captcha.', 'err');
        if (val('SELECT COUNT(*) FROM customers WHERE mobile=? AND id<>?', [$mobile, $old['id'] ?? 0])) go($back, 'This mobile number is already registered.', 'err');
        if ($old) {
            $pid = $photo ? save_file($photo[0], $old['id'], null, 'photo') : $old['photo'];
            q("UPDATE customers SET name=?,mobile=?,email=?,district=?,photo=?,status='pending' WHERE id=?", [$name, $mobile, $email, $district, $pid, $old['id']]);
            unset($_SESSION['fix'], $_SESSION['form']);
            go('index.php?p=login', 'Sent again for approval. Reference No: ' . $old['ref']);
        }
        q('INSERT INTO customers(name,mobile,email,district,pass,created) VALUES(?,?,?,?,?,?)', [$name, $mobile, $email, $district, password_hash($pass, PASSWORD_DEFAULT), now()]);
        $id = (int)db()->lastInsertId();
        $ref = sprintf('AOSP-%s-%06d', date('Y'), $id);
        q('UPDATE customers SET ref=?, photo=? WHERE id=?', [$ref, save_file($photo[0], $id, null, 'photo'), $id]);
        unset($_SESSION['form']);
        go('index.php?p=login', "Registration done. Your Reference No is $ref. You can log in after admin approval.");
    }
    if ($do === 'login') {
        $mobile = post('mobile', 15); $key = 'c:' . $mobile;
        if (locked($key)) go('index.php?p=login', 'Too many wrong attempts. Try after 15 minutes.', 'err');
        if (!captcha_ok()) go('index.php?p=login', 'Wrong captcha.', 'err');
        $c = one('SELECT * FROM customers WHERE mobile=?', [$mobile]);
        if (!$c || !password_verify((string)($_POST['password'] ?? ''), $c['pass'])) { fail($key); go('index.php?p=login', 'Wrong User ID or password.', 'err'); }
        session_regenerate_id(true);
        unset($_SESSION['cust'], $_SESSION['fix']);
        if ($c['status'] === 'approved') { $_SESSION['cust'] = $c['id']; go('customer.php'); }
        if ($c['status'] === 'sent_back') { $_SESSION['fix'] = $c['id']; go('index.php?p=status'); }
        go('index.php?p=login', 'Your registration is ' . LABELS[$c['status']] . '. ' . ($c['remark'] ? 'Remark: ' . $c['remark'] : 'Reference No: ' . $c['ref']), 'err');
    }
    if ($do === 'track') {
        $a = one('SELECT a.* FROM applications a JOIN customers c ON c.id=a.customer_id WHERE a.ref=? AND c.mobile=?', [strtoupper(post('ref', 30)), post('mobile', 15)]);
        $key = 't:' . ($_SERVER['REMOTE_ADDR'] ?? '');
        if (locked($key)) go('index.php', 'Too many tries. Try after 15 minutes.', 'err');
        if (!$a) { fail($key); go('index.php#track', 'No application found for that Reference No and mobile.', 'err'); }
        go('index.php#track', $a['ref'] . ' (' . $a['service'] . '): ' . LABELS[$a['status']]);
    }
    if ($do === 'logout') { $_SESSION = []; session_destroy(); session_start(); go('index.php', 'Logged out.'); }
}

page_top(ucfirst($p), public_nav());
$f = $_SESSION['form'] ?? [];

if ($p === 'login') {
    echo '<main class="narrow"><section><h2>Customer Login</h2><form method="post">' . csrf() . '<input type="hidden" name="do" value="login">
    <label>User ID (mobile number)<input name="mobile" inputmode="numeric" required></label>
    <label>Password<input type="password" name="password" required></label>' . captcha_field() . '
    <button>Login</button></form><p><a href="index.php?p=register">New user? Register here</a></p><p class="small">Forgot password? Contact the admin to reset it.</p></section></main>';
} elseif ($p === 'register' || ($p === 'status' && isset($_SESSION['fix']))) {
    $old = $p === 'status' ? one("SELECT * FROM customers WHERE id=? AND status='sent_back'", [$_SESSION['fix']]) : null;
    if ($old) $f = $old;
    echo '<main class="narrow"><section><h2>' . ($old ? 'Correct and resubmit' : 'New Registration') . '</h2>';
    if ($old) echo '<div class="flash err">Admin remark: ' . e($old['remark']) . '</div>';
    echo '<form method="post" enctype="multipart/form-data">' . csrf() . '<input type="hidden" name="do" value="' . ($old ? 'resubmit' : 'register') . '">
    <label>Full name<input name="name" maxlength="80" value="' . e($f['name'] ?? '') . '" required></label>
    <label>Mobile number (this is your User ID)<input name="mobile" inputmode="numeric" pattern="[6-9][0-9]{9}" value="' . e($f['mobile'] ?? '') . '" required></label>
    <label>Email (optional)<input type="email" name="email" value="' . e($f['email'] ?? '') . '"></label>
    <label>District<select name="district" required>' . district_options($f['district'] ?? '') . '</select></label>';
    if (!$old) echo '<label>Password (at least 8 characters)<input type="password" name="password" minlength="8" required></label>';
    echo '<label>Passport size photo (JPG or PNG)<input type="file" name="photo" accept="image/jpeg,image/png"' . ($old ? '' : ' required') . '></label>';
    if (!$old) echo captcha_field();
    echo '<button>' . ($old ? 'Resubmit' : 'Register') . '</button></form></section></main>';
} else {
    echo '<main class="cols"><div class="grow"><section><h2 class="orange">Notice</h2>';
    $n = all('SELECT * FROM notices ORDER BY id DESC LIMIT 10');
    if (!$n) echo '<p>No new notices.</p>';
    foreach ($n as $x) echo '<p>' . nl2br(e($x['body'])) . '<br><span class="small">' . e(date('d M Y', strtotime($x['created']))) . '</span></p>';
    echo '</section><section id="services"><h2>Services Available</h2><div class="grid">';
    foreach (all('SELECT * FROM services WHERE active=1 ORDER BY category,name') as $s)
        echo '<a class="card" href="customer.php?p=apply&amp;s=' . $s['id'] . '"><span class="small">' . e($s['category']) . '</span><strong>' . e($s['name']) . '</strong>' . ($s['fee'] > 0 ? '<span>Fee: ₹' . e($s['fee']) . '</span>' : '') . '</a>';
    echo '</div></section></div><aside><section><h2>Citizen Login</h2><p><a class="btn" href="index.php?p=login">Login</a></p><p><a href="index.php?p=register">New user? Register here</a></p></section>
    <section id="track"><h2>Track Application</h2><form method="post">' . csrf() . '<input type="hidden" name="do" value="track"><label>Reference No<input name="ref" required></label><label>Mobile number<input name="mobile" inputmode="numeric" required></label><button>Track</button></form></section></aside></main>';
}
page_end();
