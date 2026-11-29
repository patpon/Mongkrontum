<?php
// คำนวณความคืบหน้า 3 เงื่อนไข จาก practice_logs ตั้งแต่ start_date (ไม่ตัดรอบ ไม่หมดอายุ)

/** วันแรกที่เลือกเป็น "วันเริ่มปฏิบัติ" ได้ */
function earliest_start_allowed(): string {
    $e = setting('earliest_start_date', '');
    if ($e && valid_ymd($e)) return $e;
    return date('Y-m-d', strtotime('-' . setting_int('backdate_limit_days', 3) . ' days'));
}

/** ช่วงวันที่บันทึกได้ [from, to] สำหรับใบสมัครนี้ */
function loggable_range(array $app): array {
    $to   = today();
    $from = date('Y-m-d', strtotime('-' . setting_int('backdate_limit_days', 3) . ' days'));
    if ($app['start_date'] && $app['start_date'] > $from) $from = $app['start_date'];
    return [$from, $to];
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
    $danaOk   = $dana >= REQ_DONATION_BAHT;
    $medOk    = $med >= REQ_MEDITATION_MIN;

    $fr = [
        $silaDays / $silaReq,
        min(1, $dana / REQ_DONATION_BAHT),
        min(1, $med / REQ_MEDITATION_MIN),
    ];
    $pct  = (int)floor(array_sum($fr) / 3 * 100);
    $done = (int)$silaOk + (int)$danaOk + (int)$medOk;
    $all  = $done === 3;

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
        'dana'      => $dana, 'dana_ok' => $danaOk,
        'med_min'   => $med, 'med_short_min' => $medShort, 'med_ok' => $medOk,
        'pct'       => $all ? 100 : min(99, $pct),
        'done'      => $done, 'all' => $all,
        'days_elapsed'   => days_inclusive($app['start_date'], today()),
        'just_completed' => $justCompleted,
    ];
}
