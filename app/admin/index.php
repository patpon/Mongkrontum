<?php
// หลังบ้าน — ภาพรวม
require dirname(__DIR__) . '/lib/core.php';
require dirname(__DIR__) . '/lib/admin.php';
require dirname(__DIR__) . '/lib/admin_layout.php';

require_admin();
$db = db();

$stock  = stock_row();
$total  = (int)$stock['total'];
$alloc  = (int)$stock['allocated'];
$remain = max(0, $total - $alloc);

$counts = $db->query('SELECT status, COUNT(*) FROM applications GROUP BY status')->fetchAll(PDO::FETCH_KEY_PAIR);
$c = fn(string $k) => (int)($counts[$k] ?? 0);
$all = array_sum(array_map('intval', $counts));

// แยกกลุ่ม × สถานะ
$byGroup = [];
foreach ($db->query('SELECT LEFT(group_code,1) g, status, COUNT(*) n FROM applications GROUP BY g, status') as $r) {
    $byGroup[$r['g']][$r['status']] = (int)$r['n'];
}
// กลุ่ม 1 ยังไม่มีสลิป/ยังไม่รับรอง
$g1NoSlip = (int)$db->query("SELECT COUNT(*) FROM applications a
    WHERE a.group_code LIKE '1.%' AND a.verify_method IS NULL
      AND NOT EXISTS (SELECT 1 FROM evidence e WHERE e.application_id=a.id)
      AND a.status NOT IN ('rejected','withdrawn')")->fetchColumn();
$newToday = (int)$db->query('SELECT COUNT(*) FROM applications WHERE DATE(created_at)=CURDATE()')->fetchColumn();
$regOpen  = setting('registration_open', '1') === '1';
$reg      = registration_state();

admin_head('ภาพรวม', 'overview');
?>
    <div class="admin-head">
      <div>
        <h1 class="admin-title">ภาพรวม</h1>
        <div class="admin-sub">รับพระกลุ่ม 1: <?= h(thai_date_range(setting('pickup_start_g1'), setting('pickup_end_g1'))) ?>
          · กลุ่ม 2: <?= setting('pickup_start_g2') ? h(thai_date_short(setting('pickup_start_g2'))) : 'รอประกาศ' ?></div>
      </div>
      <form method="post" action="/admin/action.php" class="switch">
        <?= csrf_field() ?><input type="hidden" name="do" value="toggle_registration"><input type="hidden" name="back" value="/admin/">
        <div><b>รับสมัครใหม่</b><small><?= $regOpen ? 'เปิดอยู่' : 'ปิดอยู่' ?> · คนเดิมบันทึกต่อได้เสมอ</small></div>
        <button type="submit" class="toggle<?= $regOpen ? ' on' : '' ?>" aria-label="เปิด/ปิดรับสมัคร" aria-pressed="<?= $regOpen ? 'true' : 'false' ?>"
                data-confirm="<?= $regOpen ? 'ปิดรับสมัครใหม่? (คนที่สมัครแล้วยังบันทึกต่อได้)' : 'เปิดรับสมัครใหม่?' ?>"><span></span></button>
      </form>
    </div>

    <?php notice(flash()); ?>

    <div class="kpi-grid">
      <div class="kpi dark">
        <div class="kpi-label">พระคงเหลือ</div>
        <div style="display:flex; align-items:baseline; gap:6px"><div class="kpi-num"><?= number_format($remain) ?></div><div class="kpi-sub">/ <?= number_format($total) ?></div></div>
        <div class="bar"><div style="width: <?= $total ? round($remain / $total * 100) : 0 ?>%"></div></div>
        <div class="kpi-sub">หน้าแรกแสดง: <?= h($reg['label']) ?></div>
      </div>
      <a class="kpi" href="/admin/members.php?status=approved">
        <div class="kpi-label">อนุมัติแล้ว (มีคิว)</div>
        <div class="kpi-num"><?= number_format($c('approved') + $c('received') + $c('shipped')) ?></div>
        <div class="kpi-sub">รับแล้ว <?= $c('received') ?> · ส่งแล้ว <?= $c('shipped') ?></div>
      </a>
      <a class="kpi" href="/admin/review.php">
        <div class="kpi-label">รอตรวจ</div>
        <div class="kpi-num gold"><?= number_format($c('pending_review')) ?></div>
        <div class="kpi-sub">ครบเงื่อนไข ส่งขอรับแล้ว</div>
      </a>
      <a class="kpi" href="/admin/members.php?status=completed">
        <div class="kpi-label">ครบแล้ว ยังไม่ส่งขอรับ</div>
        <div class="kpi-num green"><?= number_format($c('completed')) ?></div>
        <div class="kpi-sub"><?= setting('submit_open', '1') === '1' ? 'ปุ่มส่งขอรับพระ เปิดอยู่' : 'ปุ่มส่งขอรับพระ ปิดอยู่' ?></div>
      </a>
      <a class="kpi" href="/admin/members.php?status=practicing">
        <div class="kpi-label">กำลังปฏิบัติ</div>
        <div class="kpi-num"><?= number_format($c('practicing')) ?></div>
        <div class="kpi-sub">ลงทะเบียนทั้งหมด <?= number_format($all) ?> คน · วันนี้ +<?= $newToday ?></div>
      </a>
    </div>

    <section class="panel">
      <div class="panel-head"><h2 class="panel-title">แยกตามกลุ่ม</h2></div>
      <div class="table-wrap">
        <table class="tbl" style="min-width:640px">
          <thead><tr><th>กลุ่ม</th>
            <?php foreach (['practicing', 'completed', 'pending_review', 'approved', 'rejected', 'out_of_stock'] as $s): ?>
              <th class="num"><?= h(APP_STATUS[$s]) ?></th>
            <?php endforeach; ?><th class="num">รวม</th></tr></thead>
          <tbody>
          <?php foreach (['1' => 'กลุ่ม 1 ศิษย์พระต้นธาตุ', '2' => 'กลุ่ม 2 ผู้มาใหม่'] as $g => $lbl): $row = $byGroup[$g] ?? []; ?>
            <tr><td><span class="grp g<?= $g ?>"><?= h($lbl) ?></span></td>
              <?php foreach (['practicing', 'completed', 'pending_review', 'approved', 'rejected', 'out_of_stock'] as $s): ?>
                <td class="num"><a href="/admin/members.php?status=<?= $s ?>&amp;group=<?= $g ?>"><?= number_format($row[$s] ?? 0) ?></a></td>
              <?php endforeach; ?>
              <td class="num"><b><?= number_format(array_sum($row)) ?></b></td></tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </section>

    <?php if ($g1NoSlip): ?>
      <?php notice(['type' => 'warn', 'msg' => "กลุ่ม 1 ยังไม่แนบสลิป / ยังไม่ได้หลวงพี่รับรอง <b>$g1NoSlip</b> คน — "
            . '<a href="/admin/members.php?group=1&amp;noslip=1">ดูรายชื่อ</a> (อนุมัติไม่ได้จนกว่าจะมีสลิปหรือหลวงพี่รับรอง)']); ?>
    <?php endif; ?>

    <?php if ($remain === 0 && $c('pending_review') > 0): ?>
      <section class="panel"><div class="panel-body">
        <b>พระหมดแล้ว แต่ยังมีคนรอตรวจ <?= $c('pending_review') ?> คน</b>
        <form method="post" action="/admin/action.php"><?= csrf_field() ?>
          <input type="hidden" name="do" value="out_of_stock_bulk"><input type="hidden" name="back" value="/admin/">
          <button class="btn-sm danger" data-confirm="เปลี่ยนสถานะทุกคนที่รอตรวจเป็น &quot;พระหมด&quot; และส่งข้อความจากพระอาจารย์ถึงทุกคน?">แจ้ง "พระหมด" ถึงทุกคนที่รอตรวจ</button>
        </form>
      </div></section>
    <?php endif; ?>

    <section class="panel">
      <div class="panel-head"><h2 class="panel-title">จำนวนพระทั้งหมด</h2></div>
      <form method="post" action="/admin/action.php" class="panel-body">
        <?= csrf_field() ?><input type="hidden" name="do" value="stock_total"><input type="hidden" name="back" value="/admin/">
        <div class="btn-row">
          <input class="ctl" type="number" name="total" min="<?= $alloc ?>" value="<?= $total ?>" style="width:140px" aria-label="จำนวนพระทั้งหมด">
          <span class="muted">องค์ · อนุมัติแล้ว <?= number_format($alloc) ?> · ส่งมอบแล้ว <?= number_format((int)$stock['delivered']) ?></span>
          <button class="btn-sm" data-confirm="ยืนยันเปลี่ยนจำนวนพระทั้งหมด?">บันทึก</button>
        </div>
      </form>
    </section>
<?php admin_foot();
