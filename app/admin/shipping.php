<?php
// หลังบ้าน — จัดส่งทางไปรษณีย์ (กลุ่ม x.2 ที่อนุมัติแล้ว)
//   แท็บ: ยังไม่กรอกที่อยู่ / รอส่ง / ส่งแล้ว · พิมพ์ใบปะหน้า (?tab=ready&print=1) · ใส่เลขพัสดุ → "ส่งแล้ว"
require dirname(__DIR__) . '/lib/core.php';
require dirname(__DIR__) . '/lib/admin.php';
require dirname(__DIR__) . '/lib/admin_layout.php';

require_admin();
$db  = db();
$tab = in_array($_GET['tab'] ?? '', ['noaddr', 'ready', 'shipped'], true) ? $_GET['tab'] : 'ready';
$print = $tab === 'ready' && isset($_GET['print']);

$ready = "d.recipient_name IS NOT NULL AND d.recipient_phone IS NOT NULL AND d.address IS NOT NULL AND d.postcode IS NOT NULL";
$where = [
    'noaddr'  => "a.status='approved' AND NOT ($ready)",
    'ready'   => "a.status='approved' AND $ready",
    'shipped' => "a.status='shipped'",
];
$cnt = [];
foreach ($where as $k => $w) {
    $cnt[$k] = (int)$db->query("SELECT COUNT(*) FROM applications a LEFT JOIN deliveries d ON d.application_id=a.id
                                 WHERE a.group_code LIKE '_.2' AND ($w)")->fetchColumn();
}
$rows = $db->query("SELECT a.id, a.queue_no, a.group_code, a.status, a.received_at, a.amulet_no, u.name_prefix, u.display_name, u.phone,
                           d.recipient_name, d.recipient_phone, d.address, d.postcode, d.carrier, d.tracking_no, d.shipped_at
                      FROM applications a JOIN users u ON u.id=a.user_id
                      LEFT JOIN deliveries d ON d.application_id=a.id
                     WHERE a.group_code LIKE '_.2' AND ({$where[$tab]})
                     ORDER BY " . ($tab === 'shipped' ? 'a.received_at DESC' : 'a.queue_no') . ' LIMIT 1000')->fetchAll();

$self = '/admin/shipping.php?tab=' . $tab;
$hid  = fn(string $do, int $id) => csrf_field() . '<input type="hidden" name="do" value="' . $do . '"><input type="hidden" name="id" value="' . $id . '"><input type="hidden" name="back" value="' . h($self) . '">';

admin_head('จัดส่ง', 'shipping');
?>
    <div class="admin-head">
      <div>
        <h1 class="admin-title">จัดส่งทางไปรษณีย์</h1>
        <div class="admin-sub">กลุ่มที่เลือกจัดส่ง (1.2 / 2.2) และอนุมัติแล้ว · ใส่เลขพัสดุ → ระบบแจ้งสมาชิกอัตโนมัติ</div>
      </div>
      <div class="tabs">
        <a href="?tab=noaddr" class="<?= $tab === 'noaddr' ? 'is-active' : '' ?>">ยังไม่กรอกที่อยู่ <small>(<?= $cnt['noaddr'] ?>)</small></a>
        <a href="?tab=ready" class="<?= $tab === 'ready' ? 'is-active' : '' ?>">รอส่ง <small>(<?= $cnt['ready'] ?>)</small></a>
        <a href="?tab=shipped" class="<?= $tab === 'shipped' ? 'is-active' : '' ?>">ส่งแล้ว <small>(<?= $cnt['shipped'] ?>)</small></a>
      </div>
    </div>
    <?php notice(flash()); ?>

<?php if ($print): ?>
    <div class="btn-row no-print" style="margin-bottom:12px">
      <button type="button" class="btn-sm primary" onclick="window.print()"><?= icon('file', 18) ?>พิมพ์ใบปะหน้า (<?= count($rows) ?> ใบ)</button>
      <a class="btn-sm" href="?tab=ready">กลับ</a>
      <span class="muted small">A4 · 2 คอลัมน์ · ตัดตามเส้นประ</span>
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
      <?php if ($tab === 'noaddr' && $rows): ?>
        <div class="panel-body"><div class="muted small">สมาชิกกรอกที่อยู่เองได้ที่เมนู "บัตรคิว" (เมื่อเปิดให้เลือกวัน/รอบในตั้งค่า) · หรือกดชื่อเพื่อกรอกแทน</div></div>
      <?php endif; ?>
      <?php if (!$rows): ?><div class="empty">ไม่มีรายการ</div><?php else: ?>
      <div class="table-wrap"><table class="tbl">
        <thead><tr><th>คิว</th><th>สมาชิก</th><th>ที่อยู่จัดส่ง</th><th style="text-align:right"><?= $tab === 'shipped' ? 'เลขพัสดุ' : 'ดำเนินการ' ?></th></tr></thead>
        <tbody>
        <?php foreach ($rows as $r): ?>
          <tr>
            <td class="q"><b><?= queue_label($r['queue_no']) ?></b></td>
            <td class="who"><a href="/admin/member.php?id=<?= (int)$r['id'] ?>#pickup"><?= h(full_name($r)) ?></a><small><?= h(format_phone($r['phone'])) ?> · <?= h(group_short($r['group_code'])) ?></small></td>
            <td style="max-width:360px"><?php if ($r['address']): ?><b><?= h($r['recipient_name']) ?></b> · <?= h(format_phone((string)$r['recipient_phone'])) ?><br><span class="small"><?= nl2br(h($r['address'])) ?> <?= h($r['postcode']) ?></span>
              <?php else: ?><span class="warn-text">ยังไม่กรอก</span><?php endif; ?></td>
            <td>
              <?php if ($tab === 'ready'): ?>
                <form method="post" action="/admin/action.php" class="btn-row end"><?= $hid('mark_done', (int)$r['id']) ?>
                  <?= amulet_field('am' . (int)$r['id'], true) ?>
                  <input class="ctl" name="carrier" list="carriers" placeholder="ขนส่ง" maxlength="40" style="width:120px" aria-label="ขนส่ง">
                  <input class="ctl" name="tracking_no" required placeholder="เลขพัสดุ" maxlength="60" style="width:170px" aria-label="เลขพัสดุ คิว <?= queue_label($r['queue_no']) ?>">
                  <button class="btn-sm green">ส่งแล้ว</button>
                </form>
              <?php elseif ($tab === 'shipped'): ?>
                <div style="text-align:right"><?php if ($r['amulet_no']): ?>โค้ดองค์พระ <span class="amulet-code"><?= amulet_label($r['amulet_no']) ?></span><br><?php endif; ?><b class="tracking"><?= h($r['tracking_no']) ?></b><br><small class="muted"><?= h($r['carrier'] ?: '') ?> · <?= h(thai_date_short(substr((string)$r['shipped_at'], 0, 10))) ?></small></div>
              <?php else: ?>
                <div class="btn-row end"><a class="btn-sm" href="/admin/member.php?id=<?= (int)$r['id'] ?>#pickup">กรอกแทน</a></div>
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
