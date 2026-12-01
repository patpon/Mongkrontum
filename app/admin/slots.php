<?php
// หลังบ้าน — รอบรับพระที่วัด: ตาราง วัน × 3 รอบ (ตั้งยอดต่อรอบ / เปิด-ปิดรอบ / ดูจองแล้ว)
require dirname(__DIR__) . '/lib/core.php';
require dirname(__DIR__) . '/lib/admin.php';
require dirname(__DIR__) . '/lib/admin_layout.php';

require_admin();
$db  = db();
$grp = ($_GET['group'] ?? '1') === '2' ? 2 : 1;
$self = '/admin/slots.php?group=' . $grp;

$slots = slots_for_group($grp);
$days  = slots_by_date($slots);
$cap   = array_sum(array_column($slots, 'capacity'));
$booked = array_sum(array_column($slots, 'booked'));

// คนที่อนุมัติแล้ว (รับที่วัด) ในกลุ่มนี้ — จองแล้ว / ยังไม่จอง
$st = $db->prepare("SELECT COUNT(*) total, SUM(pickup_slot_id IS NULL) unbooked
                      FROM applications WHERE status='approved' AND group_code=?");
$st->execute([$grp . '.1']);
$ap = $st->fetch();
$received = (int)$db->query("SELECT COUNT(*) FROM applications WHERE status='received' AND group_code='" . $grp . ".1'")->fetchColumn();

$defFrom = $grp === 1 ? setting('pickup_start_g1', '') : (setting('pickup_start_g2', '') ?: '');
$defTo   = $grp === 1 ? setting('pickup_end_g1', '') : $defFrom;

admin_head('รอบรับพระ', 'slots');
?>
    <div class="admin-head">
      <div>
        <h1 class="admin-title">รอบรับพระที่วัด</h1>
        <div class="admin-sub">วันละ 3 รอบ · <?= h(ROUND_LABEL['morning'] . ' ' . round_time('morning')) ?> · <?= h(ROUND_LABEL['afternoon'] . ' ' . round_time('afternoon')) ?> · <?= h(ROUND_LABEL['evening'] . ' ' . round_time('evening')) ?> (แก้เวลาที่ <a href="/admin/settings.php">ตั้งค่า</a>)</div>
      </div>
      <div class="tabs">
        <a href="/admin/slots.php?group=1" class="<?= $grp === 1 ? 'is-active' : '' ?>">กลุ่ม 1</a>
        <a href="/admin/slots.php?group=2" class="<?= $grp === 2 ? 'is-active' : '' ?>">กลุ่ม 2</a>
      </div>
    </div>
    <?php notice(flash()); ?>

    <?php if ($grp === 2 && setting('pickup_g2_open') !== '1'): ?>
      <?php notice(['type' => 'warn', 'msg' => 'กลุ่ม 2 ยัง<b>ปิด</b>อยู่ — สมาชิกกลุ่ม 2 ยังเลือกรอบ/กรอกที่อยู่ไม่ได้ · สร้างรอบไว้ก่อนได้ แล้วเปิด "เปิดให้กลุ่ม 2 เลือกวัน/รอบ" ที่ <a href="/admin/settings.php">ตั้งค่า</a> เมื่อพระอาจารย์ประกาศ']); ?>
    <?php endif; ?>
    <?php if (setting('pickup_booking_open', '1') !== '1'): ?>
      <?php notice(['type' => 'warn', 'msg' => 'ตอนนี้<b>ปิด</b>การเลือกวัน/รอบของสมาชิกอยู่ (ตั้งค่า → วันรับพระ)']); ?>
    <?php endif; ?>

    <div class="kpi-grid">
      <div class="kpi"><div class="kpi-label">ที่นั่งรวม</div><div class="kpi-num"><?= number_format($cap) ?></div><div class="kpi-sub"><?= count($slots) ?> รอบ · <?= count($days) ?> วัน</div></div>
      <div class="kpi"><div class="kpi-label">จองแล้ว</div><div class="kpi-num gold"><?= number_format($booked) ?></div><div class="kpi-sub">เหลือ <?= number_format(max(0, $cap - $booked)) ?> ที่</div></div>
      <a class="kpi" href="/admin/checkin.php?unbooked=<?= $grp ?>"><div class="kpi-label">อนุมัติแล้ว ยังไม่เลือกรอบ</div><div class="kpi-num"><?= (int)$ap['unbooked'] ?></div><div class="kpi-sub">จาก <?= (int)$ap['total'] ?> คน (รับที่วัด) — ดูรายชื่อ</div></a>
      <div class="kpi"><div class="kpi-label">รับพระแล้ว</div><div class="kpi-num green"><?= number_format($received) ?></div><div class="kpi-sub">กลุ่ม <?= $grp ?> รับที่วัด</div></div>
    </div>

    <?php if ($days): ?>
    <form method="post" action="/admin/action.php" class="panel">
      <?= csrf_field() ?><input type="hidden" name="do" value="slots_update"><input type="hidden" name="back" value="<?= h($self) ?>">
      <div class="panel-head">
        <h2 class="panel-title">ตาราง วัน × รอบ — ยอดรับต่อรอบ</h2>
        <button class="btn-sm primary"><?= icon('check', 18) ?>บันทึกยอด</button>
      </div>
      <div class="table-wrap">
        <table class="slot-grid">
          <thead><tr><th>วัน</th><?php foreach (ROUND_LABEL as $rc => $lbl): ?><th><?= h($lbl) ?><br><small class="muted"><?= h(round_time($rc)) ?></small></th><?php endforeach; ?><th>รวม</th></tr></thead>
          <tbody>
          <?php foreach ($days as $date => $rounds):
              $byRound = array_column($rounds, null, 'round_code');
              $dCap = array_sum(array_column($rounds, 'capacity')); $dBook = array_sum(array_column($rounds, 'booked')); ?>
            <tr<?= $date === today() ? ' style="background:var(--gold-tint)"' : '' ?>>
              <td><b><?= h(thai_date_short($date)) ?></b><br><small class="muted">วัน<?= h(TH_DAYS[(int)date('w', strtotime($date))]) ?><?= $date === today() ? ' · วันนี้' : '' ?></small>
                <?php if ($dBook): ?><br><a class="small" href="/admin/signsheet.php?date=<?= h($date) ?>" target="_blank">พิมพ์ใบเซ็นรับ</a><?php endif; ?></td>
              <?php foreach (array_keys(ROUND_LABEL) as $rc): $s = $byRound[$rc] ?? null; ?>
                <td>
                <?php if ($s): $sid = (int)$s['id']; $full = (int)$s['booked'] >= (int)$s['capacity']; ?>
                  <div class="slot-cell">
                    <input type="number" name="cap[<?= $sid ?>]" min="<?= (int)$s['booked'] ?>" max="2000" value="<?= (int)$s['capacity'] ?>" aria-label="ยอดรับ <?= h(thai_date_short($date) . ' ' . ROUND_LABEL[$rc]) ?>">
                    <a href="/admin/checkin.php?slot=<?= $sid ?>"><small class="<?= $full ? 'slot-full' : '' ?>">จอง <?= (int)$s['booked'] ?><?= $full ? ' · เต็ม' : '' ?></small></a>
                    <label><input type="checkbox" name="open[<?= $sid ?>]" value="1" <?= (int)$s['is_open'] ? 'checked' : '' ?>>เปิดรอบ</label>
                  </div>
                <?php else: ?><span class="muted">—</span><?php endif; ?>
                </td>
              <?php endforeach; ?>
              <td><b><?= $dBook ?></b> / <?= $dCap ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <div class="panel-body"><div class="muted small">ยอดต้องไม่น้อยกว่าจำนวนที่จองแล้ว · ปิดรอบ = สมาชิกเลือกเพิ่มไม่ได้ (คนที่จองไว้แล้วยังอยู่) · กดตัวเลข "จอง" เพื่อดูรายชื่อ/เช็กอินรอบนั้น</div></div>
    </form>
    <?php endif; ?>

    <form method="post" action="/admin/action.php" class="panel">
      <?= csrf_field() ?><input type="hidden" name="do" value="slots_generate"><input type="hidden" name="group_no" value="<?= $grp ?>"><input type="hidden" name="back" value="<?= h($self) ?>">
      <div class="panel-head"><h2 class="panel-title"><?= $days ? 'เพิ่มวันรับพระ' : 'สร้างรอบรับพระ' ?> — กลุ่ม <?= $grp ?></h2></div>
      <div class="panel-body">
        <div class="btn-row">
          <label>ตั้งแต่ <input class="ctl" type="date" name="from" required value="<?= h($defFrom) ?>"></label>
          <label>ถึง <input class="ctl" type="date" name="to" value="<?= h($defTo) ?>"></label>
          <label>รอบละ <input class="ctl" type="number" name="capacity" min="1" max="2000" required value="<?= setting_int('default_round_capacity', 30) ?>" style="width:90px"> คน</label>
          <button class="btn-sm primary"><?= icon('plus', 18) ?>สร้างรอบ</button>
        </div>
        <div class="muted small">สร้างวันละ 3 รอบ (เช้า/บ่าย/ค่ำ) · วัน/รอบที่มีอยู่แล้วไม่ถูกแก้ · 1 วันเป็นของกลุ่มเดียว
          <?php if ($grp === 1): ?>· ค่าตั้งต้น = วันรับกลุ่ม 1 จากหน้าตั้งค่า (<?= h(thai_date_range(setting('pickup_start_g1'), setting('pickup_end_g1'))) ?>)<?php endif; ?></div>
        <?php $stock = stock_row(); if ($cap > 0 && $cap > (int)$stock['total']): ?>
          <div class="warn-text small">ที่นั่งรวม (<?= number_format($cap) ?>) มากกว่าจำนวนพระ (<?= number_format((int)$stock['total']) ?>) — ไม่เป็นไร เพราะเลือกรอบได้เฉพาะคนที่อนุมัติแล้ว (ตัดสต็อกแล้ว)</div>
        <?php endif; ?>
      </div>
    </form>
<?php admin_foot();
