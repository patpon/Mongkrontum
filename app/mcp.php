<?php
// ─────────────────────────────────────────────────────────────
//  mcp.php — MCP endpoint ให้ Hermes (เลขา AI ของพี่ลภ) อ่านความคืบหน้า + ข้อความสมาชิก + ตอบแชท
//  POST /mcp.php   header: Authorization: Bearer <token>
//  Streamable HTTP แบบ stateless · ตอบ application/json (ไม่ใช้ SSE)
//  token เก็บเป็น sha256 ใน STORAGE_DIR/mcp.json (สร้างด้วย lib/mcp_setup.php) · tools อยู่ที่ lib/mcp.php
// ─────────────────────────────────────────────────────────────
require __DIR__ . '/lib/core.php';
require __DIR__ . '/lib/admin.php';
require __DIR__ . '/lib/messages.php';
require __DIR__ . '/lib/practice_report.php';
require __DIR__ . '/lib/mcp.php';

function mcp_send(?array $body, int $code = 200): void {
    http_response_code($code);
    header('Cache-Control: no-store');
    if ($body !== null) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);
    }
    exit;
}

/** อ่าน Bearer token — รองรับ host ที่ตัด header Authorization (CGI/FPM บน Plesk) */
function mcp_bearer(): ?string {
    $h = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
    if ($h === '' && function_exists('getallheaders')) {
        foreach (getallheaders() as $k => $v) if (strcasecmp($k, 'Authorization') === 0) { $h = $v; break; }
    }
    return preg_match('/^Bearer\s+(\S+)$/i', trim((string)$h), $m) ? $m[1] : null;
}

set_exception_handler(function (Throwable $e) {
    error_log('[mongkol-mcp] ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
    mcp_send(mcp_error(null, -32603, 'Internal error'), 500);
});

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    mcp_send(mcp_error(null, -32000, 'ใช้ POST เท่านั้น'), 405);
}
// มาจาก browser (มี Origin) = ไม่ใช่ Hermes → ปฏิเสธ (กัน DNS rebinding)
if (($_SERVER['HTTP_ORIGIN'] ?? '') !== '') mcp_send(mcp_error(null, -32000, 'Origin not allowed'), 403);

$cfg = mcp_config();
if (!$cfg) mcp_send(mcp_error(null, -32000, 'MCP ยังไม่เปิด'), 503);

// token: header Authorization (แนะนำ) · สำรอง ?key=… สำหรับ host ที่ตัด header ทิ้ง (token จะไปอยู่ใน access log)
$bearer = mcp_bearer();
$token  = $bearer ?? (is_string($_GET['key'] ?? null) ? $_GET['key'] : null);
$client = mcp_client_for($token, $cfg);
if ($client === null) {
    usleep(300000);   // ชะลอการเดา token
    header('WWW-Authenticate: Bearer realm="mongkol"');
    mcp_send(mcp_error(null, -32000, $token === null ? 'Unauthorized (ไม่พบ token — server อาจตัด header Authorization)' : 'Unauthorized'), 401);
}

$raw = file_get_contents('php://input', false, null, 0, 1048576) ?: '';
$msg = json_decode($raw, true);
if (!is_array($msg)) mcp_send(mcp_error(null, -32700, 'Parse error'), 400);

if ($msg !== [] && array_is_list($msg)) {
    $out = array_values(array_filter(array_map(fn($m) => mcp_handle($m, $client), $msg)));
    $out ? mcp_send($out) : mcp_send(null, 202);
}
$res = mcp_handle($msg, $client);
$res === null ? mcp_send(null, 202) : mcp_send($res);
