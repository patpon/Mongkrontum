<?php
// หลังบ้าน — รายการรอตรวจ (ส่งขอรับพระแล้ว) · เรียงตามค่าตั้ง queue_order
require dirname(__DIR__) . '/lib/core.php';
require dirname(__DIR__) . '/lib/admin.php';
require dirname(__DIR__) . '/lib/admin_layout.php';

require_admin();
$db = db();

$group = in_array($_GET['group'] ?? '', ['1', '2'], true) ? $_GET['group'] : '';
$q     = trim((string)($_GET['q'] ?? ''));

$where = ["a.status = 'pending_review'"];
$args  = [];
if ($group) { $where[] = 'a.group_code LIKE ?'; $args[] = $group . '.%'; }
if ($q !== '') {
    $digits = preg_replace('/\D+/', '', $q);
    $where[] = '(u.display_name LIKE ? OR u.nickname LIKE ?' . ($digits !== '' ? ' OR u.phone LIKE ?' : '') . ')';
    array_push($args, "%$q%", "%$q%");
    if ($digits !== '') $args[] = "%$digits%";
}
$st = $db->prepare('SELECT a.*, u.name_prefix, u.display_name, u.nickname, u.phone, u.province,
                           (SELECT COUNT(*) FROM evidence e WHERE e.application_id = a.id) AS ev
                      FROM applications a JOIN users u ON u.id = a.user_id
                     WHERE ' . implode(' AND ', $where) . '
                     ORDER BY ' . queue_order_sql() . ' LIMIT 300');
$st->execute($args);
$rows = $st->fetchAll();
// เกณฑ์ใหม่ 9 ธ.ค. 69 (นักบวชบันทึก 30 วัน) — ใบที่ยังไม่ครบจริง ย้ายกลับไปกำลังปฏิบัติ + แจ้งสมาชิก
$reverted = 0;
$rows = array_values(array_filter(array_map('recheck_completion', $rows), function ($r) use (&$reverted) {
    if ($r['status'] === 'pending_review') return true;
    $reverted++;
    return false;
}));

// นับต่อกลุ่ม (สำหรับแท็บ + ปุ่มอนุมัติทั้งหมด)
$cnt = $db->query("SELECT LEFT(group_code,1) g, COUNT(*) n,
                          SUM(group_code LIKE '1.%' AND verify_method IS NULL
                              AND NOT EXISTS (SELECT 1 FROM evidence e WHERE e.application_id=applications.id)) AS blocked
                     FROM applications WHERE status='pending_review' GROUP BY g")->fetchAll(PDO::FETCH_UNIQUE);
$n = fn($g) => (int)($cnt[$g]['n'] ?? 0);
$stock  = stock_row();
$remain = max(0, (int)$stock['total'] - (int)$stock['allocated']);
$orderLabel = setting('queue_order', 'submitted_at') === 'completed_at' ? 'ปฏิบัติครบก่อน' : 'ส่งขอรับก่อน';
$self = '/admin/review.php' . ($group || $q !== '' ? '?' . http_build_query(array_filter(['group' => $group, 'q' => $q])) : '');

admin_head('รอตรวจ', 'review');
?>
    <div class="admin-head">
      <div>
        <h1 class="admin-title">รายการรอตรวจ</h1>
        <div class="admin-sub">เรียงตาม <b><?= h($orderLabel) ?></b> (เปลี่ยนได้ที่ตั้งค่า) · พระคงเหลือ <b><?= number_format($remain) ?></b> องค์</div>
      </div>
      <div class="tabs">
        <a href="/admin/review.php" class="<?= $group === '' ? 'is-active' : '' ?>">ทั้งหมด <small>(<?= $n('1') + $n('2') ?>)</small></a>
        <a href="/admin/review.php?group=1" class="<?= $group === '1' ? 'is-active' : '' ?>">กลุ่ม 1 <small>(<?= $n('1') ?>)</small></a>
        <a href="/admin/review.php?group=2" class="<?= $group === '2' ? 'is-active' : '' ?>">กลุ่ม 2 <small>(<?= $n('2') ?>)</small></a>
      </div>
    </div>

    <?php notice(flash()); ?>
    <?php if ($reverted) notice(['type' => 'warn', 'msg' => $reverted . ' ใบยังไม่ครบตามเกณฑ์ใหม่ (นักบวชบันทึกทาน/ภาวนาให้ครบ ' . REQ_DAYS . ' วัน) — ย้ายกลับเป็น "กำลังปฏิบัติ" และแจ้งสมาชิกแล้ว']); ?>

    <?php if ($group && $n($group) > 0): $blocked = (int)($cnt[$group]['blocked'] ?? 0); $can = min($remain, $n($group) - $blocked); ?>
      <form method="post" action="/admin/action.php" class="panel"><div class="panel-body" style="flex-direction:row; flex-wrap:wrap; align-items:center; justify-content:space-between">
        <?= csrf_field() ?><input type="hidden" name="do" value="approve_bulk"><input type="hidden" name="group" value="<?= $group ?>">
        <input type="hidden" name="back" value="<?= h($self) ?>">
        <div>
          <b>อนุมัติทั้งหมดที่ไม่เกินยอด — กลุ่ม <?= $group ?></b>
          <div class="muted small">ให้เลขคิวตามลำดับ "<?= h($orderLabel) ?>" ได้ประมาณ <b><?= $can ?></b> คน
            <?php if ($blocked): ?>· ข้าม <?= $blocked ?> คนที่ยังไม่มีสลิป/ไม่ได้รับรอง<?php endif; ?>
            <?php if ($group === '2' && setting('pickup_g2_open') !== '1'): ?><br><span class="warn-text">กลุ่ม 2 ได้รับเมื่อมียอดเหลือจากกลุ่ม 1 — ตรวจให้แน่ใจก่อนอนุมัติ</span><?php endif; ?>
          </div>
        </div>
        <button class="btn-sm primary" <?= $can <= 0 ? 'disabled' : '' ?>
                data-confirm="อนุมัติกลุ่ม <?= $group ?> ประมาณ <?= $can ?> คน และให้เลขคิวตามลำดับ? (ยกเลิกทีละคนได้ภายหลัง)">อนุมัติ <?= $can ?> คน</button>
      </div></form>
    <?php endif; ?>

    <section class="panel">
      <div class="panel-head">
        <h2 class="panel-title"><?= count($rows) ?> รายการ</h2>
        <form method="get" class="toolbar">
          <?php if ($group): ?><input type="hidden" name="group" value="<?= $group ?>"><?php endif; ?>
          <label for="q" hidden>ค้นหา</label>
          <input id="q" type="search" name="q" value="<?= h($q) ?>" placeholder="ค้นหาชื่อ / เบอร์โทร">
          <button class="btn-sm"><?= icon('search', 18) ?>ค้นหา</button>
          <a class="btn-sm" href="/admin/export.php?status=pending_review<?= $group ? '&amp;group=' . $group : '' ?>"><?= icon('download', 18) ?>Export Excel</a>
        </form>
      </div>
      <?php if (!$rows): ?>
        <div class="empty">ไม่มีรายการรอตรวจ<?= $q !== '' ? ' ที่ตรงกับ "' . h($q) . '"' : '' ?></div>
      <?php else: ?>
      <div class="table-wrap">
        <table class="tbl">
          <thead><tr><th>#</th><th>ผู้สมัคร</th><th>กลุ่ม</th><th>ทาน / ศีล / ภาวนา</th><th>ใช้เวลา</th><th>ส่งขอรับ</th><th>หลักฐาน</th><th style="text-align:right">ดำเนินการ</th></tr></thead>
          <tbody>
          <?php foreach ($rows as $i => $r):
              $p = calc_progress($r, false);
              $isG1 = $r['group_code'][0] === '1';
              $blocked = $isG1 && !$r['verify_method'] && !(int)$r['ev']; ?>
            <tr>
              <td class="muted"><?= $i + 1 ?></td>
              <td class="who"><a href="/admin/member.php?id=<?= (int)$r['id'] ?>"><?= h(full_name($r)) ?></a>
                <small><?= h(mask_phone($r['phone'])) ?><?= $r['province'] ? ' · ' . h($r['province']) : '' ?><?= $r['nickname'] ? ' · ' . h($r['nickname']) : '' ?></small></td>
              <td><?= group_badge($r['group_code']) ?></td>
              <td class="<?= !empty($p['all']) ? 'ok-text' : 'warn-text' ?>">ครบ <?= (int)($p['done'] ?? 0) ?>/<?= (int)($p['total'] ?? 3) ?><?= !empty($p['sila_exempt']) ? ' <small class="muted">(ยกเว้นศีล)</small>' : '' ?></td>
              <td><?= $r['days_used'] ? (int)$r['days_used'] . ' วัน' : '-' ?></td>
              <td><?= h(thai_date_short(substr((string)$r['submitted_at'], 0, 10))) ?></td>
              <td>
                <?php if (!$isG1): ?><span class="muted">—</span>
                <?php elseif ($r['verify_method'] === 'monk'): ?><span class="ok-text">หลวงพี่รับรอง</span>
                <?php elseif ($r['verify_method'] === 'slip'): ?><a class="ok-text" href="/admin/member.php?id=<?= (int)$r['id'] ?>#evidence">สลิปถูกต้อง</a>
                <?php elseif ((int)$r['ev']): ?><a href="/admin/member.php?id=<?= (int)$r['id'] ?>#evidence">สลิป <?= (int)$r['ev'] ?> รูป</a>
                <?php else: ?><span class="warn-text">ยังไม่มีสลิป</span><?php endif; ?>
              </td>
              <td>
                <div class="btn-row end">
                  <a class="btn-sm" href="/admin/member.php?id=<?= (int)$r['id'] ?>#reject">ไม่ผ่าน</a>
                  <?php if ($blocked): ?>
                    <form method="post" action="/admin/action.php"><?= csrf_field() ?>
                      <input type="hidden" name="do" value="monk_verify"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="back" value="<?= h($self) ?>">
                      <button class="btn-sm" data-confirm="บันทึกว่าหลวงพี่รับรอง <?= h(full_name($r)) ?> (ไม่ต้องใช้สลิป)?">หลวงพี่รับรอง</button>
                    </form>
                  <?php endif; ?>
                  <form method="post" action="/admin/action.php"><?= csrf_field() ?>
                    <input type="hidden" name="do" value="approve"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="back" value="<?= h($self) ?>">
                    <button class="btn-sm primary" <?= $blocked || $remain <= 0 ? 'disabled' : '' ?>>อนุมัติ + ให้คิว</button>
                  </form>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?php endif; ?>
    </section>
<?php admin_foot();
