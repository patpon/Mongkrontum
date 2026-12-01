<?php
// ตรวจสอบพระ (สาธารณะ) — เปิดจาก QR หลังกล่องพระ: /v.php?c=0001
//   แสดงว่าองค์นี้แจกแล้วหรือยัง + ผู้รับแบบปิดบางส่วน (PDPA: ชื่อ + อักษรแรกนามสกุล · ไม่แสดงเบอร์/ที่อยู่)
require __DIR__ . '/lib/core.php';
require __DIR__ . '/lib/layout.php';
require __DIR__ . '/lib/pickup.php';

header('X-Robots-Tag: noindex, nofollow');

$raw = trim((string)($_GET['c'] ?? ''));
$p   = $raw !== '' ? parse_amulet($raw) : ['ok' => false, 'msg' => ''];
$no  = $p['ok'] ? $p['no'] : 0;
$own = $no ? amulet_owner($no) : null;
$given = $own && in_array($own['status'], ['received', 'shipped'], true);

/** "นางสาวสมศรี ใ." — ชื่อเต็ม + อักษรแรกของนามสกุล */
function masked_name(array $u): string {
    $parts = preg_split('/\s+/u', trim((string)$u['display_name']));
    $first = array_shift($parts) ?? '';
    $last  = $parts ? mb_substr(implode(' ', $parts), 0, 1) . '.' : '';
    return trim((NAME_PREFIX[$u['name_prefix'] ?? ''] ?? '') . $first . ' ' . $last);
}

$me = current_user();
page_head('ตรวจสอบพระ' . ($no ? ' ' . amulet_label($no) : ''));
?>
  <header class="page-head">
    <div class="page-sub">พระกริ่งมงคลธรรม · กลุ่มศิษย์พระต้นธาตุ</div>
    <h1 class="page-title">ตรวจสอบองค์พระ</h1>
  </header>
  <div class="page-pad">
<?php if (!$no): ?>
    <?php notice(['type' => 'error', 'msg' => $raw === '' ? 'ไม่พบโค้ดองค์พระ — สแกน QR หลังกล่องพระอีกครั้ง' : h($p['msg'])]); ?>
<?php else: ?>
    <section class="card queue-hero verify-hero">
      <div class="q-label">โค้ดองค์พระ</div>
      <div class="verify-code"><?= amulet_label($no) ?></div>
      <?php if ($given): ?>
        <span class="badge" style="background:var(--green); color:#fff">มอบแก่ผู้รับแล้ว</span>
      <?php else: ?>
        <span class="badge" style="background:var(--navy-3); color:#fff">ยังไม่ได้มอบ</span>
      <?php endif; ?>
    </section>

    <?php if ($given): ?>
      <div class="card" style="gap:4px">
        <div class="kv"><span>ผู้รับ</span><b><?= h(masked_name($own)) ?></b></div>
        <div class="kv"><span>วิธีรับ</span><b><?= $own['status'] === 'received' ? 'รับกับมือพระอาจารย์ที่วัด' : 'จัดส่งทางไปรษณีย์' ?></b></div>
        <div class="kv"><span>วันที่มอบ</span><b><?= h(thai_date_short(substr((string)$own['received_at'], 0, 10))) ?></b></div>
      </div>
      <p class="muted" style="margin:0">องค์พระนี้บันทึกในระบบว่ามอบแก่ผู้รับข้างต้นแล้ว · ชื่อแสดงบางส่วนเพื่อคุ้มครองข้อมูลส่วนบุคคล</p>
    <?php else: ?>
      <div class="card"><p style="margin:0">องค์พระนี้ยังไม่ได้บันทึกการมอบในระบบ — หากท่านได้รับองค์นี้แล้ว กรุณาแจ้งทีมงาน</p></div>
    <?php endif; ?>

    <?php if (($me['role'] ?? '') === 'admin'): ?>
      <a class="btn btn-outline" href="/admin/amulets.php?c=<?= amulet_label($no) ?>">ดูรายละเอียดในหลังบ้าน</a>
    <?php endif; ?>
<?php endif; ?>
    <a class="link-center" href="/">หน้าแรก พระกริ่งมงคลธรรม</a>
  </div>
<?php page_foot();
