<?php
// หลังบ้าน — คู่มือ & สื่อ (7 ธ.ค. 2569 · อัปเดต 10 ธ.ค. 69: วันรับพระ 2 จุด · Staff · นักบวช · เกณฑ์ 30 วัน)
//   1) Workflow ของ WebApp: ขั้นตอนฝั่งสมาชิก + งานทีมงานแต่ละขั้น (ลิงก์ไปเมนูจริง) + ความหมายสถานะ + กติกาจากค่าตั้งจริง
//   2) วันรับพระ — ทีมงาน 2 จุด (ทางเข้า / ทางออก) สำหรับหัวหน้าทีม
//   3) คลังสื่อ: รวมสื่อที่กระจายอยู่หลายหน้าไว้ที่เดียว (ประชาสัมพันธ์ · เอกสารพิมพ์ · รูปภาพ · ข้อมูล)
//   ?poster=1 = โปสเตอร์ QR สมัคร/เข้าแอป A4 (พิมพ์ / บันทึกเป็น PDF) — ไม่มีข้อมูลสมาชิก
require dirname(__DIR__) . '/lib/core.php';
require dirname(__DIR__) . '/lib/admin.php';
require dirname(__DIR__) . '/lib/admin_layout.php';

require_admin();

$appUrl  = (is_https() ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'mongkol.ajpatpon.com') . '/';
$appHost = rtrim(preg_replace('~^https?://~', '', $appUrl), '/');
$g1Range = thai_date_range(setting('pickup_start_g1'), setting('pickup_end_g1'));

// ── โปสเตอร์ QR (A4 แนวตั้ง) ─────────────────────────────────
if (isset($_GET['poster'])) { ?>
<!doctype html>
<html lang="th">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <meta name="robots" content="noindex,nofollow">
  <title>โปสเตอร์ QR เข้าแอป · มงคลธรรม</title>
  <link href="https://fonts.googleapis.com/css2?family=Prompt:wght@500;600;700&family=Sarabun:wght@400;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="/app.css?v=<?= APP_CSS_VER ?>">
  <style>@media print { @page { size: A4 portrait; margin: 10mm; } }</style>
</head>
<body class="gd-poster-body">
  <div class="gd-poster-bar no-print">
    <a class="btn-sm" href="/admin/guide.php#media"><?= icon('back', 18) ?>กลับ</a>
    <button type="button" class="btn-sm primary" onclick="window.print()"><?= icon('printer', 18) ?>พิมพ์ / บันทึกเป็น PDF</button>
  </div>
  <main class="gd-poster">
    <img class="gd-poster-logo" src="/assets/icon-512.png" alt="">
    <h1>พระกริ่งมงคลธรรม</h1>
    <p class="gd-poster-sub">บันทึกการปฏิบัติ ทาน · ศีล · ภาวนา<br>เพื่อขอรับพระกริ่งมงคลธรรม</p>
    <div class="gd-poster-qr" data-qr="<?= h($appUrl) ?>"></div>
    <p class="gd-poster-scan">สแกน QR ด้วยกล้องมือถือ</p>
    <p class="gd-poster-url"><?= h($appHost) ?></p>
    <ol class="gd-poster-steps">
      <li>สมัครด้วยเบอร์โทร + ตั้งรหัส PIN</li>
      <li>บันทึกการปฏิบัติทุกวัน</li>
      <li>ครบเงื่อนไขแล้ว กด "ส่งขอรับพระ"</li>
    </ol>
  </main>
  <script src="/assets/qrcode.min.js?v=1"></script>
  <script>
    document.querySelectorAll('[data-qr]').forEach(function (el) {
      new QRCode(el, { text: el.getAttribute('data-qr'), width: 360, height: 360, correctLevel: QRCode.CorrectLevel.M });
    });
  </script>
</body>
</html>
<?php exit; }

// ── ขั้นตอนฝั่งสมาชิก + งานทีมงานแต่ละขั้น ─────────────────────
// [หัวข้อ, ไอคอน, สมาชิกทำอะไร, สถานะ (APP_STATUS key หรือ ''), [[ลิงก์, ข้อความ], ...] งานทีมงาน]
$back  = setting_int('backdate_limit_days', 3);
$catch = setting_int('catchup_days', 7);
$steps = [
    ['สมัคร', 'users',
        'สมัครด้วยเบอร์โทร ตั้งรหัส PIN เลือกกลุ่ม (1 ศิษย์พระต้นธาตุ / 2 ผู้มาใหม่) และใส่วันเริ่มปฏิบัติ — ถ้าปฏิบัติมาก่อนสมัคร กรอกย้อนถึงวันเริ่มได้ภายใน ' . $catch . ' วันแรกหลังสมัคร',
        'practicing',
        [['/admin/', 'เปิด/ปิดรับสมัครใหม่ (หน้าภาพรวม)'], ['/admin/members.php', 'ดูรายชื่อ · ตั้ง PIN ใหม่ให้คนที่ลืม']]],
    ['บันทึกทุกวัน', 'edit',
        'บันทึกทาน · ศีล · ภาวนา ทุกวัน ย้อนหลังได้ไม่เกิน ' . $back . ' วัน · กลุ่ม 1 แนบสลิปทำบุญ (หรือให้หลวงพี่รับรอง)'
        . ' · พระ / สามเณร / แม่ชี มีตัวนับวันบันทึก + ปฏิทิน ระบบแจ้งเตือนที่ข่าวสารเมื่อเหลืออีก ' . LOGDAY_NEAR_LEFT . ' วัน และเมื่อครบ ' . REQ_DAYS . ' วัน',
        'practicing',
        [['/admin/members.php', 'กรอกบันทึกแทน / แก้บันทึกเก่า (หน้าสมาชิกรายคน)'], ['/admin/members.php?group=1&noslip=1', 'กลุ่ม 1 ที่ยังไม่มีสลิป → ตรวจสลิป / หลวงพี่รับรอง'],
         ['/admin/members.php?status=practicing&sort=last', 'คนที่หายไปไม่ได้บันทึก (สีส้ม = เกิน 2 วัน)'], ['/admin/members.php?status=practicing&sort=pct', 'ดู % การปฏิบัติ (ใกล้ครบอยู่บนสุด)'],
         ['/admin/messages.php', 'ตอบข้อความสมาชิก']]],
    ['ครบเงื่อนไข', 'check',
        'ระบบนับให้เอง เมื่อครบทั้ง 3 ข้อ สถานะเปลี่ยนเป็น "ครบเงื่อนไข" และพิมพ์รายงานผล A4 / ใบบันทึกความภาคภูมิใจได้',
        'completed',
        [['/admin/members.php?status=completed', 'ดูคนที่ครบแล้ว แต่ยังไม่ส่งขอรับ']]],
    ['ส่งขอรับพระ', 'send',
        'สมาชิกกดปุ่ม "ส่งขอรับพระ" เอง (ทีมงานเปิด/ปิดปุ่มนี้ได้ที่ตั้งค่า) · หลังส่งแล้วบันทึกต่อได้ตั้งแต่วันถัดไป ไม่มีผลกับการตรวจ',
        'pending_review',
        [['/admin/settings.php', 'เปิด/ปิดปุ่มส่งขอรับพระ']]],
    ['ทีมงานตรวจ + อนุมัติ', 'inbox',
        'ทีมงานตรวจบันทึก (กลุ่ม 1 ต้องมีสลิปถูกต้องหรือหลวงพี่รับรอง) แล้วอนุมัติ → ได้เลขคิว ระบบตัดจำนวนพระคงเหลือให้ · ระบบเช็กเกณฑ์ ' . REQ_DAYS . ' วันให้อีกครั้งก่อนอนุมัติทุกครั้ง · ถ้ายังไม่ผ่าน แจ้งเป็น "ขอให้สะสมเพิ่มเติม"',
        'approved',
        [['/admin/review.php', 'รอตรวจ → อนุมัติ + ให้คิว'], ['/admin/', 'แก้จำนวนพระทั้งหมด (หน้าภาพรวม)']]],
    ['เลือกวันรับ / ที่อยู่จัดส่ง', 'calendar',
        'สมาชิกเลือกวันและรอบรับพระเอง (กลุ่ม 1: ' . $g1Range . ' วันละ 3 รอบ) เปลี่ยนเองได้ถึงวันก่อนนัด หรือกรอกที่อยู่ให้ส่งไปรษณีย์ · ได้บัตรคิวที่มี QR'
        . (fee_on() ? ' · ไปรษณีย์: โอนค่าจัดส่ง ' . fee_baht(setting_int('shipping_fee')) . ' + แนบสลิปที่บัตรคิว ภายใน ' . fee_days() . ' วัน → พระอาจารย์ตรวจสลิป (เลยกำหนด = สละสิทธิ์)' : ''),
        '',
        [['/admin/slots.php', 'จัดรอบรับพระ / จำนวนต่อรอบ'], ['/admin/news.php', 'ประกาศข่าว + แจ้งเตือน'], ['/admin/amulets.php#sticker', 'พิมพ์สติกเกอร์ QR ติดกล่องพระ']]],
    ['วันรับพระ / จัดส่ง', 'shield-check',
        'มารับกับมือพระอาจารย์ — รับแทนกันไม่ได้ · ทีมงาน 2 จุด: ทางเข้าสแกน QR บัตรคิว (หรือค้นชื่อ + เบอร์) → เช็กอินเข้า นั่งรอ · ทางออกระบบเรียกคนถัดไปตามลำดับ → สแกน QR สติกเกอร์หลังกล่อง → ยืนยันรับพระ · ส่งไปรษณีย์: ติดสติกเกอร์ก่อนแพ็ก → เมนูจัดส่ง สแกน QR สติกเกอร์ (โค้ดองค์พระ) + ใส่เลขพัสดุ → "ส่งแล้ว" ระบบแจ้งสมาชิกพร้อมโค้ดองค์พระและเลขพัสดุ',
        'received',
        [['#pickup', 'ดูขั้นตอนวันรับพระ — ทีมงาน 2 จุด'], ['/admin/checkin.php', 'เช็กอิน (ทางเข้า)'], ['/admin/handout.php', 'มอบพระ (ทางออก)'], ['/admin/staff.php', 'เพิ่มทีมงานวันรับพระ + แจก PIN'],
         ['/admin/slots.php', 'พิมพ์ใบเซ็นรับพระของแต่ละวัน'], ['/admin/shipping.php', 'จัดส่ง: โค้ดองค์พระ + เลขพัสดุ · พิมพ์ใบปะหน้า'],
         ['/admin/shipping.php?tab=slip', 'ตรวจสลิปค่าจัดส่ง'], ['/admin/settings.php', 'เปิด/ปิดเก็บค่าจัดส่ง + วิธีโอน']]],
    ['ใบรับรององค์พระ', 'shield',
        'ผู้รับสแกน QR หลังกล่องพระ → หน้าตรวจสอบพระแสดงว่าองค์นี้มอบให้ใคร เมื่อไร · บันทึกเป็น PDF ได้',
        'shipped',
        [['/admin/amulets.php', 'ค้นโค้ดองค์พระ → ใครรับไป'], ['/admin/amulets.php#verify', 'เลือกแบบหน้าตรวจสอบพระ']]],
];

// ความหมายสถานะ (ตามลำดับ Flow)
$statusHelp = [
    'practicing'     => 'สมัครแล้ว กำลังสะสมการปฏิบัติ · ใบที่เคยครบ/รอตรวจ แต่ไม่ผ่านเกณฑ์ ' . REQ_DAYS . ' วันใหม่ ระบบย้อนกลับมาที่นี่และแจ้งสมาชิกให้แล้ว',
    'completed'      => 'ครบ 3 ข้อแล้ว รอสมาชิกกด "ส่งขอรับพระ"',
    'pending_review' => 'ส่งขอรับแล้ว รอทีมงานตรวจ',
    'approved'       => 'อนุมัติแล้ว ได้เลขคิว ตัดจำนวนพระแล้ว',
    'received'       => 'มารับพระที่วัดแล้ว (ผูกโค้ดองค์พระแล้ว)',
    'shipped'        => 'ส่งไปรษณีย์แล้ว (มีเลขพัสดุ)',
    'rejected'       => 'ยังไม่ผ่าน ให้สะสมเพิ่ม — ทีมงานเปิดตรวจใหม่ได้',
    'out_of_stock'   => 'พระหมด ไม่ได้รับ',
    'withdrawn'      => 'สละสิทธิ์ (เช่น ไม่ชำระค่าจัดส่งภายในกำหนด) — คืนพระเข้าสต็อกแล้ว · ทีมงานกดยกเลิกได้ถ้ากดผิด',
];

$video = setting('video_url', '');
$fb    = setting('facebook_group_url', '');
$sign1 = setting('pickup_start_g1', '');

/** การ์ดสื่อ 1 ใบ: ไอคอน + ชื่อ + คำอธิบาย + ปุ่ม [[href, label, newTab, download], ...] */
function media_card(string $ic, string $title, string $desc, array $btns, string $extra = ''): string {
    $b = '';
    foreach ($btns as $x) {
        [$href, $label] = $x;
        $attr = !empty($x[2]) ? ' target="_blank" rel="noopener"' : '';
        if (!empty($x[3])) $attr .= ' download';
        $b .= '<a class="btn-sm" href="' . h($href) . '"' . $attr . '>' . h($label) . '</a>';
    }
    return '<div class="gd-media"><div class="gd-media-ic">' . icon($ic, 22) . '</div><div class="gd-media-txt"><b>' . h($title) . '</b>'
         . '<small>' . $desc . '</small>' . $extra . ($b ? '<div class="btn-row">' . $b . '</div>' : '') . '</div></div>';
}

admin_head('คู่มือ & สื่อ', 'guide');
?>
    <div class="admin-head">
      <div>
        <h1 class="admin-title">คู่มือ & สื่อ</h1>
        <div class="admin-sub">ขั้นตอนการทำงานของแอป และสื่อทั้งหมดสำหรับทีมงาน — กดลิงก์เพื่อไปหน้านั้นได้เลย</div>
      </div>
      <div class="btn-row gd-jump">
        <a class="btn-sm" href="#flow"><?= icon('chart', 18) ?>Workflow</a>
        <a class="btn-sm" href="#pickup"><?= icon('shield-check', 18) ?>วันรับพระ</a>
        <a class="btn-sm" href="#status"><?= icon('info', 18) ?>สถานะ</a>
        <a class="btn-sm" href="#rules"><?= icon('book', 18) ?>กติกา</a>
        <a class="btn-sm" href="#media"><?= icon('image', 18) ?>คลังสื่อ</a>
      </div>
    </div>

    <!-- ═════ 1. Workflow ═════ -->
    <section class="panel" id="flow">
      <div class="panel-head"><h2 class="panel-title">Workflow — จากสมัครจนได้รับพระ</h2>
        <span class="muted small">ข้อความ = สมาชิกทำ · กล่องสีเทา = งานทีมงาน (กดไปหน้านั้นได้)</span></div>
      <div class="panel-body">
        <ol class="gd-flow">
        <?php foreach ($steps as $i => [$title, $ic, $member, $st, $tasks]): ?>
          <li class="gd-step">
            <div class="gd-num"><?= $i + 1 ?></div>
            <div class="gd-step-main">
              <div class="gd-step-head"><span class="gd-step-ic"><?= icon($ic, 20) ?></span><h3><?= h($title) ?></h3>
                <?= $st ? status_badge($st) : '' ?></div>
              <p><?= h($member) ?></p>
            </div>
            <ul class="gd-tasks" aria-label="งานทีมงาน">
              <?php foreach ($tasks as [$href, $label]): ?>
                <li><a href="<?= h($href) ?>"><?= icon('chevron', 16) ?><?= h($label) ?></a></li>
              <?php endforeach; ?>
            </ul>
          </li>
        <?php endforeach; ?>
        </ol>
      </div>
    </section>

    <!-- ═════ 1.5 วันรับพระ — ทีมงาน 2 จุด ═════ -->
    <section class="panel" id="pickup">
      <div class="panel-head"><h2 class="panel-title">วันรับพระ — ทีมงาน 2 จุด</h2>
        <span class="muted small">สำหรับหัวหน้าทีม · ทีมงาน (Staff) เห็นแค่ 2 เมนู: เช็กอิน + มอบพระ</span></div>
      <div class="panel-body">
        <div class="gd-media-grid">
          <?= media_card('calendar', '1. ก่อนวันงาน',
                'เพิ่มทีมงานด้วยชื่อ + เบอร์ → ระบบสุ่ม PIN 4 หลัก แจ้งทีมงานเอง (เบอร์ที่เป็นสมาชิกอยู่แล้ว ใช้ PIN เดิม · ตั้งจากหน้าสมาชิกรายคนก็ได้) · พิมพ์ใบเซ็นรับพระ · ติดสติกเกอร์ QR หลังกล่องพระ',
                [['/admin/staff.php', 'ทีมงานวันรับพระ'], ['/admin/slots.php', 'ใบเซ็นรับ'], ['/admin/amulets.php#sticker', 'สติกเกอร์']]) ?>
          <?= media_card('check', '2. ทางเข้า — เช็กอิน',
                'สแกน QR บัตรคิว (กล้องมือถือ หรือเครื่องยิงบาร์โค้ด) · ผู้สูงอายุไม่มีมือถือ ค้นด้วยเลขคิว / ชื่อ / เบอร์ → ตรวจชื่อ + เบอร์ → "เช็กอินเข้า" ระบบบอกลำดับที่ → ให้นั่งรอ',
                [['/admin/checkin.php', 'เปิดหน้าเช็กอิน']]) ?>
          <?= media_card('shield', '3. ทางออก — มอบพระ',
                'ระบบเรียก "คนถัดไป" ตามลำดับที่เช็กอินเข้า (หน้าจอขึ้นคนใหม่เอง) → สแกน QR สติกเกอร์หลังกล่อง → ยืนยันรับพระแล้ว · ข้ามลำดับได้ถ้าคนถัดไปยังไม่มา',
                [['/admin/handout.php', 'เปิดหน้ามอบพระ']]) ?>
          <?= media_card('alert', '4. กรณีพิเศษ',
                'กดผิด → "ยกเลิกเช็กอิน" ที่ทางเข้า / "ยกเลิก" รับพระล่าสุดที่ทางออก (โค้ดองค์พระถูกปลด กลับไปนั่งรอ) · คนน้อย ใช้มอบพระจุดเดียวที่หน้าเช็กอินได้ · เลิกงาน ปิดสิทธิ์ Staff รายคน (เข้าแล้วจะเห็นหน้า "วันนี้ทีมงานครบแล้ว")',
                [['/admin/staff.php', 'ปิด / เปิดสิทธิ์']]) ?>
        </div>
      </div>
    </section>

    <!-- ═════ 2. สถานะ ═════ -->
    <section class="panel" id="status">
      <div class="panel-head"><h2 class="panel-title">ความหมายสถานะใบสมัคร</h2></div>
      <div class="panel-body">
        <div class="gd-status-path">
          <?php foreach (['practicing', 'completed', 'pending_review', 'approved'] as $k => $s): ?>
            <?= $k ? '<span class="gd-arrow" aria-hidden="true">→</span>' : '' ?><?= status_badge($s) ?>
          <?php endforeach; ?>
          <span class="gd-arrow" aria-hidden="true">→</span><?= status_badge('received') ?><span class="muted">หรือ</span><?= status_badge('shipped') ?>
        </div>
        <div class="table-wrap">
          <table class="tbl">
            <tbody>
            <?php foreach ($statusHelp as $s => $txt): ?>
              <tr><td style="width:1%; white-space:nowrap"><?= status_badge($s) ?></td><td><?= h($txt) ?></td>
                <td class="num"><a class="small" href="/admin/members.php?status=<?= h($s) ?>">ดูรายชื่อ</a></td></tr>
            <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>
    </section>

    <!-- ═════ 3. กติกาสรุป (ค่าจริงจากระบบ) ═════ -->
    <section class="panel" id="rules">
      <div class="panel-head"><h2 class="panel-title">กติกาสรุป</h2>
        <a class="btn-sm" href="/rules.php" target="_blank" rel="noopener"><?= icon('external', 18) ?>หน้ากติกาที่สมาชิกเห็น</a></div>
      <div class="panel-body">
        <div class="gd-rules">
          <div class="gd-rule lc-dana"><b>ทาน</b><span>รวม ≥ <?= number_format(REQ_DONATION_BAHT) ?> บาท</span></div>
          <div class="gd-rule lc-sila"><b>ศีล</b><span>ศีลรวม <?= REQ_DAYS ?> วัน · ศีล 8 ≥ <?= REQ_SILA8_DAYS ?> วัน<br><small>พระ / สามเณร / แม่ชี: บันทึกทาน หรือ ภาวนา ครบ <?= REQ_DAYS ?> วัน</small></span></div>
          <div class="gd-rule lc-med"><b>ภาวนา</b><span>รวม ≥ <?= number_format(REQ_MEDITATION_MIN) ?> นาที<br><small>ครั้งละ ≥ <?= MIN_MEDITATION_SESSION ?> นาที</small></span></div>
        </div>
        <ul class="gd-list">
          <li>นับตั้งแต่วันเริ่มปฏิบัติที่ใส่ตอนสมัคร · ไม่มีวันหมดอายุ</li>
          <li>ศีล 8 เกิน <?= REQ_SILA8_DAYS ?> วัน ส่วนที่เกินนับเป็นวันศีลด้วย · นักบวชนับวันที่มีทาน หรือ ภาวนาครั้งละ ≥ <?= MIN_MEDITATION_SESSION ?> นาที (ยังต้องทาน + ภาวนาครบตามเกณฑ์)</li>
          <li>บันทึกย้อนหลังได้ไม่เกิน <b><?= $back ?> วัน</b> · <?= $catch ?> วันแรกหลังสมัครกรอกย้อนถึงวันเริ่มได้ · เกินกำหนด → ทีมงานกรอกแทนที่หน้าสมาชิก</li>
          <li>รับพระกลุ่ม 1: <b><?= h($g1Range) ?></b> วันละ 3 รอบ (<?= h(setting('round_morning', '')) ?> · <?= h(setting('round_afternoon', '')) ?> · <?= h(setting('round_evening', '')) ?> น.)</li>
          <li>กลุ่ม 2: <?= setting('pickup_start_g2') ? 'เริ่ม ' . h(thai_date_short(setting('pickup_start_g2'))) : 'รับเมื่อพระเหลือ — พระอาจารย์กำหนดวันภายหลัง' ?></li>
          <li>รับแทนกันไม่ได้ · ไปรษณีย์ได้ แต่แอปเน้น "มารับกับมือพระอาจารย์"</li>
        </ul>
        <p class="muted small" style="margin:0">ตัวเลขในหน้านี้ดึงจากระบบจริง — แก้ค่าได้ที่ <a href="/admin/settings.php">ตั้งค่า</a></p>
      </div>
    </section>

    <!-- ═════ 4. คลังสื่อ ═════ -->
    <section class="panel" id="media">
      <div class="panel-head"><h2 class="panel-title">คลังสื่อ</h2>
        <span class="muted small">ไม่มีข้อมูลสมาชิกในหน้านี้ · เอกสารรายคนเปิดจากหน้าสมาชิก</span></div>
      <div class="panel-body">

        <h3 class="gd-h3"><?= icon('megaphone', 20) ?>ประชาสัมพันธ์</h3>
        <div class="gd-media-grid">
          <div class="gd-media gd-media-qr">
            <div class="gd-qr" id="appqr" data-qr="<?= h($appUrl) ?>"></div>
            <div class="gd-media-txt"><b>QR Code เข้าแอป</b>
              <small>สแกนแล้วเปิด <?= h($appHost) ?> — ใช้โพสต์ในกลุ่ม / ติดบอร์ดที่วัด</small>
              <div class="btn-row">
                <button type="button" class="btn-sm" id="qrdl"><?= icon('download', 18) ?>ดาวน์โหลด PNG</button>
                <a class="btn-sm primary" href="/admin/guide.php?poster=1" target="_blank" rel="noopener"><?= icon('printer', 18) ?>โปสเตอร์ A4</a>
                <button type="button" class="btn-sm" data-copy="<?= h($appUrl) ?>"><?= icon('link', 18) ?>คัดลอกลิงก์</button>
              </div>
            </div>
          </div>
          <?= media_card('book', 'หน้ากติกา', 'กติกาเต็มที่สมาชิกเห็น — แชร์ลิงก์ให้ผู้สนใจอ่านก่อนสมัคร',
                [['/rules.php', 'เปิดดู', true]], '') ?>
          <?= media_card('play', 'คลิปอธิบายกติกา',
                $video ? 'ลิงก์ที่ตั้งไว้: ' . h($video) : '<span class="warn-text">ยังไม่ได้ใส่ลิงก์</span> — ใส่ได้ที่หน้าตั้งค่า',
                $video ? [[$video, 'เปิดคลิป', true]] : [['/admin/settings.php', 'ไปหน้าตั้งค่า']]) ?>
          <?= media_card('users', 'กลุ่ม Facebook',
                $fb ? 'ช่องทางติดต่อทีมงาน: ' . h($fb) : '<span class="warn-text">ยังไม่ได้ใส่ลิงก์</span> — ใส่ได้ที่หน้าตั้งค่า',
                $fb ? [[$fb, 'เปิดกลุ่ม', true]] : [['/admin/settings.php', 'ไปหน้าตั้งค่า']]) ?>
          <?= media_card('bell', 'ประกาศข่าว + แจ้งเตือน', 'ข่าวที่สมาชิกเห็นในแอป',
                [['/admin/news.php', 'เขียนประกาศ'], ['/news.php', 'ดูหน้าข่าว', true]]) ?>
        </div>

        <h3 class="gd-h3"><?= icon('printer', 20) ?>เอกสารพิมพ์</h3>
        <div class="gd-media-grid">
          <?= media_card('qr', 'สติกเกอร์ QR ติดกล่องพระ', '3 แบบ × 2 ขนาด (กล่องพลาสติกฝาใส 4×6 ซม. / กล่องไม้สัก-กำมะหยี่) · เลือกช่วงเลขแล้วพิมพ์',
                [['/admin/amulets.php#sticker', 'เลือกแบบ + พิมพ์']]) ?>
          <?= media_card('file', 'ใบเซ็นรับพระ (A4)', 'รายชื่อผู้มีนัดแต่ละรอบ + ช่องโค้ดองค์พระ + ลายเซ็น · พิมพ์ทั้งวันหรือรายรอบ',
                array_merge($sign1 ? [['/admin/signsheet.php?date=' . $sign1, 'วันแรก ' . thai_date_short($sign1), true]] : [], [['/admin/slots.php', 'เลือกวันอื่น']])) ?>
          <?= media_card('send', 'ใบปะหน้าพัสดุ', 'ชื่อ-ที่อยู่ผู้รับทางไปรษณีย์ · พิมพ์ทีละหลายใบ',
                [['/admin/shipping.php', 'เปิดหน้าจัดส่ง']]) ?>
          <?= media_card('shield-check', 'หน้าตรวจสอบพระ / ใบรับรอง', 'หน้าที่เปิดหลังสแกน QR หลังกล่อง 3 แบบ (ข้อมูลสมมติ) · ผู้รับบันทึกเป็น PDF ได้',
                [['/v.php?demo=1&style=a', 'แบบ ก', true], ['/v.php?demo=1&style=b', 'แบบ ข', true], ['/v.php?demo=1&style=c', 'แบบ ค', true]],
                '<small>ใช้อยู่ตอนนี้: แบบ <b>' . h(VERIFY_STYLES[setting('verify_page_style', 'b')][0] ?? setting('verify_page_style', 'b')) . '</b></small>') ?>
          <?= media_card('chart', 'รายงานผล A4 + ใบบันทึกความภาคภูมิใจ', 'เอกสารรายคน — เปิดจากหน้าสมาชิก ปุ่ม "พิมพ์รายงาน (A4)" / "ใบบันทึกความภาคภูมิใจ" · สมาชิกพิมพ์ของตัวเองได้จากหน้าความคืบหน้า',
                [['/admin/members.php', 'ไปหน้าสมาชิก']]) ?>
          <?= media_card('ticket', 'บัตรคิว QR', 'สมาชิกที่อนุมัติแล้วเปิดเองในแอป · ใช้สแกนตอนเช็กอินวันรับพระ',
                [['/admin/checkin.php', 'หน้าเช็กอิน']]) ?>
        </div>

        <h3 class="gd-h3"><?= icon('image', 20) ?>รูปภาพ</h3>
        <div class="gd-img-grid">
          <?php foreach ([
              ['/assets/amulet-photo.jpg', 'รูปองค์พระ (หน้าตรวจสอบ)', 'mongkol-amulet-photo.jpg'],
              ['/assets/amulet.jpg',       'รูปองค์พระ (หน้าแอป)',      'mongkol-amulet.jpg'],
              ['/assets/icon-512.png',     'ไอคอนแอป 512 px',          'mongkol-icon-512.png'],
              ['/assets/logo-96.png',      'โลโก้ 96 px',               'mongkol-logo-96.png'],
          ] as [$src, $lbl, $fn]): ?>
            <figure class="gd-img">
              <a href="<?= h($src) ?>" target="_blank" rel="noopener"><img src="<?= h($src) ?>" alt="<?= h($lbl) ?>" loading="lazy"></a>
              <figcaption><?= h($lbl) ?><a class="btn-sm" href="<?= h($src) ?>" download="<?= h($fn) ?>"><?= icon('download', 16) ?>ดาวน์โหลด</a></figcaption>
            </figure>
          <?php endforeach; ?>
        </div>

        <h3 class="gd-h3"><?= icon('download', 20) ?>ข้อมูล</h3>
        <div class="gd-media-grid">
          <?= media_card('download', 'Export รายชื่อ (Excel)', 'เปิดด้วย Excel ได้ · มีข้อมูลส่วนบุคคล — เก็บให้ปลอดภัย ห้ามโพสต์ในกลุ่ม',
                [['/admin/export.php', 'เลือกข้อมูล + ดาวน์โหลด']]) ?>
          <?= media_card('history', 'ประวัติการทำงาน', 'ใคร ทำอะไร เมื่อไร ในหลังบ้าน',
                [['/admin/audit.php', 'เปิดดู']]) ?>
        </div>
      </div>
    </section>

    <p class="gd-cheer">ทุกขั้นตอนทำเพื่อให้ญาติโยมได้รับพระกับมือพระอาจารย์ ด้วยความถูกต้องและเป็นธรรม</p>

<script src="/assets/qrcode.min.js?v=1"></script>
<script>
(function () {
  var el = document.getElementById('appqr');
  if (el) new QRCode(el, { text: el.getAttribute('data-qr'), width: 600, height: 600, correctLevel: QRCode.CorrectLevel.M });
  var dl = document.getElementById('qrdl');
  if (dl) dl.addEventListener('click', function () {
    var c = el.querySelector('canvas'), img = el.querySelector('img');
    var url = c ? c.toDataURL('image/png') : (img && img.src);
    if (!url) return;
    var a = document.createElement('a'); a.href = url; a.download = 'mongkol-app-qr.png';
    document.body.appendChild(a); a.click(); a.remove();
  });
  document.querySelectorAll('[data-copy]').forEach(function (b) {
    b.addEventListener('click', function () {
      var t = b.getAttribute('data-copy'), old = b.innerHTML;
      var done = function () { b.textContent = 'คัดลอกแล้ว'; setTimeout(function () { b.innerHTML = old; }, 1500); };
      if (navigator.clipboard) navigator.clipboard.writeText(t).then(done, function () { window.prompt('คัดลอกลิงก์', t); });
      else window.prompt('คัดลอกลิงก์', t);
    });
  });
})();
</script>
<?php admin_foot();
