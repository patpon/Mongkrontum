<?php
// หลังบ้าน — ใบเซ็นรับพระ (พิมพ์ / บันทึกเป็น PDF) A4 แนวตั้ง · 1 รอบ = 1 หน้า (ยาวเกินขึ้นหน้าใหม่เอง)
//   ?slot=ID          เฉพาะรอบนั้น
//   ?date=YYYY-MM-DD  ทุกรอบของวันนั้น (เช้า → บ่าย → ค่ำ) แต่ละรอบขึ้นหน้าใหม่
//   คอลัมน์: ลำดับ · คิว · ชื่อ · เบอร์ · โค้ดองค์พระ (รับแล้ว = พิมพ์เลข / ยังไม่รับ = ช่องว่างให้เขียน) · ลายเซ็นผู้รับ
require dirname(__DIR__) . '/lib/core.php';
require dirname(__DIR__) . '/lib/admin.php';

require_admin();
$db = db();

$slotId = (int)($_GET['slot'] ?? 0);
$date   = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($_GET['date'] ?? '')) ? $_GET['date'] : '';

if ($slotId) {
    $slots = array_filter([load_slot($slotId)]);
} elseif ($date !== '') {
    $st = $db->prepare("SELECT * FROM pickup_slots WHERE slot_date=? ORDER BY FIELD(round_code,'morning','afternoon','evening')");
    $st->execute([$date]);
    $slots = $st->fetchAll();
} else {
    $slots = [];
}

$rowsSt = $db->prepare("SELECT a.queue_no, a.amulet_no, a.status, u.name_prefix, u.display_name, u.nickname, u.phone
                          FROM applications a JOIN users u ON u.id=a.user_id
                         WHERE a.pickup_slot_id=? AND a.status IN ('approved','received')
                         ORDER BY a.queue_no");
$pages = [];
foreach ($slots as $s) {
    $rowsSt->execute([(int)$s['id']]);
    $pages[] = ['slot' => $s, 'rows' => $rowsSt->fetchAll()];
}
// ทั้งวัน: ข้ามรอบที่ไม่มีผู้จอง (ไม่เปลืองกระดาษ) — ถ้าว่างทุกรอบ แสดงหน้าแรกไว้หน้าเดียว
if ($date !== '' && $pages) {
    $filled = array_values(array_filter($pages, fn($p) => $p['rows']));
    $pages  = $filled ?: [$pages[0]];
}
$titleDate =$slots ? thai_date_long($slots[array_key_first($slots)]['slot_date']) : '';
?><!doctype html>
<html lang="th">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex, nofollow">
  <title>ใบเซ็นรับพระ <?= h($titleDate) ?></title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Prompt:wght@600;700&family=Sarabun:wght@400;600;700&display=swap" rel="stylesheet">
  <style>
    @page { size: A4 portrait; margin: 12mm 10mm; }
    * { box-sizing: border-box; }
    body { margin: 0; background: #E9EDF5; color: #111; font-family: 'Sarabun', sans-serif; font-size: 13pt; }
    .bar { position: sticky; top: 0; display: flex; gap: 10px; align-items: center; flex-wrap: wrap; padding: 12px 16px; background: #13285C; color: #fff; }
    .bar button, .bar a { font: 600 16px 'Sarabun', sans-serif; padding: 10px 18px; border-radius: 10px; border: 0; cursor: pointer; text-decoration: none; }
    .bar button { background: #F5B53F; color: #13285C; }
    .bar a { background: rgba(255,255,255,.15); color: #fff; }
    .bar small { opacity: .85; }
    .page { width: 210mm; max-width: 100%; margin: 16px auto; background: #fff; padding: 12mm 10mm; box-shadow: 0 4px 16px rgba(0,0,0,.08); }
    .page + .page { break-before: page; }
    .head { display: flex; justify-content: space-between; align-items: flex-end; gap: 12px; border-bottom: 2px solid #111; padding-bottom: 6px; margin-bottom: 8px; }
    h1 { font: 700 18pt 'Prompt', sans-serif; margin: 0; }
    .sub { font-size: 13pt; }
    .meta { text-align: right; font-size: 11pt; white-space: nowrap; }
    table { width: 100%; border-collapse: collapse; }
    thead { display: table-header-group; }
    th, td { border: 1px solid #555; padding: 4px 6px; vertical-align: middle; }
    th { background: #EEF1F6; font-weight: 700; font-size: 11.5pt; }
    tr { break-inside: avoid; }
    td { height: 13mm; }
    .c { text-align: center; }
    .no { width: 9mm; } .q { width: 14mm; font-weight: 700; } .ph { width: 30mm; white-space: nowrap; }
    .code { width: 24mm; font-weight: 700; letter-spacing: 1px; } .sign { width: 44mm; }
    .nick { color: #555; font-size: 11pt; }
    .done { font-size: 10pt; color: #555; font-weight: 400; display: block; letter-spacing: 0; }
    .foot { display: flex; justify-content: space-between; gap: 16px; margin-top: 14mm; font-size: 12pt; }
    .foot div { text-align: center; flex: 1; }
    .empty { padding: 20px; text-align: center; color: #555; }
    @media print {
      body { background: #fff; }
      .bar { display: none; }
      .page { width: auto; margin: 0; padding: 0; box-shadow: none; }
    }
  </style>
</head>
<body>
  <div class="bar">
    <button type="button" onclick="window.print()">พิมพ์ / บันทึกเป็น PDF</button>
    <a href="javascript:history.back()">กลับ</a>
    <small>ตอนพิมพ์: กระดาษ A4 แนวตั้ง · อยากได้ PDF เลือกปลายทาง "บันทึกเป็น PDF"</small>
  </div>

<?php if (!$pages): ?>
  <div class="page"><div class="empty">ไม่พบรอบรับพระ<?= $date ? ' ในวันที่เลือก' : '' ?></div></div>
<?php endif; ?>

<?php foreach ($pages as $p): $s = $p['slot']; $rows = $p['rows']; ?>
  <section class="page">
    <div class="head">
      <div>
        <h1>ใบเซ็นรับพระกริ่งมงคลธรรม</h1>
        <div class="sub"><b><?= h(thai_date_long($s['slot_date'])) ?></b> · <?= h(round_text($s)) ?></div>
      </div>
      <div class="meta">จอง <?= count($rows) ?> คน<br>พิมพ์ <?= h(date('d/m/') . (date('Y') + 543) . ' ' . date('H:i')) ?></div>
    </div>
    <?php if (!$rows): ?>
      <div class="empty">รอบนี้ยังไม่มีผู้จอง</div>
    <?php else: ?>
    <table>
      <thead><tr><th class="no">ที่</th><th class="q">คิว</th><th>ชื่อ-นามสกุล</th><th class="ph">เบอร์โทร</th><th class="code">โค้ดองค์พระ</th><th class="sign">ลายเซ็นผู้รับ</th></tr></thead>
      <tbody>
      <?php foreach ($rows as $i => $r): ?>
        <tr>
          <td class="c no"><?= $i + 1 ?></td>
          <td class="c q"><?= $r['queue_no'] ? queue_label($r['queue_no']) : '-' ?></td>
          <td><?= h(full_name($r)) ?><?= $r['nickname'] ? ' <span class="nick">(' . h($r['nickname']) . ')</span>' : '' ?></td>
          <td class="ph"><?= h(format_phone($r['phone'])) ?></td>
          <td class="c code"><?= $r['amulet_no'] ? amulet_label($r['amulet_no']) . '<span class="done">รับแล้ว</span>' : '' ?></td>
          <td class="sign"></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    <?php endif; ?>
    <div class="foot">
      <div>ลงชื่อ ..................................................<br>ผู้มอบพระ</div>
      <div>ลงชื่อ ..................................................<br>ผู้ตรวจสอบ</div>
    </div>
  </section>
<?php endforeach; ?>
</body>
</html>
