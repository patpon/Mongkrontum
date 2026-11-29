<?php
// ─────────────────────────────────────────────────────────────
//  Copy ไฟล์นี้เป็น config.php แล้วใส่ค่าจริง
//  ห้าม commit config.php ขึ้น GitHub (อยู่ใน .gitignore แล้ว)
// ─────────────────────────────────────────────────────────────

define('DB_HOST', 'localhost');
define('DB_NAME', 'mongkol_db');
define('DB_USER', 'mongkol_user');
define('DB_PASS', 'CHANGE_ME');

// ชื่อ session / cookie (ห้ามซ้ำกับแอปอื่นบนโดเมนเดียวกัน)
define('SESSION_NAME',    'mongkol_sess');
define('REMEMBER_COOKIE', 'mongkol_remember');
define('REMEMBER_DAYS',   90);

// ที่เก็บสลิป/รูป — ถ้า hosting อนุญาต ให้ชี้ไปนอก public_html เช่น '/home/USER/mongkol_storage'
define('STORAGE_DIR', __DIR__ . '/storage');

// โหมดพัฒนา: true = แสดง error บนจอ (ปิดเมื่อขึ้นจริง)
define('APP_DEBUG', false);
