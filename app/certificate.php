<?php
// ─────────────────────────────────────────────────────────────
//  certificate.php — ใบบันทึกความภาคภูมิใจ (A4 แนวตั้ง 2 หน้า · พิมพ์ / บันทึกเป็น PDF)
//  แบบ: design_handoff/screens/pdf-certificate.html (หน้า 1) + pdf-record.html (หน้า 2)
//  ออกได้เมื่อปฏิบัติครบเงื่อนไขแล้ว · สมาชิกเปิดของตัวเอง · Admin เปิดของคนอื่นด้วย ?u=<users.id>
// ─────────────────────────────────────────────────────────────
require __DIR__ . '/lib/core.php';
require __DIR__ . '/lib/icons.php';
require __DIR__ . '/lib/practice_report.php';

[$app, $backHref] = report_target();
$p = calc_progress($app, false);
$uq = isset($_GET['u']) ? '?u=' . (int)$_GET['u'] : '';

/** หัวเอกสาร (ใช้ทั้งหน้าใบ และหน้า "ยังไม่ครบ") */
function cert_head(string $title, string $backHref, bool $printable): void { ?>
<!doctype html>
<html lang="th">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title><?= h($title) ?></title>
  <link rel="icon" type="image/png" href="/assets/logo-96.png">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Noto+Serif+Thai:wght@500;600;700&family=Sarabun:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="/certificate.css?v=1">
</head>
<body>
<div class="toolbar no-print">
  <a class="tb-back" href="<?= h($backHref) ?>"><?= icon('back', 20) ?>กลับ</a>
  <?php if ($printable): ?>
  <div class="tb-hint">ตอนพิมพ์เลือก <b>A4 · แนวตั้ง</b> · ต้องการไฟล์ให้เลือก “บันทึกเป็น PDF”</div>
  <button type="button" class="tb-print" onclick="window.print()"><?= icon('download', 20) ?>พิมพ์ / บันทึก PDF</button>
  <?php endif; ?>
</div>
<?php }

// ── ยังไม่ครบ → ยังออกใบไม่ได้ ────────────────────────────────
if (empty($p['all'])) {
    cert_head('ใบบันทึกความภาคภูมิใจ', $backHref, false); ?>
<main class="not-yet">
  <div class="ny-card">
    <img src="/assets/logo-96.png" alt="" width="64" height="64">
    <h1>ใบบันทึกความภาคภูมิใจ</h1>
    <p>ออกได้เมื่อปฏิบัติ <b><?= !empty($p['sila_exempt']) ? 'ทาน ภาวนา และบันทึก ' . REQ_DAYS . ' วัน' : 'ทาน ศีล ภาวนา' ?> ครบตามเงื่อนไข</b> แล้ว<br>ตอนนี้ครบ <?= (int)($p['done'] ?? 0) ?> ใน <?= (int)($p['total'] ?? 3) ?> ข้อ — ทำต่ออีกนิด อนุโมทนาบุญ</p>
    <a class="ny-btn" href="/report.php<?= $uq ?>"><?= icon('file', 22) ?>ดูรายงานผลการปฏิบัติ (A4)</a>
  </div>
</main>
</body>
</html>
<?php exit; }

// ── ช่วงที่ปฏิบัติจนครบ: วันเริ่ม → วันที่ครบ (days_used) ────────
$from  = $app['start_date'];
$nDays = (int)($app['days_used'] ?: days_inclusive($from, today()));
$to    = date('Y-m-d', strtotime($from . ' +' . ($nDays - 1) . ' day'));
$days  = practice_days((int)$app['user_id'], $from, $to);
$sum   = practice_sum($days);

$exempt   = (int)$p['sila_exempt'];
$isCleric = $exempt > 0;
$name     = ($app['name_prefix'] ?? null) ? full_name($app) : 'คุณ' . $app['display_name'];
$doneDate = $app['completed_at'] ? substr($app['completed_at'], 0, 10) : $to;

// บันทึกสั้นๆ ที่มีในช่วงนี้ (ล่าสุด 4 รายการ เรียงตามวัน)
$notes = array_filter($days, fn($v) => $v['note'] !== '');
$notes = array_slice($notes, -4, null, true);

// ปฏิทิน 6 คอลัมน์ · จำนวนแถวตามจำนวนวัน
$calRows = (int)ceil(count($days) / 6);

cert_head('ใบบันทึกความภาคภูมิใจ · ' . $name, $backHref, true);
?>
<main class="pages" id="pages">

  <!-- ═════════ หน้า 1 · ใบบันทึกความภาคภูมิใจ ═════════ -->
  <section class="sheet cert">
    <div class="frame"><div class="frame-in">

      <div class="brand">
        <img src="/assets/logo-96.png" alt="">
        <div>
          <div class="brand-name"><?= h(PROJECT_NAME) ?></div>
          <div class="brand-sub">กลุ่มศิษย์พระต้นธาตุ · พระกริ่งมงคลธรรม</div>
        </div>
      </div>

      <div class="c-title">บันทึกแห่งความภาคภูมิใจ</div>
      <div class="c-subtitle"><i></i><span>ผลการปฏิบัติธรรมครบ <?= $nDays ?> วัน</span><i></i></div>

      <div class="amulet"><img src="/assets/amulet.jpg" alt="พระกริ่งมงคลธรรม"></div>

      <div class="anumo">ขออนุโมทนาบุญแด่</div>
      <div class="c-name"><?= h($name) ?></div>
      <div class="c-name-line"></div>
      <div class="c-desc">
        ผู้ตั้งใจ<?= $isCleric ? 'ให้ทาน และเจริญภาวนา' : 'รักษาศีล ให้ทาน และเจริญภาวนา' ?> ครบถ้วนตามเงื่อนไข<br>
        ตั้งแต่วันที่ <b><?= h(rp_date_full($from)) ?></b> ถึง <b><?= h(rp_date_full($to)) ?></b> รวม <b><?= $nDays ?> วัน</b>
      </div>

      <div class="stats">
        <div>
          <div class="s-lbl">ศีล</div>
          <?php if ($isCleric): ?>
          <div class="s-val">ศีล <?= $exempt ?></div>
          <div class="s-sub">ถือศีลอยู่แล้ว · ได้รับยกเว้น</div>
          <?php else: ?>
          <div class="s-val"><?= $sum['sila5'] + $sum['sila8'] ?> วัน</div>
          <div class="s-sub">ศีล 5 · <?= $sum['sila5'] ?> วัน &nbsp;|&nbsp; ศีล 8 · <?= $sum['sila8'] ?> วัน</div>
          <?php endif; ?>
        </div>
        <div>
          <div class="s-lbl">ทาน</div>
          <div class="s-val"><?= rp_baht($sum['dana']) ?> บาท</div>
          <div class="s-sub">ทำบุญ <?= $sum['dana_n'] ?> ครั้ง</div>
        </div>
        <div>
          <div class="s-lbl">ภาวนา</div>
          <div class="s-val"><?= h(fmt_hours($sum['med'])) ?> ชม.</div>
          <div class="s-sub">นั่งสมาธิ <?= $sum['med_n'] ?> ครั้ง</div>
        </div>
      </div>

      <div class="quote">“ความดีที่ทำด้วยใจ ย่อมเป็นมงคลแก่ชีวิตตลอดไป”</div>

      <div class="c-foot">
        <div>
          <div class="f-lbl">ปฏิบัติครบเงื่อนไขเมื่อ</div>
          <div class="f-val"><?= h(rp_date_full($doneDate)) ?></div>
          <div class="f-lbl">พิมพ์เมื่อ <?= h(rp_date_full(today())) ?></div>
        </div>
        <?php if ($app['queue_no']): ?>
        <div class="f-right">
          <div class="f-lbl">เลขคิวรับพระ</div>
          <div class="f-queue"><?= queue_label($app['queue_no']) ?></div>
        </div>
        <?php endif; ?>
      </div>

    </div></div>
  </section>

  <!-- ═════════ หน้า 2 · บันทึกการปฏิบัติรายวัน ═════════ -->
  <section class="sheet rec">
    <header class="r-head">
      <div>
        <div class="r-kicker"><?= h(PROJECT_NAME) ?> · ผลการปฏิบัติ</div>
        <div class="r-title">บันทึกการปฏิบัติ <?= $nDays ?> วัน</div>
      </div>
      <div class="r-who">
        <div class="r-name"><?= h($name) ?></div>
        <div class="r-range"><?= h(thai_date_range($from, $to)) ?></div>
      </div>
    </header>

    <div class="r-sum">
      <?php if ($isCleric): ?>
        <span><span class="pill">ศีล <?= $exempt ?></span>ยกเว้นข้อศีล</span>
      <?php else: ?>
        <span><span class="pill">ศีล 5</span><?= $sum['sila5'] ?> วัน</span>
        <span><span class="pill dark">ศีล 8</span><?= $sum['sila8'] ?> วัน</span>
      <?php endif; ?>
      <span>สมาธิ รวม <?= number_format($sum['med']) ?> นาที</span>
      <span>ทาน รวม <?= rp_baht($sum['dana']) ?> บาท</span>
    </div>

    <div class="cal" style="grid-template-rows: repeat(<?= $calRows ?>, minmax(0, 1fr))">
      <?php foreach ($days as $ymd => $v):
          $has = $v['dana'] > 0 || $v['sila5'] || $v['sila8'] || $v['med'] > 0; ?>
      <div class="day<?= $has ? '' : ' empty' ?>">
        <div class="d-top">
          <b><?= h(date('j', strtotime($ymd)) . ' ' . TH_MONTHS_SHORT[(int)date('n', strtotime($ymd)) - 1]) ?></b>
          <?php if ($v['sila8']): ?><span class="pill dark">ศีล 8</span><?php elseif ($v['sila5']): ?><span class="pill">ศีล 5</span><?php endif; ?>
        </div>
        <?php if ($v['med'] > 0): ?><div class="d-med<?= $v['med'] < MIN_MEDITATION_SESSION ? ' short' : '' ?>">สมาธิ <?= $v['med'] ?> นาที</div><?php endif; ?>
        <?php if ($v['dana'] > 0): ?><div class="d-dana">ทาน <?= rp_baht($v['dana']) ?> ฿</div><?php endif; ?>
      </div>
      <?php endforeach; ?>
    </div>

    <?php if ($notes): ?>
    <div class="notes">
      <div class="n-title">บันทึกระหว่างทาง</div>
      <?php foreach ($notes as $ymd => $v): ?>
      <div class="n-row"><span><?= h(rp_date($ymd)) ?></span><p><?= h($v['note']) ?></p></div>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <div class="heart">
      <div class="n-title">ความในใจของฉัน</div>
      <div class="lines"><i></i><i></i><i></i></div>
    </div>

    <footer class="r-foot">
      <span>สร้างจากบันทึกของสมาชิกในระบบรับพระกริ่งมงคลธรรม · ถือสัจจะเป็นสำคัญ</span>
      <span>หน้า 2 / 2</span>
    </footer>
  </section>
</main>

<script>
// หน้าจอเล็ก: ย่อกระดาษ A4 ให้พอดีความกว้างจอ (ตอนพิมพ์ใช้ขนาดจริง)
(function () {
  var pages = document.getElementById('pages');
  function fit() {
    var z = Math.min(1, (window.innerWidth - 16) / (794 + 32));
    pages.style.zoom = z < 1 ? z : '';
  }
  fit(); window.addEventListener('resize', fit);
  window.addEventListener('beforeprint', function () { pages.style.zoom = ''; });
  window.addEventListener('afterprint', fit);
})();
</script>
</body>
</html>
