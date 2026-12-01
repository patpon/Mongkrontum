<?php
// ─────────────────────────────────────────────────────────────
//  practice_report.php — ข้อมูลสำหรับหน้าพิมพ์ผลการปฏิบัติ
//  ใช้ร่วมกัน: report.php (A4 แนวตั้ง/แนวนอน) · certificate.php (A4 แนวตั้ง 2 หน้า)
// ─────────────────────────────────────────────────────────────
require_once __DIR__ . '/progress.php';

const PROJECT_NAME = 'โครงการรับพระฯ ด้วยไตรสิกขา';

/**
 * ใบสมัครที่จะพิมพ์ + ลิงก์กลับ
 * สมาชิก = ของตัวเอง · Admin ส่ง ?u=<users.id> = ของสมาชิกคนนั้น
 * @return array [app (มี name_prefix/display_name), backHref, viewer]
 */
function report_target(): array {
    auth_required();
    $viewer  = current_user();
    $isAdmin = ($viewer['role'] ?? '') === 'admin';
    if ($isAdmin && isset($_GET['u']) && (int)$_GET['u'] !== uid()) {
        $st = db()->prepare('SELECT a.*, u.name_prefix, u.display_name, u.nickname
                             FROM applications a JOIN users u ON u.id = a.user_id WHERE a.user_id = ?');
        $st->execute([(int)$_GET['u']]);
        $app = $st->fetch();
        if (!$app) { http_response_code(404); exit('ไม่พบใบสมัครของสมาชิกคนนี้'); }
        return [$app, '/admin/member.php?id=' . (int)$app['id'], $viewer];   // member.php ใช้ applications.id
    }
    $app = ensure_start_date(application_required());
    $app = array_merge($app, [
        'name_prefix'  => $viewer['name_prefix'] ?? null,
        'display_name' => $viewer['display_name'] ?? '',
        'nickname'     => $viewer['nickname'] ?? '',
    ]);
    return [$app, '/progress.php', $viewer];
}

/** บันทึกรายวันช่วง from–to (ทุกวัน แม้ไม่ได้บันทึก): 'Y-m-d' => [dana, sila5, sila8, med, note] */
function practice_days(int $userId, string $from, string $to): array {
    $days = [];
    for ($d = new DateTime($from), $end = new DateTime($to); $d <= $end; $d->modify('+1 day')) {
        $days[$d->format('Y-m-d')] = ['dana' => 0.0, 'sila5' => false, 'sila8' => false, 'med' => 0, 'note' => ''];
    }
    $st = db()->prepare('SELECT log_date, type, minutes, amount FROM practice_logs
                         WHERE user_id = ? AND log_date BETWEEN ? AND ?');
    $st->execute([$userId, $from, $to]);
    foreach ($st->fetchAll() as $r) {
        $k = $r['log_date'];
        if (!isset($days[$k])) continue;
        switch ($r['type']) {
            case 'donation':   $days[$k]['dana'] = (float)$r['amount']; break;
            case 'sila5':      $days[$k]['sila5'] = true; break;
            case 'sila8':      $days[$k]['sila8'] = true; break;
            case 'meditation': $days[$k]['med'] = (int)$r['minutes']; break;
        }
    }
    $st = db()->prepare('SELECT log_date, note FROM daily_notes WHERE user_id = ? AND log_date BETWEEN ? AND ?');
    $st->execute([$userId, $from, $to]);
    foreach ($st->fetchAll() as $r) {
        if (isset($days[$r['log_date']])) $days[$r['log_date']]['note'] = $r['note'];
    }
    return $days;
}

/** ยอดรวมจาก practice_days() · ภาวนาครั้งละ < 30 นาที แยกไว้ใน med_short (ไม่นับเกณฑ์) */
function practice_sum(array $days): array {
    $s = ['dana' => 0.0, 'dana_n' => 0, 'sila5' => 0, 'sila8' => 0, 'med' => 0, 'med_n' => 0, 'med_short' => 0, 'active' => 0];
    foreach ($days as $v) {
        $s['dana']   += $v['dana'];
        $s['dana_n'] += $v['dana'] > 0 ? 1 : 0;
        $s['sila5']  += (int)$v['sila5'];
        $s['sila8']  += (int)$v['sila8'];
        if ($v['med'] >= MIN_MEDITATION_SESSION) { $s['med'] += $v['med']; $s['med_n']++; }
        elseif ($v['med'] > 0)                   $s['med_short'] += $v['med'];
        if ($v['dana'] > 0 || $v['sila5'] || $v['sila8'] || $v['med'] > 0) $s['active']++;
    }
    return $s;
}

/** 1 ธ.ค. 69 */
function rp_date(string $ymd): string {
    $ts = strtotime($ymd);
    return date('j', $ts) . ' ' . TH_MONTHS_SHORT[(int)date('n', $ts) - 1] . ' ' . substr((string)((int)date('Y', $ts) + 543), -2);
}

/** 15 มกราคม 2570 */
function rp_date_full(string $ymd): string {
    $ts = strtotime($ymd);
    return date('j', $ts) . ' ' . TH_MONTHS[(int)date('n', $ts) - 1] . ' ' . ((int)date('Y', $ts) + 543);
}

/** 1,250 · 99.50 */
function rp_baht(float $n): string {
    return number_format($n, floor($n) == $n ? 0 : 2);
}
