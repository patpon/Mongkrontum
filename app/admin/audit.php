<?php
// หลังบ้าน — ประวัติการทำงานของ Admin (audit_logs) 200 รายการล่าสุด
require dirname(__DIR__) . '/lib/core.php';
require dirname(__DIR__) . '/lib/admin.php';
require dirname(__DIR__) . '/lib/admin_layout.php';

require_admin();
$rows = db()->query('SELECT l.*, u.display_name AS admin_name,
                            tu.name_prefix, tu.display_name AS target_name
                       FROM audit_logs l
                       LEFT JOIN users u ON u.id = l.admin_id
                       LEFT JOIN applications ta ON ta.id = l.target_id
                            AND l.action NOT IN (\'announce_create\',\'announce_update\')
                       LEFT JOIN users tu ON tu.id = ta.user_id
                      ORDER BY l.id DESC LIMIT 200')->fetchAll();

admin_head('ประวัติการทำงาน', 'audit');
?>
    <div class="admin-head"><div><h1 class="admin-title">ประวัติการทำงาน</h1>
      <div class="admin-sub">ใครทำอะไรเมื่อไร · 200 รายการล่าสุด</div></div></div>

    <section class="panel">
      <?php if (!$rows): ?><div class="empty">ยังไม่มี</div><?php else: ?>
      <div class="table-wrap">
        <table class="tbl" style="min-width:720px">
          <thead><tr><th>เวลา</th><th>ผู้ทำ</th><th>การกระทำ</th><th>สมาชิก</th><th>รายละเอียด</th></tr></thead>
          <tbody>
          <?php foreach ($rows as $r): ?>
            <tr>
              <td class="muted" style="white-space:nowrap"><?= h(thai_date_short(substr($r['created_at'], 0, 10))) ?> <?= h(substr($r['created_at'], 11, 5)) ?></td>
              <td><?= h($r['admin_name'] ?? 'ระบบ') ?></td>
              <td><b><?= h(AUDIT_LABEL[$r['action']] ?? $r['action']) ?></b></td>
              <td><?= $r['target_name'] ? '<a href="/admin/member.php?id=' . (int)$r['target_id'] . '">' . h(full_name(['name_prefix' => $r['name_prefix'], 'display_name' => $r['target_name']])) . '</a>' : '<span class="muted">-</span>' ?></td>
              <td><?= h($r['detail'] ?? '') ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?php endif; ?>
    </section>
<?php admin_foot();
