<?php
require __DIR__ . '/lib.php';
$me = customer();
if (!$me) go('index.php?p=login', 'Please log in first.', 'err');
$p = is_string($_GET['p'] ?? null) ? $_GET['p'] : 'home';
if ($me['must_change'] && $p !== 'profile') go('customer.php?p=profile', 'Please set a new password.', 'err');
$mine = fn(int $id) => one('SELECT * FROM applications WHERE id=? AND customer_id=?', [$id, $me['id']]);

if (check_post()) {
    $do = post('do');
    if ($do === 'apply') {
        $s = one('SELECT * FROM services WHERE id=? AND active=1', [(int)post('service')]);
        $docs = incoming('docs'); $back = 'customer.php?p=apply';
        if (!$s) go($back, 'Select a service.', 'err');
        if (!$docs) go($back, 'Upload at least one document.', 'err');
        if ($err = file_problem($docs, DOC)) go($back, $err, 'err');
        q("INSERT INTO applications(customer_id,service,details,status,created,updated) VALUES(?,?,?,'submitted',?,?)", [$me['id'], $s['name'], post('details', 1000), now(), now()]);
        $id = (int)db()->lastInsertId(); $ref = sprintf('APP-%s-%06d', date('Y'), $id);
        q('UPDATE applications SET ref=? WHERE id=?', [$ref, $id]);
        foreach ($docs as $d) save_file($d, $me['id'], $id, 'document');
        go('customer.php?p=apps', "Application submitted. Reference No: $ref");
    }
    if ($do === 'pay') {
        $a = $mine((int)post('id')); $shot = incoming('screenshot'); $utr = post('utr', 40); $back = 'customer.php?p=apps';
        if (!$a || $a['status'] !== 'payment_requested') go($back, 'Payment is not requested for this application.', 'err');
        if (strlen($utr) < 6 || !$shot) go($back, 'Enter the UTR / Transaction ID and upload the screenshot.', 'err');
        if ($err = file_problem($shot, IMG)) go($back, $err, 'err');
        q("UPDATE applications SET utr=?,screenshot=?,status='payment_submitted',updated=? WHERE id=?", [$utr, save_file($shot[0], $me['id'], $a['id'], 'screenshot'), now(), $a['id']]);
        go($back, 'Payment details sent. Admin will check it.');
    }
    if ($do === 'fix') {
        $a = $mine((int)post('id')); $docs = incoming('docs'); $back = 'customer.php?p=apps';
        if (!$a || $a['status'] !== 'sent_back') go($back, 'This application cannot be resubmitted.', 'err');
        if ($err = file_problem($docs, DOC)) go($back, $err, 'err');
        foreach ($docs as $d) save_file($d, $me['id'], $a['id'], 'document');
        $next = $a['utr'] ? 'payment_submitted' : 'submitted';
        q('UPDATE applications SET status=?, details=?, updated=? WHERE id=?', [$next, $a['details'] . (post('note') ? "\nCustomer reply: " . post('note') : ''), now(), $a['id']]);
        go($back, 'Sent back to admin.');
    }
    if ($do === 'chat' && ($m = post('body', 1000)) !== '') {
        q("INSERT INTO messages(customer_id,sender,body,created) VALUES(?,'customer',?,?)", [$me['id'], $m, now()]);
        go('customer.php?p=chat');
    }
    if ($do === 'password') {
        $new = (string)($_POST['new'] ?? '');
        if (!password_verify((string)($_POST['current'] ?? ''), $me['pass'])) go('customer.php?p=profile', 'Current password is wrong.', 'err');
        if (strlen($new) < 8) go('customer.php?p=profile', 'New password must be at least 8 characters.', 'err');
        q('UPDATE customers SET pass=?, must_change=0 WHERE id=?', [password_hash($new, PASSWORD_DEFAULT), $me['id']]);
        go('customer.php', 'Password changed.');
    }
    go('customer.php?p=' . urlencode($p));
}

page_top('My Account', '<span>Welcome, ' . e($me['name']) . '</span><form method="post" action="index.php">' . csrf() . '<input type="hidden" name="do" value="logout"><button class="light">Logout</button></form>');
$unread = val("SELECT COUNT(*) FROM messages WHERE customer_id=? AND sender='admin' AND seen=0", [$me['id']]);
echo '<main class="cols"><aside class="menu">';
foreach (['home'=>'Dashboard','apply'=>'Apply Service','apps'=>'My Applications','chat'=>'Chat with Admin' . ($unread ? " ($unread)" : ''),'profile'=>'My Profile'] as $k => $l)
    echo '<a class="' . ($p === $k ? 'on' : '') . '" href="customer.php?p=' . $k . '">' . e($l) . '</a>';
echo '</aside><div class="grow">';

if ($p === 'apply') {
    echo '<section><h2>Apply Service</h2><form method="post" enctype="multipart/form-data">' . csrf() . '<input type="hidden" name="do" value="apply"><label>Select service<select name="service" required><option value="">Choose</option>';
    $sel = (int)($_GET['s'] ?? 0);
    foreach (all('SELECT * FROM services WHERE active=1 ORDER BY category,name') as $s)
        echo '<option value="' . $s['id'] . '"' . ($sel === (int)$s['id'] ? ' selected' : '') . '>' . e($s['name'] . ($s['docs'] ? ' (needs: ' . $s['docs'] . ')' : '')) . '</option>';
    echo '</select></label><label>Details (applicant name, address etc.)<textarea name="details" rows="4"></textarea></label>
    <div id="docs"><label>Documents (JPG, PNG or PDF, max ' . MAX_FILE_MB . ' MB each. You can select many)<input type="file" name="docs[]" multiple accept=".jpg,.jpeg,.png,.pdf" required></label></div>
    <button type="button" class="dashed" onclick="var i=document.createElement(\'input\');i.type=\'file\';i.name=\'docs[]\';i.multiple=true;i.accept=\'.jpg,.jpeg,.png,.pdf\';document.getElementById(\'docs\').appendChild(i)">+ Add more documents</button>
    <button>Submit Application</button></form></section>';
} elseif ($p === 'apps') {
    $list = all('SELECT * FROM applications WHERE customer_id=? ORDER BY id DESC', [$me['id']]);
    echo '<h2>My Applications</h2>'; if (!$list) echo '<section><p>No applications yet.</p></section>';
    foreach ($list as $a) {
        echo '<section><p><strong>' . e($a['ref']) . '</strong> · ' . e($a['service']) . ' · ' . badge($a['status']) . '<br><span class="small">' . e($a['created']) . '</span></p>';
        if ($a['remark']) echo '<p>Admin remark: ' . nl2br(e($a['remark'])) . '</p>';
        if ($a['status'] === 'payment_requested') {
            echo '<div class="pay"><p><strong>Amount to pay: ₹' . e($a['amount']) . '</strong></p>';
            if ($a['qr']) echo '<img class="qr" src="file.php?id=' . $a['qr'] . '" alt="Payment QR">';
            echo '<form method="post" enctype="multipart/form-data">' . csrf() . '<input type="hidden" name="do" value="pay"><input type="hidden" name="id" value="' . $a['id'] . '"><label>UTR / Transaction ID<input name="utr" required></label><label>Payment screenshot<input type="file" name="screenshot" accept="image/jpeg,image/png" required></label><button class="green">Submit Payment</button></form></div>';
        }
        if ($a['status'] === 'sent_back') echo '<form method="post" enctype="multipart/form-data">' . csrf() . '<input type="hidden" name="do" value="fix"><input type="hidden" name="id" value="' . $a['id'] . '"><label>Upload corrected documents<input type="file" name="docs[]" multiple accept=".jpg,.jpeg,.png,.pdf"></label><label>Your reply<input name="note"></label><button>Send again</button></form>';
        if ($a['status'] === 'approved' && $a['certificate']) echo '<p><a class="btn" href="file.php?id=' . $a['certificate'] . '&amp;dl=1">Download Certificate</a></p>';
        echo '</section>';
    }
} elseif ($p === 'chat') {
    q("UPDATE messages SET seen=1 WHERE customer_id=? AND sender='admin'", [$me['id']]);
    echo '<section><h2>Chat with Admin</h2><div class="chat">';
    foreach (all('SELECT * FROM messages WHERE customer_id=? ORDER BY id', [$me['id']]) as $m)
        echo '<div class="msg ' . ($m['sender'] === 'customer' ? 'mine' : '') . '">' . nl2br(e($m['body'])) . '<div class="small">' . e(date('d M, h:i A', strtotime($m['created']))) . '</div></div>';
    echo '</div><form method="post">' . csrf() . '<input type="hidden" name="do" value="chat"><label>Your message<input name="body" required></label><button>Send</button></form><p><a href="customer.php?p=chat">Refresh messages</a></p></section>';
} elseif ($p === 'profile') {
    echo '<section><h2>My Profile</h2><img class="photo" src="file.php?id=' . (int)$me['photo'] . '" alt="My photo"><p>Reference No: ' . e($me['ref']) . '<br>Full name: ' . e($me['name']) . '<br>User ID: ' . e($me['mobile']) . '<br>Email: ' . e($me['email']) . '<br>District: ' . e($me['district']) . '</p></section>
    <section><h2>Change Password</h2><form method="post">' . csrf() . '<input type="hidden" name="do" value="password"><label>Current password<input type="password" name="current" required></label><label>New password<input type="password" name="new" minlength="8" required></label><button>Change Password</button></form></section>';
} else {
    echo '<div class="stats">';
    $count = fn(string $w) => (int)val("SELECT COUNT(*) FROM applications WHERE customer_id=? $w", [$me['id']]);
    foreach ([['Total',''],['In Progress',"AND status IN ('submitted','payment_requested','payment_submitted')"],['Sent Back',"AND status='sent_back'"],['Approved',"AND status='approved'"],['Rejected',"AND status='rejected'"]] as [$l, $w])
        echo '<div><b>' . $count($w) . '</b>' . $l . '</div>';
    echo '</div><section><h2 class="orange">Notice</h2>';
    foreach (all('SELECT body FROM notices ORDER BY id DESC LIMIT 5') as $x) echo '<p>' . nl2br(e($x['body'])) . '</p>';
    echo '</section><section><h2>Quick Services</h2><div class="grid">';
    foreach (all('SELECT * FROM services WHERE active=1 ORDER BY category,name') as $s) echo '<a class="card" href="customer.php?p=apply&amp;s=' . $s['id'] . '"><strong>' . e($s['name']) . '</strong></a>';
    echo '</div></section>';
}
echo '</div></main>';
page_end();
