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

    // พระภิกษุ / สามเณร / แม่ชี → ยกเว้นข้อศีล แต่ข้อ 3 = บันทึกทุกวันให้ครบ 30 วัน (นับวันที่มีทาน หรือ ภาวนา)
    if (array_key_exists('name_prefix', $app)) {
        $prefix = $app['name_prefix'];
    } else {
        $q = db()->prepare('SELECT name_prefix FROM users WHERE id=?');
        $q->execute([$app['user_id']]);
        $prefix = $q->fetchColumn() ?: null;
    }
    $silaExempt = sila_exempt($prefix);
    $logDays = 0;
    if ($silaExempt) {
        $q = db()->prepare("SELECT COUNT(DISTINCT log_date) FROM practice_logs
                             WHERE user_id = ? AND log_date >= ? AND log_date <= ? AND " . LOG_DAY_SQL);
        $q->execute([$app['user_id'], $app['start_date'], today()]);
        $logDays = (int)$q->fetchColumn();
    }

    $e = progress_eval($s5, $s8, $med, $dana, $logDays, $silaExempt);
    $all = $e['all'];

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

    return $e + [
        'started'        => true,
        'med_short_min'  => $medShort,
        'days_elapsed'   => days_inclusive($app['start_date'], today()),
        'just_completed' => $justCompleted,
    ];
}

/** วันที่นับเป็น "วันบันทึก" ของนักบวช = มีภาวนาครั้งละ ≥ 30 นาที หรือ มีทาน — พระอาจารย์ 9 ธ.ค. 69 (ภาวนาไม่ถึง 30 นาทีไม่นับวัน) */
const LOG_DAY_SQL = "((type = 'meditation' AND minutes >= " . MIN_MEDITATION_SESSION . ") OR (type = 'donation' AND amount > 0))";

/** วันที่นับเป็น "วันบันทึก" ของนักบวช ในช่วง from–to → ['Y-m-d' => true] (ตัวนับหน้าบันทึก + ปฏิทินหน้าความคืบหน้า · 10 ธ.ค. 69) */
function log_day_dates(int $userId, string $from, string $to): array {
    $q = db()->prepare("SELECT DISTINCT log_date FROM practice_logs
                         WHERE user_id = ? AND log_date >= ? AND log_date <= ? AND " . LOG_DAY_SQL);
    $q->execute([$userId, $from, $to]);
    return array_fill_keys(array_map(fn($d) => substr((string)$d, 0, 10), $q->fetchAll(PDO::FETCH_COLUMN)), true);
}

/**
 * ปฏิทินวันบันทึกของนักบวช (หน้าความคืบหน้า) — แยกเป็นเดือน เริ่มสัปดาห์วันอาทิตย์
 * จุดเขียว = นับแล้ว · วงว่าง = ขาด · วงทอง = วันนี้ · วันที่ยังแก้เองได้เป็นลิงก์ไปหน้าบันทึก
 */
function log_day_calendar(array $app, array $counted, bool $canLog, string $editFrom): string {
    $start = $app['start_date'];
    $today = today();
    $out   = '';
    $m     = new DateTime(substr($start, 0, 7) . '-01');
    $endM  = new DateTime(substr($today, 0, 7) . '-01');
    $wk    = ['อา', 'จ', 'อ', 'พ', 'พฤ', 'ศ', 'ส'];
    while ($m <= $endM) {
        $ym   = $m->format('Y-m');
        $days = (int)$m->format('t');
        $out .= '<div class="lcal-month"><div class="lcal-title">' . TH_MONTHS[(int)$m->format('n') - 1] . ' ' . ((int)$m->format('Y') + 543) . '</div>'
              . '<div class="lcal-grid" role="list">';
        foreach ($wk as $w) $out .= '<span class="lcal-wd" aria-hidden="true">' . $w . '</span>';
        $out .= str_repeat('<span class="lcal-blank" aria-hidden="true"></span>', (int)$m->format('w'));
        for ($d = 1; $d <= $days; $d++) {
            $ymd = sprintf('%s-%02d', $ym, $d);
            if ($ymd < $start || $ymd > $today) {
                $out .= '<span class="lcal-day out" aria-hidden="true">' . $d . '</span>';
                continue;
            }
            $ok    = isset($counted[$ymd]);
            $cls   = 'lcal-day ' . ($ok ? 'ok' : 'miss') . ($ymd === $today ? ' today' : '');
            $label = thai_date_short($ymd) . ($ok ? ' นับแล้ว' : ($ymd === $today ? ' ยังไม่นับ' : ' ไม่ได้นับ'));
            if ($canLog && $ymd >= $editFrom) {
                $out .= '<a role="listitem" class="' . $cls . '" href="/log.php?d=' . $ymd . '" aria-label="' . h($label . ' · แตะเพื่อบันทึก') . '">' . $d . '</a>';
            } else {
                $out .= '<span role="listitem" class="' . $cls . '" aria-label="' . h($label) . '">' . $d . '</span>';
            }
        }
        $out .= '</div></div>';
        $m->modify('+1 month');
    }
    return $out;
}

/**
 * ตัดสินเกณฑ์ 3 ข้อจากยอดรวม (ใช้ร่วมกันทั้ง calc_progress และ % ในหน้ารายชื่อสมาชิก)
 *  - ทาน ≥ 100 บาท · ภาวนา ≥ 600 นาที (เฉพาะครั้งละ ≥ 30 นาที — $med ส่งมาแบบกรองแล้ว)
 *  - ฆราวาส: รักษาศีลทุกวันให้ครบ 30 วัน · ศีล 8 อย่างน้อย 3 วัน (มากกว่าก็ได้ → ส่วนเกินนับเป็นวันศีล)
 *  - นักบวช ($exempt > 0): ยกเว้นข้อศีล · บันทึกทาน หรือ ภาวนา ให้ครบ 30 วัน ($logDays)
 */
function progress_eval(int $s5, int $s8, int $med, float $dana, int $logDays, int $exempt): array {
    $s5eff = $s5 + max(0, $s8 - REQ_SILA8_DAYS);
    if ($exempt) {
        $silaDays = min($logDays, REQ_DAYS);
        $silaOk   = $logDays >= REQ_DAYS;
    } else {
        $silaDays = min($s5eff, REQ_SILA5_DAYS) + min($s8, REQ_SILA8_DAYS);
        $silaOk   = $s5eff >= REQ_SILA5_DAYS && $s8 >= REQ_SILA8_DAYS;
    }
    $danaOk = $dana >= REQ_DONATION_BAHT;
    $medOk  = $med >= REQ_MEDITATION_MIN;

    $fr    = [min(1, $dana / REQ_DONATION_BAHT), min(1, $med / REQ_MEDITATION_MIN), $silaDays / REQ_DAYS];
    $total = count($fr);
    $done  = (int)$danaOk + (int)$medOk + (int)$silaOk;
    $all   = $done === $total;
    $pct   = (int)floor(array_sum($fr) / $total * 100);

    return [
        'sila5'     => $s5, 'sila8' => $s8, 'sila5_eff' => $s5eff,
        'sila_days' => $silaDays, 'sila_req' => REQ_DAYS, 'sila_ok' => $silaOk,
        'sila_exempt' => $exempt, 'log_days' => $logDays,
        'dana'      => $dana, 'dana_ok' => $danaOk,
        'med_min'   => $med, 'med_ok' => $medOk,
        'pct'       => $all ? 100 : min(99, $pct),
        'done'      => $done, 'total' => $total, 'all' => $all,
    ];
}

/**
 * % การปฏิบัติของหลายใบสมัครในครั้งเดียว (หน้ารายชื่อสมาชิก) — 1 query แทน calc_progress ทีละคน
 * $apps ต้องมี id, user_id, start_date, name_prefix · คืน [app_id => progress_eval()] (ยังไม่เริ่ม = ไม่มีใน array)
 */
function progress_bulk(array $apps): array {
    $apps = array_filter($apps, fn($a) => !empty($a['start_date']));
    if (!$apps) return [];
    $ids = implode(',', array_map(fn($a) => (int)$a['id'], $apps));
    $st = db()->prepare("SELECT a.id,
               SUM(l.type = 'sila5') AS s5, SUM(l.type = 'sila8') AS s8,
               COALESCE(SUM(CASE WHEN l.type = 'meditation' AND l.minutes >= ? THEN l.minutes END), 0) AS med,
               COALESCE(SUM(CASE WHEN l.type = 'donation' THEN l.amount END), 0) AS dana,
               COUNT(DISTINCT CASE WHEN " . str_replace(['type', 'minutes', 'amount'], ['l.type', 'l.minutes', 'l.amount'], LOG_DAY_SQL) . " THEN l.log_date END) AS logdays
          FROM applications a
          JOIN practice_logs l ON l.user_id = a.user_id AND l.log_date >= a.start_date AND l.log_date <= ?
         WHERE a.id IN ($ids) GROUP BY a.id");
    $st->execute([MIN_MEDITATION_SESSION, today()]);
    $sums = [];
    foreach ($st->fetchAll() as $r) $sums[(int)$r['id']] = $r;
    $out = [];
    foreach ($apps as $a) {
        $r = $sums[(int)$a['id']] ?? ['s5' => 0, 's8' => 0, 'med' => 0, 'dana' => 0, 'logdays' => 0];
        $out[(int)$a['id']] = progress_eval((int)$r['s5'], (int)$r['s8'], (int)$r['med'], (float)$r['dana'],
                                            (int)$r['logdays'], sila_exempt($a['name_prefix'] ?? null));
    }
    return $out;
}

/**
 * เกณฑ์เปลี่ยน (9 ธ.ค. 69: นักบวชต้องบันทึก 30 วัน) → ใบที่ "ครบแล้ว / รอตรวจ" ตามเกณฑ์เก่า แต่ยังไม่ครบตามเกณฑ์ใหม่
 * ย้ายกลับเป็น "กำลังปฏิบัติ" + แจ้งสมาชิก · ใบที่อนุมัติแล้วไม่แตะ (ทีมงานตัดสินเอง)
 * เรียกตอนเปิดหน้าสมาชิก (ความคืบหน้า / บันทึก) และหน้าหลังบ้าน (รอตรวจ / รายละเอียดสมาชิก) · คืน $app ที่อัปเดตแล้ว
 */
function recheck_completion(array $app): array {
    if (!in_array($app['status'], ['completed', 'pending_review'], true) || !$app['completed_at']) return $app;
    $p = calc_progress($app, false);
    if (!empty($p['all'])) return $app;

    $up = db()->prepare("UPDATE applications SET status='practicing', completed_at=NULL, days_used=NULL, submitted_at=NULL
                          WHERE id=? AND status IN ('completed','pending_review') AND completed_at IS NOT NULL");
    $up->execute([$app['id']]);
    if (!$up->rowCount()) return $app;

    $left = [];
    if (!$p['dana_ok']) $left[] = 'ทาน ' . number_format(REQ_DONATION_BAHT - $p['dana']) . ' บาท';
    if (!$p['med_ok'])  $left[] = 'ภาวนา ' . (REQ_MEDITATION_MIN - $p['med_min']) . ' นาที';
    if (!$p['sila_ok']) $left[] = ($p['sila_exempt'] ? 'บันทึก ' : 'ศีล ') . ($p['sila_req'] - $p['sila_days']) . ' วัน'
                                 . (!$p['sila_exempt'] && $p['sila8'] < REQ_SILA8_DAYS ? ' (ศีล 8 อีก ' . (REQ_SILA8_DAYS - $p['sila8']) . ' วัน)' : '');
    $rule = $p['sila_exempt'] ? 'บันทึกทาน หรือ ภาวนา ทุกวันให้ครบ ' . REQ_DAYS . ' วัน'
                              : 'รักษาศีลทุกวันให้ครบ ' . REQ_DAYS . ' วัน (ศีล 8 อย่างน้อย ' . REQ_SILA8_DAYS . ' วัน)';
    $why = 'เกณฑ์ใหม่: ' . $rule . ' · ตอนนี้ ' . $p['sila_days'] . '/' . REQ_DAYS . ' วัน · ขาดอีก ' . implode(' · ', $left);

    if (function_exists('notify')) notify((int)$app['user_id'], 'info',
        'ปฏิบัติต่ออีกนิดนะครับ — ' . $why . ' · บุญที่ทำมาไม่หายไปไหน บันทึกต่อได้เลย ครบแล้วกด "ส่งขอรับพระ" ได้อีกครั้ง');
    db()->prepare('INSERT INTO audit_logs (admin_id, action, target_id, detail) VALUES (NULL, ?, ?, ?)')
        ->execute(['rule_revert', $app['id'], mb_substr('จาก ' . (APP_STATUS[$app['status']] ?? $app['status']) . ' → กำลังปฏิบัติ · ' . $why, 0, 500)]);

    $app['status'] = 'practicing';
    $app['completed_at'] = $app['days_used'] = $app['submitted_at'] = null;
    return $app;
}

/** แจ้งเตือนใกล้ครบ เมื่อเหลืออีกกี่วัน */
const LOGDAY_NEAR_LEFT = 5;

/**
 * แจ้งเตือนนักบวชที่เมนูข่าวสาร เมื่อวันบันทึกใกล้ครบ (เหลือ 5 วัน) และครบ 30 วัน — 10 ธ.ค. 69 พี่ลภสั่ง
 *  - แต่ละจังหวะส่งครั้งเดียวต่อคน (เช็กจาก notifications.type = logday_near / logday_30) — ลบแล้วบันทึกใหม่ก็ไม่ส่งซ้ำ
 *  - ยอดกระโดดข้ามถึง 30 ในครั้งเดียว (กรอกย้อนหลัง) → ส่งแค่ "ครบ 30 วัน"
 *  - เฉพาะใบ กำลังปฏิบัติ / ครบแล้ว / รอตรวจ · อนุมัติ/รับพระแล้วไม่ส่ง
 * เรียกหลังบันทึก (log.php) และหลังทีมงานกรอกแทน (admin/action.php log_for_member) · $p = ผล calc_progress() ถ้ามีแล้ว
 */
function logday_milestone_notify(array $app, ?array $p = null): void {
    if (!function_exists('notify') || !$app['start_date']) return;
    $st = db()->prepare('SELECT status FROM applications WHERE id = ?');
    $st->execute([$app['id']]);
    $status = (string)$st->fetchColumn();
    if (!in_array($status, ['practicing', 'completed', 'pending_review'], true)) return;

    $p = $p ?? calc_progress($app, false);
    if (empty($p['started']) || empty($p['sila_exempt'])) return;
    $days = (int)$p['log_days'];
    if ($days < REQ_DAYS - LOGDAY_NEAR_LEFT) return;

    $q = db()->prepare("SELECT DISTINCT type FROM notifications WHERE user_id = ? AND type IN ('logday_near','logday_30')");
    $q->execute([$app['user_id']]);
    $sent = array_fill_keys($q->fetchAll(PDO::FETCH_COLUMN), true);
    if (isset($sent['logday_30'])) return;

    if ($days >= REQ_DAYS) {
        $left = [];
        if (!$p['dana_ok']) $left[] = 'ทาน ' . number_format(REQ_DONATION_BAHT - $p['dana']) . ' บาท';
        if (!$p['med_ok'])  $left[] = 'ภาวนา ' . number_format(REQ_MEDITATION_MIN - $p['med_min']) . ' นาที (ครั้งละ ' . MIN_MEDITATION_SESSION . ' นาทีขึ้นไป)';
        if ($left)                          $next = 'ยังเหลือ ' . implode(' · ', $left) . ' ก็จะครบทั้ง 3 ข้อ';
        elseif ($status === 'pending_review') $next = 'ครบทั้ง 3 ข้อแล้ว ทีมงานกำลังตรวจใบขอรับพระของท่าน';
        else                                $next = 'ครบทั้ง 3 ข้อแล้ว กด "ส่งขอรับพระ" ที่หน้าความคืบหน้าได้เลย';
        notify((int)$app['user_id'], 'logday_30', 'บันทึกครบ ' . REQ_DAYS . ' วันแล้ว อนุโมทนาบุญ · ' . $next);
    } elseif (!isset($sent['logday_near'])) {
        $n = REQ_DAYS - $days;
        notify((int)$app['user_id'], 'logday_near', 'อีก ' . $n . ' วันจะบันทึกครบ ' . REQ_DAYS . ' วันแล้ว (ตอนนี้ ' . $days . '/' . REQ_DAYS . ' วัน)'
            . ' · บันทึกทาน หรือภาวนาครั้งละ ' . MIN_MEDITATION_SESSION . ' นาทีขึ้นไป ทุกวันต่อเนื่องอีกนิดนะครับ');
    }
}
