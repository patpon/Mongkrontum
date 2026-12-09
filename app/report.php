<?php
// ─────────────────────────────────────────────────────────────
//  report.php — รายงานผลการปฏิบัติ (A4 แนวตั้ง = ค่าเริ่มต้น · ?o=l = แนวนอน · พิมพ์ / บันทึกเป็น PDF)
//  แบบจากร่างของพระอาจารย์ (1 ธ.ค. 69): วันที่ | ทาน | ศีล 5 · ศีล 8 | ภาวนา | หมายเหตุ | รวม
//  สมาชิกเปิดของตัวเอง · Admin เปิดของคนอื่นได้ด้วย ?u=<users.id>
// ─────────────────────────────────────────────────────────────
require __DIR__ . '/lib/core.php';
require __DIR__ . '/lib/icons.php';
require __DIR__ . '/lib/practice_report.php';

[$app, $backHref] = report_target();

// แนวกระดาษ: แนวตั้ง (ค่าเริ่มต้น) / แนวนอน — สมาชิกเลือกเองที่แถบด้านบน
$land = ($_GET['o'] ?? '') === 'l';
$rowsPerPage = $land ? 16 : 24;   // แถวต่อหน้า (หน้าเต็ม)
$footRows    = $land ? 2 : 3;     // ที่ของแถว "รวม" หน้าสุดท้าย (แนวตั้งช่องเกณฑ์แคบ ตัดหลายบรรทัด)
$qs = function (string $o): string {   // ลิงก์สลับแนว คง ?u= ของ Admin ไว้
    $q = ['o' => $o];
    if (isset($_GET['u'])) $q['u'] = (int)$_GET['u'];
    return '/report.php?' . http_build_query($q);
};

$p = calc_progress($app, false);
if (!$p['started']) { http_response_code(404); exit('ยังไม่มีวันเริ่มปฏิบัติ'); }

$from = $app['start_date'];
$to   = max($from, today());
$days = practice_days((int)$app['user_id'], $from, $to);
$sum  = practice_sum($days);

$exempt  = (int)$p['sila_exempt'];                 // 227 / 10 / 8 = นักบวช (ยกเว้นข้อศีล)
$isCleric = $exempt > 0;
$name    = full_name($app);
$fbName  = trim((string)($app['nickname'] ?? ''));   // users.nickname = "ชื่อเล่น / ชื่อ Facebook" (พระอาจารย์ขอให้แสดง 1 ธ.ค. 69)
// แบ่งหน้า: หน้าสุดท้ายเหลือที่ให้แถว "รวม" · แนวนอน 30 วัน = 16 + 14 · แนวตั้ง 30 วัน = 24 + 6
$sizes = [];
$n = count($days);
$lastCap = $rowsPerPage - $footRows;
while ($n > $lastCap) { $take = min($rowsPerPage, $n - 1); $sizes[] = $take; $n -= $take; }
$sizes[] = $n;
$pages = [];
$off = 0;
foreach ($sizes as $sz) { $pages[] = array_slice($days, $off, $sz, true); $off += $sz; }
$nPages  = count($pages);
$docNo   = $app['queue_no'] ? 'คิวที่ ' . queue_label($app['queue_no']) : '';

function rp_check(): string {
    return '<span class="tick" aria-label="ถือศีล">' . icon('check', 18, 'currentColor', 2.6) . '</span>';
}
function rp_status(bool $ok, string $left): string {
    return $ok ? '<span class="st ok">' . icon('check', 13, 'currentColor', 3) . 'ครบ</span>'
               : '<span class="st wait">ขาดอีก ' . h($left) . '</span>';
}
?>
<!doctype html>
<html lang="th">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>รายงานผลการปฏิบัติ · <?= h($name) ?></title>
  <link rel="icon" type="image/png" href="/assets/logo-96.png">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Noto+Serif+Thai:wght@600;700&family=Sarabun:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="/report.css?v=6">
  <style>@page { size: A4 <?= $land ? 'landscape' : 'portrait' ?>; margin: 0; }</style>
</head>
<body class="<?= $land ? 'land' : 'port' ?>">

<div class="toolbar no-print">
  <a class="tb-back" href="<?= h($backHref) ?>"><?= icon('back', 20) ?>กลับ</a>
  <div class="tb-orient" role="group" aria-label="แนวกระดาษ">
    <a href="<?= h($qs('p')) ?>" class="<?= $land ? '' : 'on' ?>"<?= $land ? '' : ' aria-current="true"' ?>>แนวตั้ง</a>
    <a href="<?= h($qs('l')) ?>" class="<?= $land ? 'on' : '' ?>"<?= $land ? ' aria-current="true"' : '' ?>>แนวนอน</a>
  </div>
  <div class="tb-hint">ตอนพิมพ์เลือก <b>A4 · <?= $land ? 'แนวนอน' : 'แนวตั้ง' ?></b> · ต้องการไฟล์ให้เลือก “บันทึกเป็น PDF”</div>
  <button type="button" class="tb-print" onclick="window.print()"><?= icon('download', 20) ?>พิมพ์ / บันทึก PDF</button>
</div>

<main class="pages" id="pages">
<?php $pageNo = 0; $dayNo = 0;
foreach ($pages as $chunk): $pageNo++; $last = $pageNo === $nPages; ?>
  <section class="sheet">
    <header class="hd">
      <div class="hd-left">
        <img src="/assets/logo-96.png" alt="" class="logo">
        <div>
          <div class="kicker">พระกริ่งมงคลธรรม · แบบบันทึกการปฏิบัติ ทาน ศีล ภาวนา</div>
          <h1><?= h(PROJECT_NAME) ?></h1>
          <div class="period">
            ปฏิบัติตั้งแต่ <?= h(thai_date_short($from)) ?> ถึง <?= h(thai_date_short($to)) ?>
            · รวม <?= count($days) ?> วัน<?= $docNo ? ' · ' . h($docNo) : '' ?>
          </div>
        </div>
      </div>
      <div class="namebox">
        <div class="nb-row">
          <span class="nb-lbl"><?= $isCleric ? 'ชื่อ / ฉายา' : 'ชื่อ – นามสกุล' ?></span>
          <span class="nb-val"><?= h($name) ?></span>
        </div>
        <div class="nb-row nb-fb">
          <span class="nb-lbl">ชื่อ Facebook</span>
          <span class="nb-val fb"><?= $fbName !== '' ? h($fbName) : '<i class="dash">–</i>' ?></span>
        </div>
        <div class="nb-row nb-group">
          <span class="nb-lbl">กลุ่ม</span>
          <span class="nb-val small"><?= h(GROUP_LABEL[$app['group_code']] ?? '-') ?></span>
        </div>
      </div>
    </header>

    <table class="rec">
      <colgroup>
        <col class="c-date"><col class="c-dana"><col class="c-sila"><col class="c-sila"><col class="c-med"><col>
      </colgroup>
      <thead>
        <tr>
          <th rowspan="2">วันที่</th>
          <th rowspan="2" class="h-dana">ทาน</th>
          <th colspan="2" class="h-sila">ศีล<?= $isCleric ? ' <small>· ยกเว้น</small>' : '' ?></th>
          <th rowspan="2" class="h-med">ภาวนา</th>
          <th rowspan="2" class="h-note">หมายเหตุ</th>
        </tr>
        <tr>
          <th class="h-sila sub">ศีล 5</th>
          <th class="h-sila sub">ศีล 8</th>
        </tr>
      </thead>
      <tbody>
<?php foreach ($chunk as $ymd => $v): $dayNo++; $isFuture = $ymd > today(); ?>
        <tr>
          <td class="d"><b><?= h(rp_date($ymd)) ?></b><span>วันที่ <?= $dayNo ?></span></td>
          <td class="num"><?= $v['dana'] > 0 ? rp_baht($v['dana']) . ' <small>บาท</small>' : '<i class="dash">–</i>' ?></td>
          <td class="ctr"><?= $v['sila5'] ? rp_check() : '' ?></td>
          <td class="ctr"><?= $v['sila8'] ? rp_check() : '' ?></td>
          <td class="num<?= $v['med'] > 0 && $v['med'] < MIN_MEDITATION_SESSION ? ' short' : '' ?>">
            <?= $v['med'] > 0 ? $v['med'] . ' <small>นาที</small>' . ($v['med'] < MIN_MEDITATION_SESSION ? '<sup>*</sup>' : '') : '<i class="dash">–</i>' ?>
          </td>
          <td class="note"><div><?= h($v['note']) ?></div></td>
        </tr>
<?php endforeach; ?>
<?php if ($last): // เติมแถวว่างให้ตารางเต็มหน้า เหมือนแบบฟอร์มกระดาษ
        for ($i = count($chunk); $i < $rowsPerPage - $footRows; $i++): // เว้นที่ให้แถวรวม ?>
        <tr class="blank"><td></td><td></td><td></td><td></td><td></td><td></td></tr>
<?php   endfor; endif; ?>
      </tbody>
<?php if ($last): ?>
      <tfoot>
        <tr>
          <th>รวม</th>
          <td class="num"><b><?= rp_baht($sum['dana']) ?></b> <small>บาท</small><span class="sub"><?= $sum['dana_n'] ?> ครั้ง</span></td>
          <td class="num ctr"><b><?= $sum['sila5'] ?></b> <small>วัน</small></td>
          <td class="num ctr"><b><?= $sum['sila8'] ?></b> <small>วัน</small></td>
          <td class="num"><b><?= number_format($sum['med']) ?></b> <small>นาที</small><span class="sub"><?= h(fmt_hours($sum['med'])) ?> ชม.</span></td>
          <td class="crit">
            <div class="crit-row">
              <span>ทาน <?= rp_status($p['dana_ok'], rp_baht(max(0, REQ_DONATION_BAHT - $p['dana'])) . ' บาท') ?></span>
              <?php if ($isCleric): ?>
              <span>ศีล <span class="st ok"><?= icon('check', 13, 'currentColor', 3) ?>ยกเว้น</span></span>
              <span>บันทึก <?= $p['log_days'] ?>/<?= REQ_DAYS ?> วัน <?= rp_status($p['sila_ok'], ($p['sila_req'] - $p['sila_days']) . ' วัน') ?></span>
              <?php else: ?>
              <span>ศีล <?= $p['sila5'] + $p['sila8'] ?>/<?= REQ_DAYS ?> วัน <?= rp_status($p['sila_ok'], ($p['sila_req'] - $p['sila_days']) . ' วัน' . ($p['sila8'] < REQ_SILA8_DAYS ? ' (ศีล 8 อีก ' . (REQ_SILA8_DAYS - $p['sila8']) . ')' : '')) ?></span>
              <?php endif; ?>
              <span>ภาวนา <?= rp_status($p['med_ok'], number_format(max(0, REQ_MEDITATION_MIN - $p['med_min'])) . ' นาที') ?></span>
            </div>
            <div class="crit-note">
              เกณฑ์: ทานรวม <?= REQ_DONATION_BAHT ?> บาท<?= $isCleric ? ' · ' . h(NAME_PREFIX[$app['name_prefix']] ?? 'นักบวช') . 'ถือศีล ' . $exempt . ' อยู่แล้ว ยกเว้นข้อศีล · บันทึกทาน หรือ ภาวนา ทุกวันให้ครบ ' . REQ_DAYS . ' วัน' : ' · รักษาศีลทุกวันให้ครบ ' . REQ_DAYS . ' วัน (ศีล 8 อย่างน้อย ' . REQ_SILA8_DAYS . ' วัน)' ?>
              · ภาวนารวม <?= number_format(REQ_MEDITATION_MIN) ?> นาที (ครั้งละ <?= MIN_MEDITATION_SESSION ?> นาทีขึ้นไป)
              <?php if ($sum['med_short'] > 0): ?><br><sup>*</sup> ภาวนาต่ำกว่า <?= MIN_MEDITATION_SESSION ?> นาที ไม่นับรวม (<?= number_format($sum['med_short']) ?> นาที)<?php endif; ?>
            </div>
          </td>
        </tr>
      </tfoot>
<?php endif; ?>
    </table>

    <footer class="ft">
      <span>สร้างจากบันทึกของสมาชิกในระบบรับพระกริ่งมงคลธรรม · ถือสัจจะเป็นสำคัญ · พิมพ์เมื่อ <?= h(thai_date_short(today())) ?></span>
      <span>หน้า <?= $pageNo ?> / <?= $nPages ?></span>
    </footer>
  </section>
<?php endforeach; ?>
</main>

<script>
// หน้าจอเล็ก: ย่อกระดาษ A4 ให้พอดีความกว้างจอ (ตอนพิมพ์ใช้ขนาดจริง)
(function () {
  var pages = document.getElementById('pages');
  function fit() {
    var w = <?= $land ? 1123 : 794 ?> + 32; // กว้างกระดาษ: 297mm ≈ 1123px · 210mm ≈ 794px
    var z = Math.min(1, (window.innerWidth - 16) / w);
    pages.style.zoom = z < 1 ? z : '';
  }
  fit(); window.addEventListener('resize', fit);
  window.addEventListener('beforeprint', function () { pages.style.zoom = ''; });
  window.addEventListener('afterprint', fit);
})();
</script>
</body>
</html>
