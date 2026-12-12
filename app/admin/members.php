<?php
// หลังบ้าน — สมาชิกทั้งหมด (ค้นหา / กรองสถานะ-กลุ่ม / แบ่งหน้า)
require dirname(__DIR__) . '/lib/core.php';
require dirname(__DIR__) . '/lib/admin.php';
require dirname(__DIR__) . '/lib/admin_layout.php';

require_admin();
$db = db();

const PER_PAGE = 50;
$status = array_key_exists($_GET['status'] ?? '', APP_STATUS) ? $_GET['status'] : '';
$group  = in_array($_GET['group'] ?? '', ['1', '2'], true) ? $_GET['group'] : '';
$noslip = !empty($_GET['noslip']);
$admins = !empty($_GET['admins']);
$q     = trim((string)($_GET['q'] ?? ''));
$page   = max(1, (int)($_GET['page'] ?? 1));

$where = ['1=1']; $args = [];
if ($status === 'approved') { $where[] = "a.status IN ('approved','received','shipped')"; }
elseif ($status)            { $where[] = 'a.status = ?'; $args[] = $status; }
if ($group)  { $where[] = 'a.group_code LIKE ?'; $args[] = $group . '.%'; }
if ($noslip) { $where[] = "a.group_code LIKE '1.%' AND a.verify_method IS NULL AND a.status NOT IN ('rejected','withdrawn')
                           AND NOT EXISTS (SELECT 1 FROM evidence e WHERE e.application_id=a.id)"; }
if ($admins) { $where[] = "u.role = 'admin'"; }
if ($q !== '') {
    $digits = preg_replace('/\D+/', '', $q);
    $where[] = '(u.display_name LIKE ? OR u.nickname LIKE ?' . ($digits !== '' ? ' OR u.phone LIKE ? OR a.queue_no = ?' : '') . ')';
    array_push($args, "%$q%", "%$q%");
    if ($digits !== '') array_push($args, "%$digits%", (int)$digits);
}
$w = implode(' AND ', $where);

// ── เรียงลำดับ: กดหัวคอลัมน์ (?sort=…&dir=asc|desc) · % การปฏิบัติ คำนวณใน PHP แล้วเรียงทั้งชุดก่อนแบ่งหน้า ──
const SORTS = [   // key => [SQL (null = เรียงใน PHP), ทิศเริ่มต้นตอนกดครั้งแรก]
    'queue'   => ['a.queue_no', 'asc'],
    'name'    => ['u.display_name', 'asc'],
    'fb'      => ["NULLIF(TRIM(u.nickname),'')", 'asc'],   // ชื่อใน Facebook — คนที่ไม่ได้กรอกไว้ท้าย
    'group'=> ['a.group_code', 'asc'],
    'status'  => ["FIELD(a.status,'practicing','completed','pending_review','approved','received','shipped','rejected','out_of_stock','withdrawn')", 'asc'],
    'pct'     => [null, 'desc'],
    'start'   => ['a.start_date', 'asc'],
    'done'    => ['a.completed_at', 'desc'],
    'slip'    => ['slip_rank', 'asc'],
    'last'    => ['last_log', 'asc'],   // ครั้งแรกเรียงคนที่หายไปนานสุดขึ้นก่อน (ยังไม่เคยบันทึก = บนสุด)
    'created' => ['a.created_at', 'desc'],
];
$sort = array_key_exists($_GET['sort'] ?? '', SORTS) ? $_GET['sort'] : '';
$dir  = ($_GET['dir'] ?? '') === 'asc' ? 'asc' : (($_GET['dir'] ?? '') === 'desc' ? 'desc' : ($sort ? SORTS[$sort][1] : ''));

$st = $db->prepare("SELECT COUNT(*) FROM applications a JOIN users u ON u.id=a.user_id WHERE $w");
$st->execute($args);
$total = (int)$st->fetchColumn();
$pages = max(1, (int)ceil($total / PER_PAGE));
$page  = min($page, $pages);

if ($sort && SORTS[$sort][0]) {
    $c = SORTS[$sort][0];
    $order = $c === 'last_log'
        ? ($dir === 'asc' ? '(last_log IS NOT NULL), ' : '(last_log IS NULL), ') . 'last_log ' . strtoupper($dir) . ', a.id DESC'   // ยังไม่เคยบันทึก = เก่าสุด
        : ($c === 'slip_rank' ? '' : "($c IS NULL), ") . "$c " . strtoupper($dir) . ', a.id DESC';   // ค่าว่าง (ไม่มีคิว / ยังไม่ครบ) ไว้ท้ายเสมอ
} else {
    $order = $status === 'approved' ? 'a.queue_no' : 'a.created_at DESC, a.id DESC';
}
$byPct = $sort === 'pct';
$st = $db->prepare("SELECT a.*, u.name_prefix, u.display_name, u.nickname, u.phone, u.province, u.role,
                           (SELECT COUNT(*) FROM evidence e WHERE e.application_id=a.id) AS ev,
                           CASE WHEN a.group_code NOT LIKE '1.%' THEN 0 WHEN a.verify_method IS NOT NULL THEN 3
                                WHEN EXISTS (SELECT 1 FROM evidence e WHERE e.application_id=a.id) THEN 2 ELSE 1 END AS slip_rank,
                           " . LAST_LOG_SQL . " AS last_log
                      FROM applications a JOIN users u ON u.id=a.user_id
                     WHERE $w ORDER BY $order" . ($byPct ? '' : ' LIMIT ' . PER_PAGE . ' OFFSET ' . (($page - 1) * PER_PAGE)));
$st->execute($args);
$rows = $st->fetchAll();
$prog = progress_bulk($rows);
if ($byPct) {   // เรียงตาม % (ยังไม่เริ่ม = ท้ายสุด) · เท่ากันเรียงตามวันสมัครล่าสุด
    usort($rows, function ($x, $y) use ($prog, $dir) {
        $px = $prog[(int)$x['id']]['pct'] ?? null; $py = $prog[(int)$y['id']]['pct'] ?? null;
        if ($px === null || $py === null) return ($px === null) <=> ($py === null);
        return ($dir === 'asc' ? $px <=> $py : $py <=> $px) ?: strcmp($y['created_at'], $x['created_at']);
    });
    $rows = array_slice($rows, ($page - 1) * PER_PAGE, PER_PAGE);
}

$qs = fn(array $over) => '/admin/members.php?' . h(http_build_query(array_filter(array_merge(
        ['status' => $status, 'group' => $group, 'noslip' => $noslip ? 1 : '', 'admins' => $admins ? 1 : '', 'q' => $q,
         'sort' => $sort, 'dir' => $sort ? $dir : ''], $over))));

/** หัวคอลัมน์กดเรียงได้ — ลูกศรขึ้น = น้อยไปมาก · ลูกศรลง = มากไปน้อย · ยังไม่เลือก = ลูกศรขึ้น-ลงจาง */
$th = function (string $key, string $label) use ($sort, $dir, $qs): string {
    $on   = $sort === $key;
    $next = $on ? ($dir === 'asc' ? 'desc' : 'asc') : SORTS[$key][1];
    $ic   = $on ? icon($dir === 'asc' ? 'arrow-up' : 'arrow-down', 16, 'currentColor', 2.5) : icon('arrows-up-down', 16);
    $tip  = 'เรียง' . ($next === 'asc' ? 'น้อยไปมาก' : 'มากไปน้อย');
    return '<th' . ($on ? ' aria-sort="' . ($dir === 'asc' ? 'ascending' : 'descending') . '" class="th-on"' : '') . '>'
         . '<a class="th-sort" href="' . $qs(['sort' => $key, 'dir' => $next, 'page' => '']) . '" title="' . $tip . '">'
         . h($label) . '<span class="th-ic">' . $ic . '</span></a></th>';
};

/** ช่อง % การปฏิบัติ: ตัวเลข + แถบ + ป้าย 3 ข้อ */
function pct_cell(?array $p): string {
    if (!$p) return '<span class="muted">ยังไม่เริ่ม</span>';
    $cls = $p['all'] ? 'is-done' : ($p['pct'] >= 50 ? 'is-mid' : 'is-low');
    $chip = fn(bool $ok, string $t) => '<span class="pct-chip' . ($ok ? ' ok' : '') . '">' . ($ok ? icon('check', 12, 'currentColor', 3) : '') . $t . '</span>';
    $sila = $p['sila_exempt'] ? 'บันทึก ' . $p['sila_days'] . '/' . $p['sila_req'] : 'ศีล ' . $p['sila_days'] . '/' . $p['sila_req'];
    return '<div class="pct-cell ' . $cls . '"><b>' . $p['pct'] . '%</b>'
         . '<div class="pct-bar"><div style="width:' . $p['pct'] . '%"></div></div>'
         . '<div class="pct-chips">' . $chip($p['dana_ok'], 'ทาน') . $chip($p['sila_ok'], $sila) . $chip($p['med_ok'], 'ภาวนา') . '</div></div>';
}

admin_head('สมาชิกทั้งหมด', 'members', true);
?>
    <div class="admin-head">
      <div>
        <h1 class="admin-title">สมาชิกทั้งหมด</h1>
        <div class="admin-sub"><?= number_format($total) ?> คน<?= $noslip ? ' · กลุ่ม 1 ที่ยังไม่มีสลิป/ไม่ได้รับรอง' : '' ?><?= $admins ? ' · เฉพาะ Admin' : '' ?></div>
      </div>
    </div>
    <?php notice(flash()); ?>

    <section class="panel">
      <div class="panel-head">
        <form method="get" class="toolbar">
          <label for="status" hidden>สถานะ</label>
          <select id="status" name="status" class="ctl" onchange="this.form.submit()">
            <option value="">ทุกสถานะ</option>
            <?php foreach (APP_STATUS as $k => $lbl): if (in_array($k, ['received', 'shipped'], true)) continue; ?>
              <option value="<?= $k ?>"<?= $status === $k ? ' selected' : '' ?>><?= h($k === 'approved' ? 'อนุมัติแล้ว / รับแล้ว / ส่งแล้ว' : $lbl) ?></option>
            <?php endforeach; ?>
          </select>
          <label for="group" hidden>กลุ่ม</label>
          <select id="group" name="group" class="ctl" onchange="this.form.submit()">
            <option value="">ทุกกลุ่ม</option>
            <option value="1"<?= $group === '1' ? ' selected' : '' ?>>กลุ่ม 1</option>
            <option value="2"<?= $group === '2' ? ' selected' : '' ?>>กลุ่ม 2</option>
          </select>
          <?php if ($noslip): ?><input type="hidden" name="noslip" value="1"><?php endif; ?>
          <?php if ($admins): ?><input type="hidden" name="admins" value="1"><?php endif; ?>
          <label for="q" hidden>ค้นหา</label>
          <input id="q" type="search" name="q" value="<?= h($q) ?>" placeholder="ชื่อ / ชื่อ Facebook / เบอร์ / เลขคิว">
          <button class="btn-sm"><?= icon('search', 18) ?>ค้นหา</button>
          <?php if ($sort): ?><input type="hidden" name="sort" value="<?= h($sort) ?>"><input type="hidden" name="dir" value="<?= h($dir) ?>"><?php endif; ?>
          <?php if ($status || $group || $noslip || $admins || $q !== '' || $sort): ?><a class="btn-sm" href="/admin/members.php"><?= icon('x', 18) ?>ล้าง</a><?php endif; ?>
        </form>
        <?php if (!$admins): ?><a class="btn-sm" href="/admin/members.php?admins=1"><?= icon('users', 18) ?>ดูเฉพาะ Admin</a><?php endif; ?>
        <a class="btn-sm" href="/admin/export.php?<?= h(http_build_query(array_filter(['status' => $status, 'group' => $group]))) ?>"><?= icon('download', 18) ?>Export</a>
      </div>

      <?php if (!$rows): ?>
        <div class="empty">ไม่พบสมาชิก</div>
      <?php else: ?>
      <div class="table-wrap">
        <table class="tbl tbl-members">
          <thead><tr><?= $th('queue', 'คิว') . $th('fb', 'ชื่อ Facebook') . $th('name', 'ผู้สมัคร') . $th('group', 'กลุ่ม') . $th('status', 'สถานะ') . $th('pct', '% การปฏิบัติ') . $th('last', 'บันทึกล่าสุด')
                . $th('start', 'เริ่มปฏิบัติ') . $th('done', 'ครบเมื่อ') . $th('slip', 'สลิป') . $th('created', 'สมัครเมื่อ') ?></tr></thead>
          <tbody>
          <?php foreach ($rows as $r): ?>
            <tr>
              <td class="col-q"><?= $r['queue_no'] ? '<span class="q">' . queue_label($r['queue_no']) . '</span>' : '<span class="muted">-</span>' ?></td>
              <td class="col-fb"><?= trim((string)$r['nickname']) !== '' ? '<a href="/admin/member.php?id=' . (int)$r['id'] . '">' . h(trim($r['nickname'])) . '</a>' : '<a class="fb-none" href="/admin/member.php?id=' . (int)$r['id'] . '">' . h(full_name($r)) . '<small>ไม่มีชื่อ FB</small></a>' ?></td>
              <td class="who"><a href="/admin/member.php?id=<?= (int)$r['id'] ?>"><?= h(full_name($r)) ?></a><?= $r['role'] === 'admin' ? ' <span class="badge badge-gold">Admin</span>' : '' ?>
                <small><?= h(mask_phone($r['phone'])) ?><?= $r['province'] ? ' · ' . h($r['province']) : '' ?></small></td>
              <td class="nw"><?= group_badge($r['group_code']) ?></td>
              <td class="nw"><?= status_badge($r['status']) ?></td>
              <td><?= pct_cell($prog[(int)$r['id']] ?? null) ?></td>
              <td><?= last_log_cell($r['last_log'], $r['status']) ?></td>
              <td class="nw"><?= h(thai_date_short($r['start_date'])) ?></td>
              <td class="nw"><?= $r['completed_at'] ? h(thai_date_short(substr($r['completed_at'], 0, 10))) . ' <span class="muted">(' . (int)$r['days_used'] . ' วัน)</span>' : '<span class="muted">-</span>' ?></td>
              <td class="nw"><?= $r['group_code'][0] !== '1' ? '<span class="muted">—</span>'
                    : ($r['verify_method'] === 'monk' ? '<span class="ok-text">หลวงพี่รับรอง</span>'
                    : ($r['verify_method'] === 'slip' ? '<span class="ok-text">สลิปถูกต้อง</span>'
                    : ((int)$r['ev'] ? (int)$r['ev'] . ' รูป · รอยืนยัน' : '<span class="warn-text">ยังไม่มี</span>'))) ?></td>
              <td class="muted nw"><?= h(thai_date_short(substr($r['created_at'], 0, 10))) ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?php if ($pages > 1): ?>
        <div class="pager">
          <?php if ($page > 1): ?><a class="btn-sm" href="<?= $qs(['page' => $page - 1]) ?>">ก่อนหน้า</a><?php endif; ?>
          <span class="btn-sm" style="border:0">หน้า <?= $page ?> / <?= $pages ?></span>
          <?php if ($page < $pages): ?><a class="btn-sm" href="<?= $qs(['page' => $page + 1]) ?>">ถัดไป</a><?php endif; ?>
        </div>
      <?php endif; ?>
      <?php endif; ?>
    </section>
<?php admin_foot();
