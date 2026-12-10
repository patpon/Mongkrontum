<?php
require_once __DIR__ . '/icons.php';
require_once __DIR__ . '/news.php';

// แก้ app.css → เพิ่มเลขนี้ + CACHE ใน sw.js ให้ตรงกัน
const APP_CSS_VER = 23;

/** <head> + เปิด <body><div class="screen"> */
function page_head(string $title, string $bodyClass = ''): void { ?>
<!doctype html>
<html lang="th">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
  <title><?= h($title) ?> · พระกริ่งมงคลธรรม</title>
  <link rel="manifest" href="/manifest.json">
  <meta name="theme-color" content="#13285C">
  <meta name="mobile-web-app-capable" content="yes">
  <meta name="apple-mobile-web-app-capable" content="yes">
  <meta name="apple-mobile-web-app-status-bar-style" content="default">
  <meta name="apple-mobile-web-app-title" content="มงคลธรรม">
  <link rel="apple-touch-icon" href="/assets/apple-touch-icon.png">
  <link rel="icon" type="image/png" href="/assets/logo-96.png">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Prompt:wght@500;600;700&family=Sarabun:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="/app.css?v=<?= APP_CSS_VER ?>">
</head>
<body>
<div class="screen <?= h($bodyClass) ?>">
<?php }

/** ปิดหน้า + ลงทะเบียน Service Worker */
function page_foot(): void { ?>
</div>
<script>
if ('serviceWorker' in navigator) {
  window.addEventListener('load', function () { navigator.serviceWorker.register('/sw.js').catch(function () {}); });
}
</script>
<?php media_viewer_script(); ?>
</body>
</html>
<?php }

/** หน้าต่างดูรูป/สลิป — ใช้ทั้งหน้าสมาชิก (page_foot) และหลังบ้าน (admin_foot) */
function media_viewer_script(): void { ?>
<script>
// ดูรูป/สลิปในหน้าเดิม (a[data-viewer="img|pdf"]) — แอปบนมือถือ (PWA) ไม่มีปุ่มย้อนกลับ
// ถ้าเปิดไฟล์ตรงๆ จะติดอยู่หน้ารูป จึงเปิดเป็นหน้าต่างซ้อนที่มีปุ่ม "ปิด" + ปุ่มย้อนกลับของมือถือก็ปิดได้
(function () {
  var box = null, pushed = false;
  function close() {
    if (!box) return;
    box.remove(); box = null;
    document.documentElement.classList.remove('viewer-open');
  }
  function open(a) {
    close();
    var isPdf = a.getAttribute('data-viewer') === 'pdf';
    box = document.createElement('div');
    box.className = 'viewer';
    box.setAttribute('role', 'dialog');
    box.setAttribute('aria-modal', 'true');
    box.innerHTML = '<div class="viewer-bar"><span class="viewer-title"></span>'
      + '<button type="button" class="viewer-close"><?= icon('x', 22) ?>ปิด</button></div>'
      + '<div class="viewer-body"><span class="viewer-msg">กำลังโหลด…</span></div>';
    box.querySelector('.viewer-title').textContent = a.getAttribute('data-viewer-title') || 'ไฟล์ที่แนบ';
    var body = box.querySelector('.viewer-body'), el;
    if (isPdf) { el = document.createElement('iframe'); el.title = 'ไฟล์ PDF'; }
    else {
      el = document.createElement('img'); el.alt = 'รูปที่แนบ (แตะเพื่อขยาย)';
      el.onerror = function () { body.innerHTML = '<span class="viewer-msg">เปิดไฟล์ไม่ได้ ลองใหม่อีกครั้ง</span>'; };
      // แตะรูป = ขยายเท่าขนาดจริง (เลื่อนดูตัวเลขในสลิปได้) · แตะอีกครั้ง = ย่อพอดีจอ
      el.addEventListener('click', function () { body.classList.toggle('is-zoom'); });
    }
    el.onload = function () { var m = body.querySelector('.viewer-msg'); if (m) m.remove(); };
    el.src = a.href;
    body.appendChild(el);
    box.querySelector('.viewer-close').addEventListener('click', function () { pushed ? history.back() : close(); });
    box.addEventListener('click', function (e) { if (e.target === box || e.target === body) box.querySelector('.viewer-close').click(); });
    document.body.appendChild(box);
    document.documentElement.classList.add('viewer-open');
    try { history.pushState({ viewer: 1 }, ''); pushed = true; } catch (e) { pushed = false; }
    box.querySelector('.viewer-close').focus();
  }
  window.addEventListener('popstate', function () { pushed = false; close(); });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && box) box.querySelector('.viewer-close').click(); });
  document.addEventListener('click', function (e) {
    var a = e.target.closest && e.target.closest('a[data-viewer]');
    if (!a || e.ctrlKey || e.metaKey || e.shiftKey) return;
    e.preventDefault(); open(a);
  });
})();
</script>
<?php }

/** แถบเมนูล่าง: หน้าแรก · บันทึก · ความคืบหน้า · บัตรคิว · ข่าวสาร (จุดแดงเมื่อมีข่าวใหม่) */
function bottom_nav(string $active): void {
    $tabs = [
        'home'     => ['/',             'home',   'หน้าแรก'],
        'log'      => ['/log.php',      'plus',   'บันทึก'],
        'progress' => ['/progress.php', 'chart',  'ความคืบหน้า'],
        'ticket'   => ['/ticket.php',   'ticket', 'บัตรคิว'],
        'news'     => ['/news.php',     'bell',   'ข่าวสาร'],
    ];
    $unread = $active === 'news' ? 0 : unread_news_count();
    echo '<nav class="bottom-nav" aria-label="เมนูหลัก">';
    foreach ($tabs as $key => [$href, $ic, $label]) {
        $on  = $key === $active;
        $dot = ($key === 'news' && $unread > 0)
             ? '<span class="nav-dot" aria-label="ข่าวใหม่ ' . $unread . ' รายการ">' . ($unread > 9 ? '9+' : $unread) . '</span>' : '';
        echo '<a href="' . $href . '" class="' . ($on ? 'is-active' : '') . '"' . ($on ? ' aria-current="page"' : '') . '>'
           . '<span class="nav-ic">' . icon($ic) . $dot . '</span>' . h($label) . '</a>';
    }
    echo '</nav>';
}

/** หัวหน้าแบบมีปุ่มย้อนกลับ (หน้าสมัคร / เข้าสู่ระบบ) */
function top_bar(string $title, string $backHref, string $right = ''): void { ?>
  <header class="topbar">
    <a href="<?= h($backHref) ?>" class="topbar-back" aria-label="ย้อนกลับ"><?= icon('back') ?></a>
    <h1 class="topbar-title"><?= h($title) ?></h1>
    <?php if ($right !== ''): ?><div class="topbar-right"><?= h($right) ?></div><?php endif; ?>
  </header>
<?php }

/** กล่องข้อความแจ้ง (ok / warn / error / info) */
function notice(?array $f): void {
    if (!$f) return;
    $ic = ['ok' => 'check', 'warn' => 'alert', 'error' => 'alert', 'info' => 'info'][$f['type']] ?? 'info';
    echo '<div class="notice notice-' . h($f['type']) . '" role="status">' . icon($ic, 22) . '<div>' . $f['msg'] . '</div></div>';
}
