<?php
require __DIR__ . '/lib.php';
$f = one('SELECT * FROM files WHERE id=?', [(int)($_GET['id'] ?? 0)]);
$ok = false;
if ($f) {
    if (admin()) $ok = true;
    elseif ($c = customer()) {
        $ok = (int)$f['customer_id'] === (int)$c['id']
           || ($f['kind'] === 'qr' && val('SELECT COUNT(*) FROM applications WHERE customer_id=? AND qr=?', [$c['id'], $f['id']]));
    }
}
$path = $f ? DATA_DIR . '/uploads/' . $f['stored'] : '';
if (!$ok || !is_file($path)) { http_response_code(404); exit('Not found'); }
$ext = ['image/jpeg'=>'jpg','image/png'=>'png','application/pdf'=>'pdf'][$f['mime']] ?? 'bin';
header('Content-Type: ' . $f['mime']);
header('Content-Length: ' . filesize($path));
header('Cache-Control: private, no-store');
header('Content-Disposition: ' . (isset($_GET['dl']) ? 'attachment' : 'inline') . '; filename="' . $f['kind'] . '-' . $f['id'] . '.' . $ext . '"');
readfile($path);
