<?php
// ─────────────────────────────────────────────────────────────
//  pickup.php — Phase 3: รอบรับพระที่วัด · QR บัตรคิว · จัดส่ง · รับพระแล้ว
//  ⚠️ จอง/เปลี่ยนรอบ ต้องผ่าน book_slot() เท่านั้น (TRANSACTION + FOR UPDATE ที่ applications → pickup_slots)
//     รับแล้ว/ส่งแล้ว ต้องผ่าน mark_done() (ล็อก stock ก่อน เหมือน approve_application)
// ─────────────────────────────────────────────────────────────

require_once __DIR__ . '/shipfee.php';   // ค่าจัดส่งทางไปรษณีย์ (fee_*)

const ROUND_LABEL = ['morning' => 'รอบเช้า', 'afternoon' => 'รอบบ่าย', 'evening' => 'รอบค่ำ'];
const ROUND_DEFAULT_TIME = ['morning' => '08:00–10:00', 'afternoon' => '13:00–16:00', 'evening' => '17:00–20:00'];

/** เวลาของรอบจากค่าตั้ง เช่น "08:00–10:00" */
function round_time(string $code): string {
    return setting('round_' . $code, ROUND_DEFAULT_TIME[$code] ?? '') ?: (ROUND_DEFAULT_TIME[$code] ?? '');
}

/** รับที่วัด (x.1) หรือไม่ — ไม่ใช่ = จัดส่ง (x.2) */
function is_pickup_group(string $groupCode): bool {
    return ($groupCode[2] ?? '') === '1';
}

/** "รอบเช้า 08:00–10:00 น." */
function round_text(array $slot): string {
    return (ROUND_LABEL[$slot['round_code']] ?? '') . ' ' . round_time($slot['round_code']) . ' น.';   // เวลาตามค่าตั้งล่าสุด
}

function load_slot(?int $slotId): ?array {
    if (!$slotId) return null;
    $st = db()->prepare('SELECT * FROM pickup_slots WHERE id=?');
    $st->execute([$slotId]);
    return $st->fetch() ?: null;
}

/** รอบทั้งหมดของกลุ่ม (เรียงวัน → รอบ) — $fromDate = เฉพาะวันนั้นเป็นต้นไป */
function slots_for_group(int $groupNo, ?string $fromDate = null): array {
    $sql = "SELECT * FROM pickup_slots WHERE group_no=?" . ($fromDate ? ' AND slot_date >= ?' : '')
         . " ORDER BY slot_date, FIELD(round_code,'morning','afternoon','evening')";
    $st = db()->prepare($sql);
    $st->execute($fromDate ? [$groupNo, $fromDate] : [$groupNo]);
    return $st->fetchAll();
}

/** จัดกลุ่มรอบตามวัน: ['2027-03-21' => [slot, slot, slot], …] */
function slots_by_date(array $slots): array {
    $out = [];
    foreach ($slots as $s) $out[$s['slot_date']][] = $s;
    return $out;
}

/**
 * สมาชิกเลือก/เปลี่ยนวัน-รอบ หรือกรอกที่อยู่ได้ไหม (ฝั่งสมาชิก)
 * @return array{ok:bool, why:string}
 */
function member_booking_state(array $app): array {
    if ($app['status'] !== 'approved')               return ['ok' => false, 'why' => 'ใช้ได้เมื่อใบขอรับพระได้รับอนุมัติแล้ว'];
    if (setting('pickup_booking_open', '1') !== '1') return ['ok' => false, 'why' => 'ทีมงานปิดการเลือกวัน/รอบชั่วคราว ติดตามที่เมนูข่าวสาร'];
    if ($app['group_code'][0] === '2' && setting('pickup_g2_open') !== '1')
        return ['ok' => false, 'why' => 'กลุ่ม 2 รอพระอาจารย์ประกาศวันเวลารับพระ (เมื่อมีพระเหลือจากกลุ่ม 1) ติดตามที่เมนูข่าวสาร'];
    return ['ok' => true, 'why' => ''];
}

/** สมาชิกเปลี่ยนรอบเองได้ถึงวันก่อนวันนัด (วันนัดแล้ว = ติดต่อทีมงาน) */
function slot_changeable(?array $slot): bool {
    return !$slot || $slot['slot_date'] > today();
}

/**
 * จอง/เปลี่ยนรอบ (1 คน 1 รอบ) — คืนที่นั่งรอบเดิมให้อัตโนมัติ
 * $byAdmin = ทีมงานเลือกแทน: ข้ามเงื่อนไขวันล่วงหน้า/ปิดรอบ แต่ยังเช็กที่ว่าง
 * @return array{ok:bool, msg:string}
 */
function book_slot(int $appId, int $slotId, bool $byAdmin = false): array {
    $db = db();
    $db->beginTransaction();
    try {
        $st = $db->prepare('SELECT * FROM applications WHERE id=? FOR UPDATE');
        $st->execute([$appId]);
        $app = $st->fetch();
        $fail = null;
        if (!$app)                                    $fail = 'ไม่พบใบสมัคร';
        elseif ($app['status'] !== 'approved')        $fail = 'เลือกรอบได้เฉพาะใบที่อนุมัติแล้ว และยังไม่ได้รับพระ';
        elseif (!is_pickup_group($app['group_code'])) $fail = 'กลุ่มนี้รับทางไปรษณีย์ — ไม่ต้องเลือกรอบ';
        elseif (!$byAdmin && !($s = member_booking_state($app))['ok']) $fail = $s['why'];
        if ($fail) { $db->rollBack(); return ['ok' => false, 'msg' => $fail]; }

        if ((int)$app['pickup_slot_id'] === $slotId) { $db->rollBack(); return ['ok' => true, 'msg' => 'เป็นรอบเดิมอยู่แล้ว']; }

        // ล็อกรอบเดิม + รอบใหม่ (เรียง id กัน deadlock)
        $ids = array_values(array_unique(array_filter([(int)$app['pickup_slot_id'], $slotId])));
        sort($ids);
        $in = implode(',', array_fill(0, count($ids), '?'));
        $st = $db->prepare("SELECT * FROM pickup_slots WHERE id IN ($in) ORDER BY id FOR UPDATE");
        $st->execute($ids);
        $locked = [];
        foreach ($st->fetchAll() as $r) $locked[(int)$r['id']] = $r;
        $new = $locked[$slotId] ?? null;
        $old = $app['pickup_slot_id'] ? ($locked[(int)$app['pickup_slot_id']] ?? null) : null;

        if (!$new)                                              $fail = 'ไม่พบรอบนี้';
        elseif ((int)$new['group_no'] !== (int)$app['group_code'][0]) $fail = 'รอบนี้ไม่ใช่ของกลุ่มท่าน';
        elseif (!$byAdmin && !(int)$new['is_open'])             $fail = 'รอบนี้ปิดแล้ว กรุณาเลือกรอบอื่น';
        elseif (!$byAdmin && $new['slot_date'] <= today())      $fail = 'เลือกได้เฉพาะวันล่วงหน้า (ถึงวันก่อนวันนัด)';
        elseif (!$byAdmin && $old && !slot_changeable($old))    $fail = 'ถึงวันนัดแล้ว เปลี่ยนรอบเองไม่ได้ — ติดต่อทีมงาน';
        elseif ((int)$new['booked'] >= (int)$new['capacity'])   $fail = 'รอบนี้เต็มแล้ว กรุณาเลือกรอบอื่น';
        if ($fail) { $db->rollBack(); return ['ok' => false, 'msg' => $fail]; }

        if ($old) $db->prepare('UPDATE pickup_slots SET booked = GREATEST(booked, 1) - 1 WHERE id=?')->execute([$old['id']]);
        $db->prepare('UPDATE pickup_slots SET booked = booked + 1 WHERE id=?')->execute([$slotId]);
        $db->prepare('UPDATE applications SET pickup_slot_id=?, slot_booked_at=NOW() WHERE id=?')->execute([$slotId, $appId]);
        $db->commit();

        $label = thai_date_long($new['slot_date']) . ' · ' . round_text($new);
        return ['ok' => true, 'msg' => ($old ? 'เปลี่ยนเป็น ' : 'จองแล้ว: ') . $label, 'label' => $label, 'old' => $old];
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        throw $e;
    }
}

/**
 * คืนที่นั่งรอบที่จองไว้ (ยกเลิกอนุมัติ / เปลี่ยนเป็นจัดส่ง / ทีมงานยกเลิกรอบให้)
 * ใช้ได้ทั้งในและนอก TRANSACTION ที่เปิดอยู่
 */
function release_slot(int $appId): bool {
    $db = db();
    $own = !$db->inTransaction();
    if ($own) $db->beginTransaction();
    try {
        $st = $db->prepare('SELECT pickup_slot_id FROM applications WHERE id=? FOR UPDATE');
        $st->execute([$appId]);
        $sid = (int)$st->fetchColumn();
        if ($sid) {
            $db->prepare('SELECT id FROM pickup_slots WHERE id=? FOR UPDATE')->execute([$sid]);
            $db->prepare('UPDATE pickup_slots SET booked = GREATEST(booked, 1) - 1 WHERE id=?')->execute([$sid]);
            $db->prepare('UPDATE applications SET pickup_slot_id=NULL, slot_booked_at=NULL WHERE id=?')->execute([$appId]);
        }
        if ($own) $db->commit();
        return $sid > 0;
    } catch (Throwable $e) {
        if ($own && $db->inTransaction()) $db->rollBack();
        throw $e;
    }
}

/** QR token ของใบสมัคร (สร้างครั้งแรกเมื่อต้องใช้) */
function ensure_qr_token(array $app): string {
    if (!empty($app['qr_token'])) return $app['qr_token'];
    $t = bin2hex(random_bytes(16));
    db()->prepare('UPDATE applications SET qr_token=? WHERE id=? AND qr_token IS NULL')->execute([$t, $app['id']]);
    $st = db()->prepare('SELECT qr_token FROM applications WHERE id=?');
    $st->execute([$app['id']]);
    return (string)$st->fetchColumn();
}

/** ลิงก์ใน QR → หน้าเช็กอินของทีมงาน (สแกนด้วยกล้องมือถือได้เลย) */
function checkin_url(string $token): string {
    $scheme = is_https() ? 'https' : 'http';
    $host   = preg_replace('/[^A-Za-z0-9.:\-]/', '', (string)($_SERVER['HTTP_HOST'] ?? 'localhost'));
    return $scheme . '://' . $host . '/admin/checkin.php?t=' . $token;
}

function load_delivery(int $appId): ?array {
    $st = db()->prepare('SELECT * FROM deliveries WHERE application_id=?');
    $st->execute([$appId]);
    return $st->fetch() ?: null;
}

/** ที่อยู่ครบพอส่งได้ไหม */
function delivery_ready(?array $d): bool {
    return $d && $d['recipient_name'] && $d['recipient_phone'] && $d['address'] && $d['postcode'];
}

/**
 * ตรวจ + บันทึกที่อยู่จัดส่ง (สมาชิกกรอกเอง หรือทีมงานกรอกแทน)
 * @return array{ok:bool, err:array<string,string>, data:array}
 */
function save_delivery(int $appId, array $in): array {
    $v = [
        'recipient_name'  => trim(preg_replace('/\s+/u', ' ', (string)($in['recipient_name'] ?? ''))),
        'recipient_phone' => (string)($in['recipient_phone'] ?? ''),
        'address'         => trim(preg_replace("/[ \t]+/u", ' ', str_replace("\r", '', (string)($in['address'] ?? '')))),
        'postcode'        => preg_replace('/\D+/', '', (string)($in['postcode'] ?? '')),
    ];
    $err = [];
    if (mb_strlen($v['recipient_name']) < 4 || mb_strlen($v['recipient_name']) > 120) $err['recipient_name'] = 'กรุณากรอกชื่อ-นามสกุลผู้รับ';
    $phone = normalize_phone($v['recipient_phone']);
    if (!$phone) $err['recipient_phone'] = 'เบอร์โทรไม่ถูกต้อง (10 หลัก)';
    if (mb_strlen($v['address']) < 15 || mb_strlen($v['address']) > 500) $err['address'] = 'กรุณากรอกที่อยู่ให้ครบ (บ้านเลขที่ หมู่ ถนน ตำบล อำเภอ จังหวัด)';
    if (!preg_match('/^\d{5}$/', $v['postcode'])) $err['postcode'] = 'รหัสไปรษณีย์ 5 หลัก';
    if ($err) return ['ok' => false, 'err' => $err, 'data' => $v];

    db()->prepare('INSERT INTO deliveries (application_id, recipient_name, recipient_phone, address, postcode)
                   VALUES (?,?,?,?,?)
                   ON DUPLICATE KEY UPDATE recipient_name=VALUES(recipient_name), recipient_phone=VALUES(recipient_phone),
                                           address=VALUES(address), postcode=VALUES(postcode)')
        ->execute([$appId, $v['recipient_name'], $phone, $v['address'], $v['postcode']]);
    fee_start($appId);   // เปิดเก็บค่าส่งอยู่ → เริ่มนับวันชำระ (ครั้งแรกเท่านั้น)
    $v['recipient_phone'] = $phone;
    return ['ok' => true, 'err' => [], 'data' => $v];
}

// ── โค้ดองค์พระ (เลขตอก/เลเซอร์บนองค์พระ + QR หลังกล่อง) ─────────────

/** "0001" ตามจำนวนหลักในค่าตั้ง · ไม่มี = "" */
function amulet_label($n): string {
    $n = (int)$n;
    return $n > 0 ? str_pad((string)$n, max(1, setting_int('amulet_digits', 4)), '0', STR_PAD_LEFT) : '';
}

/**
 * อ่านโค้ดองค์พระจากสิ่งที่พิมพ์/ยิงเข้ามา: "0001" · "1" · ลิงก์ QR หลังกล่อง ".../v.php?c=0001" → ใช้ชุดตัวเลขชุดสุดท้าย
 * @return array{ok:bool, no?:int, msg?:string}
 */
function parse_amulet(string $raw): array {
    $raw = trim($raw);
    if ($raw === '') return ['ok' => false, 'msg' => 'กรุณากรอกโค้ดองค์พระ (เลขบนองค์พระ / ยิง QR หลังกล่อง)'];
    if (preg_match('/[?&]c=(\d+)/', $raw, $m) || preg_match('/(\d+)\D*$/', $raw, $m)) {
        $n = (int)ltrim($m[1], '0');
        $min = setting_int('amulet_no_min', 1); $max = setting_int('amulet_no_max', 1250);
        if ($n < $min || $n > $max) return ['ok' => false, 'msg' => 'โค้ดองค์พระ ' . $raw . ' อยู่นอกช่วง ' . amulet_label($min) . '–' . amulet_label($max)];
        return ['ok' => true, 'no' => $n];
    }
    return ['ok' => false, 'msg' => 'อ่านโค้ดองค์พระไม่ได้: ' . mb_substr($raw, 0, 60)];
}

/** ใบสมัครที่ถือโค้ดองค์พระนี้อยู่ (ถ้ามี) */
function amulet_owner(int $no): ?array {
    $st = db()->prepare('SELECT a.*, u.name_prefix, u.display_name, u.nickname, u.phone, u.province
                           FROM applications a JOIN users u ON u.id=a.user_id WHERE a.amulet_no=?');
    $st->execute([$no]);
    return $st->fetch() ?: null;
}

/** ข้อความแจ้งว่าโค้ดถูกใช้แล้ว (บอกคิวของคนที่ถืออยู่ ให้ทีมงานตรวจได้) */
function amulet_taken_msg(int $no, array $owner): string {
    return 'โค้ดองค์พระ ' . amulet_label($no) . ' บันทึกไว้แล้วกับคิว ' . queue_label($owner['queue_no'])
         . ' (' . full_name($owner) . ') — ตรวจเลขบนองค์พระอีกครั้ง';
}

/**
 * รับพระแล้ว (รับที่วัด) / ส่งแล้ว (ไปรษณีย์ — ต้องมีเลขพัสดุ) + ผูกโค้ดองค์พระ → stock.delivered + 1
 * @return array{ok:bool, msg:string}
 */
function mark_done(int $appId, string $tracking = '', string $carrier = '', string $amuletRaw = ''): array {
    $am = parse_amulet($amuletRaw);
    if (!$am['ok']) return ['ok' => false, 'msg' => $am['msg']];
    $no = $am['no'];

    $db = db();
    $db->beginTransaction();
    try {
        $db->query('SELECT delivered FROM stock WHERE id=1 FOR UPDATE')->fetch();
        $st = $db->prepare('SELECT * FROM applications WHERE id=? FOR UPDATE');
        $st->execute([$appId]);
        $app = $st->fetch();
        if (!$app || $app['status'] !== 'approved') {
            $db->rollBack();
            return ['ok' => false, 'msg' => $app && in_array($app['status'], ['received', 'shipped'], true)
                ? 'บันทึกไว้แล้วว่า "' . APP_STATUS[$app['status']] . '"' : 'ทำได้เฉพาะใบที่อนุมัติแล้ว (มีคิว)'];
        }
        // กันโค้ดองค์พระซ้ำ (มี UNIQUE ที่ DB อีกชั้น)
        $own = $db->prepare('SELECT a.id, a.queue_no, u.name_prefix, u.display_name FROM applications a JOIN users u ON u.id=a.user_id
                              WHERE a.amulet_no=? AND a.id<>? FOR UPDATE');
        $own->execute([$no, $appId]);
        if ($o = $own->fetch()) { $db->rollBack(); return ['ok' => false, 'msg' => amulet_taken_msg($no, $o)]; }

        $pickup = is_pickup_group($app['group_code']);
        if (!$pickup) {
            $d = load_delivery($appId);
            if (!delivery_ready($d)) { $db->rollBack(); return ['ok' => false, 'msg' => 'ยังไม่มีที่อยู่จัดส่ง — กรอกที่อยู่ก่อน']; }
            if (fee_blocks($d))      { $db->rollBack(); return ['ok' => false, 'msg' => 'ยังไม่ได้ชำระค่าจัดส่ง (' . FEE_STATUS[$d['fee_status']] . ') — ตรวจสลิป / รับเงินสด / ยกเว้น ก่อนกด "ส่งแล้ว"']; }
            if ($tracking === '')    { $db->rollBack(); return ['ok' => false, 'msg' => 'กรุณาใส่เลขพัสดุ']; }
            $db->prepare('UPDATE deliveries SET tracking_no=?, carrier=?, shipped_at=NOW() WHERE application_id=?')
               ->execute([$tracking, $carrier ?: null, $appId]);
        }
        $to = $pickup ? 'received' : 'shipped';
        $db->prepare('UPDATE applications SET status=?, received_at=NOW(), received_by=?, amulet_no=? WHERE id=?')->execute([$to, uid(), $no, $appId]);
        $db->exec('UPDATE stock SET delivered = delivered + 1 WHERE id=1');
        $code = amulet_label($no);
        audit($pickup ? 'mark_received' : 'mark_shipped', $appId, 'คิว ' . queue_label($app['queue_no']) . ' · โค้ดองค์พระ ' . $code . ($pickup ? '' : ' · ' . $carrier . ' ' . $tracking));
        notify((int)$app['user_id'], $to, $pickup
            ? 'อนุโมทนาบุญ ท่านรับพระกริ่งมงคลธรรมเรียบร้อยแล้ว · โค้ดองค์พระ ' . $code . ' (คิว ' . queue_label($app['queue_no']) . ')'
            : 'ทีมงานจัดส่งพระกริ่งมงคลธรรมแล้ว · โค้ดองค์พระ ' . $code . ($carrier ? ' · ทาง ' . $carrier : '') . ' · เลขพัสดุ ' . $tracking);
        $db->commit();
        return ['ok' => true, 'msg' => ($pickup ? 'บันทึก "รับพระแล้ว"' : 'บันทึก "จัดส่งแล้ว"') . ' · คิว ' . queue_label($app['queue_no']) . ' · โค้ดองค์พระ ' . $code];
    } catch (PDOException $e) {
        if ($db->inTransaction()) $db->rollBack();
        if (($e->errorInfo[1] ?? 0) === 1062) return ['ok' => false, 'msg' => 'โค้ดองค์พระ ' . amulet_label($no) . ' ถูกบันทึกไปแล้ว (มีคนกดพร้อมกัน) — ตรวจอีกครั้ง'];
        throw $e;
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        throw $e;
    }
}

/**
 * แก้โค้ดองค์พระหลังรับแล้ว (กรอกผิด) — ต้องมีเหตุผล · เก็บใน audit
 * @return array{ok:bool, msg:string}
 */
function change_amulet(int $appId, string $amuletRaw, string $reason): array {
    $reason = trim(mb_substr(preg_replace('/\s+/u', ' ', $reason), 0, 200));
    if ($reason === '') return ['ok' => false, 'msg' => 'กรุณาใส่เหตุผลที่แก้โค้ดองค์พระ'];
    $am = parse_amulet($amuletRaw);
    if (!$am['ok']) return ['ok' => false, 'msg' => $am['msg']];
    $no = $am['no'];
    $db = db();
    $db->beginTransaction();
    try {
        $st = $db->prepare('SELECT * FROM applications WHERE id=? FOR UPDATE');
        $st->execute([$appId]);
        $app = $st->fetch();
        if (!$app || !in_array($app['status'], ['received', 'shipped'], true)) { $db->rollBack(); return ['ok' => false, 'msg' => 'แก้ได้เฉพาะใบที่รับแล้ว/ส่งแล้ว']; }
        if ((int)$app['amulet_no'] === $no) { $db->rollBack(); return ['ok' => true, 'msg' => 'เป็นโค้ดเดิมอยู่แล้ว']; }
        $own = $db->prepare('SELECT a.id, a.queue_no, u.name_prefix, u.display_name FROM applications a JOIN users u ON u.id=a.user_id
                              WHERE a.amulet_no=? AND a.id<>? FOR UPDATE');
        $own->execute([$no, $appId]);
        if ($o = $own->fetch()) { $db->rollBack(); return ['ok' => false, 'msg' => amulet_taken_msg($no, $o)]; }
        $db->prepare('UPDATE applications SET amulet_no=? WHERE id=?')->execute([$no, $appId]);
        audit('amulet_edit', $appId, (amulet_label($app['amulet_no']) ?: '-') . ' → ' . amulet_label($no) . ' · ' . $reason);
        $db->commit();
        return ['ok' => true, 'msg' => 'แก้โค้ดองค์พระเป็น ' . amulet_label($no) . ' แล้ว (บันทึกเหตุผลในประวัติ)'];
    } catch (PDOException $e) {
        if ($db->inTransaction()) $db->rollBack();
        if (($e->errorInfo[1] ?? 0) === 1062) return ['ok' => false, 'msg' => 'โค้ดองค์พระ ' . amulet_label($no) . ' ถูกใช้ไปแล้ว'];
        throw $e;
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        throw $e;
    }
}

/** ยกเลิก "รับแล้ว/ส่งแล้ว" (กดผิด) → กลับเป็นอนุมัติแล้ว · stock.delivered − 1 */
function undo_done(int $appId): array {
    $db = db();
    $db->beginTransaction();
    try {
        $db->query('SELECT delivered FROM stock WHERE id=1 FOR UPDATE')->fetch();
        $st = $db->prepare('SELECT * FROM applications WHERE id=? FOR UPDATE');
        $st->execute([$appId]);
        $app = $st->fetch();
        if (!$app || !in_array($app['status'], ['received', 'shipped'], true)) {
            $db->rollBack();
            return ['ok' => false, 'msg' => 'ทำได้เฉพาะใบที่ "รับพระแล้ว" หรือ "จัดส่งแล้ว"'];
        }
        // ปลดโค้ดองค์พระด้วย (องค์นั้นกลับไปแจกใหม่ได้) — โค้ดเดิมเก็บไว้ใน audit
        $db->prepare("UPDATE applications SET status='approved', received_at=NULL, received_by=NULL, amulet_no=NULL WHERE id=?")->execute([$appId]);
        if ($app['status'] === 'shipped') $db->prepare('UPDATE deliveries SET shipped_at=NULL WHERE application_id=?')->execute([$appId]);
        $db->exec('UPDATE stock SET delivered = GREATEST(delivered, 1) - 1 WHERE id=1');
        audit('undo_done', $appId, 'จาก ' . APP_STATUS[$app['status']] . ' · คิว ' . queue_label($app['queue_no'])
            . ($app['amulet_no'] ? ' · ปลดโค้ดองค์พระ ' . amulet_label($app['amulet_no']) : ''));
        $db->commit();
        return ['ok' => true, 'msg' => 'ยกเลิกแล้ว — กลับเป็น "อนุมัติแล้ว (มีคิว)"' . ($app['amulet_no'] ? ' · ปลดโค้ดองค์พระ ' . amulet_label($app['amulet_no']) . ' แล้ว' : '')];
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        throw $e;
    }
}

// ── วันรับพระ 2 จุด: ทางเข้า (เช็กอินเข้า — นั่งรอ) → ทางออก (จุดมอบพระ) ──────────
// ลำดับ = เวลาที่เช็กอินเข้าของวันนั้น (นับทุกคนที่เข้า รวมคนที่รับไปแล้ว → เลขไม่เลื่อน)

/** เช็กอินเข้าแล้ว "วันนี้" หรือยัง (มาเมื่อวานแต่ยังไม่ได้รับ = ต้องเช็กอินใหม่) */
function arrived_today(array $app): bool {
    return !empty($app['arrived_at']) && substr((string)$app['arrived_at'], 0, 10) === today();
}

/** ลำดับที่เข้ามาในวันเดียวกัน (1, 2, 3 …) · 0 = ยังไม่เช็กอิน */
function arrival_order(int $appId): int {
    $st = db()->prepare('SELECT COUNT(*) FROM applications b JOIN applications a ON a.id=?
                          WHERE a.arrived_at IS NOT NULL AND b.arrived_at IS NOT NULL
                            AND DATE(b.arrived_at) = DATE(a.arrived_at)
                            AND (b.arrived_at < a.arrived_at OR (b.arrived_at = a.arrived_at AND b.id <= a.id))');
    $st->execute([$appId]);
    return (int)$st->fetchColumn();
}

/**
 * ทางเข้า: เช็กอินเข้า (นั่งรอรับพระ) — เฉพาะ "อนุมัติแล้ว" + รับที่วัด · กดซ้ำวันเดียวกัน = แจ้งลำดับเดิม
 * @return array{ok:bool, msg:string, order?:int}
 */
function mark_arrived(int $appId): array {
    $db = db();
    $st = $db->prepare('SELECT * FROM applications WHERE id=?');
    $st->execute([$appId]);
    $app = $st->fetch();
    if (!$app) return ['ok' => false, 'msg' => 'ไม่พบใบสมัคร'];
    if ($app['status'] !== 'approved') {
        return ['ok' => false, 'msg' => in_array($app['status'], ['received', 'shipped'], true)
            ? 'บันทึกไว้แล้วว่า "' . APP_STATUS[$app['status']] . '" — รับซ้ำไม่ได้' : 'ยังไม่ได้รับอนุมัติ — รับพระไม่ได้'];
    }
    if (!is_pickup_group($app['group_code'])) return ['ok' => false, 'msg' => 'คนนี้เลือกจัดส่งทางไปรษณีย์ — เปลี่ยนกลุ่มเป็น "รับที่วัด" ก่อน'];
    if (arrived_today($app)) {
        $n = arrival_order($appId);
        return ['ok' => true, 'order' => $n, 'msg' => 'เช็กอินไว้แล้ว · ลำดับที่ ' . $n . ' · คิว ' . queue_label($app['queue_no'])];
    }
    $db->prepare("UPDATE applications SET arrived_at=NOW(), arrived_by=? WHERE id=? AND status='approved'")->execute([uid() ?: null, $appId]);
    $n = arrival_order($appId);
    audit('mark_arrived', $appId, 'คิว ' . queue_label($app['queue_no']) . ' · ลำดับที่ ' . $n);
    return ['ok' => true, 'order' => $n, 'msg' => 'เช็กอินเข้าแล้ว · ลำดับที่ ' . $n . ' · คิว ' . queue_label($app['queue_no']) . ' — เชิญนั่งรอรับพระ'];
}

/** ยกเลิกเช็กอินเข้า (กดผิด) — ทำได้เฉพาะคนที่ยังไม่ได้รับพระ */
function undo_arrived(int $appId): array {
    $db = db();
    $st = $db->prepare('SELECT * FROM applications WHERE id=?');
    $st->execute([$appId]);
    $app = $st->fetch();
    if (!$app || $app['status'] !== 'approved' || empty($app['arrived_at'])) {
        return ['ok' => false, 'msg' => 'ยกเลิกไม่ได้ (ยังไม่ได้เช็กอิน หรือรับพระไปแล้ว)'];
    }
    $db->prepare('UPDATE applications SET arrived_at=NULL, arrived_by=NULL WHERE id=?')->execute([$appId]);
    audit('undo_arrived', $appId, 'คิว ' . queue_label($app['queue_no']) . ' · เดิมเช็กอิน ' . substr((string)$app['arrived_at'], 11, 5) . ' น.');
    return ['ok' => true, 'msg' => 'ยกเลิกเช็กอินแล้ว · คิว ' . queue_label($app['queue_no'])];
}

/**
 * คนที่เช็กอินเข้า "วันนี้" ทั้งหมด เรียงตามลำดับเข้า (มี order) — ใช้ที่จุดมอบพระ
 * @return array{waiting: array, done: array}  waiting = ยังนั่งรอ · done = รับพระแล้ว (ล่าสุดก่อน)
 */
function arrivals_today(): array {
    $st = db()->prepare("SELECT a.*, u.name_prefix, u.display_name, u.nickname, u.phone, u.province, s.slot_date, s.round_code
                           FROM applications a JOIN users u ON u.id=a.user_id
                           LEFT JOIN pickup_slots s ON s.id=a.pickup_slot_id
                          WHERE a.arrived_at >= ? AND a.arrived_at < ? + INTERVAL 1 DAY
                          ORDER BY a.arrived_at, a.id");
    $st->execute([today(), today()]);
    $waiting = []; $done = [];
    foreach ($st->fetchAll() as $i => $r) {
        $r['arrive_order'] = $i + 1;
        if ($r['status'] === 'approved') $waiting[] = $r;
        elseif (in_array($r['status'], ['received', 'shipped'], true)) $done[] = $r;
    }
    usort($done, fn($x, $y) => strcmp((string)$y['received_at'], (string)$x['received_at']));
    return ['waiting' => $waiting, 'done' => $done];
}

/**
 * สร้างรอบของกลุ่ม 1 ตามวันที่ตั้งไว้ (pickup_start_g1 – pickup_end_g1) × 3 รอบ
 * วัน/รอบที่มีอยู่แล้วไม่แตะ · คืนจำนวนรอบที่สร้างใหม่
 */
function generate_slots(string $from, string $to, int $groupNo, int $capacity): int {
    if (!valid_ymd($from) || !valid_ymd($to) || $to < $from) return 0;
    $ins = db()->prepare('INSERT IGNORE INTO pickup_slots (slot_date, round_code, slot_time, group_no, capacity) VALUES (?,?,?,?,?)');
    $n = 0;
    for ($d = new DateTime($from), $end = new DateTime($to), $i = 0; $d <= $end && $i < 62; $d->modify('+1 day'), $i++) {
        foreach (array_keys(ROUND_LABEL) as $rc) {
            $ins->execute([$d->format('Y-m-d'), $rc, round_time($rc), $groupNo, $capacity]);
            $n += $ins->rowCount();
        }
    }
    return $n;
}
