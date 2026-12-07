<?php
// ตรวจสอบพระ (สาธารณะ) — เปิดจาก QR หลังกล่องพระ: /v.php?c=0001
//   แสดงว่าองค์นี้แจกแล้วหรือยัง + ผู้รับแบบปิดบางส่วน (PDPA: ชื่อ + อักษรแรกนามสกุล · ไม่แสดงเบอร์/ที่อยู่)
//   หน้าตา 3 แบบ (ก ใบรับรอง · ข น้ำเงิน-ทอง · ค ผลตรวจสอบเรียบ) — พระอาจารย์เลือกที่ ตั้งค่า → verify_page_style
//   Admin ดูแบบอื่นได้ด้วย ?style=a|b|c · เจ้าของพระ (เข้าระบบอยู่) เห็นชื่อเต็ม · บันทึก PDF / พิมพ์ ด้วย window.print()
//   ?demo=1 (เฉพาะ Admin) = ตัวอย่างสถานะ "มอบแล้ว" ด้วยข้อมูลสมมติ มีป้าย "ตัวอย่าง" — ใช้ในตัวเลือกแบบที่หน้าโค้ดองค์พระ
require __DIR__ . '/lib/core.php';
require __DIR__ . '/lib/layout.php';
require __DIR__ . '/lib/pickup.php';

header('X-Robots-Tag: noindex, nofollow');

$me      = current_user();
$isAdmin = ($me['role'] ?? '') === 'admin';
$demo    = $isAdmin && isset($_GET['demo']);

$raw = trim((string)($_GET['c'] ?? ''));
if ($demo) {   // ข้อมูลสมมติ — ไม่ใช่สมาชิกจริง
    $p   = ['ok' => true, 'no' => setting_int('amulet_no_min', 1)];
    $own = ['status' => 'received', 'name_prefix' => 'miss', 'display_name' => 'สมศรี ใจบุญ',
            'received_at' => date('Y-m-d H:i:s'), 'user_id' => 0];
} else {
    $p   = $raw !== '' ? parse_amulet($raw) : ['ok' => false, 'msg' => ''];
}
$no  = $p['ok'] ? $p['no'] : 0;
if (!$demo) $own = $no ? amulet_owner($no) : null;
$given = $own && in_array($own['status'], ['received', 'shipped'], true);
$state = !$no ? 'invalid' : ($given ? 'given' : 'pending');
$isOwner = $given && !$demo && $me && (int)$me['id'] === (int)$own['user_id'];

$style = setting('verify_page_style', 'b');
if ($isAdmin && isset(VERIFY_STYLES[$_GET['style'] ?? ''])) $style = $_GET['style'];
if (!isset(VERIFY_STYLES[$style])) $style = 'b';

/** "นางสาวสมศรี ใ." — ชื่อเต็ม + อักษรแรกของนามสกุล */
function masked_name(array $u): string {
    $parts = preg_split('/\s+/u', trim((string)$u['display_name']));
    $first = array_shift($parts) ?? '';
    $last  = $parts ? mb_substr(implode(' ', $parts), 0, 1) . '.' : '';
    return trim((NAME_PREFIX[$u['name_prefix'] ?? ''] ?? '') . $first . ' ' . $last);
}

$code    = $no ? amulet_label($no) : '';
$checked = thai_date_short(date('Y-m-d')) . ' ' . date('H:i') . ' น.';
$seal = [
    'given'   => ['shield-check', 'ของแท้ · มอบแก่ผู้รับแล้ว', 'ตรวจสอบแล้ว · ของแท้', 'องค์นี้มอบแก่ผู้รับแล้ว'],
    'pending' => ['clock', 'ยังไม่ได้บันทึกการมอบ', 'อยู่ในทะเบียนองค์พระ', 'ยังไม่ได้บันทึกการมอบในระบบ'],
    'invalid' => ['alert', 'ไม่พบในทะเบียนองค์พระ', 'ไม่พบเลขนี้', 'ไม่อยู่ในทะเบียนองค์พระ'],
][$state];

page_head($no ? 'ตรวจสอบพระ เลขที่ ' . $code : 'ตรวจสอบพระ', 'vf-page');
?>
  <div class="page-pad vf-wrap">
<?php if ($demo): ?>
    <div class="vf-demo">ตัวอย่าง · ข้อมูลสมมติ ไม่ใช่สมาชิกจริง</div>
<?php elseif ($isAdmin && $no): ?>
    <div class="vf-admin no-print">
      <span class="muted small">แบบหน้า (เห็นเฉพาะ Admin · ตั้งค่าแบบหลักที่ <a href="/admin/settings.php">ตั้งค่า</a>)</span>
      <div class="btn-row">
        <?php foreach (VERIFY_STYLES as $k => $s): ?>
          <a class="btn-sm<?= $k === $style ? ' primary' : '' ?>" href="/v.php?<?= h(http_build_query(['c' => $code, 'style' => $k])) ?>"><?= h($s[0] . ' · ' . $s[1]) ?></a>
        <?php endforeach; ?>
      </div>
    </div>
<?php endif; ?>

    <article class="vf vf-<?= $style ?> vf-<?= $state ?>" aria-label="ผลตรวจสอบองค์พระ">
      <div class="vf-frame">
        <div class="vf-hero">
          <div class="vf-kick"><?= $style === 'a' ? 'ใบรับรององค์พระ' : ($style === 'c' ? 'พระกริ่งมงคลธรรม · กลุ่มศิษย์พระต้นธาตุ' : 'ตรวจสอบองค์พระ') ?></div>
          <div class="vf-title">พระกริ่ง<span>มงคลธรรม</span></div>
          <?php if ($no): ?>
            <div class="vf-photo"><img src="/assets/amulet-photo.jpg?v=1" alt="รูปพระกริ่งมงคลธรรม" width="640" height="820"></div>
            <div class="vf-no"><small>เลขที่</small> <?= h(thai_digits($code)) ?><span class="vf-ar">โค้ด <?= h($code) ?></span></div>
          <?php endif; ?>
          <div class="vf-seal">
            <span class="vf-seal-ic"><?= icon($seal[0], 24) ?></span>
            <span class="vf-seal-pill"><?= h($seal[1]) ?></span>
            <span class="vf-seal-t"><?= h($seal[2]) ?></span>
            <span class="vf-seal-s"><?= h($seal[3]) ?></span>
          </div>
        </div>

        <div class="vf-body">
          <?php if ($state === 'given'): ?>
            <div class="vf-kv">
              <div><span>ผู้รับ</span><b><?= h($isOwner ? full_name($own) : masked_name($own)) ?></b></div>
              <div><span>รับเมื่อ</span><b><?= h(thai_date_short(substr((string)$own['received_at'], 0, 10))) ?></b></div>
              <div><span>วิธีรับ</span><b><?= $own['status'] === 'received' ? 'รับกับมือพระอาจารย์ที่วัด' : 'จัดส่งทางไปรษณีย์' ?></b></div>
            </div>
            <?php if (!$isOwner): ?><p class="vf-note">ชื่อแสดงบางส่วนเพื่อคุ้มครองข้อมูลส่วนบุคคล</p><?php endif; ?>
          <?php elseif ($state === 'pending'): ?>
            <p class="vf-note">เลขนี้อยู่ในทะเบียนองค์พระ แต่ยังไม่ได้บันทึกการมอบในระบบ — หากท่านได้รับองค์นี้แล้ว กรุณาแจ้งทีมงาน</p>
          <?php else: ?>
            <p class="vf-note"><?= h($raw === '' ? 'ไม่พบเลของค์พระ — สแกน QR หลังกล่องพระอีกครั้ง' : $p['msg']) ?></p>
          <?php endif; ?>
          <div class="vf-by">สร้างถวายเป็นพุทธบูชา ปี ๖๙<br>โดย กลุ่มศิษย์พระต้นธาตุ</div>
        </div>
      </div>
      <div class="vf-time">ตรวจสอบเมื่อ <?= h($checked) ?> · mongkol.ajpatpon.com</div>
    </article>

    <div class="vf-actions no-print">
      <?php if ($given): ?>
        <button type="button" class="btn btn-primary" onclick="window.print()"><?= icon('download', 22) ?>บันทึกเป็น PDF / พิมพ์</button>
        <p class="muted small" style="margin:0; text-align:center">หน้าพิมพ์จะเปิดขึ้น — เลือก "บันทึกเป็น PDF" เพื่อเก็บไว้ในเครื่อง หรือเลือกเครื่องพิมพ์</p>
      <?php endif; ?>
      <?php if ($isAdmin && $no && !$demo): ?>
        <a class="btn btn-outline" href="/admin/amulets.php?c=<?= h($code) ?>">ดูรายละเอียดในหลังบ้าน</a>
      <?php endif; ?>
      <a class="link-center" href="/">หน้าแรก พระกริ่งมงคลธรรม</a>
    </div>
  </div>
<?php page_foot();
