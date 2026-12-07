<?php
// ─────────────────────────────────────────────────────────────
//  shipfee.php — ค่าจัดส่งทางไปรษณีย์ (7 ธ.ค. 69 · คำตอบพระอาจารย์ 7 ข้อ: proposal-shipping-fee.md)
//  ต้องรัน migrations/2026-12-07-shipping-fee.sql ก่อน (คอลัมน์ fee_* ในตาราง deliveries)
//
//  - พระอาจารย์เปิด/ปิดเก็บค่าส่งเอง (ตั้งค่า → shipping_fee_enabled · ค่าเริ่ม ปิด = ส่งฟรี)
//  - เริ่มนับ "ต้องชำระภายใน N วัน" ตอนบันทึกที่อยู่ (หรือวันที่เปิดเก็บค่าส่ง สำหรับคนที่กรอกที่อยู่ไว้แล้ว)
//  - สมาชิกแนบสลิป → พระอาจารย์ตรวจเอง (ถูกต้อง / ไม่ถูกต้อง) · ทีมงานบันทึก "รับเงินสด" แทนได้ · ติ๊กยกเว้นรายคนได้
//  - ต้องชำระก่อนจึงกด "ส่งแล้ว" / พิมพ์ใบปะหน้าได้ · เลยกำหนด = ขึ้นแท็บ "เลยกำหนด" แล้วพระอาจารย์กด "สละสิทธิ์" เอง
//  - จ่ายแล้วแต่ส่งไม่ได้ (สละสิทธิ์ / ย้ายมารับที่วัด ฯลฯ) → สมาชิกเลือก "บริจาค" หรือ "ขอโอนคืน" → พระอาจารย์กด "โอนคืนแล้ว"
//
//  fee_status: NULL = ไม่เก็บ · unpaid · pending (รอตรวจสลิป) · paid · rejected (สลิปไม่ถูกต้อง) · waived (ยกเว้น)
// ─────────────────────────────────────────────────────────────

const FEE_STATUS = [
    'unpaid'   => 'ยังไม่ชำระ',
    'pending'  => 'รอตรวจสลิป',
    'paid'     => 'ชำระแล้ว',
    'rejected' => 'สลิปไม่ถูกต้อง',
    'waived'   => 'ยกเว้นค่าส่ง',
];
/** ยังไม่ได้ชำระ (ถ้าเปิดเก็บค่าส่งอยู่ = ส่งไม่ได้) */
const FEE_OPEN = ['unpaid', 'pending', 'rejected'];

/** SQL: จ่ายค่าส่งแล้วแต่ส่งไม่ได้ และยังไม่ได้คืน/บริจาค (ใช้กับ a = applications, d = deliveries) */
const FEE_REFUND_SQL = "d.fee_status='paid' AND d.refunded_at IS NULL AND COALESCE(d.refund_choice,'')<>'donate'
    AND (a.status IN ('withdrawn','rejected','out_of_stock') OR (a.group_code LIKE '_.1' AND a.status IN ('approved','received')))";

function fee_on(): bool {
    return setting('shipping_fee_enabled', '0') === '1' && setting_int('shipping_fee', 0) > 0;
}

function fee_days(): int {
    return max(1, setting_int('shipping_fee_days', 7));
}

/** วันครบกำหนดชำระ = วันนี้ + N วัน */
function fee_due_from_today(?int $days = null): string {
    return date('Y-m-d', strtotime(today() . ' +' . ($days ?? fee_days()) . ' days'));
}

function fee_baht($n): string {
    return number_format((float)$n, (float)$n == floor((float)$n) ? 0 : 2) . ' บาท';
}

/** ใบนี้ยังต้องชำระค่าส่งก่อนส่ง (บล็อกปุ่ม "ส่งแล้ว" / ใบปะหน้า) */
function fee_blocks(?array $d): bool {
    return $d && in_array($d['fee_status'] ?? null, FEE_OPEN, true) && fee_on();
}

/** เลยกำหนดชำระ (ยังไม่ส่งสลิป หรือสลิปไม่ถูกต้อง) */
function fee_overdue(?array $d): bool {
    return fee_blocks($d) && in_array($d['fee_status'], ['unpaid', 'rejected'], true)
        && $d['fee_due_date'] && $d['fee_due_date'] < today();
}

/** จ่ายค่าส่งแล้ว แต่ส่งไม่ได้ (ต้องให้สมาชิกเลือก บริจาค / โอนคืน) */
function fee_refund_case(array $app, ?array $d): bool {
    if (!$d || ($d['fee_status'] ?? '') !== 'paid') return false;
    if (in_array($app['status'], ['withdrawn', 'rejected', 'out_of_stock'], true)) return true;
    return is_pickup_group($app['group_code']) && in_array($app['status'], ['approved', 'received'], true);
}

/** เริ่มเก็บค่าส่งของใบนี้ (เปิดเก็บอยู่ + ยังไม่เคยตั้ง) — เรียกหลังบันทึกที่อยู่ */
function fee_start(int $appId): void {
    if (!fee_on()) return;
    db()->prepare("UPDATE deliveries d JOIN applications a ON a.id = d.application_id
                      SET d.fee_status = 'unpaid', d.fee_amount = ?, d.fee_due_date = ?
                    WHERE d.application_id = ? AND d.fee_status IS NULL
                      AND a.status = 'approved' AND a.group_code LIKE '_.2'")
        ->execute([setting_int('shipping_fee'), fee_due_from_today(), $appId]);
}

/**
 * หลังบันทึกหน้าตั้งค่า: ปรับคนที่ยังไม่ชำระให้ตรงค่าตั้งใหม่
 *  - เปิดเก็บอยู่: คนที่กรอกที่อยู่ไว้แล้วแต่ยังไม่มีค่าส่ง → เริ่มนับ N วันจากวันนี้
 *  - เพิ่งเปิด (จากปิด): คนที่ค้างชำระเดิม → ขยายกำหนดเป็นวันนี้ + N วัน (ไม่ให้เลยกำหนดทันที)
 *  - แก้ยอด: คนที่ยังไม่ส่งสลิป / สลิปไม่ถูกต้อง → ใช้ยอดใหม่ (ส่งสลิปแล้ว = ล็อกยอดเดิม)
 * @return int จำนวนคนที่เริ่มเก็บค่าส่งใหม่
 */
function fee_sync_settings(bool $on, int $fee, int $days, bool $justOn, bool $feeChanged): int {
    if (!$on || $fee <= 0) return 0;
    $db  = db();
    $due = fee_due_from_today(max(1, $days));
    $cond = "d.fee_status IS NULL AND a.status = 'approved' AND a.group_code LIKE '_.2'
             AND d.recipient_name IS NOT NULL AND d.recipient_phone IS NOT NULL AND d.address IS NOT NULL AND d.postcode IS NOT NULL";
    $users = $db->query("SELECT a.user_id FROM deliveries d JOIN applications a ON a.id = d.application_id WHERE $cond")->fetchAll(PDO::FETCH_COLUMN);
    $db->prepare("UPDATE deliveries d JOIN applications a ON a.id = d.application_id
                     SET d.fee_status = 'unpaid', d.fee_amount = ?, d.fee_due_date = ? WHERE $cond")->execute([$fee, $due]);
    foreach ($users as $u) {
        notify((int)$u, 'info', 'ค่าจัดส่งพระทางไปรษณีย์ ' . fee_baht($fee) . ' · กรุณาโอนและแนบสลิปที่เมนู "บัตรคิว" ภายใน '
            . thai_date_short($due) . ' (เลยกำหนด ถือว่าสละสิทธิ์)');
    }
    $n = count($users);
    if ($justOn) {
        $db->prepare("UPDATE deliveries SET fee_due_date = GREATEST(COALESCE(fee_due_date, ?), ?)
                       WHERE fee_status IN ('unpaid','rejected')")->execute([$due, $due]);
    }
    if ($feeChanged) {
        $db->prepare("UPDATE deliveries SET fee_amount = ? WHERE fee_status IN ('unpaid','rejected')")->execute([$fee]);
    }
    return $n;
}

/** จำนวนสลิปค่าส่งที่รอพระอาจารย์ตรวจ (ตัวเลขที่เมนู "จัดส่ง") — ยังไม่ได้รัน migration = 0 */
function fee_pending_count(): int {
    try {
        return (int)db()->query("SELECT COUNT(*) FROM deliveries d JOIN applications a ON a.id = d.application_id
                                  WHERE d.fee_status = 'pending' AND a.status = 'approved'")->fetchColumn();
    } catch (PDOException $e) {
        return 0;
    }
}

// ── ฝั่งสมาชิก ─────────────────────────────────────────────────

/** สมาชิกแนบสลิปค่าส่ง (input name="fee_slip") */
function fee_submit_slip(array $app): array {
    if (!function_exists('save_upload')) require_once __DIR__ . '/upload.php';
    $d = load_delivery((int)$app['id']);
    if ($app['status'] !== 'approved' || is_pickup_group($app['group_code']) || !fee_blocks($d)) {
        return ['ok' => false, 'msg' => 'ตอนนี้ไม่ต้องแนบสลิปค่าจัดส่ง'];
    }
    $up = save_upload('fee_slip', 'shipfee');
    if (!$up['ok'])          return ['ok' => false, 'msg' => $up['error']];
    if (!empty($up['empty'])) return ['ok' => false, 'msg' => 'กรุณาเลือกรูปสลิปก่อนกดส่ง'];
    db()->prepare("UPDATE deliveries SET fee_slip_path = ?, fee_slip_at = NOW(), fee_status = 'pending', fee_note = NULL
                    WHERE application_id = ?")->execute([$up['path'], (int)$app['id']]);
    return ['ok' => true, 'msg' => 'ส่งสลิปค่าจัดส่งแล้ว — รอพระอาจารย์ตรวจ ผลจะแจ้งที่เมนูข่าวสาร'];
}

/** จ่ายแล้วแต่ส่งไม่ได้ → สมาชิกเลือก บริจาค / ขอโอนคืน (เปลี่ยนได้จนกว่าพระอาจารย์จะโอนคืน) */
function fee_refund_choose(array $app, string $choice, string $account): array {
    $d = load_delivery((int)$app['id']);
    if (!fee_refund_case($app, $d) || $d['refunded_at']) return ['ok' => false, 'msg' => 'รายการนี้ไม่ต้องเลือกแล้ว'];
    if (!in_array($choice, ['donate', 'refund'], true))  return ['ok' => false, 'msg' => 'กรุณาเลือก บริจาค หรือ ขอโอนคืน'];
    $account = trim(mb_substr((string)preg_replace('/[ \t]+/u', ' ', str_replace("\r", '', $account)), 0, 255));
    if ($choice === 'refund' && mb_strlen($account) < 8) {
        return ['ok' => false, 'msg' => 'กรุณากรอกบัญชีที่จะรับเงินคืน (ชื่อบัญชี + ธนาคาร + เลขบัญชี หรือเบอร์พร้อมเพย์)'];
    }
    db()->prepare('UPDATE deliveries SET refund_choice = ?, refund_account = ? WHERE application_id = ?')
        ->execute([$choice, $choice === 'refund' ? $account : null, (int)$app['id']]);
    return ['ok' => true, 'msg' => $choice === 'donate'
        ? 'อนุโมทนาบุญ บันทึกว่าท่านบริจาคค่าจัดส่งแล้ว'
        : 'บันทึกแล้ว — พระอาจารย์จะโอนคืนตามบัญชีที่ท่านแจ้ง ผลจะแจ้งที่เมนูข่าวสาร'];
}

// ── ฝั่งพระอาจารย์ / ทีมงาน ─────────────────────────────────────

/**
 * จัดการค่าส่ง 1 ใบ: slip_ok · slip_bad · cash · waive · unwaive · undo · refund_done · refund_donate · refund_request
 * @return array{ok:bool, msg:string}
 */
function fee_admin(int $appId, string $do, string $note = ''): array {
    $db = db();
    $note = trim(mb_substr((string)preg_replace('/\s+/u', ' ', $note), 0, 255));
    $db->beginTransaction();
    try {
        $st = $db->prepare('SELECT a.id, a.user_id, a.status, a.group_code, a.queue_no FROM applications a WHERE a.id = ? FOR UPDATE');
        $st->execute([$appId]);
        $app = $st->fetch();
        if (!$app) { $db->rollBack(); return ['ok' => false, 'msg' => 'ไม่พบใบสมัคร']; }
        $st = $db->prepare('SELECT * FROM deliveries WHERE application_id = ? FOR UPDATE');
        $st->execute([$appId]);
        $d  = $st->fetch() ?: null;
        $fs = $d['fee_status'] ?? null;
        $u  = (int)$app['user_id'];
        $q  = 'คิว ' . queue_label($app['queue_no']);
        $fail = function (string $m) use ($db): array { $db->rollBack(); return ['ok' => false, 'msg' => $m]; };
        $amt  = $d && $d['fee_amount'] !== null ? fee_baht($d['fee_amount']) : '';

        switch ($do) {
        case 'slip_ok':
            if ($fs !== 'pending') return $fail('ไม่มีสลิปที่รอตรวจ');
            $db->prepare("UPDATE deliveries SET fee_status='paid', fee_method='slip', fee_paid_at=NOW(), fee_checked_by=?, fee_note=NULL WHERE application_id=?")
               ->execute([uid(), $appId]);
            audit('fee_slip_ok', $appId, "$q · $amt");
            notify($u, 'info', 'พระอาจารย์ตรวจสลิปค่าจัดส่งของท่านแล้ว ถูกต้อง (' . $amt . ') · รอจัดส่ง เลขพัสดุจะแจ้งที่เมนูข่าวสาร');
            $msg = 'บันทึก "สลิปถูกต้อง" แล้ว · แจ้งสมาชิกแล้ว';
            break;

        case 'slip_bad':
            if ($fs !== 'pending') return $fail('ไม่มีสลิปที่รอตรวจ');
            if ($note === '')      return $fail('กรุณาใส่เหตุผลที่สลิปไม่ถูกต้อง (สมาชิกจะเห็น)');
            $db->prepare("UPDATE deliveries SET fee_status='rejected', fee_note=?, fee_checked_by=? WHERE application_id=?")
               ->execute([$note, uid(), $appId]);
            audit('fee_slip_bad', $appId, "$q · $note");
            notify($u, 'rejected', 'สลิปค่าจัดส่งยังไม่ถูกต้อง — ' . $note . ' · กรุณาแนบสลิปใหม่ที่เมนู "บัตรคิว"'
                . ($d['fee_due_date'] ? ' ภายใน ' . thai_date_short($d['fee_due_date']) : ''));
            $msg = 'บันทึก "สลิปไม่ถูกต้อง" แล้ว · แจ้งเหตุผลถึงสมาชิกแล้ว';
            break;

        case 'cash':
            if (!in_array($fs, FEE_OPEN, true)) return $fail('ใบนี้ไม่มีค่าส่งค้างชำระ');
            $db->prepare("UPDATE deliveries SET fee_status='paid', fee_method='cash', fee_paid_at=NOW(), fee_checked_by=?, fee_note=? WHERE application_id=?")
               ->execute([uid(), $note ?: null, $appId]);
            audit('fee_cash', $appId, "$q · $amt" . ($note ? " · $note" : ''));
            notify($u, 'info', 'ทีมงานบันทึกรับเงินสดค่าจัดส่งของท่านแล้ว (' . $amt . ') · รอจัดส่ง');
            $msg = 'บันทึก "รับเงินสดแล้ว" (' . $amt . ')';
            break;

        case 'waive':
            if ($fs === 'paid')   return $fail('ชำระแล้ว — ถ้าจะยกเว้น ให้กด "ยกเลิกชำระแล้ว" ก่อน');
            if ($fs === 'waived') return $fail('ยกเว้นไว้แล้ว');
            $db->prepare("INSERT INTO deliveries (application_id, fee_status, fee_note, fee_checked_by) VALUES (?, 'waived', ?, ?)
                          ON DUPLICATE KEY UPDATE fee_status='waived', fee_note=VALUES(fee_note), fee_checked_by=VALUES(fee_checked_by)")
               ->execute([$appId, $note ?: null, uid()]);
            audit('fee_waive', $appId, $q . ($note ? " · $note" : ''));
            if ($fs) notify($u, 'info', 'พระอาจารย์ยกเว้นค่าจัดส่งให้ท่านแล้ว ไม่ต้องโอน · รอจัดส่ง');
            $msg = 'ยกเว้นค่าจัดส่งแล้ว';
            break;

        case 'unwaive':
            if ($fs !== 'waived') return $fail('ใบนี้ไม่ได้ยกเว้นไว้');
            $ready = $d['recipient_name'] && $d['address'] && $d['postcode'];
            if (fee_on() && $ready && $app['status'] === 'approved') {
                $db->prepare("UPDATE deliveries SET fee_status='unpaid', fee_amount=?, fee_due_date=?, fee_note=NULL WHERE application_id=?")
                   ->execute([setting_int('shipping_fee'), fee_due_from_today(), $appId]);
                notify($u, 'info', 'กรุณาโอนค่าจัดส่ง ' . fee_baht(setting_int('shipping_fee')) . ' และแนบสลิปที่เมนู "บัตรคิว" ภายใน ' . thai_date_short(fee_due_from_today()));
            } else {
                $db->prepare('UPDATE deliveries SET fee_status=NULL, fee_note=NULL WHERE application_id=?')->execute([$appId]);
            }
            audit('fee_unwaive', $appId, $q);
            $msg = 'ยกเลิกการยกเว้นค่าจัดส่งแล้ว';
            break;

        case 'undo':
            if ($fs !== 'paid')               return $fail('ใบนี้ยังไม่ได้บันทึกว่าชำระแล้ว');
            if ($app['status'] === 'shipped') return $fail('ส่งแล้ว — ยกเลิกไม่ได้ (กด "ยกเลิก จัดส่งแล้ว" ก่อน)');
            if ($d['refunded_at'])            return $fail('โอนคืนไปแล้ว — ยกเลิกไม่ได้');
            $back = $d['fee_slip_path'] ? 'pending' : 'unpaid';
            $db->prepare('UPDATE deliveries SET fee_status=?, fee_method=NULL, fee_paid_at=NULL, refund_choice=NULL, refund_account=NULL WHERE application_id=?')
               ->execute([$back, $appId]);
            audit('fee_undo', $appId, "$q · กลับเป็น " . FEE_STATUS[$back]);
            $msg = 'ยกเลิก "ชำระแล้ว" — กลับเป็น "' . FEE_STATUS[$back] . '"';
            break;

        case 'refund_done':
            if (!fee_refund_case($app, $d) || $d['refunded_at']) return $fail('รายการนี้ไม่ต้องโอนคืน');
            if ($d['refund_choice'] === 'donate')                return $fail('สมาชิกเลือกบริจาคไว้แล้ว');
            $db->prepare('UPDATE deliveries SET refunded_at=NOW(), refund_choice=\'refund\' WHERE application_id=?')->execute([$appId]);
            audit('refund_done', $appId, "$q · $amt" . ($note ? " · $note" : ''));
            notify($u, 'info', 'พระอาจารย์โอนคืนค่าจัดส่ง ' . $amt . ' ให้ท่านแล้ว' . ($note ? ' — ' . $note : ''));
            $msg = 'บันทึก "โอนคืนแล้ว" · แจ้งสมาชิกแล้ว';
            break;

        case 'refund_donate':
        case 'refund_request':
            if (!fee_refund_case($app, $d) || $d['refunded_at']) return $fail('รายการนี้ไม่ต้องเลือกแล้ว');
            $choice = $do === 'refund_donate' ? 'donate' : 'refund';
            $db->prepare('UPDATE deliveries SET refund_choice=?, refund_account=? WHERE application_id=?')
               ->execute([$choice, $choice === 'refund' ? ($note ?: $d['refund_account']) : null, $appId]);
            audit('refund_choice', $appId, $q . ' · ' . ($choice === 'donate' ? 'บริจาค' : 'ขอโอนคืน') . ($note ? " · $note" : ''));
            $msg = $choice === 'donate' ? 'บันทึกว่าสมาชิกบริจาคค่าจัดส่งแล้ว' : 'บันทึกว่าสมาชิกขอโอนคืนแล้ว';
            break;

        default:
            return $fail('ไม่รู้จักคำสั่ง');
        }
        $db->commit();
        return ['ok' => true, 'msg' => $msg];
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        throw $e;
    }
}

/**
 * สละสิทธิ์ (เลยกำหนดชำระค่าส่ง / สมาชิกขอสละเอง) — อนุมัติแล้ว → withdrawn · คืนที่นั่งรอบ · คืนพระเข้าสต็อก
 * เลขคิวเดิมเก็บไว้เป็นประวัติ (เลขคิวใหม่ใช้ MAX+1 ไม่ชนกัน)
 */
function withdraw_application(int $appId, string $reason): array {
    $reason = trim(mb_substr((string)preg_replace('/\s+/u', ' ', $reason), 0, 300));
    if ($reason === '') return ['ok' => false, 'msg' => 'กรุณาใส่เหตุผลที่สละสิทธิ์ (สมาชิกจะเห็น)'];
    $db = db();
    $db->beginTransaction();
    try {
        $db->query('SELECT allocated FROM stock WHERE id=1 FOR UPDATE')->fetch();
        $st = $db->prepare('SELECT id, user_id, status, queue_no FROM applications WHERE id=? FOR UPDATE');
        $st->execute([$appId]);
        $app = $st->fetch();
        if (!$app || $app['status'] !== 'approved') {
            $db->rollBack();
            return ['ok' => false, 'msg' => 'สละสิทธิ์ได้เฉพาะใบที่ "อนุมัติแล้ว" และยังไม่ได้รับพระ'];
        }
        $freed = release_slot($appId);
        $db->prepare("UPDATE applications SET status='withdrawn', admin_note=? WHERE id=?")->execute([$reason, $appId]);
        $db->exec('UPDATE stock SET allocated = GREATEST(allocated, 1) - 1 WHERE id=1');
        $d = load_delivery($appId);
        $paid = $d && $d['fee_status'] === 'paid';
        audit('withdraw', $appId, 'คิว ' . queue_label($app['queue_no']) . ' · ' . $reason . ' · คืนสต็อก 1 องค์' . ($freed ? ' · คืนที่นั่งรอบ' : '') . ($paid ? ' · ชำระค่าส่งแล้ว (รอเลือกบริจาค/โอนคืน)' : ''));
        notify((int)$app['user_id'], 'withdrawn', 'สละสิทธิ์รับพระแล้ว — ' . $reason . ' · อนุโมทนาบุญที่ร่วมปฏิบัติ'
            . ($paid ? ' · ค่าจัดส่งที่ชำระไว้ กรุณาเลือก "บริจาค" หรือ "ขอโอนคืน" ที่เมนู "บัตรคิว"' : ''));
        $db->commit();
        return ['ok' => true, 'msg' => 'บันทึกสละสิทธิ์แล้ว · คืนพระเข้าสต็อก 1 องค์' . ($freed ? ' · คืนที่นั่งรอบ' : '') . ' · แจ้งสมาชิกแล้ว'
            . ($paid ? ' · ชำระค่าส่งแล้ว → ดูแท็บ "คืนค่าส่ง" ที่หน้าจัดส่ง' : '')];
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        throw $e;
    }
}

/** ยกเลิกสละสิทธิ์ (กดผิด) — กลับเป็นอนุมัติแล้ว (ต้องยังมีพระเหลือ) · ค่าส่งค้างชำระได้กำหนดใหม่ N วัน */
function unwithdraw_application(int $appId): array {
    $db = db();
    $db->beginTransaction();
    try {
        $stock = $db->query('SELECT total, allocated FROM stock WHERE id=1 FOR UPDATE')->fetch();
        $st = $db->prepare('SELECT id, user_id, status, queue_no FROM applications WHERE id=? FOR UPDATE');
        $st->execute([$appId]);
        $app = $st->fetch();
        if (!$app || $app['status'] !== 'withdrawn') { $db->rollBack(); return ['ok' => false, 'msg' => 'ใบนี้ไม่ได้อยู่ในสถานะสละสิทธิ์']; }
        if ((int)$stock['allocated'] >= (int)$stock['total']) { $db->rollBack(); return ['ok' => false, 'msg' => 'พระหมดแล้ว — ยกเลิกสละสิทธิ์ไม่ได้']; }
        $db->prepare("UPDATE applications SET status='approved', admin_note=NULL WHERE id=?")->execute([$appId]);
        $db->exec('UPDATE stock SET allocated = allocated + 1 WHERE id=1');
        $db->prepare("UPDATE deliveries SET fee_due_date=? WHERE application_id=? AND fee_status IN ('unpaid','rejected')")
           ->execute([fee_due_from_today(), $appId]);
        audit('unwithdraw', $appId, 'คิว ' . queue_label($app['queue_no']) . ' · ตัดสต็อก 1 องค์');
        notify((int)$app['user_id'], 'approved', 'ทีมงานยกเลิกการสละสิทธิ์ของท่านแล้ว · เลขคิว ' . queue_label($app['queue_no']) . ' ใช้ได้ตามเดิม ดูที่เมนู "บัตรคิว"');
        $db->commit();
        return ['ok' => true, 'msg' => 'ยกเลิกสละสิทธิ์แล้ว — กลับเป็น "อนุมัติแล้ว" (คิว ' . queue_label($app['queue_no']) . ')'];
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        throw $e;
    }
}
