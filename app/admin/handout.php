<?php
// หลังบ้าน — จุดมอบพระ (ทางออก) วันรับพระ
//   ระบบเรียก "คนถัดไป" ตามลำดับที่เช็กอินเข้า (หน้า checkin.php) วันนี้ → สแกน QR สติกเกอร์หลังกล่อง → ยืนยันรับพระแล้ว
//   ?id=ใบสมัคร  เลือกคนอื่น (ลำดับสลับ) · ?sig=1  สถานะรายการ (หน้าจอรีเฟรชเองเมื่อทางเข้าเช็กอินคนใหม่)
require dirname(__DIR__) . '/lib/core.php';
require dirname(__DIR__) . '/lib/admin.php';
require dirname(__DIR__) . '/lib/admin_layout.php';

require_staff();   // Admin + ทีมงานวันรับพระ (Staff)
$isAdm = is_admin();

['waiting' => $waiting, 'done' => $done] = arrivals_today();

if (isset($_GET['sig'])) {
    header('Content-Type: text/plain; charset=utf-8');
    header('Cache-Control: no-store');
    echo implode(',', array_column($waiting, 'id')) . '|' . count($done);
    exit;
}

$pickId = (int)($_GET['id'] ?? 0);
$cur = null;
foreach ($waiting as $w) if ((int)$w['id'] === $pickId) { $cur = $w; break; }
$cur ??= $waiting[0] ?? null;
$isNext = $cur && (int)$cur['id'] === (int)$waiting[0]['id'];
$last = $done[0] ?? null;

$self = '/admin/handout.php';
$hid  = fn(string $do, int $id) => csrf_field() . '<input type="hidden" name="do" value="' . $do . '"><input type="hidden" name="id" value="' . $id . '"><input type="hidden" name="back" value="' . $self . '">';
$slotTxt = fn(array $r) => $r['slot_date'] ? thai_date_short($r['slot_date']) . ' ' . ROUND_LABEL[$r['round_code']] : 'ยังไม่เลือกรอบ';

admin_head('มอบพระ (ทางออก)', 'handout');
?>
    <div class="admin-head">
      <div>
        <h1 class="admin-title">จุดมอบพระ (ทางออก)</h1>
        <div class="admin-sub">ระบบเรียก <b>คนถัดไป</b> ตามลำดับที่เช็กอินเข้า · ดูชื่อให้ตรงคนที่ถือพระมา → กด <b>"สแกน"</b> QR สติกเกอร์หลังกล่อง → <b>"ยืนยันรับพระแล้ว"</b> · ลำดับสลับ แตะ "เลือก" ในรายชื่อด้านล่าง · หน้านี้อัปเดตเองเมื่อมีคนเช็กอินเข้า</div>
      </div>
      <a class="btn-sm no-print" href="/admin/checkin.php"><?= icon('check', 18) ?>ไปหน้าเช็กอิน (ทางเข้า)</a>
    </div>
    <?php notice(flash()); ?>

    <div class="kpi-grid handout-kpi">
      <div class="kpi"><span class="kpi-label">นั่งรอ</span><span class="kpi-num gold"><?= count($waiting) ?></span><span class="kpi-sub">คน</span></div>
      <div class="kpi"><span class="kpi-label">มอบแล้ว</span><span class="kpi-num green"><?= count($done) ?></span><span class="kpi-sub">องค์ วันนี้</span></div>
      <div class="kpi"><span class="kpi-label">เข้าวันนี้</span><span class="kpi-num"><?= count($waiting) + count($done) ?></span><span class="kpi-sub"><?= h(thai_date_long(today())) ?></span></div>
    </div>

    <?php if ($cur): ?>
      <section class="panel checkin-card handout-card">
        <div class="panel-body" style="gap:10px">
          <div class="handout-tag<?= $isNext ? '' : ' is-picked' ?>">
            <?= $isNext ? 'คนถัดไป' : 'เลือกเอง (ลำดับสลับ)' ?> · ลำดับที่ <b><?= (int)$cur['arrive_order'] ?></b>
            <?php if (!$isNext): ?> · <a href="<?= $self ?>">กลับไปคนถัดไป</a><?php endif; ?>
          </div>
          <div style="display:flex; justify-content:space-between; gap:12px; flex-wrap:wrap; align-items:flex-start">
            <div>
              <div class="checkin-name"><?= h(full_name($cur)) ?></div>
              <?php if ($cur['nickname']): ?><div class="muted">(<?= h($cur['nickname']) ?>)</div><?php endif; ?>
              <div style="font-size:20px; margin-top:4px">โทร <b><?= h(format_phone($cur['phone'])) ?></b><?= $cur['province'] ? ' · ' . h($cur['province']) : '' ?></div>
            </div>
            <div style="text-align:right"><div class="muted small">เลขคิว</div><div class="checkin-q"><?= queue_label($cur['queue_no']) ?></div></div>
          </div>
          <div class="btn-row"><?= group_badge($cur['group_code']) ?> <span class="badge badge-gray">นัด <?= h($slotTxt($cur)) ?></span>
            <span class="badge badge-gold">เข้า <?= h(substr((string)$cur['arrived_at'], 11, 5)) ?> น.</span></div>
          <form method="post" action="/admin/action.php" style="display:flex; flex-direction:column; gap:10px"><?= $hid('mark_done', (int)$cur['id']) ?>
            <?= amulet_field('amulet') ?>
            <button class="btn-sm green big-btn" style="width:100%"><?= icon('check', 22) ?>ยืนยันรับพระแล้ว</button>
          </form>
        </div>
      </section>
    <?php else: ?>
      <section class="panel"><div class="empty">ยังไม่มีคนนั่งรอ — เมื่อทางเข้ากด "เช็กอินเข้า" ชื่อจะขึ้นที่นี่เอง</div></section>
    <?php endif; ?>

    <?php if ($last): ?>
      <section class="panel no-print"><div class="panel-body handout-last">
        <div><span class="muted">มอบล่าสุด</span> <b><?= h(full_name($last)) ?></b> · คิว <?= queue_label($last['queue_no']) ?>
          · โค้ด <span class="amulet-code"><?= amulet_label($last['amulet_no']) ?></span>
          · <?= h(substr((string)$last['received_at'], 11, 5)) ?> น.</div>
        <form method="post" action="/admin/action.php"><?= $hid('undo_done', (int)$last['id']) ?>
          <button class="btn-sm danger" data-confirm="ยกเลิก &quot;รับพระแล้ว&quot; ของ <?= h(full_name($last)) ?> (กดผิด)? — โค้ดองค์พระ <?= amulet_label($last['amulet_no']) ?> จะถูกปลด และกลับไปนั่งรอ">ยกเลิก (กดผิด)</button></form>
      </div></section>
    <?php endif; ?>

    <?php if (count($waiting) > 1 || ($waiting && !$isNext)): ?>
      <section class="panel">
        <div class="panel-head"><h2 class="panel-title">นั่งรอ · <?= count($waiting) ?> คน</h2></div>
        <div class="table-wrap"><table class="tbl tbl-fit">
          <thead><tr><th>ลำดับ</th><th>คิว</th><th>ชื่อ</th><th class="col-wide">เบอร์โทร</th><th class="col-wide">เข้า</th><th class="no-print"></th></tr></thead>
          <tbody>
          <?php foreach ($waiting as $r): $on = $cur && (int)$r['id'] === (int)$cur['id']; ?>
            <tr<?= $on ? ' class="is-current"' : '' ?>>
              <td><b><?= (int)$r['arrive_order'] ?></b></td>
              <td class="q"><b><?= queue_label($r['queue_no']) ?></b></td>
              <td class="who"><?= $on ? h(full_name($r)) : '<a class="pick" href="' . $self . '?id=' . (int)$r['id'] . '">' . h(full_name($r)) . '</a>' ?></td>
              <td class="col-wide"><?= h(format_phone($r['phone'])) ?></td>
              <td class="col-wide"><?= h(substr((string)$r['arrived_at'], 11, 5)) ?></td>
              <td class="no-print"><div class="btn-row end"><?= $on ? '<span class="badge badge-green">กำลังมอบ</span>'
                  : '<a class="btn-sm" href="' . $self . '?id=' . (int)$r['id'] . '">เลือก</a>' ?></div></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table></div>
      </section>
    <?php endif; ?>

    <?php if ($done): ?>
      <details class="panel handout-done">
        <summary class="panel-head"><h2 class="panel-title">มอบพระแล้ววันนี้ · <?= count($done) ?> องค์</h2></summary>
        <div class="table-wrap"><table class="tbl tbl-fit">
          <thead><tr><th>ลำดับ</th><th>คิว</th><th>ชื่อ</th><th>โค้ดองค์พระ</th><th class="col-wide">เวลา</th></tr></thead>
          <tbody>
          <?php foreach ($done as $r): ?>
            <tr><td><?= (int)$r['arrive_order'] ?></td><td class="q"><b><?= queue_label($r['queue_no']) ?></b></td>
              <td class="who"><a href="/admin/checkin.php?id=<?= (int)$r['id'] ?>"><?= h(full_name($r)) ?></a></td>
              <td><span class="amulet-code"><?= amulet_label($r['amulet_no']) ?></span></td>
              <td class="col-wide"><?= h(substr((string)$r['received_at'], 11, 5)) ?></td></tr>
          <?php endforeach; ?>
          </tbody>
        </table></div>
      </details>
    <?php endif; ?>

<script>
// อัปเดตเองทุก 5 วินาที เมื่อมีคนเช็กอินเข้า/รับแล้ว — ไม่รีเฟรชระหว่างกำลังสแกน/พิมพ์โค้ด
(function () {
  var sig = <?= json_encode(implode(',', array_column($waiting, 'id')) . '|' . count($done)) ?>;
  setInterval(function () {
    if (document.hidden || document.querySelector('.scan-overlay')) return;
    var inp = document.getElementById('amulet');
    if (inp && inp.value.trim() !== '') return;
    fetch('/admin/handout.php?sig=1', { cache: 'no-store', credentials: 'same-origin' })
      .then(function (r) { return r.ok ? r.text() : null; })
      .then(function (t) { if (t !== null && t !== sig) location.reload(); })
      .catch(function () {});
  }, 5000);
})();
</script>
<?php admin_foot();
