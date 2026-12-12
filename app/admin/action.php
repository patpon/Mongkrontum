<?php
// คำสั่งของ Admin ทั้งหมด (POST เท่านั้น) → ทำแล้ว redirect กลับหน้าเดิม
require dirname(__DIR__) . '/lib/core.php';
require dirname(__DIR__) . '/lib/admin.php';

require_staff();   // Staff (ทีมงานวันรับพระ) กดได้เฉพาะ STAFF_ACTIONS — เช็กด้านล่าง
if ($_SERVER['REQUEST_METHOD'] !== 'POST') redirect(is_admin() ? '/admin/' : '/admin/checkin.php');
csrf_check();

$db   = db();
$do   = (string)($_POST['do'] ?? '');
$id   = (int)($_POST['id'] ?? 0);
if (!is_admin()) {
    if (!in_array($do, STAFF_ACTIONS, true)) { http_response_code(403); exit('คำสั่งนี้สำหรับ Admin เท่านั้น'); }
    // Staff มอบพระได้เฉพาะ "รับที่วัด" — ส่งไปรษณีย์ (เลขพัสดุ) เป็นงาน Admin
    $sa = $id ? load_application($id) : null;
    if (!$sa || (in_array($do, ['mark_done', 'undo_done'], true) && (!is_pickup_group($sa['group_code']) || trim((string)($_POST['tracking_no'] ?? '')) !== ''))) {
        http_response_code(403); exit('Staff มอบพระได้เฉพาะผู้ที่รับที่วัด');
    }
    $back = safe_next($_POST['back'] ?? null, '/admin/checkin.php');
    if (!preg_match('~^/admin/(checkin|handout)\.php~', $back)) $back = '/admin/checkin.php';
}
$back ??= safe_next($_POST['back'] ?? null, $id ? '/admin/member.php?id=' . $id : '/admin/review.php');   // Staff ตั้งไว้ข้างบนแล้ว

/** โหลดใบสมัคร ไม่เจอ = กลับพร้อมแจ้ง */
$needApp = function () use ($id, $back): array {
    $a = $id ? load_application($id) : null;
    if (!$a) { flash('ไม่พบใบสมัคร', 'error'); redirect($back); }
    return $a;
};

switch ($do) {

// ── อนุมัติ + ให้คิว (ทีละใบ) ────────────────────────────────
case 'approve':
    $r = approve_application($id);
    flash(h($r['msg']), $r['ok'] ? 'ok' : 'error');
    break;

// ── อนุมัติทั้งหมดที่ไม่เกินยอด (ตามกลุ่มที่เลือก + ลำดับ queue_order) ──
case 'approve_bulk':
    $grp = (string)($_POST['group'] ?? '');
    if (!in_array($grp, ['1', '2'], true)) { flash('กรุณาเลือกกลุ่ม', 'error'); break; }
    $st = $db->prepare("SELECT a.id FROM applications a
                         WHERE a.status='pending_review' AND a.group_code LIKE ?
                         ORDER BY " . queue_order_sql());
    $st->execute([$grp . '.%']);
    $ok = 0; $skip = 0; $soldout = false; $first = null; $last = null;
    foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $aid) {
        $r = approve_application((int)$aid);
        if ($r['ok']) { $ok++; $first ??= queue_label($r['queue_no']); $last = queue_label($r['queue_no']); }
        elseif (!empty($r['soldout'])) { $soldout = true; break; }
        else $skip++;
    }
    $msg = "อนุมัติกลุ่ม $grp แล้ว <b>$ok</b> คน" . ($ok ? " (คิว $first–$last)" : '');
    if ($skip)    $msg .= " · ข้าม $skip คน (กลุ่ม 1 ที่ยังไม่มีสลิป/ยังไม่รับรอง)";
    if ($soldout) $msg .= ' · <b>พระหมดแล้ว</b> หยุดอนุมัติ';
    flash($msg, $ok ? 'ok' : 'warn');
    break;

// ── ยกเลิกอนุมัติ (กดผิด) ────────────────────────────────────
case 'unapprove':
    $r = unapprove_application($id);
    flash(h($r['msg']), $r['ok'] ? 'ok' : 'error');
    break;

// ── ไม่ผ่าน (ต้องใส่เหตุผล — สมาชิกเห็น) ──────────────────────
case 'reject':
    $a = $needApp();
    $reason = trim(mb_substr((string)($_POST['reason'] ?? ''), 0, 400));
    if ($reason === '') { flash('กรุณาใส่เหตุผลที่ไม่ผ่าน (สมาชิกจะเห็นข้อความนี้)', 'error'); break; }
    if (set_status($id, ['pending_review', 'completed'], 'rejected', $reason)) {
        audit('reject', $id, $reason);
        notify((int)$a['user_id'], 'rejected', 'ขอให้สะสมบุญเพิ่มเติมอีกนิดนะครับ — ' . $reason . ' · บุญที่ทำมาไม่หายไปไหน ปฏิบัติและบันทึกต่อได้ (สอบถามทีมงานในกลุ่ม Facebook)');
        flash('บันทึก "ขอให้สะสมเพิ่มเติม" แล้ว · แจ้งสมาชิกแล้ว', 'ok');
    } else flash('เปลี่ยนสถานะไม่ได้ (ต้องอยู่ในสถานะรอตรวจ)', 'error');
    break;

// ── กลับไปรอตรวจ (จาก ไม่ผ่าน / พระหมด) ───────────────────────
case 'reopen':
    $a = $needApp();
    if (set_status($id, ['rejected', 'out_of_stock'], 'pending_review')) {
        if (!$a['submitted_at']) $db->prepare('UPDATE applications SET submitted_at=NOW() WHERE id=?')->execute([$id]);
        audit('reopen', $id, 'จาก ' . (APP_STATUS[$a['status']] ?? $a['status']));
        notify((int)$a['user_id'], 'review', 'ทีมงานนำใบขอรับพระของท่านกลับมาตรวจอีกครั้ง');
        flash('ย้ายกลับไปรอตรวจแล้ว', 'ok');
    } else flash('ทำได้เฉพาะใบที่ "ไม่ผ่าน" หรือ "พระหมด"', 'error');
    break;

// ── หลวงพี่รับรอง (กลุ่ม 1 ไม่ต้องใช้สลิป) ──────────────────────
case 'monk_verify':
    $a = $needApp();
    if ($a['group_code'][0] !== '1') { flash('ใช้ได้กับกลุ่ม 1 เท่านั้น', 'error'); break; }
    $db->prepare("UPDATE applications SET verify_method='monk', verified_by=? WHERE id=?")->execute([uid(), $id]);
    audit('monk_verify', $id);
    flash('บันทึก "หลวงพี่รับรอง" แล้ว', 'ok');
    break;

case 'monk_unverify':
    $a = $needApp();
    if ($a['status'] === 'approved' || $a['verify_method'] !== 'monk') { flash('ยกเลิกไม่ได้ (อนุมัติไปแล้ว หรือไม่ได้รับรองไว้)', 'error'); break; }
    $db->prepare("UPDATE applications SET verify_method=NULL, verified_by=NULL WHERE id=?")->execute([$id]);
    audit('monk_unverify', $id);
    flash('ยกเลิก "หลวงพี่รับรอง" แล้ว', 'ok');
    break;

// ── ยืนยันสลิป (กลุ่ม 1 · ตรวจได้ทันทีไม่ต้องรอส่งขอรับพระ) ─────
case 'slip_verify':
    $a = $needApp();
    if ($a['group_code'][0] !== '1') { flash('ใช้ได้กับกลุ่ม 1 เท่านั้น', 'error'); break; }
    if ($a['verify_method']) { flash('ยืนยันไว้แล้ว', 'error'); break; }
    $st = $db->prepare('SELECT COUNT(*) FROM evidence WHERE application_id=?');
    $st->execute([$id]);
    if (!(int)$st->fetchColumn()) { flash('ยังไม่มีสลิป — ให้สมาชิกแนบสลิปก่อน หรือใช้ "หลวงพี่รับรอง"', 'error'); break; }
    $db->prepare("UPDATE applications SET verify_method='slip', verified_by=? WHERE id=?")->execute([uid(), $id]);
    audit('slip_verify', $id);
    notify((int)$a['user_id'], 'info', 'ทีมงานตรวจสลิปของท่านแล้ว ถูกต้อง อนุโมทนาบุญ');
    flash('ยืนยันสลิปแล้ว', 'ok');
    break;

case 'slip_unverify':
    $a = $needApp();
    if (in_array($a['status'], ['approved', 'received', 'shipped'], true) || $a['verify_method'] !== 'slip') { flash('ยกเลิกไม่ได้ (อนุมัติไปแล้ว หรือไม่ได้ยืนยันสลิปไว้)', 'error'); break; }
    $db->prepare("UPDATE applications SET verify_method=NULL, verified_by=NULL WHERE id=?")->execute([$id]);
    audit('slip_unverify', $id);
    flash('ยกเลิกการยืนยันสลิปแล้ว', 'ok');
    break;

// ── พระหมด: แจ้งทุกคนที่ยังรอตรวจ (ใช้ได้เมื่อพระคงเหลือ = 0) ───
case 'out_of_stock_bulk':
    $s = stock_row();
    if ((int)$s['allocated'] < (int)$s['total']) { flash('ยังมีพระคงเหลือ — ใช้ปุ่มนี้ได้เมื่อพระหมดแล้วเท่านั้น', 'error'); break; }
    $rows = $db->query("SELECT id, user_id FROM applications WHERE status='pending_review'")->fetchAll();
    $msg = 'องค์พระหมดแล้ว — ' . setting('teacher_message', 'อนุโมทนาบุญที่ร่วมปฏิบัติ');
    foreach ($rows as $r) {
        if (set_status((int)$r['id'], ['pending_review'], 'out_of_stock')) notify((int)$r['user_id'], 'out_of_stock', $msg);
    }
    audit('out_of_stock', null, count($rows) . ' คน');
    flash('แจ้งพระหมดแล้ว ' . count($rows) . ' คน', 'ok');
    break;

// ── ตั้ง PIN ใหม่ (ลืม PIN) — สุ่ม 4 หลัก แสดงครั้งเดียว ───────
case 'reset_pin':
    $a = $needApp();
    $pin = str_pad((string)random_int(0, 9999), 4, '0', STR_PAD_LEFT);
    $db->prepare('UPDATE users SET password_hash=? WHERE id=?')->execute([password_hash($pin, PASSWORD_DEFAULT), $a['user_id']]);
    $db->prepare('DELETE FROM remember_tokens WHERE user_id=?')->execute([$a['user_id']]);
    $db->prepare('DELETE FROM login_attempts WHERE phone=? AND success=0')->execute([$a['phone']]);
    audit('reset_pin', $id);
    flash('ตั้ง PIN ใหม่ให้ ' . h(full_name($a)) . ' แล้ว: <b style="font-size:22px; letter-spacing:4px">' . $pin . '</b>'
        . '<br>แจ้งสมาชิกทางโทรศัพท์/ข้อความส่วนตัว (หน้านี้แสดงครั้งเดียว)', 'ok');
    break;

// ── แก้ชื่อ / คำนำหน้า (สมาชิกพิมพ์ผิด) ──────────────────────
case 'edit_profile':
    $a = $needApp();
    $prefix = (string)($_POST['prefix'] ?? '');
    $name   = trim(preg_replace('/\s+/u', ' ', (string)($_POST['name'] ?? '')));
    $nick   = trim(preg_replace('/\s+/u', ' ', (string)($_POST['nickname'] ?? '')));
    if (!isset(NAME_PREFIX[$prefix])) { flash('กรุณาเลือกคำนำหน้า', 'error'); break; }
    if (mb_strlen($name) < 4 || mb_strlen($name) > 120) { flash('ชื่อ-นามสกุลไม่ถูกต้อง (4–120 ตัวอักษร)', 'error'); break; }
    if (mb_strlen($nick) > 120) { flash('ชื่อใน Facebook ยาวเกินไป', 'error'); break; }
    $before = full_name($a) . ($a['nickname'] ? ' (' . $a['nickname'] . ')' : '');
    $db->prepare('UPDATE users SET name_prefix=?, display_name=?, nickname=? WHERE id=?')->execute([$prefix, $name, $nick ?: null, $a['user_id']]);
    $after = NAME_PREFIX[$prefix] . $name . ($nick ? ' (' . $nick . ')' : '');
    if ($before === $after) { flash('ไม่มีอะไรเปลี่ยน', 'info'); break; }
    audit('edit_profile', $id, $before . ' → ' . $after);
    $msg = 'แก้ชื่อเป็น <b>' . h($after) . '</b> แล้ว';
    if (sila_exempt($a['name_prefix']) xor sila_exempt($prefix)) $msg .= ' · <b>คำนำหน้าเปลี่ยน → การยกเว้นข้อศีลเปลี่ยนด้วย</b>';
    flash($msg, 'ok');
    break;

// ── ตั้ง / ถอด Admin (ถอดตัวเอง + Admin คนสุดท้ายไม่ได้) ─────────
// ── ทีมงานวันรับพระ (Staff) จากหน้าสมาชิก — ใช้ PIN เดิม · audit ชื่อเดียวกับหน้า staff.php ──
case 'set_staff':
case 'staff_off':
case 'staff_on':
    $a = $needApp();
    if ($a['role'] === 'admin') { flash(h(full_name($a)) . ' เป็น Admin อยู่แล้ว (เห็นทุกเมนูรวมเช็กอิน/มอบพระ)', 'warn'); break; }
    if ($do === 'set_staff') {
        if ($a['role'] === 'staff') { flash(h(full_name($a)) . ' เป็นทีมงานอยู่แล้ว', 'warn'); break; }
        $db->prepare("UPDATE users SET role='staff', staff_enabled=1 WHERE id=? AND role='user'")->execute([$a['user_id']]);
        audit('staff_add', $id, full_name($a) . ' · ' . mask_phone($a['phone']) . ' · สมาชิกเดิม');
        flash('ตั้ง <b>' . h(full_name($a)) . '</b> เป็นทีมงานวันรับพระแล้ว — เข้าระบบด้วยเบอร์และ <b>PIN เดิม</b> จะเห็นเมนูเช็กอิน / มอบพระ', 'ok');
        break;
    }
    if ($a['role'] !== 'staff') { flash(h(full_name($a)) . ' ไม่ได้เป็นทีมงานวันรับพระ', 'warn'); break; }
    $db->prepare('UPDATE users SET staff_enabled=? WHERE id=?')->execute([$do === 'staff_on' ? 1 : 0, $a['user_id']]);
    audit($do, $id, full_name($a) . ' · ' . mask_phone($a['phone']));
    flash(($do === 'staff_on' ? 'เปิด' : 'ปิด') . 'สิทธิ์ทีมงานของ <b>' . h(full_name($a)) . '</b> แล้ว', 'ok');
    break;

case 'set_admin':
case 'unset_admin':
    $a = $needApp();
    $toAdmin = $do === 'set_admin';
    if (!$toAdmin && (int)$a['user_id'] === uid()) { flash('ถอดสิทธิ์ Admin ของตัวเองไม่ได้ — ให้ Admin คนอื่นถอดให้', 'error'); break; }
    if (($a['role'] === 'admin') === $toAdmin) { flash(h(full_name($a)) . ($toAdmin ? ' เป็น Admin อยู่แล้ว' : ' ไม่ได้เป็น Admin'), 'warn'); break; }
    $db->beginTransaction();
    $admins = (int)$db->query("SELECT COUNT(*) FROM users WHERE role='admin' FOR UPDATE")->fetchColumn();
    if (!$toAdmin && $admins <= 1) { $db->rollBack(); flash('ต้องมี Admin อย่างน้อย 1 คน', 'error'); break; }
    $db->prepare('UPDATE users SET role=? WHERE id=?')->execute([$toAdmin ? 'admin' : 'user', $a['user_id']]);
    if (!$toAdmin) $db->prepare('DELETE FROM remember_tokens WHERE user_id=?')->execute([$a['user_id']]);
    $db->commit();
    audit($do, $id, full_name($a) . ' · ' . mask_phone($a['phone']));
    flash($toAdmin
        ? 'ตั้ง <b>' . h(full_name($a)) . '</b> เป็น Admin แล้ว — เข้าระบบด้วยเบอร์ของตัวเองแล้วจะเห็นเมนูหลังบ้าน (แนะนำให้ตั้ง PIN 6 หลัก)'
        : 'ถอดสิทธิ์ Admin ของ <b>' . h(full_name($a)) . '</b> แล้ว', 'ok');
    break;

// ── Admin ที่ไม่ได้ร่วมโครงการ (เช่น พระอาจารย์) → ลบใบสมัคร เหลือบัญชีผู้ดูแลอย่างเดียว ไม่นับในสถิติ ──
case 'admin_only':
    $a = $needApp();
    $block = admin_only_block($a);
    if ($block !== null) { flash($block, 'error'); break; }
    $db->prepare('DELETE FROM applications WHERE id=? AND queue_no IS NULL')->execute([$id]);
    audit('admin_only', $id, full_name($a) . ' · ' . mask_phone($a['phone']) . ' · กลุ่ม ' . $a['group_code'] . ' · สมัคร ' . substr((string)$a['created_at'], 0, 10));
    flash('<b>' . h(full_name($a)) . '</b> เป็นบัญชีผู้ดูแลอย่างเดียวแล้ว — ไม่ถูกนับในสถิติ · เข้าระบบด้วยเบอร์และ PIN เดิมได้ตามปกติ', 'ok');
    $back = '/admin/members.php';
    break;

// ── แก้วันเริ่มปฏิบัติ (ล็อกไว้ — Admin เท่านั้น) ────────────────
case 'edit_start_date':
    $a = $needApp();
    $d = (string)($_POST['start_date'] ?? '');
    if (!valid_ymd($d) || $d > today()) { flash('วันที่ไม่ถูกต้อง (ห้ามเป็นวันล่วงหน้า)', 'error'); break; }
    if (!in_array($a['status'], ['practicing', 'completed'], true)) { flash('แก้ได้เฉพาะคนที่ยังไม่ได้ส่งขอรับพระ', 'error'); break; }
    // เปลี่ยนวันเริ่ม = คำนวณใหม่ว่าครบหรือยัง
    $db->prepare("UPDATE applications SET start_date=?, completed_at=NULL, days_used=NULL, status='practicing' WHERE id=?")
       ->execute([$d, $id]);
    $a2 = load_application($id);
    calc_progress($a2);
    audit('edit_start_date', $id, ($a['start_date'] ?: '-') . ' → ' . $d);
    flash('แก้วันเริ่มปฏิบัติเป็น ' . h(thai_date_short($d)) . ' แล้ว (คำนวณความคืบหน้าใหม่แล้ว)', 'ok');
    break;

// ── เปลี่ยนกลุ่ม (1.1 / 1.2 / 2.1 / 2.2) — มี audit + แจ้งสมาชิก ───────
case 'change_group':
    $a = $needApp();
    $g = (string)($_POST['group_code'] ?? '');
    $reason = trim(mb_substr(preg_replace('/\s+/u', ' ', (string)($_POST['reason'] ?? '')), 0, 200));
    if (!isset(GROUP_LABEL[$g])) { flash('กรุณาเลือกกลุ่ม', 'error'); break; }
    if (in_array($a['status'], GROUP_LOCKED_STATUS, true)) {
        flash('เปลี่ยนกลุ่มไม่ได้ — สถานะ "' . h(APP_STATUS[$a['status']] ?? $a['status']) . '" (เรื่องจบแล้ว)', 'error'); break;
    }
    if ($g === $a['group_code']) { flash('อยู่กลุ่มนี้อยู่แล้ว', 'info'); break; }
    // รอบที่จองไว้ใช้ไม่ได้แล้ว (เปลี่ยนเป็นจัดส่ง / ย้ายกลุ่ม) → คืนที่นั่ง
    $freed = $a['pickup_slot_id'] && (!is_pickup_group($g) || $g[0] !== $a['group_code'][0]) && release_slot($id);
    $db->prepare('UPDATE applications SET group_code=? WHERE id=?')->execute([$g, $id]);
    audit('change_group', $id, $a['group_code'] . ' → ' . $g . ($reason !== '' ? ' · ' . $reason : '') . ($freed ? ' · คืนที่นั่งรอบเดิม' : ''));
    notify((int)$a['user_id'], 'info', 'ทีมงานเปลี่ยนกลุ่มของท่านเป็น ' . GROUP_LABEL[$g] . ($reason !== '' ? ' — ' . $reason : ''));
    $msg = 'เปลี่ยนกลุ่มเป็น <b>' . h(GROUP_LABEL[$g]) . '</b> แล้ว · แจ้งสมาชิกที่ "ข่าวสาร" แล้ว';
    if ($g[0] === '1' && $a['group_code'][0] !== '1' && !$a['verify_method'] && !in_array($a['status'], ['approved'], true))
        $msg .= '<br><b>ย้ายเข้ากลุ่ม 1:</b> ต้องมีสลิปหรือกด "หลวงพี่รับรอง" ก่อนจึงอนุมัติได้';
    if ($a['status'] === 'approved')
        $msg .= '<br><b>อนุมัติแล้ว:</b> เลขคิว ' . queue_label($a['queue_no']) . ' คงเดิม · วันรับ/วิธีรับเปลี่ยนตามกลุ่มใหม่';
    if ($freed)
        $msg .= '<br>ยกเลิกรอบรับพระที่จองไว้แล้ว (คืนที่นั่ง)' . (is_pickup_group($g) ? ' — สมาชิกต้องเลือกรอบใหม่' : ' — สมาชิกต้องกรอกที่อยู่จัดส่ง');
    flash($msg, 'ok');
    break;

// ── กรอกบันทึกแทน (ผู้สูงอายุ) ────────────────────────────────
case 'log_for_member':
    $a = $needApp();
    $d = (string)($_POST['log_date'] ?? '');
    $sila = (string)($_POST['sila'] ?? 'keep');
    $min  = trim((string)($_POST['minutes'] ?? ''));
    $amt  = trim(str_replace(',', '', (string)($_POST['amount'] ?? '')));
    if (!valid_ymd($d) || $d > today() || ($a['start_date'] && $d < $a['start_date'])) {
        flash('วันที่ต้องอยู่ระหว่างวันเริ่มปฏิบัติถึงวันนี้', 'error'); break;
    }
    if (!in_array($sila, ['keep', 'sila5', 'sila8', 'none'], true)
        || ($min !== '' && (!ctype_digit($min) || (int)$min > 1440))
        || ($amt !== '' && (!is_numeric($amt) || (float)$amt < 0 || (float)$amt > 1000000))) {
        flash('ข้อมูลไม่ถูกต้อง', 'error'); break;
    }
    $u = (int)$a['user_id']; $me = uid(); $done = [];
    $db->beginTransaction();
    if ($sila !== 'keep') {
        $db->prepare("DELETE FROM practice_logs WHERE user_id=? AND log_date=? AND type IN ('sila5','sila8')")->execute([$u, $d]);
        if ($sila !== 'none') $db->prepare('INSERT INTO practice_logs (user_id, log_date, type, entered_by) VALUES (?,?,?,?)')->execute([$u, $d, $sila, $me]);
        $done[] = 'ศีล=' . $sila;
    }
    if ($min !== '') {
        if ((int)$min > 0) $db->prepare("INSERT INTO practice_logs (user_id, log_date, type, minutes, entered_by) VALUES (?,?,'meditation',?,?)
                                         ON DUPLICATE KEY UPDATE minutes=VALUES(minutes), entered_by=VALUES(entered_by)")->execute([$u, $d, (int)$min, $me]);
        else $db->prepare("DELETE FROM practice_logs WHERE user_id=? AND log_date=? AND type='meditation'")->execute([$u, $d]);
        $done[] = 'สมาธิ=' . (int)$min . 'น.';
    }
    if ($amt !== '') {
        if ((float)$amt > 0) $db->prepare("INSERT INTO practice_logs (user_id, log_date, type, amount, entered_by) VALUES (?,?,'donation',?,?)
                                           ON DUPLICATE KEY UPDATE amount=VALUES(amount), entered_by=VALUES(entered_by)")->execute([$u, $d, (float)$amt, $me]);
        else $db->prepare("DELETE FROM practice_logs WHERE user_id=? AND log_date=? AND type='donation' AND photo_path IS NULL")->execute([$u, $d]);
        $done[] = 'ทาน=' . (float)$amt . '฿';
    }
    $db->commit();
    if (!$done) { flash('ยังไม่ได้กรอกอะไร', 'warn'); break; }
    if (in_array($a['status'], ['practicing', 'completed'], true)) {
        $p = calc_progress($a);
        if ($p['just_completed']) $done[] = 'ครบเงื่อนไขแล้ว';
    }
    logday_milestone_notify($a, $p ?? null);   // นักบวช: แจ้งเตือนเหลือ 5 วัน / ครบ 30 วัน (10 ธ.ค. 69)
    audit('log_for_member', $id, $d . ' ' . implode(' ', $done));
    flash('บันทึกแทนวันที่ ' . h(thai_date_short($d)) . ' แล้ว: ' . h(implode(' · ', $done)), 'ok');
    break;

// ── หมายเหตุทีมงาน (ไม่ใช่เหตุผลไม่ผ่าน — สมาชิกไม่เห็น ยกเว้นตอนไม่ผ่าน) ──
case 'admin_note':
    $a = $needApp();
    $note = trim(mb_substr((string)($_POST['note'] ?? ''), 0, 500));
    $db->prepare('UPDATE applications SET admin_note=? WHERE id=?')->execute([$note ?: null, $id]);
    audit('admin_note', $id, $note);
    flash('บันทึกหมายเหตุแล้ว', 'ok');
    break;

// ── เปิด/ปิดรับสมัครใหม่ ───────────────────────────────────────
case 'toggle_registration':
    $new = setting('registration_open', '1') === '1' ? '0' : '1';
    $db->prepare("UPDATE settings SET `value`=? WHERE `key`='registration_open'")->execute([$new]);
    audit('registration', null, $new === '1' ? 'เปิด' : 'ปิด');
    flash($new === '1' ? 'เปิดรับสมัครใหม่แล้ว' : 'ปิดรับสมัครใหม่แล้ว (คนเดิมยังบันทึกต่อได้)', 'ok');
    break;

// ── แบบสติกเกอร์ QR ติดกล่องพระ (พระอาจารย์ติ๊กเลือก ก/ข/ค) ──────────
case 'sticker_style':
    $labels = ['a' => 'ก · ขาวดำ กรอบเส้นคู่', 'b' => 'ข · น้ำเงิน-ทอง', 'c' => 'ค · ตราประทับวงกลม'];
    $new = (string)($_POST['style'] ?? '');
    if (!isset($labels[$new])) { flash('กรุณาติ๊กเลือกแบบสติกเกอร์', 'error'); break; }
    $old = setting('amulet_sticker_style', 'a');
    $db->prepare("INSERT INTO settings (`key`, `value`, note) VALUES ('amulet_sticker_style', ?, 'แบบสติกเกอร์ QR ติดกล่องพระ a/b/c (พระอาจารย์เลือกที่หน้าโค้ดองค์พระ)')
                  ON DUPLICATE KEY UPDATE `value`=VALUES(`value`)")->execute([$new]);
    audit('sticker_style', null, ($labels[$old] ?? $old) . ' → ' . $labels[$new]);
    flash('บันทึกแบบสติกเกอร์ "' . $labels[$new] . '" แล้ว', 'ok');
    break;

case 'verify_style':
    $new = (string)($_POST['style'] ?? '');
    if (!isset(VERIFY_STYLES[$new])) { flash('กรุณาติ๊กเลือกแบบหน้าตรวจสอบพระ', 'error'); break; }
    $old = setting('verify_page_style', 'b');
    $lbl = fn($k) => isset(VERIFY_STYLES[$k]) ? VERIFY_STYLES[$k][0] . ' · ' . VERIFY_STYLES[$k][1] : $k;
    $db->prepare("INSERT INTO settings (`key`, `value`, note) VALUES ('verify_page_style', ?, 'แบบหน้าตรวจสอบพระ a=ใบรับรอง / b=น้ำเงิน-ทอง / c=ผลตรวจสอบเรียบ (พระอาจารย์เลือกที่หน้าโค้ดองค์พระ)')
                  ON DUPLICATE KEY UPDATE `value`=VALUES(`value`)")->execute([$new]);
    audit('verify_style', null, $lbl($old) . ' → ' . $lbl($new));
    flash('บันทึกแบบหน้าตรวจสอบพระ "' . $lbl($new) . '" แล้ว', 'ok');
    break;

// ── จำนวนพระทั้งหมด ───────────────────────────────────────────
case 'stock_total':
    $n = (int)($_POST['total'] ?? 0);
    $db->beginTransaction();
    $s = $db->query('SELECT total, allocated FROM stock WHERE id=1 FOR UPDATE')->fetch();
    if ($n < (int)$s['allocated'] || $n > 60000) {
        $db->rollBack();
        flash('จำนวนต้องไม่น้อยกว่าที่อนุมัติไปแล้ว (' . (int)$s['allocated'] . ' องค์)', 'error'); break;
    }
    $db->prepare('UPDATE stock SET total=? WHERE id=1')->execute([$n]);
    audit('stock_total', null, (int)$s['total'] . ' → ' . $n);
    $db->commit();
    flash('ตั้งจำนวนพระทั้งหมดเป็น ' . number_format($n) . ' องค์แล้ว', 'ok');
    break;

// ═══ Phase 3: รอบรับพระ / เช็กอิน / จัดส่ง ════════════════════════

// ── รับพระแล้ว (ที่วัด) / ส่งแล้ว (ไปรษณีย์ + เลขพัสดุ) ─────────────
case 'mark_done':
    $tracking = trim(mb_substr(preg_replace('/\s+/u', '', (string)($_POST['tracking_no'] ?? '')), 0, 60));
    $carrier  = trim(mb_substr(preg_replace('/\s+/u', ' ', (string)($_POST['carrier'] ?? '')), 0, 40));
    $r = mark_done($id, $tracking, $carrier, (string)($_POST['amulet'] ?? ''));
    flash(h($r['msg']), $r['ok'] ? 'ok' : 'error');
    break;

// ── แก้โค้ดองค์พระ (กรอกผิด) — ต้องมีเหตุผล ─────────────────────────────
case 'amulet_edit':
    $r = change_amulet($id, (string)($_POST['amulet'] ?? ''), (string)($_POST['reason'] ?? ''));
    flash(h($r['msg']), $r['ok'] ? 'ok' : 'error');
    break;

case 'undo_done':
    $r = undo_done($id);
    flash(h($r['msg']), $r['ok'] ? 'ok' : 'error');
    break;

// ── วันรับพระ: ทางเข้า เช็กอินเข้า (นั่งรอ) / ยกเลิก (กดผิด) ────────────────
case 'mark_arrived':
    $r = mark_arrived($id);
    flash(h($r['msg']), $r['ok'] ? 'ok' : 'error');
    break;

case 'undo_arrived':
    $r = undo_arrived($id);
    flash(h($r['msg']), $r['ok'] ? 'ok' : 'error');
    break;

// ── ทีมงานเลือกวัน/รอบแทน (โทรมาขอ / ผู้สูงอายุ) — ข้ามกำหนดวันล่วงหน้า แต่ยังเช็กที่ว่าง ──
case 'book_slot':
    $a = $needApp();
    $r = book_slot($id, (int)($_POST['slot_id'] ?? 0), true);
    if ($r['ok'] && !empty($r['label'])) {
        audit('book_slot', $id, $r['label']);
        notify((int)$a['user_id'], 'info', 'ทีมงานจองวัน/รอบรับพระให้ท่านแล้ว: ' . $r['label']);
    }
    flash(h($r['msg']), $r['ok'] ? 'ok' : 'error');
    break;

case 'release_slot':
    $a = $needApp();
    if (in_array($a['status'], ['received', 'shipped'], true)) { flash('รับพระแล้ว — ยกเลิกรอบไม่ได้', 'error'); break; }
    if (release_slot($id)) {
        audit('release_slot', $id);
        notify((int)$a['user_id'], 'info', 'ทีมงานยกเลิกวัน/รอบรับพระที่ท่านจองไว้ — กรุณาเลือกรอบใหม่ที่เมนู "บัตรคิว"');
        flash('ยกเลิกรอบแล้ว (คืนที่นั่ง) · แจ้งสมาชิกแล้ว', 'ok');
    } else flash('ยังไม่ได้จองรอบ', 'info');
    break;

// ── ที่อยู่จัดส่ง (ทีมงานกรอก/แก้แทน) ─────────────────────────────
case 'delivery_save':
    $a = $needApp();
    if ($a['status'] === 'shipped') { flash('ส่งแล้ว — แก้ที่อยู่ไม่ได้', 'error'); break; }
    $feeBefore = load_delivery($id)['fee_status'] ?? null;
    $r = save_delivery($id, $_POST);
    if (!$r['ok']) { flash('ที่อยู่ไม่ครบ: ' . h(implode(' · ', $r['err'])), 'error'); break; }
    audit('delivery_save', $id, $r['data']['postcode']);
    $dv = load_delivery($id);
    if ($feeBefore === null && ($dv['fee_status'] ?? null) === 'unpaid') {   // เพิ่งเริ่มเก็บค่าส่ง → แจ้งสมาชิก
        notify((int)$a['user_id'], 'info', 'ทีมงานบันทึกที่อยู่จัดส่งให้ท่านแล้ว · ค่าจัดส่ง ' . fee_baht($dv['fee_amount'])
            . ' กรุณาโอนและแนบสลิปที่เมนู "บัตรคิว" ภายใน ' . thai_date_short($dv['fee_due_date']));
        flash('บันทึกที่อยู่จัดส่งแล้ว · เริ่มเก็บค่าจัดส่ง ' . h(fee_baht($dv['fee_amount'])) . ' (ชำระภายใน ' . h(thai_date_short($dv['fee_due_date'])) . ') · แจ้งสมาชิกแล้ว', 'ok');
        break;
    }
    flash('บันทึกที่อยู่จัดส่งแล้ว', 'ok');
    break;

// ── ค่าจัดส่ง: ตรวจสลิป / เงินสด / ยกเว้น / คืนเงิน (lib/shipfee.php) ──────────
case 'fee':
    $r = fee_admin($id, (string)($_POST['op'] ?? ''), (string)($_POST['note'] ?? ''));
    flash(h($r['msg']), $r['ok'] ? 'ok' : 'error');
    break;

// ── สละสิทธิ์ (เลยกำหนดชำระค่าส่ง / สมาชิกขอสละ) · ยกเลิกสละสิทธิ์ (กดผิด) ───
case 'withdraw':
    $r = withdraw_application($id, (string)($_POST['reason'] ?? ''));
    flash(h($r['msg']), $r['ok'] ? 'ok' : 'error');
    break;

case 'unwithdraw':
    $r = unwithdraw_application($id);
    flash(h($r['msg']), $r['ok'] ? 'ok' : 'error');
    break;

// ── สร้างรอบรับพระ (วัน × 3 รอบ) ──────────────────────────────────
case 'slots_generate':
    $grp = (int)($_POST['group_no'] ?? 1);
    $from = (string)($_POST['from'] ?? ''); $to = (string)($_POST['to'] ?? '') ?: $from;
    $cap = (int)($_POST['capacity'] ?? setting_int('default_round_capacity', 30));
    if (!in_array($grp, [1, 2], true) || !valid_ymd($from) || !valid_ymd($to) || $to < $from) { flash('วันที่ไม่ถูกต้อง', 'error'); break; }
    if (days_inclusive($from, $to) > 31) { flash('สร้างได้ครั้งละไม่เกิน 31 วัน', 'error'); break; }
    if ($cap < 1 || $cap > 2000) { flash('ยอดต่อรอบต้องอยู่ระหว่าง 1–2000', 'error'); break; }
    $n = generate_slots($from, $to, $grp, $cap);
    audit('slots_generate', null, "กลุ่ม $grp · $from ถึง $to · $cap/รอบ · ใหม่ $n รอบ");
    flash($n ? "สร้างรอบใหม่ <b>$n</b> รอบแล้ว (กลุ่ม $grp · รอบละ $cap คน)" : 'ไม่มีรอบใหม่ — วัน/รอบเหล่านี้มีอยู่แล้ว (แก้ยอดได้ที่ตาราง)', $n ? 'ok' : 'info');
    break;

// ── แก้ยอดต่อรอบ + เปิด/ปิดรอบ (ทั้งตาราง) ────────────────────────
case 'slots_update':
    $caps = (array)($_POST['cap'] ?? []); $open = (array)($_POST['open'] ?? []);
    $db->beginTransaction();
    $rows = $db->query('SELECT id, slot_date, round_code, capacity, booked, is_open FROM pickup_slots FOR UPDATE')->fetchAll();
    $changed = []; $bad = [];
    $up = $db->prepare('UPDATE pickup_slots SET capacity=?, is_open=? WHERE id=?');
    foreach ($rows as $r) {
        $sid = (int)$r['id'];
        if (!array_key_exists($sid, $caps)) continue;           // ไม่ได้อยู่ในฟอร์ม
        $c = (int)$caps[$sid]; $o = isset($open[$sid]) ? 1 : 0;
        if ($c < (int)$r['booked'] || $c > 2000) { $bad[] = thai_date_short($r['slot_date']) . ' ' . ROUND_LABEL[$r['round_code']]; continue; }
        if ($c !== (int)$r['capacity'] || $o !== (int)$r['is_open']) {
            $up->execute([$c, $o, $sid]);
            $changed[] = $r['slot_date'] . ' ' . $r['round_code'] . ' ' . $r['capacity'] . '→' . $c . ($o ? '' : ' ปิด');
        }
    }
    $db->commit();
    if ($changed) audit('slots_update', null, implode(', ', $changed));
    $msg = $changed ? 'บันทึกแล้ว ' . count($changed) . ' รอบ' : 'ไม่มีอะไรเปลี่ยน';
    if ($bad) $msg .= '<br><b>ไม่ได้แก้:</b> ' . h(implode(', ', $bad)) . ' (ยอดต้องไม่น้อยกว่าจำนวนที่จองแล้ว)';
    flash($msg, $bad ? 'warn' : ($changed ? 'ok' : 'info'));
    break;

default:
    flash('ไม่รู้จักคำสั่งนี้', 'error');
}

redirect($back);
