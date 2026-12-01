<?php
// หลังบ้าน — Export รายชื่อเป็น CSV (เปิดด้วย Excel ได้ ภาษาไทยไม่เพี้ยน: UTF-8 BOM)
//   GET ไม่มี format → หน้าเลือก · ?format=csv → ดาวน์โหลด
require dirname(__DIR__) . '/lib/core.php';
require dirname(__DIR__) . '/lib/admin.php';
require dirname(__DIR__) . '/lib/admin_layout.php';

require_admin();
$db = db();

$status = (string)($_GET['status'] ?? '');
$group  = in_array($_GET['group'] ?? '', ['1', '2'], true) ? $_GET['group'] : '';
$valid  = array_merge(['', 'queue'], array_keys(APP_STATUS));
if (!in_array($status, $valid, true)) $status = '';

if (($_GET['format'] ?? '') !== 'csv') {
    admin_head('Export', 'export');
    $opts = ['queue' => 'คิวรับพระ (เรียง วันนัด → รอบ → เลขคิว)', '' => 'รายชื่อทั้งหมด'] + APP_STATUS;
    ?>
    <div class="admin-head"><div><h1 class="admin-title">Export รายชื่อ</h1>
      <div class="admin-sub">ไฟล์ .csv เปิดด้วย Excel ได้ทันที (ภาษาไทยไม่เพี้ยน) · มีข้อมูลส่วนบุคคล — เก็บให้ปลอดภัย ห้ามโพสต์ในกลุ่ม</div></div></div>
    <?php notice(flash()); ?>
    <form method="get" class="panel">
      <input type="hidden" name="format" value="csv">
      <div class="panel-body">
        <div class="set-row"><label for="st">ข้อมูล</label>
          <select id="st" name="status" class="ctl">
            <?php foreach ($opts as $k => $lbl): ?><option value="<?= h($k) ?>"<?= $status === (string)$k ? ' selected' : '' ?>><?= h($lbl) ?></option><?php endforeach; ?>
          </select></div>
        <div class="set-row"><label for="gr">กลุ่ม</label>
          <select id="gr" name="group" class="ctl">
            <option value="">ทุกกลุ่ม</option>
            <option value="1"<?= $group === '1' ? ' selected' : '' ?>>กลุ่ม 1 ศิษย์พระต้นธาตุ</option>
            <option value="2"<?= $group === '2' ? ' selected' : '' ?>>กลุ่ม 2 ผู้มาใหม่</option>
          </select></div>
        <div class="btn-row"><button class="btn-sm primary"><?= icon('download', 18) ?>ดาวน์โหลด .csv</button></div>
      </div>
    </form>
    <?php admin_foot();
    exit;
}

// ── สร้าง CSV ─────────────────────────────────────────────────
$where = ['1=1']; $args = [];
if ($status === 'queue')     $where[] = "a.status IN ('approved','received','shipped')";
elseif ($status !== '')      { $where[] = 'a.status = ?'; $args[] = $status; }
if ($group)                  { $where[] = 'a.group_code LIKE ?'; $args[] = $group . '.%'; }
// คิวรับพระ: รับที่วัดเรียงตามวันนัด → รอบ → เลขคิว (ยังไม่เลือกรอบไว้ท้าย) แล้วต่อด้วยจัดส่ง
$order = $status === 'queue'
    ? "RIGHT(a.group_code,1), s.slot_date IS NULL, s.slot_date, FIELD(s.round_code,'morning','afternoon','evening'), a.queue_no"
    : 'a.queue_no IS NULL, a.queue_no, a.group_code, a.created_at';

$st = $db->prepare('SELECT a.*, u.name_prefix, u.display_name, u.nickname, u.phone, u.line_id, u.province,
                           s.slot_date, s.round_code, d.recipient_name, d.recipient_phone, d.address, d.postcode, d.carrier, d.tracking_no,
                           (SELECT COUNT(*) FROM evidence e WHERE e.application_id=a.id) AS ev
                      FROM applications a JOIN users u ON u.id=a.user_id
                      LEFT JOIN pickup_slots s ON s.id=a.pickup_slot_id
                      LEFT JOIN deliveries d ON d.application_id=a.id
                     WHERE ' . implode(' AND ', $where) . " ORDER BY $order");
$st->execute($args);

audit('export', null, ($status ?: 'ทั้งหมด') . ($group ? " กลุ่ม $group" : ''));

$fname = 'mongkol-' . ($status ?: 'all') . ($group ? "-g$group" : '') . '-' . date('Ymd-Hi') . '.csv';
header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="' . $fname . '"');
header('Cache-Control: private, no-store');

/** กัน CSV/Formula injection: ค่าที่ขึ้นต้นด้วย = + - @ ให้เติม ' นำหน้า */
$cell = fn($v) => (is_string($v) && $v !== '' && strpbrk($v[0], "=+-@\t\r") !== false) ? "'" . $v : $v;
$dt   = fn($v) => $v ? thai_date_short(substr((string)$v, 0, 10)) : '';

$out = fopen('php://output', 'w');
fwrite($out, "\xEF\xBB\xBF");
fputcsv($out, ['เลขคิว', 'โค้ดองค์พระ', 'คำนำหน้า', 'ชื่อ-นามสกุล', 'ชื่อเล่น', 'เบอร์โทร', 'LINE', 'จังหวัด', 'กลุ่ม', 'วิธีรับ', 'สถานะ',
               'วันเริ่มปฏิบัติ', 'ครบเมื่อ', 'ใช้เวลา (วัน)', 'ส่งขอรับ', 'อนุมัติเมื่อ', 'ยืนยันกลุ่ม 1', 'หมายเหตุ',
               'วันนัดรับ', 'รอบ', 'รับแล้ว/ส่งแล้วเมื่อ', 'ชื่อผู้รับ (จัดส่ง)', 'เบอร์ผู้รับ', 'ที่อยู่จัดส่ง', 'รหัสไปรษณีย์', 'ขนส่ง', 'เลขพัสดุ']);
while ($r = $st->fetch()) {
    $verify = $r['group_code'][0] !== '1' ? '' : ($r['verify_method'] === 'monk' ? 'หลวงพี่รับรอง'
            : ($r['verify_method'] === 'slip' ? 'สลิป' : ((int)$r['ev'] ? 'มีสลิป ' . (int)$r['ev'] . ' รูป (ยังไม่ตรวจ)' : 'ยังไม่มีสลิป')));
    fputcsv($out, array_map($cell, [
        $r['queue_no'] ?? '',
        $r['amulet_no'] ? amulet_label($r['amulet_no']) : '',
        NAME_PREFIX[$r['name_prefix'] ?? ''] ?? '',
        $r['display_name'],
        $r['nickname'] ?? '',
        format_phone($r['phone']),
        $r['line_id'] ?? '',
        $r['province'] ?? '',
        'กลุ่ม ' . $r['group_code'][0],
        $r['group_code'][2] === '1' ? 'รับที่วัด' : 'ไปรษณีย์',
        APP_STATUS[$r['status']] ?? $r['status'],
        $dt($r['start_date']),
        $dt($r['completed_at']),
        $r['days_used'] ?? '',
        $dt($r['submitted_at']),
        $dt($r['approved_at']),
        $verify,
        $r['admin_note'] ?? '',
        $dt($r['slot_date']),
        $r['round_code'] ? ROUND_LABEL[$r['round_code']] . ' ' . round_time($r['round_code']) : '',
        $dt($r['received_at']),
        $r['recipient_name'] ?? '',
        $r['recipient_phone'] ? format_phone($r['recipient_phone']) : '',
        $r['address'] ? preg_replace('/\s*\R\s*/u', ' ', $r['address']) : '',
        $r['postcode'] ?? '',
        $r['carrier'] ?? '',
        $r['tracking_no'] ?? '',
    ]));
}
fclose($out);
