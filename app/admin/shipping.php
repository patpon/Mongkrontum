<?php
// หลังบ้าน — จัดส่งทางไปรษณีย์ (กลุ่ม x.2 ที่อนุมัติแล้ว) + ค่าจัดส่ง (lib/shipfee.php)
//   แท็บ: ยังไม่กรอกที่อยู่ / รอชำระ / รอตรวจสลิป / เลยกำหนด / รอส่ง / ส่งแล้ว / คืนค่าส่ง
//   แท็บค่าส่งแสดงเมื่อเปิดเก็บค่าส่ง (หรือยังมีรายการค้าง) · พิมพ์ใบปะหน้า (?tab=ready&print=1) เฉพาะคนที่ชำระแล้ว/ยกเว้น/ไม่เก็บ
require dirname(__DIR__) . '/lib/core.php';
require dirname(__DIR__) . '/lib/admin.php';
require dirname(__DIR__) . '/lib/admin_layout.php';

require_admin();
$db  = db();
$on  = fee_on();
$TABS = ['noaddr', 'unpaid', 'slip', 'overdue', 'ready', 'shipped', 'refund'];
$tab = in_array($_GET['tab'] ?? '', $TABS, true) ? $_GET['tab'] : 'ready';
$print = $tab === 'ready' && isset($_GET['print']);

$ready = "d.recipient_name IS NOT NULL AND d.recipient_phone IS NOT NULL AND d.address IS NOT NULL AND d.postcode IS NOT NULL";
$open  = "d.fee_status IN ('unpaid','pending','rejected')";
$ship  = "a.group_code LIKE '_.2'";
$where = [
    'noaddr'  => "$ship AND a.status='approved' AND NOT ($ready)",
    'unpaid'  => "$ship AND a.status='approved' AND $ready AND " . ($on ? "d.fee_status IN ('unpaid','rejected') AND d.fee_due_date >= CURDATE()" : '0'),
    'slip'    => "$ship AND a.status='approved' AND $ready AND " . ($on ? "d.fee_status='pending'" : '0'),
    'overdue' => "$ship AND a.status='approved' AND $ready AND " . ($on ? "d.fee_status IN ('unpaid','rejected') AND d.fee_due_date < CURDATE()" : '0'),
    'ready'   => "$ship AND a.status='approved' AND $ready" . ($on ? " AND (d.fee_status IS NULL OR NOT ($open))" : ''),
    'shipped' => "$ship AND a.status='shipped'",
    'refund'  => FEE_REFUND_SQL,
];
$cnt = [];
foreach ($where as $k => $w) {
    $cnt[$k] = (int)$db->query("SELECT COUNT(*) FROM applications a LEFT JOIN deliveries d ON d.application_id=a.id WHERE $w")->fetchColumn();
}
$order = ['shipped' => 'a.received_at DESC', 'slip' => 'd.fee_slip_at', 'overdue' => 'd.fee_due_date, a.queue_no', 'unpaid' => 'd.fee_due_date, a.queue_no'][$tab] ?? 'a.queue_no';
$rows = $db->query("SELECT a.id, a.queue_no, a.group_code, a.status, a.received_at, a.amulet_no, a.admin_note, u.name_prefix, u.display_name, u.phone,
                           d.recipient_name, d.recipient_phone, d.address, d.postcode, d.carrier, d.tracking_no, d.shipped_at,
                           d.fee_amount, d.fee_status, d.fee_due_date, d.fee_slip_path, d.fee_slip_at, d.fee_method, d.fee_note, d.fee_paid_at,
                           d.refund_choice, d.refund_account
                      FROM applications a JOIN users u ON u.id=a.user_id
                      LEFT JOIN deliveries d ON d.application_id=a.id
                     WHERE {$where[$tab]}
                     ORDER BY $order LIMIT 1000")->fetchAll();

$self = '/admin/shipping.php?tab=' . $tab;
$hid  = fn(string $do, int $id) => csrf_field() . '<input type="hidden" name="do" value="' . $do . '"><input type="hidden" name="id" value="' . $id . '"><input type="hidden" name="back" value="' . h($self) . '">';
$fee  = fn(string $op, int $id) => $hid('fee', $id) . '<input type="hidden" name="op" value="' . $op . '">';
$badge = fn(?string $fs) => $fs ? '<span class="badge ' . ['unpaid' => 'badge-gold', 'pending' => 'badge-blue', 'paid' => 'badge-green',
    'rejected' => 'badge-red', 'waived' => 'badge-gray'][$fs] . '">' . h(FEE_STATUS[$fs]) . '</span>' : '';
$slipLink = fn(array $r) => $r['fee_slip_path'] ? '<a class="btn-sm" href="/media.php?k=shipfee&amp;id=' . (int)$r['id'] . '" data-viewer="'
    . (str_ends_with(strtolower($r['fee_slip_path']), '.pdf') ? 'pdf' : 'img') . '" data-viewer-title="สลิปค่าจัดส่ง คิว ' . queue_label($r['queue_no']) . '">'
    . icon('eye', 18) . 'ดูสลิป</a>' : '';
$feeTabs = $on || $cnt['unpaid'] || $cnt['slip'] || $cnt['overdue'] || $cnt['refund'];
$tabLink = fn(string $k, string $label) => '<a href="?tab=' . $k . '" class="' . ($tab === $k ? 'is-active' : '') . '">' . $label . ' <small>(' . $cnt[$k] . ')</small></a>';

admin_head('จัดส่ง', 'shipping');
?>
    <div class="admin-head">
      <div>
        <h1 class="admin-title">จัดส่งทางไปรษณีย์</h1>
        <div class="admin-sub">กลุ่มที่เลือกจัดส่ง (1.2 / 2.2) และอนุมัติแล้ว · ใส่เลขพัสดุ → ระบบแจ้งสมาชิกอัตโนมัติ
          · ค่าจัดส่ง: <?= $on ? '<b>เปิดเก็บ ' . h(fee_baht(setting_int('shipping_fee'))) . '</b> ชำระภายใน ' . fee_days() . ' วัน' : '<b>ปิด</b> (ส่งฟรี)' ?>
          — <a href="/admin/settings.php">ตั้งค่า</a></div>
      </div>
      <div class="tabs">
        <?= $tabLink('noaddr', 'ยังไม่กรอกที่อยู่') ?>
        <?php if ($feeTabs): ?>
          <?= $tabLink('unpaid', 'รอชำระ') ?>
          <?= $tabLink('slip', 'รอตรวจสลิป') ?>
          <?= $tabLink('overdue', 'เลยกำหนด') ?>
        <?php endif; ?>
        <?= $tabLink('ready', 'รอส่ง') ?>
        <?= $tabLink('shipped', 'ส่งแล้ว') ?>
        <?php if ($feeTabs): ?><?= $tabLink('refund', 'คืนค่าส่ง') ?><?php endif; ?>
      </div>
    </div>
    <?php notice(flash()); ?>

<?php if ($print): ?>
    <div class="btn-row no-print" style="margin-bottom:12px">
      <button type="button" class="btn-sm primary" onclick="window.print()"><?= icon('file', 18) ?>พิมพ์ใบปะหน้า (<?= count($rows) ?> ใบ)</button>
      <a class="btn-sm" href="?tab=ready">กลับ</a>
      <span class="muted small">A4 · 2 คอลัมน์ · ตัดตามเส้นประ<?= $on ? ' · เฉพาะคนที่ชำระค่าส่งแล้ว / ยกเว้น' : '' ?></span>
    </div>
    <div class="label-sheet">
      <?php foreach ($rows as $r): ?>
        <div class="label">
          <span class="q">คิว <?= queue_label($r['queue_no']) ?></span>
          <div class="to">ผู้รับ</div>
          <b><?= h($r['recipient_name']) ?></b><br>
          <?= nl2br(h($r['address'])) ?><br>
          <b><?= h($r['postcode']) ?></b> · โทร <?= h(format_phone($r['recipient_phone'])) ?>
        </div>
      <?php endforeach; ?>
    </div>

<?php else: ?>
    <section class="panel">
      <div class="panel-head">
        <h2 class="panel-title"><?= count($rows) ?> รายการ</h2>
        <?php if ($tab === 'ready' && $rows): ?><a class="btn-sm" href="?tab=ready&amp;print=1"><?= icon('file', 18) ?>พิมพ์ใบปะหน้าทั้งหมด</a><?php endif; ?>
      </div>
      <?php $hint = [
          'noaddr'  => 'สมาชิกกรอกที่อยู่เองได้ที่เมนู "บัตรคิว" (เมื่อเปิดให้เลือกวัน/รอบในตั้งค่า) · หรือกดชื่อเพื่อกรอกแทน',
          'unpaid'  => 'ยังไม่ส่งสลิป หรือสลิปไม่ถูกต้อง (ยังไม่เลยกำหนด) · โอนไม่สะดวก → ทีมงานกด "รับเงินสดแล้ว" แทนได้',
          'slip'    => 'พระอาจารย์ตรวจสลิปเอง — ดูสลิป แล้วกด "สลิปถูกต้อง" หรือใส่เหตุผล "สลิปไม่ถูกต้อง" (ระบบแจ้งสมาชิกอัตโนมัติ)',
          'overdue' => 'เลยกำหนดชำระแล้ว — ระบบไม่ตัดสิทธิ์เอง · พระอาจารย์ตัดสินใจ: รับเงินสด / ยกเว้น / กด "สละสิทธิ์" (คืนพระเข้าสต็อก)',
          'refund'  => 'ชำระค่าส่งแล้วแต่ไม่ได้ส่งทางไปรษณีย์ (สละสิทธิ์ / ย้ายมารับที่วัด ฯลฯ) — สมาชิกเลือก บริจาค หรือ ขอโอนคืน ที่บัตรคิว',
      ][$tab] ?? ''; ?>
      <?php if ($hint && ($rows || $tab !== 'noaddr')): ?><div class="panel-body"><div class="muted small"><?= h($hint) ?></div></div><?php endif; ?>
      <?php if (!$rows): ?><div class="empty">ไม่มีรายการ</div><?php else: ?>
      <div class="table-wrap"><table class="tbl">
        <thead><tr><th>คิว</th><th>สมาชิก</th><th><?= $tab === 'refund' ? 'สถานะ' : 'ที่อยู่จัดส่ง' ?></th>
          <?php if ($feeTabs): ?><th>ค่าส่ง</th><?php endif; ?>
          <th style="text-align:right"><?= $tab === 'shipped' ? 'เลขพัสดุ' : 'ดำเนินการ' ?></th></tr></thead>
        <tbody>
        <?php foreach ($rows as $r): $id = (int)$r['id']; ?>
          <tr>
            <td class="q"><b><?= queue_label($r['queue_no']) ?></b></td>
            <td class="who"><a href="/admin/member.php?id=<?= $id ?>#pickup"><?= h(full_name($r)) ?></a><small><?= h(format_phone($r['phone'])) ?> · <?= h(group_short($r['group_code'])) ?></small></td>
            <td style="max-width:340px">
              <?php if ($tab === 'refund'): ?>
                <?= status_badge($r['status']) ?><?php if ($r['admin_note'] && $r['status'] !== 'approved'): ?><br><span class="small"><?= h($r['admin_note']) ?></span><?php endif; ?>
              <?php elseif ($r['address']): ?><b><?= h($r['recipient_name']) ?></b> · <?= h(format_phone((string)$r['recipient_phone'])) ?><br><span class="small"><?= nl2br(h($r['address'])) ?> <?= h($r['postcode']) ?></span>
              <?php else: ?><span class="warn-text">ยังไม่กรอก</span><?php endif; ?></td>
            <?php if ($feeTabs): ?>
            <td style="white-space:nowrap">
              <?= $badge($r['fee_status']) ?>
              <?php if ($r['fee_amount'] !== null && $r['fee_status'] !== 'waived'): ?><br><b><?= h(fee_baht($r['fee_amount'])) ?></b><?php endif; ?>
              <?php if (in_array($r['fee_status'], ['unpaid', 'rejected'], true) && $r['fee_due_date']): ?><br><small class="<?= $r['fee_due_date'] < today() ? 'warn-text' : 'muted' ?>">ภายใน <?= h(thai_date_short($r['fee_due_date'])) ?></small><?php endif; ?>
              <?php if ($r['fee_status'] === 'pending'): ?><br><small class="muted">ส่งสลิป <?= h(thai_date_short(substr((string)$r['fee_slip_at'], 0, 10))) ?></small><?php endif; ?>
              <?php if ($r['fee_status'] === 'paid'): ?><br><small class="muted"><?= $r['fee_method'] === 'cash' ? 'เงินสด' : 'สลิป' ?> · <?= h(thai_date_short(substr((string)$r['fee_paid_at'], 0, 10))) ?></small><?php endif; ?>
              <?php if ($r['fee_status'] === 'rejected' && $r['fee_note']): ?><br><small class="warn-text"><?= h($r['fee_note']) ?></small><?php endif; ?>
            </td>
            <?php endif; ?>
            <td>
              <?php if ($tab === 'ready'): ?>
                <form method="post" action="/admin/action.php" class="btn-row end"><?= $hid('mark_done', $id) ?>
                  <?= amulet_field('am' . $id, true) ?>
                  <input class="ctl" name="carrier" list="carriers" placeholder="ขนส่ง" maxlength="40" style="width:120px" aria-label="ขนส่ง">
                  <input class="ctl" name="tracking_no" required placeholder="เลขพัสดุ" maxlength="60" style="width:170px" aria-label="เลขพัสดุ คิว <?= queue_label($r['queue_no']) ?>">
                  <button class="btn-sm green">ส่งแล้ว</button>
                </form>
              <?php elseif ($tab === 'shipped'): ?>
                <div style="text-align:right"><?php if ($r['amulet_no']): ?>โค้ดองค์พระ <span class="amulet-code"><?= amulet_label($r['amulet_no']) ?></span><br><?php endif; ?><b class="tracking"><?= h($r['tracking_no']) ?></b><br><small class="muted"><?= h($r['carrier'] ?: '') ?> · <?= h(thai_date_short(substr((string)$r['shipped_at'], 0, 10))) ?></small></div>
              <?php elseif ($tab === 'slip'): ?>
                <div class="fee-cell">
                  <div class="btn-row"><?= $slipLink($r) ?>
                    <form method="post" action="/admin/action.php"><?= $fee('slip_ok', $id) ?><button class="btn-sm green" data-confirm="สลิปถูกต้อง ยอด <?= h(fee_baht($r['fee_amount'])) ?>?">สลิปถูกต้อง</button></form></div>
                  <form method="post" action="/admin/action.php" class="btn-row"><?= $fee('slip_bad', $id) ?>
                    <input class="ctl" name="note" required maxlength="255" placeholder="เหตุผล (สมาชิกเห็น)" aria-label="เหตุผลสลิปไม่ถูกต้อง คิว <?= queue_label($r['queue_no']) ?>">
                    <button class="btn-sm danger">สลิปไม่ถูกต้อง</button></form>
                </div>
              <?php elseif ($tab === 'unpaid' || $tab === 'overdue'): ?>
                <div class="fee-cell">
                  <div class="btn-row">
                    <form method="post" action="/admin/action.php"><?= $fee('cash', $id) ?><button class="btn-sm green" data-confirm="บันทึกว่ารับเงินสดค่าจัดส่ง <?= h(fee_baht($r['fee_amount'])) ?> แล้ว?">รับเงินสดแล้ว</button></form>
                    <form method="post" action="/admin/action.php"><?= $fee('waive', $id) ?><button class="btn-sm" data-confirm="ยกเว้นค่าจัดส่งให้คนนี้?">ยกเว้นค่าส่ง</button></form>
                  </div>
                  <?php if ($tab === 'overdue'): ?>
                    <form method="post" action="/admin/action.php" class="btn-row"><?= $hid('withdraw', $id) ?>
                      <input class="ctl" name="reason" required maxlength="300" value="ไม่ได้ชำระค่าจัดส่งภายในกำหนด" aria-label="เหตุผลสละสิทธิ์">
                      <button class="btn-sm danger" data-confirm="บันทึกสละสิทธิ์? คืนพระเข้าสต็อก 1 องค์ และแจ้งสมาชิก">สละสิทธิ์</button></form>
                  <?php endif; ?>
                </div>
              <?php elseif ($tab === 'refund'): ?>
                <div class="fee-cell">
                  <?php if ($r['refund_choice'] === 'refund'): ?>
                    <div class="small" style="max-width:260px"><b>ขอโอนคืน:</b> <?= nl2br(h((string)$r['refund_account'])) ?></div>
                    <form method="post" action="/admin/action.php" class="btn-row"><?= $fee('refund_done', $id) ?>
                      <input class="ctl" name="note" maxlength="255" placeholder="หมายเหตุ (ไม่บังคับ)" aria-label="หมายเหตุโอนคืน">
                      <button class="btn-sm green" data-confirm="บันทึกว่าโอนคืน <?= h(fee_baht($r['fee_amount'])) ?> แล้ว? (แจ้งสมาชิก)">โอนคืนแล้ว</button></form>
                  <?php else: ?>
                    <span class="muted small">รอสมาชิกเลือก บริจาค / ขอโอนคืน · บันทึกแทนได้:</span>
                    <div class="btn-row">
                      <form method="post" action="/admin/action.php"><?= $fee('refund_donate', $id) ?><button class="btn-sm" data-confirm="บันทึกว่าสมาชิกบริจาคค่าจัดส่ง?">บริจาค</button></form>
                      <form method="post" action="/admin/action.php"><?= $fee('refund_done', $id) ?><button class="btn-sm green" data-confirm="บันทึกว่าโอนคืน <?= h(fee_baht($r['fee_amount'])) ?> แล้ว?">โอนคืนแล้ว</button></form>
                    </div>
                  <?php endif; ?>
                </div>
              <?php else: ?>
                <div class="btn-row end"><a class="btn-sm" href="/admin/member.php?id=<?= $id ?>#pickup">กรอกแทน</a></div>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table></div>
      <datalist id="carriers"><option value="ไปรษณีย์ไทย"><option value="Kerry"><option value="Flash"><option value="J&amp;T"></datalist>
      <?php endif; ?>
    </section>
<?php endif; ?>
<?php admin_foot();
