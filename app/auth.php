<?php
// เข้าสู่ระบบด้วย เบอร์โทร + PIN 4 หลัก (บัญชีเก่าที่ตั้ง 6 หลักไว้ ยังเข้าได้)  (ดัดแปลงจาก TumDee auth.php ที่ใช้อีเมล)
require __DIR__ . '/lib/core.php';
require __DIR__ . '/lib/layout.php';

$db = db();

// ── ออกจากระบบ ─────────────────────────────────────────────
if (($_POST['action'] ?? '') === 'logout') {
    csrf_check();
    remember_forget();
    $_SESSION = [];
    session_destroy();
    redirect('/');
}

$rawNext = $_GET['next'] ?? $_POST['next'] ?? null;
$next = safe_next($rawNext);
/** Admin เข้าระบบโดยไม่ได้ระบุหน้า → ไปหลังบ้าน · ทีมงานวันรับพระ (Staff) → หน้าเช็กอิน */
$landing = function (int $userId) use ($rawNext, $next): string {
    if ($rawNext) return $next;
    $st = db()->prepare('SELECT role, staff_enabled FROM users WHERE id=?');
    $st->execute([$userId]);
    $u = $st->fetch() ?: [];
    if (($u['role'] ?? '') === 'admin') return '/admin/';
    if (($u['role'] ?? '') === 'staff' && (int)$u['staff_enabled'] === 1) return '/admin/checkin.php';
    return $next;
};
if (uid() && current_user()) redirect($landing(uid()));

const LOGIN_MAX_FAILS_PHONE = 5;
const LOGIN_MAX_FAILS_IP    = 30;
const LOGIN_LOCK_MINUTES    = 15;

$error = '';
$phoneInput = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $phoneInput = trim($_POST['phone'] ?? '');
    $phone = normalize_phone($phoneInput);
    $pin   = (string)($_POST['pin'] ?? '');
    $ip    = $_SERVER['REMOTE_ADDR'] ?? '';

    // กันเดา PIN: นับครั้งที่ผิดใน 15 นาทีล่าสุด
    $st = $db->prepare('SELECT
            SUM(phone = ?) AS by_phone,
            SUM(ip = ?)    AS by_ip
        FROM login_attempts
        WHERE success = 0 AND attempted_at > (NOW() - INTERVAL ' . LOGIN_LOCK_MINUTES . ' MINUTE)');
    $st->execute([$phone ?? '', $ip]);
    $fails = $st->fetch();

    if ((int)$fails['by_phone'] >= LOGIN_MAX_FAILS_PHONE || (int)$fails['by_ip'] >= LOGIN_MAX_FAILS_IP) {
        $error = 'ใส่รหัสผิดหลายครั้ง กรุณารอ ' . LOGIN_LOCK_MINUTES . ' นาทีแล้วลองใหม่ หรือติดต่อทีมงาน';
    } elseif (!$phone || !preg_match('/^\d{4,6}$/', $pin)) {
        $error = 'กรุณากรอกเบอร์โทร 10 หลัก และ PIN 4 หลัก';
    } else {
        $st = $db->prepare('SELECT id, password_hash FROM users WHERE phone=? LIMIT 1');
        $st->execute([$phone]);
        $user = $st->fetch();
        $ok = $user && password_verify($pin, $user['password_hash']);

        $db->prepare('INSERT INTO login_attempts (phone, ip, success) VALUES (?,?,?)')
           ->execute([$phone, $ip, $ok ? 1 : 0]);

        if ($ok) {
            login_as((int)$user['id'], !empty($_POST['remember']));
            redirect($landing((int)$user['id']));
        }
        $error = 'เบอร์โทรหรือ PIN ไม่ถูกต้อง';
    }
}

page_head('เข้าสู่ระบบ');
top_bar('เข้าสู่ระบบ', '/');
?>
  <form method="post" id="loginForm" class="form-body" novalidate>
    <?= csrf_field() ?>
    <input type="hidden" name="next" value="<?= $rawNext ? h($next) : '' ?>">

    <div class="login-brand">
      <img src="/assets/icon-192.png" alt="" width="72" height="72">
      <div>
        <div class="login-brand-title">พระกริ่งมงคลธรรม</div>
        <div class="muted">กลุ่มศิษย์พระต้นธาตุ</div>
      </div>
    </div>

    <?php if ($error) notice(['type' => 'error', 'msg' => h($error)]); ?>

    <div class="field">
      <label for="phone">เบอร์โทรศัพท์</label>
      <input id="phone" name="phone" type="tel" inputmode="tel" autocomplete="tel" required
             placeholder="08x-xxx-xxxx" value="<?= h($phoneInput) ?>">
    </div>
    <div class="field">
      <label for="pin">รหัส PIN 4 หลัก</label>
      <input id="pin" name="pin" type="password" inputmode="numeric" pattern="\d{4,6}" maxlength="6"
             autocomplete="current-password" required placeholder="••••">
    </div>

    <label class="check-row" for="remember">
      <input id="remember" name="remember" type="checkbox" value="1" checked>
      <span>จำการเข้าระบบในเครื่องนี้</span>
    </label>

    <p class="muted small">ลืม PIN? ติดต่อทีมงานในกลุ่ม Facebook เพื่อตั้งใหม่</p>
  </form>

  <div class="action-bar">
    <button type="submit" form="loginForm" class="btn btn-primary">เข้าสู่ระบบ</button>
    <a href="/register.php" class="link-center">ยังไม่ได้สมัคร? สมัครรับพระ</a>
  </div>
<?php page_foot();
