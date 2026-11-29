<?php
// ค่าตั้งสำหรับ Docker ในเครื่องเท่านั้น (รหัสใช้ได้เฉพาะ container ในเครื่อง ไม่ใช่ของจริง)
define('DB_HOST', 'db');
define('DB_NAME', 'mongkol_db');
define('DB_USER', 'mongkol_user');
define('DB_PASS', 'devpass_local_only');

define('SESSION_NAME',    'mongkol_sess');
define('REMEMBER_COOKIE', 'mongkol_remember');
define('REMEMBER_DAYS',   90);

define('STORAGE_DIR', '/var/mongkol_storage');
define('APP_DEBUG', true);
