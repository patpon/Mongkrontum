<?php
// คำสั่งของ Admin ทั้งหมด (POST เท่านั้น) → ทำแล้ว redirect กลับหน้าเดิม
require dirname(__DIR__) . '/lib/core.php';
require dirname(__DIR__) . '/lib/admin.php';

require_admin();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') redirect('/admin/');
csrf_check();

$db   = db();
$do   = (string)($_POST['do'] ?? '');
$id   = (int)($_POST['id'] ?? 0);
$back = safe_next($_POST['back'] ?? null, $id ? '/admin/member.php?id=' . $id : '/admin/review.php');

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
        if ($r['ok']) { $ok++; $first ??= $r['queue_no']; $last = $r['queue_no']; }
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
        notify((int)$a['user_id'], 'rejected', 'ใบขอรับพระของท่านยังไม่ผ่าน — ' . $reason . ' (สอบถามทีมงานในกลุ่ม Facebook)');
        flash('บันทึก "ไม่ผ่าน" แล้ว · แจ้งสมาชิกแล้ว', 'ok');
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
    if (mb_strlen($nick) > 120) { flash('ชื่อเล่นยาวเกินไป', 'error'); break; }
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
    $db->prepare('UPDATE applications SET group_code=? WHERE id=?')->execute([$g, $id]);
    audit('change_group', $id, $a['group_code'] . ' → ' . $g . ($reason !== '' ? ' · ' . $reason : ''));
    notify((int)$a['user_id'], 'info', 'ทีมงานเปลี่ยนกลุ่มของท่านเป็น ' . GROUP_LABEL[$g] . ($reason !== '' ? ' — ' . $reason : ''));
    $msg = 'เปลี่ยนกลุ่มเป็น <b>' . h(GROUP_LABEL[$g]) . '</b> แล้ว · แจ้งสมาชิกที่ "ข่าวสาร" แล้ว';
    if ($g[0] === '1' && $a['group_code'][0] !== '1' && !$a['verify_method'] && !in_array($a['status'], ['approved'], true))
        $msg .= '<br><b>ย้ายเข้ากลุ่ม 1:</b> ต้องมีสลิปหรือกด "หลวงพี่รับรอง" ก่อนจึงอนุมัติได้';
    if ($a['status'] === 'approved')
        $msg .= '<br><b>อนุมัติแล้ว:</b> เลขคิว ' . (int)$a['queue_no'] . ' คงเดิม · วันรับ/วิธีรับเปลี่ยนตามกลุ่มใหม่';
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

default:
    flash('ไม่รู้จักคำสั่งนี้', 'error');
}

redirect($back);
