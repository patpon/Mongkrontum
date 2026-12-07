<?php
// เปิดไฟล์สลิป/รูป — เจ้าของไฟล์ หรือ Admin เท่านั้น (PDPA)
require __DIR__ . '/lib/core.php';
require __DIR__ . '/lib/upload.php';
auth_required();

$kind = $_GET['k'] ?? '';
$id   = (int)($_GET['id'] ?? 0);
$db   = db();

if ($kind === 'evidence') {
    $st = $db->prepare('SELECT e.file_path, a.user_id FROM evidence e JOIN applications a ON a.id=e.application_id WHERE e.id=?');
} elseif ($kind === 'practice') {
    $st = $db->prepare('SELECT photo_path AS file_path, user_id FROM practice_logs WHERE id=?');
} elseif ($kind === 'shipfee') {   // สลิปค่าจัดส่ง · id = applications.id
    $st = $db->prepare('SELECT d.fee_slip_path AS file_path, a.user_id FROM deliveries d JOIN applications a ON a.id=d.application_id WHERE d.application_id=?');
} else {
    http_response_code(404); exit;
}
$st->execute([$id]);
$row = $st->fetch();

$isAdmin = (current_user()['role'] ?? '') === 'admin';
if (!$row || !$row['file_path'] || ((int)$row['user_id'] !== uid() && !$isAdmin)) {
    http_response_code(404); exit;
}
$abs = storage_abs($row['file_path']);
if (!$abs) { http_response_code(404); exit; }

$mime = (new finfo(FILEINFO_MIME_TYPE))->file($abs);
header('Content-Type: ' . $mime);
header('Content-Length: ' . filesize($abs));
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
readfile($abs);
