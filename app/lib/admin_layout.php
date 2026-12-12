<?php
// โครงหน้าหลังบ้าน (sidebar navy) — แบบ: design_handoff/screens/admin.html
require_once __DIR__ . '/layout.php';

function admin_head(string $title, string $active, bool $wide = false): void {   // $wide = ไม่จำกัดความกว้าง (หน้าตารางยาว เช่น สมาชิกทั้งหมด)
    require_once __DIR__ . '/messages.php';
    $pending = pending_count();
    $unreadMsg = msg_unread_for_admin();
    $feeSlips  = fee_pending_count();   // สลิปค่าจัดส่งรอพระอาจารย์ตรวจ
    $menu = [
        'overview' => ['/admin/',               'home',      'ภาพรวม'],
        'review'   => ['/admin/review.php',     'inbox',     'รอตรวจ'],
        'members'  => ['/admin/members.php',    'users',     'สมาชิกทั้งหมด'],
        'slots'    => ['/admin/slots.php',      'calendar',  'รอบรับพระ'],
        'checkin'  => ['/admin/checkin.php',    'check',     'เช็กอิน (ทางเข้า)'],
        'handout'  => ['/admin/handout.php',    'shield',    'มอบพระ (ทางออก)'],
        'shipping' => ['/admin/shipping.php',   'send',      'จัดส่ง'],
        'amulets'  => ['/admin/amulets.php',    'shield-check', 'โค้ดองค์พระ'],
        'messages' => ['/admin/messages.php',   'message',   'ข้อความสมาชิก'],
        'news'     => ['/admin/news.php',       'megaphone', 'ประกาศข่าว'],
        'export'   => ['/admin/export.php',     'download',  'Export'],
        'settings' => ['/admin/settings.php',   'settings',  'ตั้งค่า'],
        'guide'    => ['/admin/guide.php',      'book',      'คู่มือ & สื่อ'],
        'audit'    => ['/admin/audit.php',      'history',   'ประวัติการทำงาน'],
    ];
    $isStaff = !is_admin();   // ทีมงานวันรับพระ: เห็นแค่ 2 เมนู
    if ($isStaff) $menu = array_intersect_key($menu, ['checkin' => 1, 'handout' => 1]);
    else $menu = array_slice($menu, 0, 6, true) + ['staff' => ['/admin/staff.php', 'users', 'ทีมงานวันรับพระ']] + array_slice($menu, 6, null, true);
    ?>
<!doctype html>
<html lang="th">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
  <meta name="robots" content="noindex,nofollow">
  <title><?= h($title) ?> · หลังบ้าน มงคลธรรม</title>
  <meta name="theme-color" content="#13285C">
  <!-- PWA หลังบ้าน: เพิ่มลงหน้าจอหลักแล้วเปิดตรงที่ /admin/ (แยกไอคอนจากแอปสมาชิก) -->
  <link rel="manifest" href="/admin/manifest.json">
  <meta name="mobile-web-app-capable" content="yes">
  <meta name="apple-mobile-web-app-capable" content="yes">
  <meta name="apple-mobile-web-app-status-bar-style" content="default">
  <meta name="apple-mobile-web-app-title" content="หลังบ้าน">
  <link rel="apple-touch-icon" href="/assets/apple-touch-icon.png">
  <link rel="icon" type="image/png" href="/assets/logo-96.png">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Prompt:wght@500;600;700&family=Sarabun:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="/app.css?v=<?= APP_CSS_VER ?>">
</head>
<body class="admin-body">
<div class="admin-shell">
  <nav class="admin-side" aria-label="เมนูหลังบ้าน">
    <div class="admin-brand">
      <img src="/assets/icon-192.png" alt="">
      <div><b>มงคลธรรม</b><small><?= $isStaff ? 'ทีมงานวันรับพระ' : 'หลังบ้าน' ?></small></div>
    </div>
    <?php foreach ($menu as $key => [$href, $ic, $label]):
        $on = $key === $active; ?>
      <a href="<?= $href ?>" class="<?= $on ? 'is-active' : '' ?>"<?= $on ? ' aria-current="page"' : '' ?>>
        <?= icon($ic, 20) ?><?= h($label) ?>
        <?php if ($key === 'review' && $pending > 0): ?><span class="side-count"><?= $pending ?></span><?php endif; ?>
        <?php if ($key === 'messages' && $unreadMsg > 0): ?><span class="side-count"><?= $unreadMsg ?></span><?php endif; ?>
        <?php if ($key === 'shipping' && $feeSlips > 0): ?><span class="side-count" title="สลิปค่าจัดส่งรอตรวจ"><?= $feeSlips ?></span><?php endif; ?>
      </a>
    <?php endforeach; ?>
    <div class="side-sep"></div>
    <?php if (!$isStaff || my_application()): ?><a href="/" target="_blank" rel="noopener"><?= icon('external', 20) ?>เปิดหน้าแอป</a><?php endif; ?>
    <form method="post" action="/auth.php" style="margin:0">
      <?= csrf_field() ?><input type="hidden" name="action" value="logout">
      <button type="submit" class="admin-side-btn" style="all:unset; box-sizing:border-box; display:flex; align-items:center; gap:10px; padding:12px; color:#DCE4F7; cursor:pointer; font-size:16px; white-space:nowrap"><?= icon('logout', 20) ?>ออกจากระบบ</button>
    </form>
  </nav>
  <main class="admin-main<?= $wide ? ' is-wide' : '' ?>">
<?php }

function admin_foot(): void { ?>
  </main>
</div>
<script>
// ปุ่มที่ต้องยืนยันก่อนส่ง: <button data-confirm="ข้อความ">
document.addEventListener('submit', function (e) {
  var b = e.submitter;
  var msg = (b && b.getAttribute('data-confirm')) || e.target.getAttribute('data-confirm');
  if (msg && !window.confirm(msg)) { e.preventDefault(); return; }
  if (b) setTimeout(function () { b.disabled = true; }, 0);   // กันกดซ้ำ
});
</script>
<?php media_viewer_script(); ?>
<script src="/assets/amulet-scan.js?v=2" defer></script>
</body>
</html>
<?php }

/** ช่องกรอกโค้ดองค์พระ (พิมพ์ / เครื่องยิง / ปุ่มสแกนกล้อง) — ใช้ในฟอร์ม mark_done · $compact = แบบแถวเดียวในตาราง */
function amulet_field(string $id, bool $compact = false): string {
    $digits = max(1, setting_int('amulet_digits', 4));
    $input = '<input id="' . h($id) . '" name="amulet" class="ctl amulet-input" required autocomplete="off" maxlength="200"'
           . ' data-amulet="' . $digits . '" placeholder="' . str_repeat('0', $digits - 1) . '1" aria-label="โค้ดองค์พระ">'
           . '<button type="button" class="btn-sm" data-scan-for="' . h($id) . '">' . icon('camera', 18) . 'สแกน</button>';
    if ($compact) return '<span class="amulet-row">' . $input . '</span>';
    return '<div class="amulet-field"><label for="' . h($id) . '"><b>โค้ดองค์พระ</b> <small class="muted">เลขบนองค์พระ / ยิง QR หลังกล่อง</small></label>'
         . '<div class="amulet-row">' . $input . '</div><small id="' . h($id) . '-preview" class="ok-text"></small></div>';
}

/** ป้ายสถานะใบสมัคร */
function status_badge(string $s): string {
    $cls = [
        'practicing' => 'badge-gray', 'completed' => 'badge-blue', 'pending_review' => 'badge-gold',
        'approved' => 'badge-green', 'received' => 'badge-green', 'shipped' => 'badge-green',
        'rejected' => 'badge-red', 'out_of_stock' => 'badge-red', 'withdrawn' => 'badge-gray',
    ][$s] ?? 'badge-gray';
    return '<span class="badge ' . $cls . '">' . h(APP_STATUS[$s] ?? $s) . '</span>';
}

function group_badge(string $g): string {
    return '<span class="grp g' . h($g[0]) . '">' . h(group_short($g)) . '</span>';
}
