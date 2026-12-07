<?php
// คำนวณความคืบหน้า 3 เงื่อนไข จาก practice_logs ตั้งแต่ start_date (ไม่ตัดรอบ ไม่หมดอายุ)

/**
 * วันแรกที่เลือกเป็น "วันเริ่มปฏิบัติ" ได้ (คนที่ปฏิบัติมาก่อนสมัคร — กติกา 30 พ.ย. 69)
 * = settings.earliest_start_date ถ้าตั้งไว้ · ถ้ายังไม่ตั้ง ย้อนได้ 1 รอบปฏิบัติ (30 วัน)
 */
function earliest_start_allowed(): string {
    $e = setting('earliest_start_date', '');
    if ($e && valid_ymd($e)) return $e;
    return date('Y-m-d', strtotime('-' . (REQ_SILA5_DAYS + REQ_SILA8_DAYS - 1) . ' days'));
}

/** ใบสมัครที่ยังไม่มี start_date (สมัครก่อนกติกาใหม่) → ใช้วันที่สมัคร */
function ensure_start_date(array $app): array {
    if (!$app['start_date']) {
        $reg = substr((string)$app['created_at'], 0, 10);
        db()->prepare('UPDATE applications SET start_date=? WHERE id=? AND start_date IS NULL')
            ->execute([$reg, $app['id']]);
        $app['start_date'] = $reg;
    }
    return $app;
}

/**
 * ช่วงกรอกย้อนหลังก่อนวันสมัคร: คนที่ตั้งวันเริ่มก่อนวันสมัคร กรอกย้อนถึง start_date ได้
 * ภายใน catchup_days วันแรกหลังสมัคร → คืนวันสุดท้ายของช่วงนี้ หรือ null ถ้าไม่มี/หมดแล้ว
 */
function catchup_until(array $app): ?string {
    $reg = substr((string)$app['created_at'], 0, 10);
    if (!$app['start_date'] || $app['start_date'] >= $reg) return null;
    $days = setting_int('catchup_days', 7);
    if ($days <= 0) return null;
    $until = date('Y-m-d', strtotime($reg . ' +' . ($days - 1) . ' days'));
    return today() <= $until ? $until : null;
}

/**
 * บันทึกต่อเนื่อง (แบบ A · 7 ธ.ค. 69): ส่งขอรับพระแล้ว (รอตรวจ / อนุมัติ / รับพระแล้ว) → บันทึกวันต่อไปได้
 * ไม่มีผลกับการตรวจหรือเลขคิว · บันทึกถึงวันส่งแก้ไม่ได้ → พระอาจารย์ตรวจช้าแค่ไหน ข้อมูลที่ตรวจก็ไม่เปลี่ยน
 */
function continue_logging(array $app): bool {
    return in_array($app['status'], ['pending_review', 'approved', 'received', 'shipped', 'rejected'], true)   // rejected = "ขอให้สะสมเพิ่มเติม"
        && setting('continue_log_after_approval', '1') === '1';
}

/** บันทึกต่อเนื่องเริ่มได้วันไหน = วันถัดจากวันส่งขอรับพระ (บันทึกถึงวันส่งคือข้อมูลที่ทีมงานตรวจแล้ว ห้ามเปลี่ยน) */
function continue_from(array $app): string {
    $sent = substr((string)($app['submitted_at'] ?: ($app['approved_at'] ?? '') ?: today()), 0, 10);
    return date('Y-m-d', strtotime($sent . ' +1 day'));
}

/** ใบสมัครนี้บันทึกปฏิบัติได้ไหม (วันนี้) */
function can_log(array $app): bool {
    if (in_array($app['status'], ['practicing', 'completed'], true)) return true;
    return continue_logging($app) && continue_from($app) <= today();
}

/** ช่วงวันที่บันทึกได้ [from, to] สำหรับใบสมัครนี้ */
function loggable_range(array $app): array {
    $to   = today();
    $from = date('Y-m-d', strtotime('-' . setting_int('backdate_limit_days', 3) . ' days'));
    if (catchup_until($app)) $from = $app['start_date'];
    if ($app['start_date'] && $app['start_date'] > $from) $from = $app['start_date'];
    if (continue_logging($app)) $from = min($to, max($from, continue_from($app)));
    return [$from, $to];
}

/** บันทึกของวัน $ymd สมาชิกแก้เองได้ถึงวันไหน (ย้อนหลังได้ backdate_limit_days วัน · ช่วงกรอกย้อนหลังตอนสมัครใช้วันหมดเขตนั้นแทนถ้านานกว่า) */
function edit_until(array $app, string $ymd): string {
    $until = date('Y-m-d', strtotime($ymd . ' +' . setting_int('backdate_limit_days', 3) . ' days'));
    $catch = catchup_until($app);
    return ($catch && $catch > $until) ? $catch : $until;
}

function fmt_hours(float $minutes): string {
    $h = round($minutes / 60, 1);
    return rtrim(rtrim(number_format($h, 1), '0'), '.');
}

/**
 * @return array ถ้ายังไม่เริ่ม → ['started'=>false]
 */
function calc_progress(array $app, bool $markComplete = true): array {
    if (!$app['start_date']) return ['started' => false];

    $st = db()->prepare("SELECT type,
            COUNT(*)                                                  AS n,
            COALESCE(SUM(CASE WHEN minutes >= ? THEN minutes END), 0)  AS med_ok,
            COALESCE(SUM(CASE WHEN minutes <  ? THEN minutes END), 0)  AS med_short,
            COALESCE(SUM(amount), 0)                                  AS amt,
            MAX(log_date)                                             AS last_date
        FROM practice_logs
        WHERE user_id = ? AND log_date >= ? AND log_date <= ?
        GROUP BY type");
    $st->execute([MIN_MEDITATION_SESSION, MIN_MEDITATION_SESSION, $app['user_id'], $app['start_date'], today()]);
    $rows = [];
    foreach ($st->fetchAll() as $r) $rows[$r['type']] = $r;

    $s5  = (int)($rows['sila5']['n'] ?? 0);
    $s8  = (int)($rows['sila8']['n'] ?? 0);
    $med = (int)($rows['meditation']['med_ok'] ?? 0);
    $medShort = (int)($rows['meditation']['med_short'] ?? 0);
    $dana = (float)($rows['donation']['amt'] ?? 0);

    // ศีล 8 ส่วนเกิน นับแทนศีล 5 ได้ไหม — รอพระอาจารย์ยืนยัน (settings)
    $s5eff = $s5;
    if (setting('sila8_counts_as_sila5') === '1') $s5eff += max(0, $s8 - REQ_SILA8_DAYS);

    $silaDays = min($s5eff, REQ_SILA5_DAYS) + min($s8, REQ_SILA8_DAYS);
    $silaReq  = REQ_SILA5_DAYS + REQ_SILA8_DAYS;
    $silaOk   = $s5eff >= REQ_SILA5_DAYS && $s8 >= REQ_SILA8_DAYS;

    // พระภิกษุ / สามเณร → ข้อศีลผ่านอัตโนมัติ
    if (array_key_exists('name_prefix', $app)) {
        $prefix = $app['name_prefix'];
    } else {
        $q = db()->prepare('SELECT name_prefix FROM users WHERE id=?');
        $q->execute([$app['user_id']]);
        $prefix = $q->fetchColumn() ?: null;
    }
    $silaExempt = sila_exempt($prefix);
    if ($silaExempt) { $silaOk = true; $silaDays = $silaReq; }

    $danaOk  = $dana >= REQ_DONATION_BAHT;
    $medOk    = $med >= REQ_MEDITATION_MIN;

    // พระ/สามเณร มี 2 ข้อ (ทาน + ภาวนา) · ฆราวาส 3 ข้อ
    $fr = [min(1, $dana / REQ_DONATION_BAHT), min(1, $med / REQ_MEDITATION_MIN)];
    if (!$silaExempt) $fr[] = $silaDays / $silaReq;
    $total = count($fr);
    $pct   = (int)floor(array_sum($fr) / $total * 100);
    $done  = (int)$danaOk + (int)$medOk + ($silaExempt ? 0 : (int)$silaOk);
    $all   = $done === $total;

    $lastDate = $app['start_date'];
    foreach ($rows as $r) if ($r['last_date'] > $lastDate) $lastDate = $r['last_date'];

    // ครบ 3 ข้อครั้งแรก → บันทึก completed_at + days_used + เปลี่ยนสถานะ
    $justCompleted = false;
    if ($all && $markComplete && !$app['completed_at']) {
        $daysUsed = days_inclusive($app['start_date'], $lastDate);
        $up = db()->prepare("UPDATE applications SET completed_at = NOW(), days_used = ?,
                    status = IF(status = 'practicing', 'completed', status)
                WHERE id = ? AND completed_at IS NULL");
        $up->execute([$daysUsed, $app['id']]);
        $justCompleted = $up->rowCount() > 0;
    }

    return [
        'started'   => true,
        'sila5'     => $s5, 'sila8' => $s8, 'sila5_eff' => $s5eff,
        'sila_days' => $silaDays, 'sila_req' => $silaReq, 'sila_ok' => $silaOk,
        'sila_exempt' => $silaExempt,
        'dana'      => $dana, 'dana_ok' => $danaOk,
        'med_min'   => $med, 'med_short_min' => $medShort, 'med_ok' => $medOk,
        'pct'       => $all ? 100 : min(99, $pct),
        'done'      => $done, 'total' => $total, 'all' => $all,
        'days_elapsed'   => days_inclusive($app['start_date'], today()),
        'just_completed' => $justCompleted,
    ];
}
