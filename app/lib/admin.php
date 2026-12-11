<?php
// ─────────────────────────────────────────────────────────────
//  admin.php — สิทธิ์ Admin + งานหลังบ้าน (Phase 2)
//  ⚠️ อนุมัติ/ให้เลขคิว/ตัดสต็อก ต้องผ่านฟังก์ชันในไฟล์นี้เท่านั้น
//     (TRANSACTION + SELECT … FROM stock FOR UPDATE)
// ─────────────────────────────────────────────────────────────
require_once __DIR__ . '/news.php';
require_once __DIR__ . '/progress.php';
require_once __DIR__ . '/pickup.php';

function is_admin(): bool {
    return (current_user()['role'] ?? '') === 'admin';
}

/** ต้องเป็น Admin — ไม่ได้ login ส่งไปหน้าเข้าสู่ระบบ · Staff ส่งไปหน้าเช็กอิน · อื่นๆ = 403 */
function require_admin(): array {
    auth_required();
    if (!is_admin()) {
        if (is_active_staff()) redirect('/admin/checkin.php');
        http_response_code(403);
        exit('หน้านี้สำหรับทีมงานเท่านั้น');
    }
    return current_user();
}

/** หน้าวันรับพระ (เช็กอิน / มอบพระ): Admin หรือ Staff ที่เปิดสิทธิ์อยู่ */
function require_staff(): array {
    auth_required();
    if (!is_admin() && !is_active_staff()) {
        if ((current_user()['role'] ?? '') === 'staff') redirect('/staff-off.php');   // ปิดสิทธิ์ → หน้า "วันนี้ทีมงานครบแล้ว"
        http_response_code(403);
        exit('หน้านี้สำหรับทีมงานเท่านั้น');
    }
    return current_user();
}

/** คำสั่งใน admin/action.php ที่ Staff กดได้ (วันรับพระเท่านั้น) */
const STAFF_ACTIONS = ['mark_arrived', 'undo_arrived', 'mark_done', 'undo_done'];

/** บันทึกว่า Admin ทำอะไร (ทุก action) */
function audit(string $action, ?int $target_id = null, string $detail = ''): void {
    db()->prepare('INSERT INTO audit_logs (admin_id, action, target_id, detail) VALUES (?,?,?,?)')
        ->execute([uid() ?: null, $action, $target_id, mb_substr($detail, 0, 500) ?: null]);
}

const AUDIT_LABEL = [
    'approve'          => 'อนุมัติ + ให้คิว',
    'unapprove'        => 'ยกเลิกอนุมัติ',
    'reject'           => 'ไม่ผ่าน',
    'reopen'           => 'กลับไปรอตรวจ',
    'rule_revert'      => 'เกณฑ์ใหม่: กลับไปกำลังปฏิบัติ',
    'staff_add'        => 'ทีมงานวันรับพระ: เพิ่ม',
    'staff_on'         => 'ทีมงานวันรับพระ: เปิดสิทธิ์',
    'staff_off'        => 'ทีมงานวันรับพระ: ปิดสิทธิ์',
    'staff_pin'        => 'ทีมงานวันรับพระ: ตั้ง PIN ใหม่',
    'monk_verify'      => 'หลวงพี่รับรอง',
    'monk_unverify'    => 'ยกเลิกหลวงพี่รับรอง',
    'slip_verify'      => 'ยืนยันสลิป',
    'slip_unverify'    => 'ยกเลิกยืนยันสลิป',
    'out_of_stock'     => 'แจ้งพระหมด',
    'reset_pin'        => 'ตั้ง PIN ใหม่',
    'edit_profile'     => 'แก้ชื่อ / คำนำหน้า',
    'set_admin'        => 'ตั้งเป็น Admin',
    'unset_admin'      => 'ถอด Admin',
    'admin_only'       => 'เปลี่ยนเป็นบัญชีผู้ดูแลอย่างเดียว (ลบใบสมัคร)',
    'edit_start_date'  => 'แก้วันเริ่มปฏิบัติ',
    'change_group'     => 'เปลี่ยนกลุ่ม',
    'log_for_member'   => 'กรอกบันทึกแทน',
    'message_reply'    => 'ตอบข้อความสมาชิก',
    'message_delete'   => 'ลบบทสนทนา',
    'admin_note'       => 'แก้หมายเหตุ',
    'settings'         => 'แก้ค่าตั้ง',
    'stock_total'      => 'แก้จำนวนพระทั้งหมด',
    'registration'     => 'เปิด/ปิดรับสมัคร',
    'sticker_style'    => 'เลือกแบบสติกเกอร์ QR',
    'verify_style'     => 'เลือกแบบหน้าตรวจสอบพระ',
    'announce_create'  => 'ลงประกาศ',
    'announce_update'  => 'แก้ประกาศ',
    'export'           => 'Export รายชื่อ',
    'auto_close_registration' => 'ระบบปิดรับสมัครเอง',
    'mark_received'    => 'รับพระแล้ว',
    'mark_shipped'     => 'จัดส่งแล้ว',
    'undo_done'        => 'ยกเลิก รับแล้ว/ส่งแล้ว',
    'mark_arrived'     => 'เช็กอินเข้า (นั่งรอรับพระ)',
    'undo_arrived'     => 'ยกเลิกเช็กอินเข้า',
    'book_slot'        => 'เลือกวัน/รอบแทน',
    'release_slot'     => 'ยกเลิกรอบที่จอง',
    'delivery_save'    => 'แก้ที่อยู่จัดส่ง',
    'slots_generate'   => 'สร้างรอบรับพระ',
    'slots_update'     => 'แก้ยอดรับต่อรอบ',
    'amulet_edit'      => 'แก้โค้ดองค์พระ',
    'withdraw'         => 'สละสิทธิ์',
    'unwithdraw'       => 'ยกเลิกสละสิทธิ์',
    'fee_slip_ok'      => 'ค่าส่ง: สลิปถูกต้อง',
    'fee_slip_bad'     => 'ค่าส่ง: สลิปไม่ถูกต้อง',
    'fee_cash'         => 'ค่าส่ง: รับเงินสด',
    'fee_waive'        => 'ค่าส่ง: ยกเว้น',
    'fee_unwaive'      => 'ค่าส่ง: ยกเลิกยกเว้น',
    'fee_undo'         => 'ค่าส่ง: ยกเลิกชำระแล้ว',
    'fee_activate'     => 'เปิดเก็บค่าส่ง',
    'refund_done'      => 'ค่าส่ง: โอนคืนแล้ว',
    'refund_choice'    => 'ค่าส่ง: บันทึกบริจาค/โอนคืนแทน',
];

/** สถานะที่เรื่องจบแล้ว — Admin เปลี่ยนกลุ่มไม่ได้ */
const GROUP_LOCKED_STATUS = ['received', 'shipped', 'withdrawn'];

/** ป้ายกลุ่มแบบสั้น เช่น "1.1 รับที่วัด" */
function group_short(string $g): string {
    return $g . ($g[2] === '1' ? ' รับที่วัด' : ' จัดส่ง');
}

/** 081-xxx-5678 */
function mask_phone(string $p): string {
    return strlen($p) === 10 ? substr($p, 0, 3) . '-xxx-' . substr($p, 6) : $p;
}

/** SQL: เวลาที่สมาชิก "บันทึกเอง" ครั้งล่าสุด (ศีล/ภาวนา/ทาน + บันทึกสั้นๆ · ไม่นับที่ทีมงานกรอกแทน) · ต้องมี alias a = applications */
const LAST_LOG_SQL = "NULLIF(GREATEST(
        COALESCE((SELECT MAX(pl.updated_at) FROM practice_logs pl WHERE pl.user_id=a.user_id AND pl.entered_by IS NULL), '1000-01-01'),
        COALESCE((SELECT MAX(dn.updated_at) FROM daily_notes dn WHERE dn.user_id=a.user_id AND dn.entered_by IS NULL), '1000-01-01')
    ), '1000-01-01')";

/** ไม่ได้บันทึกเกินกี่วัน ถึงขึ้นสีส้ม (เฉพาะคนที่กำลังปฏิบัติ) */
const LAST_LOG_WARN_DAYS = 2;

/** ผ่านมากี่วันแล้ว (นับตามวันที่ ไม่ใช่ 24 ชม.) */
function days_since(string $datetime): int {
    return (new DateTime(substr($datetime, 0, 10)))->diff(new DateTime(today()))->days;
}

/** "วันนี้" / "เมื่อวาน" / "3 วันก่อน" */
function days_ago_label(int $n): string {
    return $n === 0 ? 'วันนี้' : ($n === 1 ? 'เมื่อวาน' : $n . ' วันก่อน');
}

/** ช่อง "บันทึกล่าสุด": 10 ธ.ค. 2569 / 19:42 น. · 2 วันก่อน — กำลังปฏิบัติแต่หายไปเกิน LAST_LOG_WARN_DAYS วัน = สีส้ม */
function last_log_cell(?string $at, string $status): string {
    $practicing = $status === 'practicing';
    if (!$at) return $practicing ? '<span style="color:var(--warn); font-weight:600">ยังไม่เคยบันทึก</span>' : '<span class="muted">-</span>';
    $n    = days_since($at);
    $warn = $practicing && $n > LAST_LOG_WARN_DAYS;
    return '<div style="white-space:nowrap' . ($warn ? '; color:var(--warn)' : '') . '"' . ($warn ? ' title="ไม่ได้บันทึกเกิน ' . LAST_LOG_WARN_DAYS . ' วัน"' : '') . '>'
         . h(thai_date_short(substr($at, 0, 10))) . '<br><small' . ($warn ? '' : ' class="muted"') . '>' . substr($at, 11, 5) . ' น. · '
         . ($warn ? '<b>' . days_ago_label($n) . '</b>' : days_ago_label($n)) . '</small></div>';
}

function stock_row(): array {
    return db()->query('SELECT total, allocated, delivered FROM stock WHERE id=1')->fetch()
        ?: ['total' => 0, 'allocated' => 0, 'delivered' => 0];
}

function pending_count(): int {
    return (int)db()->query("SELECT COUNT(*) FROM applications WHERE status='pending_review'")->fetchColumn();
}

/**
 * Admin ที่ไม่ได้ร่วมโครงการ (เช่น พระอาจารย์) → ลบใบสมัครได้ ให้เหลือบัญชีผู้ดูแลอย่างเดียว ไม่ถูกนับในสถิติ
 * คืน null = ทำได้ · ข้อความ = เหตุผลที่ทำไม่ได้ (ต้องยังไม่มีข้อมูลการปฏิบัติใดๆ)
 */
function admin_only_block(array $a): ?string {
    if (($a['role'] ?? '') !== 'admin') return 'ทำได้เฉพาะบัญชี Admin';
    if (!in_array($a['status'], ['practicing', 'completed', 'rejected'], true) || $a['queue_no'])
        return 'ใบสมัครอยู่ในสถานะ "' . (APP_STATUS[$a['status']] ?? $a['status']) . '" — ลบไม่ได้';
    $db = db();
    $n = function (string $sql, int $v) use ($db): int { $st = $db->prepare($sql); $st->execute([$v]); return (int)$st->fetchColumn(); };
    if ($n('SELECT COUNT(*) FROM practice_logs WHERE user_id=?', (int)$a['user_id'])
      + $n('SELECT COUNT(*) FROM daily_notes WHERE user_id=?', (int)$a['user_id'])) return 'มีบันทึกการปฏิบัติแล้ว — ลบไม่ได้';
    if ($n('SELECT COUNT(*) FROM evidence WHERE application_id=?', (int)$a['id']))   return 'มีสลิปแนบแล้ว — ลบไม่ได้';
    if ($n('SELECT COUNT(*) FROM deliveries WHERE application_id=?', (int)$a['id'])) return 'มีข้อมูลจัดส่งแล้ว — ลบไม่ได้';
    return null;
}

/** ORDER BY ของรายการรอตรวจ / อนุมัติทั้งหมด (ตามค่าตั้ง queue_order) */
function queue_order_sql(): string {
    return setting('queue_order', 'submitted_at') === 'completed_at'
        ? 'a.completed_at IS NULL, a.completed_at, a.submitted_at, a.id'
        : 'a.submitted_at IS NULL, a.submitted_at, a.completed_at, a.id';
}

/**
 * อนุมัติ 1 ใบ + ให้เลขคิวถัดไป + ตัดสต็อก (allocated+1)
 * @return array{ok:bool, msg:string, queue_no?:int, soldout?:bool}
 */
function approve_application(int $appId): array {
    $db = db();
    $db->beginTransaction();
    try {
        $stock = $db->query('SELECT total, allocated FROM stock WHERE id=1 FOR UPDATE')->fetch();
        $st = $db->prepare('SELECT a.*, (SELECT COUNT(*) FROM evidence e WHERE e.application_id=a.id) AS ev
                              FROM applications a WHERE a.id=? FOR UPDATE');
        $st->execute([$appId]);
        $app = $st->fetch();

        $fail = null;
        if (!$stock)                                  $fail = 'ไม่พบข้อมูลสต็อกพระ';
        elseif (!$app)                                $fail = 'ไม่พบใบสมัคร';
        elseif ($app['status'] !== 'pending_review')  $fail = 'ใบสมัครนี้ไม่ได้อยู่ในสถานะรอตรวจ (' . (APP_STATUS[$app['status']] ?? $app['status']) . ')';
        elseif (empty(calc_progress($app, false)['all'])) $fail = 'ยังปฏิบัติไม่ครบตามเกณฑ์ (ทาน · ภาวนา · ศีล/บันทึก 30 วัน) — เปิดหน้ารายละเอียดสมาชิกเพื่อดูความคืบหน้า';
        elseif ($app['group_code'][0] === '1' && !$app['verify_method'] && (int)$app['ev'] === 0)
                                                      $fail = 'กลุ่ม 1 ยังไม่มีสลิป — กด "หลวงพี่รับรอง" ก่อน หรือให้สมาชิกแนบสลิป';
        elseif ((int)$stock['allocated'] >= (int)$stock['total']) {
            $db->rollBack();
            return ['ok' => false, 'soldout' => true, 'msg' => 'พระหมดแล้ว (อนุมัติครบ ' . (int)$stock['total'] . ' องค์)'];
        }
        if ($fail) { $db->rollBack(); return ['ok' => false, 'msg' => $fail]; }

        $q = (int)$db->query('SELECT COALESCE(MAX(queue_no), 0) + 1 FROM applications')->fetchColumn();
        $isG1 = $app['group_code'][0] === '1';
        $db->prepare("UPDATE applications SET status='approved', queue_no=?, approved_at=NOW(), approved_by=?,
                        verify_method = COALESCE(verify_method, ?), verified_by = COALESCE(verified_by, ?)
                      WHERE id=?")
           ->execute([$q, uid(), $isG1 ? 'slip' : null, $isG1 ? uid() : null, $appId]);
        $db->exec('UPDATE stock SET allocated = allocated + 1 WHERE id=1');
        if (!$app['qr_token']) $db->prepare('UPDATE applications SET qr_token=? WHERE id=?')->execute([bin2hex(random_bytes(16)), $appId]);

        audit('approve', $appId, 'เลขคิว ' . queue_label($q));
        $open = member_booking_state(['status' => 'approved'] + $app)['ok'];
        $how = is_pickup_group($app['group_code'])
            ? ($open ? 'เลือกวันและรอบรับพระได้ที่เมนู "บัตรคิว"' : 'วัน/รอบนัดรับที่วัด ทีมงานจะประกาศให้เลือกเร็วๆ นี้')
            : ($open ? 'กรอกที่อยู่จัดส่งได้ที่เมนู "บัตรคิว"' : 'ทีมงานจะแจ้งขั้นตอนจัดส่งทางไปรษณีย์');
        notify((int)$app['user_id'], 'approved', 'อนุโมทนาบุญ ใบขอรับพระของท่านได้รับอนุมัติแล้ว · เลขคิว ' . queue_label($q) . ' · ' . $how);
        $db->commit();
        return ['ok' => true, 'queue_no' => $q, 'msg' => 'อนุมัติแล้ว เลขคิว ' . queue_label($q)];
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        throw $e;
    }
}

/** ยกเลิกอนุมัติ (กดผิด) → กลับไปรอตรวจ + คืนสต็อก */
function unapprove_application(int $appId): array {
    $db = db();
    $db->beginTransaction();
    try {
        $db->query('SELECT allocated FROM stock WHERE id=1 FOR UPDATE')->fetch();
        $st = $db->prepare('SELECT user_id, status, queue_no FROM applications WHERE id=? FOR UPDATE');
        $st->execute([$appId]);
        $app = $st->fetch();
        if (!$app || $app['status'] !== 'approved') {
            $db->rollBack();
            return ['ok' => false, 'msg' => 'ยกเลิกได้เฉพาะใบที่ "อนุมัติแล้ว" และยังไม่ได้รับพระ'];
        }
        $freed = release_slot($appId);   // คืนที่นั่งรอบที่จองไว้
        $db->prepare("UPDATE applications SET status='pending_review', queue_no=NULL, approved_at=NULL, approved_by=NULL WHERE id=?")
           ->execute([$appId]);
        $db->exec('UPDATE stock SET allocated = GREATEST(allocated, 1) - 1 WHERE id=1');
        audit('unapprove', $appId, 'คืนเลขคิว ' . queue_label($app['queue_no']) . ($freed ? ' · คืนที่นั่งรอบ' : ''));
        notify((int)$app['user_id'], 'review', 'ทีมงานขอตรวจใบขอรับพระของท่านอีกครั้ง — เลขคิวเดิมถูกยกเลิกชั่วคราว');
        $db->commit();
        return ['ok' => true, 'msg' => 'ยกเลิกอนุมัติแล้ว (คืนเลขคิว ' . queue_label($app['queue_no']) . ' · คืนสต็อก 1 องค์)'];
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        throw $e;
    }
}

/** เปลี่ยนสถานะแบบไม่แตะสต็อก (ไม่ผ่าน / กลับไปรอตรวจ / พระหมด) — คืน true ถ้าเปลี่ยนได้ */
function set_status(int $appId, array $from, string $to, ?string $note = null): bool {
    $in = implode(',', array_fill(0, count($from), '?'));
    $sql = "UPDATE applications SET status=?" . ($note !== null ? ', admin_note=?' : '') . " WHERE id=? AND status IN ($in)";
    $args = array_merge([$to], $note !== null ? [$note] : [], [$appId], $from);
    $st = db()->prepare($sql);
    $st->execute($args);
    return $st->rowCount() > 0;
}

/** ใบสมัคร + ข้อมูลผู้สมัคร */
function load_application(int $appId): ?array {
    $st = db()->prepare('SELECT a.*, u.name_prefix, u.display_name, u.nickname, u.phone, u.line_id, u.province,
                                u.role, u.staff_enabled, u.created_at AS user_created_at
                           FROM applications a JOIN users u ON u.id=a.user_id WHERE a.id=?');
    $st->execute([$appId]);
    return $st->fetch() ?: null;
}

/** ค่าตั้งที่ Admin แก้ได้จากหน้า "ตั้งค่า" [ชนิด, ชื่อ, คำอธิบาย, ตัวเลือก] */
const ADMIN_SETTINGS = [
    'รับสมัคร / ส่งขอรับพระ' => [
        'registration_open'  => ['bool', 'เปิดรับสมัครใหม่', 'ปิดแล้วคนเดิมยังบันทึกต่อได้'],
        'submit_open'        => ['bool', 'เปิดปุ่ม "ส่งขอรับพระ"', 'สมาชิกที่ปฏิบัติครบกดส่งให้ทีมงานตรวจได้'],
        'queue_order'        => ['select', 'เรียงรายการรอตรวจตาม', 'ใช้กับปุ่ม "อนุมัติทั้งหมด" ด้วย · เลขคิวออกตามลำดับที่กดอนุมัติเสมอ',
                                 ['submitted_at' => 'ส่งขอรับก่อน', 'completed_at' => 'ปฏิบัติครบก่อน']],
        'near_full_percent'  => ['int', 'ขึ้นป้าย "ใกล้เต็ม" เมื่อถึง (%)', 'ของจำนวนพระทั้งหมด'],
        'auto_close_enabled' => ['bool', 'ปิดรับสมัครเองอัตโนมัติ', 'เมื่อ ครบเงื่อนไข+อนุมัติ ≥ จำนวนพระ + โควตาสำรอง'],
        'reserve_quota'      => ['int', 'โควตาสำรอง (คน)', ''],
    ],
    'การบันทึกปฏิบัติ' => [
        'earliest_start_date'  => ['date', 'วันเริ่มปฏิบัติย้อนหลังได้เร็วสุด', 'ว่าง = ย้อนได้ 30 วัน'],
        'backdate_limit_days'  => ['int', 'บันทึกย้อนหลังได้ไม่เกิน (วัน)', ''],
        'catchup_days'         => ['int', 'ช่วงกรอกย้อนหลังวันสมัคร (วันแรก)', 'สำหรับคนที่ปฏิบัติมาก่อนสมัคร'],
        'continue_log_after_approval' => ['bool', 'ส่งขอรับพระแล้ว บันทึกต่อเนื่องได้', 'รอตรวจ/อนุมัติ/รับพระแล้ว · ไม่มีผลกับการตรวจ/เลขคิว · บันทึกถึงวันส่งแก้ไม่ได้'],
    ],
    'วันรับพระ' => [
        'pickup_start_g1'       => ['date', 'กลุ่ม 1 วันแรก', ''],
        'pickup_end_g1'         => ['date', 'กลุ่ม 1 วันสุดท้าย', ''],
        'pickup_start_g2'       => ['date', 'กลุ่ม 2 วันเริ่มรับ', 'ว่าง = รอพระอาจารย์ประกาศ'],
        'pickup_booking_open'   => ['bool', 'เปิดให้เลือกวัน/รอบ + กรอกที่อยู่จัดส่ง', 'สมาชิกที่อนุมัติแล้ว · ปิด = ดูได้อย่างเดียว'],
        'pickup_g2_open'        => ['bool', 'เปิดให้กลุ่ม 2 เลือกวัน/รอบ / กรอกที่อยู่', 'เปิดเมื่อมีพระเหลือจากกลุ่ม 1 · สร้างรอบกลุ่ม 2 ที่หน้า "รอบรับพระ"'],
        'default_round_capacity'=> ['int', 'ยอดรับพระต่อรอบ (ตั้งต้น)', 'รอยืนยัน 30–50'],
        'round_morning'         => ['text', 'เวลารอบเช้า', ''],
        'round_afternoon'       => ['text', 'เวลารอบบ่าย', ''],
        'round_evening'         => ['text', 'เวลารอบค่ำ', ''],
    ],
    'ค่าจัดส่งทางไปรษณีย์' => [
        'shipping_fee_enabled'  => ['bool', 'เก็บค่าจัดส่ง', 'ปิด = ส่งฟรี · เปิด = สมาชิกต้องโอน + แนบสลิปก่อนส่ง (พระอาจารย์ตรวจสลิปที่หน้า "จัดส่ง")'],
        'shipping_fee'          => ['int', 'ค่าจัดส่งต่อ 1 องค์ (บาท)', 'กลุ่ม 1 และ 2 เท่ากัน · แก้ยอดแล้ว คนที่ยังไม่ส่งสลิปเห็นยอดใหม่'],
        'shipping_pay_info'     => ['textarea', 'วิธีโอนค่าจัดส่ง', 'ชื่อบัญชี / ธนาคาร / เลขบัญชี หรือพร้อมเพย์ — สมาชิกเห็นและกดคัดลอกได้'],
        'shipping_fee_days'     => ['int', 'ต้องชำระภายใน (วัน)', 'นับจากวันบันทึกที่อยู่ · เลยกำหนด = ถือว่าสละสิทธิ์ (พระอาจารย์กด "สละสิทธิ์" เอง)'],
        'shipping_note'         => ['textarea', 'ข้อความเรื่องจัดส่ง', 'เช่น ส่งทาง EMS ภายในกี่วัน — แสดงในหน้ากรอกที่อยู่'],
    ],
    'โค้ดองค์พระ (เลขบนองค์พระ)' => [
        'amulet_no_min' => ['int', 'เลขแรก', ''],
        'amulet_no_max' => ['int', 'เลขสุดท้าย', 'สร้าง 1,250 องค์ — รอยืนยันช่วงเลขจริง'],
        'amulet_digits' => ['int', 'จำนวนหลัก', 'เช่น 4 = 0001'],
        'verify_page_style'    => ['select', 'แบบหน้าตรวจสอบพระ (หลังสแกน QR)', 'ดูตัวอย่างทั้ง 3 แบบที่หน้า "โค้ดองค์พระ"',
                                   ['a' => 'ก · ใบรับรอง (ครีม-ทอง)', 'b' => 'ข · น้ำเงิน-ทอง', 'c' => 'ค · ผลตรวจสอบเรียบ']],
        'amulet_sticker_style' => ['select', 'แบบสติกเกอร์ QR ติดกล่องพระ', 'ดูตัวอย่างที่หน้า "โค้ดองค์พระ"',
                                   ['a' => 'ก · ขาวดำ กรอบเส้นคู่', 'b' => 'ข · น้ำเงิน-ทอง (ต้องพิมพ์สี)', 'c' => 'ค · ตราประทับวงกลม']],
    ],
    'ข้อความ / ลิงก์' => [
        'teacher_message'    => ['textarea', 'ข้อความจากพระอาจารย์', 'แสดงในแอป + ใช้แจ้งตอนพระหมด'],
        'video_url'          => ['text', 'ลิงก์คลิปอธิบายกติกา', ''],
        'facebook_group_url' => ['text', 'ลิงก์กลุ่ม Facebook', ''],
    ],
];
