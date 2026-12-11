<?php
// ─────────────────────────────────────────────────────────────
//  core.php — ฟังก์ชันพื้นฐาน (ดัดแปลงจาก TumDee config.php)
//  ค่าลับอยู่ใน config.php (ไม่ขึ้น GitHub)
// ─────────────────────────────────────────────────────────────

$__cfg = dirname(__DIR__) . '/config.php';
if (!is_file($__cfg)) {
    http_response_code(500);
    exit('ยังไม่ได้ตั้งค่า: กรุณา copy config.sample.php เป็น config.php แล้วใส่ค่า Database');
}
require $__cfg;

date_default_timezone_set('Asia/Bangkok');
error_reporting(E_ALL);
ini_set('display_errors', (defined('APP_DEBUG') && APP_DEBUG) ? '1' : '0');

// ── สถานะใบสมัคร ─────────────────────────────────────────────
const APP_STATUS = [
    'practicing'     => 'กำลังปฏิบัติ',
    'completed'      => 'ครบเงื่อนไข',
    'pending_review' => 'รอตรวจ',
    'approved'       => 'อนุมัติแล้ว (มีคิว)',
    'received'       => 'รับพระแล้ว',
    'shipped'        => 'จัดส่งแล้ว',
    'rejected'       => 'ขอให้สะสมเพิ่มเติม',   // เดิม "ไม่ผ่าน" — เปลี่ยน 7 ธ.ค. 69 ให้ไม่เสียกำลังใจ
    'out_of_stock'   => 'พระหมด – ไม่ได้รับ',
    'withdrawn'      => 'สละสิทธิ์',
];

const GROUP_LABEL = [
    '1.1' => 'กลุ่ม 1 ศิษย์พระต้นธาตุ · รับกับมือพระอาจารย์ที่วัด',
    '1.2' => 'กลุ่ม 1 ศิษย์พระต้นธาตุ · จัดส่งทางไปรษณีย์',
    '2.1' => 'กลุ่ม 2 ผู้มาใหม่ · รับกับมือพระอาจารย์ที่วัด',
    '2.2' => 'กลุ่ม 2 ผู้มาใหม่ · จัดส่งทางไปรษณีย์',
];

// คำนำหน้าชื่อ (แทนช่องเพศ — ใช้พิมพ์บัตรรับประกันพระ / เรียกชื่อวันรับพระ)
const NAME_PREFIX = [
    'mr'     => 'นาย',
    'mrs'    => 'นาง',
    'miss'   => 'นางสาว',
    'monk'   => 'พระ',
    'novice' => 'สามเณร',
    'nun'    => 'แม่ชี',
];

/** ชื่อพร้อมคำนำหน้า เช่น "นางสาวสมศรี ใจบุญ" · "พระสมชาย ..." (ไม่มีคำนำหน้า = ชื่อเฉยๆ) */
function full_name(array $u): string {
    $p = NAME_PREFIX[$u['name_prefix'] ?? ''] ?? '';
    return $p . ($u['display_name'] ?? '');
}

/** เลขคิวสำหรับแสดงผล 3 หลัก เช่น 7 → "007" · 1250 → "1250" · ไม่มีคิว = "" (ใน DB เก็บเป็นตัวเลข) */
function queue_label($n): string {
    $n = (int)$n;
    return $n > 0 ? str_pad((string)$n, 3, '0', STR_PAD_LEFT) : '';
}

// เกณฑ์ (จากกติกาจริง — แก้ที่นี่ที่เดียว)
const REQ_SILA5_DAYS      = 27;
const REQ_SILA8_DAYS      = 3;
const REQ_DAYS            = REQ_SILA5_DAYS + REQ_SILA8_DAYS;   // 30 วัน — ฆราวาสถือศีล / นักบวชบันทึกทาน-ภาวนา (9 ธ.ค. 69)
const REQ_DONATION_BAHT   = 100;
const REQ_MEDITATION_MIN  = 600;
const MIN_MEDITATION_SESSION = 30;
const NOTE_MAX               = 300;   // หมายเหตุรายวัน (ตัวอักษร)

// พระภิกษุ / สามเณร / แม่ชี ถือศีลอยู่แล้ว → ยกเว้นข้อศีล (พระอาจารย์สั่ง 30 พ.ย. 69 · แม่ชี 1 ธ.ค. 69) · ดูจากคำนำหน้าชื่อตอนสมัคร
const SILA_EXEMPT = ['monk' => 227, 'novice' => 10, 'nun' => 8];
/** คืนจำนวนศีลที่ถืออยู่ (227 / 10 / 8) ถ้าได้รับยกเว้นข้อศีล · ไม่ได้ยกเว้น = 0 */
function sila_exempt(?string $prefix): int {
    return SILA_EXEMPT[$prefix ?? ''] ?? 0;
}

// ── Database ─────────────────────────────────────────────────
function db(): PDO {
    static $pdo;
    if (!$pdo) {
        $pdo = new PDO(
            'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4',
            DB_USER, DB_PASS,
            [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]
        );
        $pdo->exec("SET time_zone = '+07:00'");
    }
    return $pdo;
}

// ── Session ──────────────────────────────────────────────────
function is_https(): bool {
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
}

if (session_status() === PHP_SESSION_NONE) {
    session_name(SESSION_NAME);
    session_set_cookie_params([
        'lifetime' => 0, 'path' => '/',
        'secure' => is_https(), 'httponly' => true, 'samesite' => 'Lax',
    ]);
    session_start();
}

function uid(): int {
    return (int)($_SESSION['uid'] ?? 0);
}

function login_as(int $user_id, bool $remember = true): void {
    session_regenerate_id(true);
    $_SESSION['uid'] = $user_id;
    if ($remember) remember_create($user_id);
}

function current_user(): ?array {
    static $u = false;
    if ($u === false) {
        $u = null;
        if (uid()) {
            $st = db()->prepare('SELECT id, name_prefix, display_name, nickname, phone, line_id, province, role, staff_enabled FROM users WHERE id=?');
            $st->execute([uid()]);
            $u = $st->fetch() ?: null;
        }
    }
    return $u;
}

// ── Remember-me (login ค้าง) — ยกมาจาก TumDee ──────────────────
function remember_cookie_opts(int $expires): array {
    return ['expires' => $expires, 'path' => '/', 'secure' => is_https(),
            'httponly' => true, 'samesite' => 'Lax'];
}

function remember_create(int $user_id): void {
    $raw  = bin2hex(random_bytes(32));
    $exp  = time() + REMEMBER_DAYS * 86400;
    db()->prepare('INSERT INTO remember_tokens (user_id, token_hash, expires_at) VALUES (?,?,?)')
        ->execute([$user_id, hash('sha256', $raw), date('Y-m-d H:i:s', $exp)]);
    setcookie(REMEMBER_COOKIE, $raw, remember_cookie_opts($exp));
}

function remember_login(): void {
    if (uid()) return;
    $raw = $_COOKIE[REMEMBER_COOKIE] ?? '';
    if (!$raw) return;
    $st = db()->prepare('SELECT user_id FROM remember_tokens WHERE token_hash=? AND expires_at > NOW() LIMIT 1');
    $st->execute([hash('sha256', $raw)]);
    $row = $st->fetch();
    if ($row) {
        session_regenerate_id(true);
        $_SESSION['uid'] = (int)$row['user_id'];
    } else {
        setcookie(REMEMBER_COOKIE, '', remember_cookie_opts(time() - 3600));
    }
}

function remember_forget(): void {
    $raw = $_COOKIE[REMEMBER_COOKIE] ?? '';
    if ($raw) {
        db()->prepare('DELETE FROM remember_tokens WHERE token_hash=?')->execute([hash('sha256', $raw)]);
    }
    setcookie(REMEMBER_COOKIE, '', remember_cookie_opts(time() - 3600));
}

remember_login();

function auth_required(): void {
    if (!uid() || !current_user()) {
        $next = $_SERVER['REQUEST_URI'] ?? '/log.php';
        redirect('/auth.php?next=' . rawurlencode($next));
    }
}

// ── Helpers ──────────────────────────────────────────────────
function h($s): string {
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

function redirect(string $url): void {
    header('Location: ' . $url);
    exit;
}

/** อนุญาตเฉพาะ path ภายในเว็บ (กัน open redirect) */
function safe_next(?string $next, string $fallback = '/log.php'): string {
    $next = (string)$next;
    if ($next === '' || $next[0] !== '/' || str_starts_with($next, '//') || str_contains($next, '\\')) {
        return $fallback;
    }
    return $next;
}

function flash(?string $msg = null, string $type = 'ok'): ?array {
    if ($msg !== null) { $_SESSION['flash'] = ['msg' => $msg, 'type' => $type]; return null; }
    $f = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $f;
}

// ── CSRF ─────────────────────────────────────────────────────
function csrf_token(): string {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));
    return $_SESSION['csrf'];
}

function csrf_field(): string {
    return '<input type="hidden" name="csrf" value="' . h(csrf_token()) . '">';
}

function csrf_check(): void {
    if (!hash_equals(csrf_token(), (string)($_POST['csrf'] ?? ''))) {
        http_response_code(400);
        exit('หน้าเว็บหมดอายุ กรุณากดย้อนกลับแล้วลองใหม่อีกครั้ง');
    }
}

// ── Settings (ตาราง settings) ────────────────────────────────
function setting(string $key, ?string $default = null): ?string {
    static $cache = null;
    if ($cache === null) {
        $cache = db()->query('SELECT `key`, `value` FROM settings')->fetchAll(PDO::FETCH_KEY_PAIR);
    }
    return array_key_exists($key, $cache) ? $cache[$key] : $default;
}

function setting_int(string $key, int $default = 0): int {
    $v = setting($key);
    return ($v === null || $v === '') ? $default : (int)$v;
}

// ── วันที่ภาษาไทย ─────────────────────────────────────────────
const TH_DAYS   = ['อาทิตย์','จันทร์','อังคาร','พุธ','พฤหัสบดี','ศุกร์','เสาร์'];
const TH_MONTHS = ['มกราคม','กุมภาพันธ์','มีนาคม','เมษายน','พฤษภาคม','มิถุนายน',
                   'กรกฎาคม','สิงหาคม','กันยายน','ตุลาคม','พฤศจิกายน','ธันวาคม'];
const TH_MONTHS_SHORT = ['ม.ค.','ก.พ.','มี.ค.','เม.ย.','พ.ค.','มิ.ย.',
                         'ก.ค.','ส.ค.','ก.ย.','ต.ค.','พ.ย.','ธ.ค.'];

/** วันพุธที่ 20 มกราคม 2570 */
function thai_date_long(string $ymd): string {
    $ts = strtotime($ymd);
    return 'วัน' . TH_DAYS[(int)date('w', $ts)] . 'ที่ ' . date('j', $ts) . ' '
         . TH_MONTHS[(int)date('n', $ts) - 1] . ' ' . ((int)date('Y', $ts) + 543);
}

/** 14 ก.พ. 2570 */
function thai_date_short(?string $ymd): string {
    if (!$ymd) return '-';
    $ts = strtotime($ymd);
    return date('j', $ts) . ' ' . TH_MONTHS_SHORT[(int)date('n', $ts) - 1] . ' ' . ((int)date('Y', $ts) + 543);
}

/** 0231 → ๐๒๓๑ (เลขไทย ใช้กับข้อความที่แสดง/พิมพ์เท่านั้น — QR / ช่องค้นหา ยังเป็นเลขอารบิก) */
/** แบบหน้าตรวจสอบพระ (v.php) — [ตัวอักษร, ชื่อ, คำอธิบาย] · ใช้ร่วม v.php / หลังบ้าน */
const VERIFY_STYLES = [
    'a' => ['ก', 'ใบรับรอง (ครีม-ทอง)', 'กระดาษครีม กรอบทอง เหมือนใบประกาศ'],
    'b' => ['ข', 'น้ำเงิน-ทอง', 'เข้าชุดกับแอปและสติกเกอร์ · รูปองค์พระเด่น'],
    'c' => ['ค', 'ผลตรวจสอบเรียบ', 'บอกผลชัดในวินาทีเดียว แบบแอปธนาคาร'],
];

function thai_digits(string $s): string {
    return strtr($s, ['0' => '๐', '1' => '๑', '2' => '๒', '3' => '๓', '4' => '๔', '5' => '๕', '6' => '๖', '7' => '๗', '8' => '๘', '9' => '๙']);
}

/** 21–27 มี.ค. 2570 (เดือนเดียวกัน) · 28 ก.พ. 2570 – 2 มี.ค. 2570 (ข้ามเดือน) */
function thai_date_range(?string $from, ?string $to): string {
    if (!$from) return '-';
    if (!$to || $to === $from) return thai_date_short($from);
    if (substr($from, 0, 7) === substr($to, 0, 7)) return date('j', strtotime($from)) . '–' . thai_date_short($to);
    return thai_date_short($from) . ' – ' . thai_date_short($to);
}

function today(): string {
    return date('Y-m-d');
}

/** จำนวนวันระหว่าง 2 วัน (นับรวมวันแรก) เช่น 15→20 = 6 */
function days_inclusive(string $from, string $to): int {
    $d = (new DateTime($from))->diff(new DateTime($to));
    return $d->invert ? 0 : $d->days + 1;
}

function valid_ymd(string $s): bool {
    $d = DateTime::createFromFormat('Y-m-d', $s);
    return $d && $d->format('Y-m-d') === $s;
}

// ── เบอร์โทร ──────────────────────────────────────────────────
/** คืนเลข 10 หลักขึ้นต้น 0 หรือ null ถ้าไม่ถูกต้อง (+66 → 0) */
function normalize_phone(string $raw): ?string {
    $d = preg_replace('/\D+/', '', $raw);
    if (str_starts_with($d, '66') && strlen($d) === 11) $d = '0' . substr($d, 2);
    return preg_match('/^0[689]\d{8}$/', $d) ? $d : null;
}

function format_phone(string $d): string {
    return strlen($d) === 10 ? substr($d, 0, 3) . '-' . substr($d, 3, 3) . '-' . substr($d, 6) : $d;
}

/** ทีมงานวันรับพระ (Staff) ที่ยังเปิดสิทธิ์อยู่ — เห็นแค่เช็กอิน (ทางเข้า) + มอบพระ (ทางออก) · 9 ธ.ค. 69 */
function is_active_staff(): bool {
    $u = current_user();
    return ($u['role'] ?? '') === 'staff' && (int)($u['staff_enabled'] ?? 0) === 1;
}

// ── ใบสมัครของผู้ใช้ ──────────────────────────────────────────
function my_application(): ?array {
    static $a = false;
    if ($a === false) {
        $st = db()->prepare('SELECT * FROM applications WHERE user_id=?');
        $st->execute([uid()]);
        $a = $st->fetch() ?: null;
    }
    return $a;
}

/** ต้อง login + มีใบสมัครแล้ว ไม่งั้นส่งไปหน้าสมัคร */
function application_required(): array {
    auth_required();
    $app = my_application();
    if (!$app && (current_user()['role'] ?? '') === 'admin') redirect('/admin/');   // Admin ที่ไม่ร่วมโครงการ (บัญชีผู้ดูแลอย่างเดียว)
    if (!$app && is_active_staff()) redirect('/admin/checkin.php');   // ทีมงานวันรับพระที่ไม่ได้สมัครโครงการ
    if (!$app && (current_user()['role'] ?? '') === 'staff') redirect('/staff-off.php');   // ทีมงานที่ถูกปิดสิทธิ์ (ไม่ได้สมัคร)
    if (!$app) redirect('/register.php');
    return $app;
}

// ── สถานะเปิดรับสมัคร / พระคงเหลือ ─────────────────────────────
/**
 * open    = เปิดรับสมัคร
 * near    = ใกล้เต็ม (อนุมัติ+รอตรวจ ≥ near_full_percent% ของทั้งหมด)
 * closed  = ปิดรับสมัครใหม่ (คนเดิมยังบันทึกต่อได้)
 * soldout = พระหมดแล้ว
 */
function registration_state(): array {
    $db = db();
    $stock = $db->query('SELECT total, allocated, delivered FROM stock WHERE id=1')->fetch()
          ?: ['total' => 650, 'allocated' => 0, 'delivered' => 0];
    $total     = (int)$stock['total'];
    $remaining = max(0, $total - (int)$stock['allocated']);

    $counts = $db->query("SELECT status, COUNT(*) c FROM applications GROUP BY status")
                 ->fetchAll(PDO::FETCH_KEY_PAIR);
    $n = fn(array $keys) => array_sum(array_map(fn($k) => (int)($counts[$k] ?? 0), $keys));
    $approved_or_pending = $n(['approved', 'received', 'shipped', 'pending_review', 'completed']);

    // ปิดเองอัตโนมัติ (ถ้าเปิดใช้)
    $reserve = setting_int('reserve_quota', 50);
    if (setting('auto_close_enabled') === '1' && setting('registration_open') === '1'
        && $approved_or_pending >= $total + $reserve) {
        $db->prepare("UPDATE settings SET `value`='0' WHERE `key`='registration_open'")->execute();
        $db->prepare("INSERT INTO audit_logs (admin_id, action, target_id, detail) VALUES (NULL,'auto_close_registration',NULL,?)")
           ->execute(["ครบเงื่อนไข+อนุมัติ = $approved_or_pending ≥ $total + $reserve"]);
        $closed = true;
    } else {
        $closed = setting('registration_open', '1') !== '1';
    }

    if ($remaining <= 0)       $code = 'soldout';
    elseif ($closed)           $code = 'closed';
    elseif ($approved_or_pending >= $total * setting_int('near_full_percent', 80) / 100) $code = 'near';
    else                       $code = 'open';

    $labels = ['open' => 'เปิดรับสมัคร', 'near' => 'ใกล้เต็ม', 'closed' => 'ปิดรับสมัครใหม่', 'soldout' => 'พระหมดแล้ว'];
    return [
        'code' => $code, 'label' => $labels[$code],
        'total' => $total, 'remaining' => $remaining,
        'can_register' => in_array($code, ['open', 'near'], true),
    ];
}
