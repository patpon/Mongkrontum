<?php
// ─────────────────────────────────────────────────────────────
//  mcp_setup.php — ตั้งค่า MCP ครั้งแรก (รันจาก command line เท่านั้น · lib/ เปิดจากเว็บไม่ได้)
//    php lib/mcp_setup.php hermes
//  1) สร้างบัญชี Admin ชื่อ "ทีมงาน" (ถ้ายังไม่มี) ไว้เป็นผู้ตอบข้อความผ่าน Hermes — login ไม่ได้ (PIN สุ่มทิ้ง)
//  2) สุ่ม token ใหม่ → เก็บ sha256 ใน STORAGE_DIR/mcp.json → พิมพ์ token ออกจอครั้งเดียว (เก็บไว้ใส่ใน Hermes)
//  รันซ้ำ = ออก token ใหม่ (ของเดิมใช้ไม่ได้ทันที)
// ─────────────────────────────────────────────────────────────
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$_SERVER['HTTP_HOST'] = $_SERVER['HTTP_HOST'] ?? 'localhost';
require __DIR__ . '/core.php';

$client = preg_replace('/[^a-z0-9_-]/', '', strtolower($argv[1] ?? 'hermes')) ?: 'hermes';
const MCP_SENDER_PHONE = '0000000000';   // เบอร์สมมุติของบัญชี "ทีมงาน" (ไม่ใช่เบอร์จริง)

$db = db();
$st = $db->prepare('SELECT id FROM users WHERE phone = ?');
$st->execute([MCP_SENDER_PHONE]);
$sender = (int)$st->fetchColumn();
if (!$sender) {
    $db->prepare("INSERT INTO users (display_name, nickname, phone, role, password_hash) VALUES ('ทีมงาน', 'ตอบผ่าน Hermes', ?, 'admin', ?)")
       ->execute([MCP_SENDER_PHONE, password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT)]);
    $sender = (int)$db->lastInsertId();
    echo "สร้างบัญชี \"ทีมงาน\" แล้ว (users.id = $sender)\n";
}

$file = rtrim(STORAGE_DIR, '/\\') . '/mcp.json';
$cfg = is_file($file) ? (json_decode((string)file_get_contents($file), true) ?: []) : [];
$token = 'mg_' . bin2hex(random_bytes(24));
$cfg['clients'][$client] = ['sha256' => hash('sha256', $token), 'sender_id' => $sender, 'created' => date('c')];
if (!is_dir(dirname($file))) mkdir(dirname($file), 0750, true);
file_put_contents($file, json_encode($cfg, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)) !== false
    or exit("เขียน $file ไม่ได้\n");
@chmod($file, 0644);   // มีแค่ hash · storage/ เปิดจากเว็บไม่ได้อยู่แล้ว · PHP ฝั่งเว็บต้องอ่านได้

echo "client: $client · sender_id: $sender\n";
echo "token (แสดงครั้งเดียว): $token\n";
