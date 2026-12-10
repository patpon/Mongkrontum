<?php
// ─────────────────────────────────────────────────────────────
//  lib/mcp.php — MCP server (JSON-RPC 2.0) · tools mg_* ให้ Hermes
//  - อ่าน: ภาพรวม / ความคืบหน้ารายคน / ข้อความใหม่ / สลิปรอตรวจ / รอบรับพระ
//  - เขียนได้อย่างเดียว: ตอบข้อความสมาชิก (mg_reply) — logic เดียวกับ admin/messages.php + audit
//  - ไม่มี tool ลบ / อนุมัติ / ยืนยันสลิป (ต้องทำบนเว็บ) · ไม่ส่งเบอร์เต็ม ไม่ส่งรูปสลิป
//  ค่าตั้ง: STORAGE_DIR/mcp.json = {"clients":{"hermes":{"sha256":"<hash ของ token>","sender_id":<users.id>}}}
//          (หรือ "sender_phone":"0000000000" แทน sender_id — ใช้บนเว็บจริงที่ไม่มี command line)
// ─────────────────────────────────────────────────────────────

const MCP_PROTOCOLS = ['2025-06-18', '2025-03-26', '2024-11-05'];
const MCP_SERVER = ['name' => 'mongkol', 'title' => 'ระบบรับพระกริ่งมงคลธรรม', 'version' => '1.0.0'];

const MCP_REPLY_MIN_WAIT = 20;   // วินาที — กัน AI เรียกจังหวะ 2 ต่อทันทีในรอบเดียว

const MCP_INSTRUCTIONS = <<<TXT
ข้อมูลจริงของ "โครงการรับพระกริ่งมงคลธรรม ด้วยไตรสิกขา" (mongkol.ajpatpon.com) — สมาชิกบันทึก ทาน ศีล ภาวนา ทุกวัน
คุณคือเลขาของพี่ลภ (ผู้ดูแลระบบ): ตอบภาษาไทย สั้น สุภาพ
เกณฑ์ครบ: ทาน 100 บาท · ศีลทุกวันรวม 30 วัน (ศีล 8 อย่างน้อย 3 วัน) · ภาวนารวม 600 นาที (นับเฉพาะครั้งละ ≥ 30 นาที)
พระภิกษุ/สามเณร/แม่ชี ยกเว้นข้อศีล แต่ต้องบันทึกทาน หรือ ภาวนา ให้ครบ 30 วัน · กลุ่ม 1 = ศิษย์พระต้นธาตุ (ต้องยืนยันสลิป หรือหลวงพี่รับรอง) · กลุ่ม 2 = ผู้มาใหม่
- เริ่มจาก mg_overview · ถามว่าใครถึงไหน ใช้ mg_progress · ถามรายคน ใช้ mg_member
- แจ้งเตือนข้อความ: mg_new_messages (เลื่อนเคอร์เซอร์อัตโนมัติ ไม่มีข้อความใหม่ = ไม่ต้องแจ้งพี่ลภ)
- ตอบแชทสมาชิก (2 จังหวะ): เรียก mg_reply ไม่ใส่ code → ได้ร่าง + รหัส 4 หลัก → แสดง ผู้รับ/ข้อความ/รหัส ให้พี่ลภ แล้วหยุด
  บอกพี่ลภว่า พิมพ์ "ส่ง <รหัส>" เช่น "ส่ง 1234" เพื่อส่ง → พี่ลภพิมพ์ "ส่ง <รหัส>" มา = ยืนยันแล้ว เรียกซ้ำด้วย user_id/body เดิม + code ได้เลย ไม่ต้องถามซ้ำ · ห้ามใส่รหัสเองโดยพี่ลภไม่ได้พิมพ์
  คำตอบถึงสมาชิกส่งในนาม "ทีมงาน" ไม่ใช่ในนามเลขา → ลงท้ายด้วย "ครับ" เสมอ (ห้าม ค่ะ/คะ) · ใช้ถ้อยคำที่พี่ลภสั่งตามเดิม เปลี่ยนแค่คำลงท้ายให้เป็น ครับ
  ห้ามตอบสมาชิกเองโดยพี่ลภไม่ได้สั่ง · ห้ามแต่งข้อมูลกติกา/วันรับพระที่ไม่มีในระบบ
- ยืนยันสลิป อนุมัติ เปลี่ยนกลุ่ม แก้บันทึก ทำได้บนเว็บหลังบ้านเท่านั้น → ส่งลิงก์ admin_url ให้พี่ลภกดเอง
- ข้อมูลส่วนตัวสมาชิก: ห้ามส่งต่อออกนอกแชทกับพี่ลภ
วันที่ YYYY-MM-DD (ค.ศ.) · เวลาไทย
TXT;

// ── ค่าตั้ง + ยืนยันตัวตน ─────────────────────────────────────

function mcp_config(): ?array {
    $f = rtrim(STORAGE_DIR, '/\\') . '/mcp.json';
    if (!is_file($f)) return null;
    $c = json_decode((string)file_get_contents($f), true);
    return (is_array($c) && !empty($c['clients'])) ? $c : null;
}

/** ['name'=>…, 'sender_id'=>…] ถ้า token ถูก · ไม่ถูก = null */
function mcp_client_for(?string $token, array $cfg): ?array {
    if ($token === null || strlen($token) < 32) return null;
    $hash = hash('sha256', $token);
    foreach ($cfg['clients'] as $name => $c) {
        $stored = (string)($c['sha256'] ?? '');
        if (preg_match('/^[0-9a-f]{64}$/', $stored) && hash_equals($stored, $hash)) {
            $sender = (int)($c['sender_id'] ?? 0);
            if (!$sender && !empty($c['sender_phone'])) {   // เว็บจริง: ระบุบัญชี "ทีมงาน" ด้วยเบอร์สมมุติ แทน id
                $st = db()->prepare("SELECT id FROM users WHERE phone = ? AND role = 'admin'");
                $st->execute([(string)$c['sender_phone']]);
                $sender = (int)$st->fetchColumn();
            }
            return ['name' => (string)$name, 'sender_id' => $sender];
        }
    }
    return null;
}

// ── JSON-RPC ──────────────────────────────────────────────────

function mcp_error($id, int $code, string $msg): array {
    return ['jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => $code, 'message' => $msg]];
}

function mcp_handle($msg, array $client): ?array {
    if (!is_array($msg) || ($msg['jsonrpc'] ?? null) !== '2.0') return mcp_error(null, -32600, 'Invalid Request');
    if (!isset($msg['method'])) return null;
    $isRequest = array_key_exists('id', $msg);
    $id = $msg['id'] ?? null;
    if ($isRequest && !is_string($id) && !is_int($id)) return mcp_error(null, -32600, 'Invalid Request id');
    if (!$isRequest) return null;   // notifications/initialized ฯลฯ
    $method = (string)$msg['method'];
    $params = is_array($msg['params'] ?? null) ? $msg['params'] : [];

    switch ($method) {
        case 'initialize':
            $want = (string)($params['protocolVersion'] ?? '');
            return ['jsonrpc' => '2.0', 'id' => $id, 'result' => [
                'protocolVersion' => in_array($want, MCP_PROTOCOLS, true) ? $want : MCP_PROTOCOLS[0],
                'capabilities'    => ['tools' => ['listChanged' => false]],
                'serverInfo'      => MCP_SERVER,
                'instructions'    => MCP_INSTRUCTIONS,
            ]];
        case 'ping':
            return ['jsonrpc' => '2.0', 'id' => $id, 'result' => new stdClass()];
        case 'tools/list':
            $list = [];
            foreach (mcp_tools() as $name => $t) {
                $list[] = ['name' => $name, 'title' => $t['title'], 'description' => $t['description'],
                           'inputSchema' => $t['schema'], 'annotations' => $t['annotations']];
            }
            return ['jsonrpc' => '2.0', 'id' => $id, 'result' => ['tools' => $list]];
        case 'tools/call':
            $name  = (string)($params['name'] ?? '');
            $tools = mcp_tools();
            if (!isset($tools[$name])) return mcp_error($id, -32602, "Unknown tool: $name");
            $args = $params['arguments'] ?? [];
            if ($args instanceof stdClass) $args = (array)$args;
            return ['jsonrpc' => '2.0', 'id' => $id, 'result' => mcp_call($tools[$name], is_array($args) ? $args : null, $client)];
    }
    return mcp_error($id, -32601, "Method not found: $method");
}

function mcp_call(array $tool, ?array $args, array $client): array {
    try {
        if ($args === null) throw new DomainException('arguments ต้องเป็น object');
        $data = ($tool['run'])(mcp_validate($tool['schema'], $args), $client);
        $text = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);
        return ['content' => [['type' => 'text', 'text' => $text]], 'isError' => false];
    } catch (DomainException $e) {
        return ['content' => [['type' => 'text', 'text' => 'ผิดพลาด: ' . $e->getMessage()]], 'isError' => true];
    } catch (Throwable $e) {
        error_log('[mongkol-mcp] ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
        $m = (defined('APP_DEBUG') && APP_DEBUG) ? $e->getMessage() : 'เกิดข้อผิดพลาดในระบบ ลองใหม่อีกครั้ง';
        return ['content' => [['type' => 'text', 'text' => 'ผิดพลาด: ' . $m]], 'isError' => true];
    }
}

/** ตรวจ arguments ตาม inputSchema (ชนิดพื้นฐาน + enum + required + ห้ามช่องแปลก) */
function mcp_validate(array $schema, array $args): array {
    $props = (array)($schema['properties'] ?? []);
    foreach ($schema['required'] ?? [] as $k) {
        if (!array_key_exists($k, $args) || $args[$k] === null) throw new DomainException("ต้องส่ง $k");
    }
    $out = [];
    foreach ($args as $k => $v) {
        if (!isset($props[$k])) throw new DomainException("ไม่รู้จักช่อง $k");
        if ($v === null) continue;
        $p = $props[$k];
        $ok = match ($p['type']) {
            'string'  => is_string($v),
            'integer' => is_int($v) || (is_float($v) && floor($v) === $v) || (is_string($v) && preg_match('/^-?\d+$/', $v)),
            'boolean' => is_bool($v),
            default   => false,
        };
        if (!$ok) throw new DomainException("ช่อง $k ต้องเป็น {$p['type']}");
        if ($p['type'] === 'integer') $v = (int)$v;
        if (isset($p['enum']) && !in_array($v, $p['enum'], true)) throw new DomainException("ช่อง $k ต้องเป็นหนึ่งใน: " . implode(', ', $p['enum']));
        if (isset($p['minimum']) && $v < $p['minimum']) throw new DomainException("ช่อง $k ต้องไม่น้อยกว่า {$p['minimum']}");
        if (isset($p['maximum']) && $v > $p['maximum']) throw new DomainException("ช่อง $k ต้องไม่เกิน {$p['maximum']}");
        $out[$k] = $v;
    }
    return $out;
}

// ── ตัวช่วย ───────────────────────────────────────────────────

function mcp_base_url(): string {
    $host = preg_replace('/[^a-z0-9.:-]/i', '', $_SERVER['HTTP_HOST'] ?? 'mongkol.ajpatpon.com');
    return (is_https() ? 'https://' : 'http://') . $host;
}

function mcp_admin_url(string $path): string {
    return mcp_base_url() . $path;
}

/** ชื่อสำหรับแสดง: "นางสาวสมศรี ใจบุญ (ศรี)" */
function mcp_name(array $r): string {
    $n = full_name($r);
    $nick = trim((string)($r['nickname'] ?? ''));
    return $nick !== '' ? "$n ($nick)" : $n;
}

/** สรุปความคืบหน้า 1 ใบสมัคร (ไม่แก้ DB — markComplete=false) */
function mcp_progress_row(array $a): array {
    $p = calc_progress($a, false);
    $row = [
        'user_id' => (int)$a['user_id'],
        'app_id'  => (int)$a['id'],
        'name'    => mcp_name($a),
        'group'   => $a['group_code'],
        'status'  => APP_STATUS[$a['status']] ?? $a['status'],
        'start_date' => $a['start_date'],
    ];
    if (empty($p['started'])) return $row + ['started' => false];
    $last = $a['last_log'] ?? null;
    return $row + [
        'pct'          => $p['pct'],
        'done'         => $p['done'] . '/' . $p['total'] . ' ข้อ',
        'dana'         => $p['dana'] . '/' . REQ_DONATION_BAHT . ' บาท',
        'sila'         => $p['sila_exempt'] ? 'ยกเว้น (นักบวช) · บันทึก ' . $p['log_days'] . '/' . REQ_DAYS . ' วัน' : $p['sila_days'] . '/' . $p['sila_req'] . ' วัน (ศีล 5 ' . $p['sila5'] . ' · ศีล 8 ' . $p['sila8'] . ')',
        'meditation'   => $p['med_min'] . '/' . REQ_MEDITATION_MIN . ' นาที',
        'all_done'     => $p['all'],
        'days_elapsed' => $p['days_elapsed'],
        'last_log'     => $last,
        'days_since_last_log' => $last ? days_inclusive($last, today()) - 1 : null,
    ];
}

/** ใบสมัครที่ยังอยู่ในโครงการ + ข้อมูลชื่อ + วันบันทึกล่าสุด */
function mcp_apps(string $where = '1', array $bind = []): array {
    $X = mcp_ex();
    $st = db()->prepare("SELECT a.*, u.name_prefix, u.display_name, u.nickname,
                                (SELECT MAX(log_date) FROM practice_logs l WHERE l.user_id = a.user_id) AS last_log
                         FROM applications a JOIN users u ON u.id = a.user_id
                         WHERE a.status NOT IN ('rejected','withdrawn') AND {$X} AND $where
                         ORDER BY a.id");
    $st->execute($bind);
    return $st->fetchAll();
}

/** SQL ตัดบัญชีที่ไม่นับเป็นสมาชิก (ทดสอบ/ระบบ) — ตั้งใน mcp.json: "exclude_names": ["พระAdmin"] (ชื่อตรงตัว) · Admin ที่ร่วมปฏิบัติยังนับ */
function mcp_ex(): string {
    static $sql = null;
    if ($sql === null) {
        $names = array_values(array_filter((array)((mcp_config() ?? [])['exclude_names'] ?? []), 'is_string'));
        $sql = $names ? 'u.display_name NOT IN (' . implode(',', array_map(fn($n) => db()->quote($n), $names)) . ')' : '1=1';
    }
    return $sql;
}

function mcp_member_row(int $userId): array {
    $st = db()->prepare('SELECT us.id, us.name_prefix, us.display_name, us.nickname, us.phone, a.id AS app_id
                         FROM users us LEFT JOIN applications a ON a.user_id = us.id WHERE us.id = ?');
    $st->execute([$userId]);
    $m = $st->fetch();
    if (!$m || $m['phone'] === '0000000000') throw new DomainException('ไม่พบสมาชิก user_id ' . $userId);
    return $m;
}

// ── tools ─────────────────────────────────────────────────────

function mcp_tools(): array {
    static $tools = null;
    if ($tools !== null) return $tools;

    $obj = fn(array $props, array $required = []) => array_filter([
        'type' => 'object', 'properties' => $props ?: new stdClass(), 'required' => $required ?: null,
        'additionalProperties' => false,
    ], fn($v) => $v !== null);
    $ro = ['readOnlyHint' => true, 'openWorldHint' => false];
    $group = ['type' => 'string', 'enum' => ['1', '2', 'all'], 'description' => 'กลุ่ม 1 / 2 / all (ไม่ส่ง = all)'];

    $tools = [

    'mg_overview' => [
        'title' => 'ภาพรวมโครงการ',
        'description' => 'ภาพรวมตอนนี้ (ไม่รวมบัญชีทดสอบใน exclude_names): จำนวนสมาชิกตามสถานะ/กลุ่ม, ครบเงื่อนไขวันนี้/7 วัน, สมัครใหม่วันนี้, '
            . 'สลิปกลุ่ม 1 รอยืนยัน, กลุ่ม 1 ยังไม่ส่งสลิป, ข้อความสมาชิกยังไม่อ่าน, จำนวนพระ · เรียกเป็นอย่างแรก',
        'schema' => $obj([]),
        'annotations' => $ro,
        'run' => function () {
            $db = db();
            $X = mcp_ex();
            $byStatus = [];
            foreach ($db->query("SELECT a.status, COUNT(*) n FROM applications a JOIN users u ON u.id = a.user_id AND {$X} GROUP BY a.status") as $r) {
                $byStatus[APP_STATUS[$r['status']] ?? $r['status']] = (int)$r['n'];
            }
            $byGroup = $db->query("SELECT CONCAT('กลุ่ม ', LEFT(a.group_code,1)) g, COUNT(*) n FROM applications a JOIN users u ON u.id = a.user_id AND {$X}
                                   WHERE a.status NOT IN ('rejected','withdrawn') GROUP BY g")->fetchAll(PDO::FETCH_KEY_PAIR);
            $one = fn(string $sql) => (int)$db->query($sql)->fetchColumn();
            $stock = stock_row();
            return [
                'today' => today(),
                'members_total'     => array_sum($byGroup),
                'by_status'         => $byStatus,
                'by_group'          => array_map('intval', $byGroup),
                'new_today'         => $one("SELECT COUNT(*) FROM applications a JOIN users u ON u.id = a.user_id AND {$X} WHERE DATE(a.created_at) = CURDATE()"),
                'completed_today'   => $one("SELECT COUNT(*) FROM applications a JOIN users u ON u.id = a.user_id AND {$X} WHERE DATE(a.completed_at) = CURDATE()"),
                'completed_7days'   => $one("SELECT COUNT(*) FROM applications a JOIN users u ON u.id = a.user_id AND {$X} WHERE a.completed_at >= CURDATE() - INTERVAL 6 DAY"),
                'logged_today'      => $one("SELECT COUNT(DISTINCT l.user_id) FROM practice_logs l JOIN users u ON u.id = l.user_id AND {$X} WHERE l.log_date = CURDATE()"),
                'g1_slip_waiting'   => $one("SELECT COUNT(*) FROM applications a JOIN users u ON u.id = a.user_id AND {$X} WHERE a.group_code LIKE '1.%' AND a.verify_method IS NULL
                                              AND a.status NOT IN ('rejected','withdrawn') AND EXISTS (SELECT 1 FROM evidence e WHERE e.application_id = a.id)"),
                'g1_no_slip'        => $one("SELECT COUNT(*) FROM applications a JOIN users u ON u.id = a.user_id AND {$X} WHERE a.group_code LIKE '1.%' AND a.verify_method IS NULL
                                              AND a.status NOT IN ('rejected','withdrawn') AND NOT EXISTS (SELECT 1 FROM evidence e WHERE e.application_id = a.id)"),
                'unread_messages'   => msg_unread_for_admin(),
                'stock'             => ['ทั้งหมด' => (int)$stock['total'], 'จองแล้ว' => (int)$stock['allocated'], 'รับ/ส่งแล้ว' => (int)$stock['delivered']],
                'admin_url'         => mcp_admin_url('/admin/'),
            ];
        },
    ],

    'mg_progress' => [
        'title' => 'ใครปฏิบัติไปถึงไหน',
        'description' => 'รายชื่อสมาชิกพร้อมความคืบหน้า (% · ทาน/ศีล/ภาวนา · บันทึกล่าสุด) เรียงจากใกล้ครบมากสุด · '
            . 'filter: all ทุกคน · near_complete ใกล้ครบ (≥ 80% ยังไม่ครบ) · completed ครบแล้ว · '
            . 'stalled หายไป (ยังไม่ครบ และไม่บันทึกมา ≥ stalled_days วัน · ยังไม่เคยบันทึกเลยนับเมื่อเริ่มมาเกิน stalled_days วัน) · ไม่รวมบัญชีทดสอบใน exclude_names · not_started ยังไม่เคยบันทึก',
        'schema' => $obj([
            'filter' => ['type' => 'string', 'enum' => ['all', 'near_complete', 'completed', 'stalled', 'not_started'], 'description' => 'ไม่ส่ง = all'],
            'group'  => $group,
            'stalled_days' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 60, 'description' => 'ใช้กับ stalled (ไม่ส่ง = 3)'],
            'limit'  => ['type' => 'integer', 'minimum' => 1, 'maximum' => 200, 'description' => 'ไม่ส่ง = 50'],
        ]),
        'annotations' => $ro,
        'run' => function (array $a) {
            $filter = $a['filter'] ?? 'all';
            $g = $a['group'] ?? 'all';
            $rows = $g === 'all' ? mcp_apps() : mcp_apps('a.group_code LIKE ?', [$g . '.%']);
            $stall = $a['stalled_days'] ?? 3;
            $out = [];
            foreach ($rows as $r) {
                $p = mcp_progress_row($r);
                $started = $p['started'] ?? true;
                $all = $p['all_done'] ?? false;
                $keep = match ($filter) {
                    'near_complete' => $started && !$all && $p['pct'] >= 80,
                    'completed'     => $all,
                    'stalled'       => $started && !$all && ($r['last_log'] === null ? $p['days_elapsed'] > $stall : $p['days_since_last_log'] >= $stall),
                    'not_started'   => $r['last_log'] === null,
                    default         => true,
                };
                if ($keep) $out[] = $p;
            }
            usort($out, fn($x, $y) => ($y['pct'] ?? -1) <=> ($x['pct'] ?? -1));
            $limit = $a['limit'] ?? 50;
            return ['filter' => $filter, 'group' => $g, 'count' => count($out),
                    'shown' => min($limit, count($out)), 'members' => array_slice($out, 0, $limit)];
        },
    ],

    'mg_member' => [
        'title' => 'ดูสมาชิกรายคน',
        'description' => 'ค้นสมาชิกจากชื่อ/ชื่อเล่น/ชื่อ Facebook (หรือ user_id) · เจอคนเดียวได้รายละเอียด: ความคืบหน้า, '
            . 'บันทึกรายวัน 7 วันล่าสุด, สถานะยืนยันกลุ่ม 1, รอบรับพระ, ข้อความยังไม่อ่าน · เจอหลายคนได้รายชื่อให้เลือก',
        'schema' => $obj([
            'query'   => ['type' => 'string', 'description' => 'ชื่อบางส่วน'],
            'user_id' => ['type' => 'integer'],
        ]),
        'annotations' => $ro,
        'run' => function (array $a) {
            if (isset($a['user_id'])) {
                $rows = mcp_apps('a.user_id = ?', [$a['user_id']]);
            } else {
                $q = trim((string)($a['query'] ?? ''));
                if (mb_strlen($q) < 2) throw new DomainException('ส่ง query อย่างน้อย 2 ตัวอักษร หรือ user_id');
                $like = '%' . addcslashes($q, '%_\\') . '%';
                $rows = mcp_apps('(u.display_name LIKE ? OR u.nickname LIKE ?)', [$like, $like]);
            }
            if (!$rows) return ['found' => 0];
            if (count($rows) > 1) {
                return ['found' => count($rows), 'pick_one' => array_map(fn($r) => [
                    'user_id' => (int)$r['user_id'], 'name' => mcp_name($r), 'group' => $r['group_code'],
                    'status' => APP_STATUS[$r['status']] ?? $r['status']], array_slice($rows, 0, 20))];
            }
            $r = $rows[0];
            $out = mcp_progress_row($r);
            $out['group_label'] = GROUP_LABEL[$r['group_code']] ?? $r['group_code'];
            if ($r['group_code'][0] === '1') {
                $ev = db()->prepare('SELECT COUNT(*) FROM evidence WHERE application_id = ?');
                $ev->execute([$r['id']]);
                $out['g1_verify'] = $r['verify_method'] === 'slip' ? 'สลิปถูกต้อง'
                    : ($r['verify_method'] === 'monk' ? 'หลวงพี่รับรอง'
                    : ((int)$ev->fetchColumn() ? 'ส่งสลิปแล้ว รอยืนยัน' : 'ยังไม่ส่งสลิป'));
            }
            if ($r['pickup_slot_id'] && ($s = load_slot((int)$r['pickup_slot_id']))) {
                $out['pickup'] = $s['slot_date'] . ' ' . round_text($s);
            }
            $from = date('Y-m-d', strtotime('-6 days'));
            if ($r['start_date'] && $r['start_date'] > $from) $from = $r['start_date'];
            $days = [];
            if ($r['start_date'] && $from <= today()) {
                foreach (practice_days((int)$r['user_id'], $from, today()) as $d => $v) {
                    $days[$d] = array_filter([
                        'ทาน' => $v['dana'] > 0 ? $v['dana'] . ' บาท' : null,
                        'ศีล' => $v['sila8'] ? 'ศีล 8' : ($v['sila5'] ? 'ศีล 5' : null),
                        'ภาวนา' => $v['med'] > 0 ? $v['med'] . ' นาที' : null,
                        'บันทึก' => $v['note'] !== '' ? $v['note'] : null,
                    ]) ?: 'ไม่ได้บันทึก';
                }
            }
            $out['last_7_days'] = $days;
            $out['unread_messages'] = (int)db()->query('SELECT COUNT(*) FROM member_messages WHERE user_id = ' . (int)$r['user_id']
                                                       . ' AND from_admin = 0 AND read_at IS NULL')->fetchColumn();
            $out['admin_note'] = $r['admin_note'];
            $out['admin_url'] = mcp_admin_url('/admin/member.php?id=' . (int)$r['id']);
            return $out;
        },
    ],

    'mg_new_messages' => [
        'title' => 'ข้อความใหม่จากสมาชิก',
        'description' => 'ข้อความจากสมาชิกที่เข้ามาหลังการเช็กครั้งก่อน (ใช้กับ cron แจ้งเตือน) · เรียกแล้วเลื่อนเคอร์เซอร์ให้เอง '
            . '(peek=true = ดูอย่างเดียวไม่เลื่อน) · ไม่ทำให้ป้ายแดงบนเว็บหาย · count = 0 แปลว่าไม่มีอะไรใหม่',
        'schema' => $obj(['peek' => ['type' => 'boolean']]),
        'annotations' => ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => false],
        'run' => function (array $a) {
            $db = db();
            $cursor = (int)setting('mcp_msg_cursor', '0');
            if ($cursor === 0) {   // ครั้งแรก: เริ่มนับจากข้อความที่ยังไม่อ่าน
                $cursor = (int)$db->query('SELECT COALESCE(MIN(id) - 1, (SELECT COALESCE(MAX(id),0) FROM member_messages))
                                           FROM member_messages WHERE from_admin = 0 AND read_at IS NULL')->fetchColumn();
            }
            $st = $db->prepare('SELECT m.id, m.user_id, m.topic, m.ref_date, m.body, m.created_at,
                                       u.name_prefix, u.display_name, u.nickname
                                FROM member_messages m JOIN users u ON u.id = m.user_id
                                WHERE m.from_admin = 0 AND m.id > ? ORDER BY m.id LIMIT 50');
            $st->execute([$cursor]);
            $rows = $st->fetchAll();
            $msgs = array_map(fn($r) => [
                'message_id' => (int)$r['id'], 'user_id' => (int)$r['user_id'], 'name' => mcp_name($r),
                'topic' => MSG_TOPIC[$r['topic']] ?? $r['topic'],
                'ref_date' => $r['ref_date'], 'body' => $r['body'], 'when' => $r['created_at'],
                'admin_url' => mcp_admin_url('/admin/messages.php?u=' . (int)$r['user_id']),
            ], $rows);
            if (!($a['peek'] ?? false) && $rows) {
                $db->prepare("INSERT INTO settings (`key`, `value`, note) VALUES ('mcp_msg_cursor', ?, 'MCP: ข้อความล่าสุดที่ Hermes แจ้งแล้ว')
                              ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)")->execute([(string)end($rows)['id']]);
            }
            return ['count' => count($msgs), 'messages' => $msgs, 'unread_on_web' => msg_unread_for_admin()];
        },
    ],

    'mg_thread' => [
        'title' => 'อ่านบทสนทนากับสมาชิก',
        'description' => 'ข้อความทั้งสองฝั่งของสมาชิก 1 คน (เก่า → ใหม่) ใช้ก่อนร่างคำตอบ',
        'schema' => $obj([
            'user_id' => ['type' => 'integer'],
            'limit'   => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100, 'description' => 'ข้อความล่าสุดกี่ข้อความ (ไม่ส่ง = 20)'],
        ], ['user_id']),
        'annotations' => $ro,
        'run' => function (array $a) {
            $m = mcp_member_row($a['user_id']);
            $thread = array_slice(msg_thread($a['user_id']), -($a['limit'] ?? 20));
            return ['user_id' => (int)$m['id'], 'name' => mcp_name($m), 'messages' => array_map(fn($r) => [
                'from' => $r['from_admin'] ? 'ทีมงาน (' . ($r['sender_name'] ?? '-') . ')' : 'สมาชิก',
                'topic' => $r['from_admin'] ? null : (MSG_TOPIC[$r['topic']] ?? $r['topic']),
                'ref_date' => $r['ref_date'], 'body' => $r['body'], 'when' => $r['created_at'],
            ], $thread), 'admin_url' => mcp_admin_url('/admin/messages.php?u=' . (int)$m['id'])];
        },
    ],

    'mg_reply' => [
        'title' => 'ตอบข้อความสมาชิก',
        'description' => 'ตอบข้อความสมาชิก แบบ 2 จังหวะ: (1) เรียกโดยไม่มี code → ยังไม่ส่ง ได้ร่าง + รหัส 4 หลัก '
            . 'ให้แสดง ชื่อผู้รับ + ข้อความ + รหัส ให้พี่ลภดู แล้วบอกว่า พิมพ์ "ส่ง <รหัส>" เพื่อส่ง แล้วหยุดรอ '
            . '(2) เมื่อพี่ลภพิมพ์ "ส่ง <รหัส>" มา จึงเรียกซ้ำด้วย user_id/body เดิม + code · '
            . 'ต้องห่างจากจังหวะ 1 อย่างน้อย ' . MCP_REPLY_MIN_WAIT . ' วินาที และไม่เกิน 10 นาที · ห้ามเรียกจังหวะ 2 เองในรอบเดียวกัน · '
            . 'ส่งในนาม "ทีมงาน" → body ลงท้ายด้วย "ครับ" (ลงท้าย ค่ะ/คะ ระบบไม่รับ)',
        'schema' => $obj([
            'user_id'   => ['type' => 'integer'],
            'body'      => ['type' => 'string', 'description' => 'คำตอบ ไม่เกิน ' . MSG_MAX . ' ตัวอักษร · ลงท้าย "ครับ" (ห้าม ค่ะ/คะ)'],
            'code'      => ['type' => 'string', 'description' => 'รหัส 4 หลักจากจังหวะ 1 ที่พี่ลภพิมพ์ "ส่ง <รหัส>" มา (ไม่ใส่ = ขอร่าง)'],
            'confirmed' => ['type' => 'boolean', 'description' => '(เลิกใช้ — ไม่มีผล)'],
        ], ['user_id', 'body']),
        'annotations' => ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => true],
        'run' => function (array $a, array $client) {
            $sender = $client['sender_id'];
            if ($sender <= 0) throw new DomainException('ยังไม่ได้ตั้งบัญชีผู้ตอบ (sender_id) ใน mcp.json');
            $body = trim(str_replace("\r\n", "\n", $a['body']));
            if ($body === '') throw new DomainException('คำตอบว่าง');
            if (mb_strlen($body) > MSG_MAX) throw new DomainException('คำตอบยาวเกิน ' . MSG_MAX . ' ตัวอักษร');
            if (preg_match('/(ค่ะ|คะ|ค๊ะ)[^\p{L}]*$/u', $body))
                throw new DomainException('ส่งในนาม "ทีมงาน" ต้องลงท้ายด้วย "ครับ" ไม่ใช่ ค่ะ/คะ — แก้คำลงท้ายแล้วขอร่างใหม่');
            $u = $a['user_id'];
            $m = mcp_member_row($u);
            $db = db();
            $dup = $db->prepare('SELECT COUNT(*) FROM member_messages WHERE user_id = ? AND from_admin = 1 AND body = ?
                                 AND created_at >= NOW() - INTERVAL 10 MINUTE');
            $dup->execute([$u, $body]);
            if ((int)$dup->fetchColumn()) throw new DomainException('ส่งข้อความนี้ไปแล้วเมื่อไม่กี่นาทีก่อน');

            // ── 2 จังหวะ: ร่าง → รหัส → ส่ง ──
            $key  = 'mcp_reply_draft_' . preg_replace('/\W/', '', $client['name']);
            $hash = hash('sha256', $u . "\n" . $body);
            $code = trim((string)($a['code'] ?? ''));
            $save = $db->prepare("INSERT INTO settings (`key`, `value`, note) VALUES (?, ?, 'MCP: ร่างคำตอบรอพี่ลภยืนยัน')
                                  ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)");
            $code = preg_replace('/\D/', '', $code);   // รับ "8935" หรือ "ส่ง 8935"
            if ($code === '') {
                // ร่างเดิม (ผู้รับ+ข้อความเหมือนเดิม ยังไม่หมดอายุ) → ใช้รหัสเดิม ไม่ออกรหัสใหม่
                $st0 = $db->prepare('SELECT `value` FROM settings WHERE `key` = ?');
                $st0->execute([$key]);
                $old = json_decode((string)$st0->fetchColumn(), true);
                if (is_array($old) && hash_equals((string)$old['hash'], $hash) && time() - (int)$old['at'] <= 600) {
                    $new = (string)$old['code'];
                } else {
                    $new = (string)random_int(1000, 9999);
                    $save->execute([$key, json_encode(['code' => $new, 'hash' => $hash, 'at' => time(), 'tries' => 0])]);
                }
                return ['sent' => false, 'status' => 'draft', 'to' => mcp_name($m), 'user_id' => $u, 'body' => $body,
                        'code' => $new,
                        'next' => "แสดงร่างนี้ให้พี่ลภดู แล้วหยุดรอ · บอกพี่ลภว่า พิมพ์ \"ส่ง $new\" เพื่อส่ง (ภายใน 10 นาที) · พี่ลภพิมพ์ \"ส่ง $new\" มา = ยืนยันแล้ว เรียกซ้ำพร้อม code ได้เลย"];
            }
            $st = $db->prepare('SELECT `value` FROM settings WHERE `key` = ?');
            $st->execute([$key]);
            $d = json_decode((string)$st->fetchColumn(), true);
            if (!is_array($d)) throw new DomainException('ไม่มีร่างรอยืนยัน — เรียก mg_reply โดยไม่ใส่ code เพื่อขอร่างก่อน');
            $age = time() - (int)$d['at'];
            if ($age > 600) {
                $db->prepare('DELETE FROM settings WHERE `key` = ?')->execute([$key]);
                throw new DomainException('ร่างหมดอายุ (เกิน 10 นาที) — ขอร่างใหม่');
            }
            if (!hash_equals((string)$d['hash'], $hash)) throw new DomainException('ผู้รับหรือข้อความไม่ตรงกับร่างที่พี่ลภเห็น — ขอร่างใหม่');
            if (!hash_equals((string)$d['code'], $code)) {
                $d['tries'] = (int)$d['tries'] + 1;
                if ($d['tries'] >= 3) {
                    $db->prepare('DELETE FROM settings WHERE `key` = ?')->execute([$key]);
                    throw new DomainException('รหัสผิด 3 ครั้ง ร่างถูกยกเลิก — ขอร่างใหม่');
                }
                $save->execute([$key, json_encode($d)]);
                throw new DomainException('รหัสไม่ถูกต้อง');
            }
            if ($age < MCP_REPLY_MIN_WAIT) throw new DomainException('เร็วเกินไป — ต้องให้พี่ลภเห็นร่างและพิมพ์รหัสเองก่อน');

            $db->beginTransaction();
            $db->prepare('DELETE FROM settings WHERE `key` = ?')->execute([$key]);
            $db->prepare("INSERT INTO member_messages (user_id, from_admin, sender_id, topic, body) VALUES (?,1,?,'general',?)")
               ->execute([$u, $sender, $body]);
            $msgId = (int)$db->lastInsertId();
            $db->prepare('UPDATE member_messages SET read_at = NOW() WHERE user_id = ? AND from_admin = 0 AND read_at IS NULL')->execute([$u]);
            notify($u, 'message', msg_notice_text($body));
            $db->prepare('INSERT INTO audit_logs (admin_id, action, target_id, detail) VALUES (?,?,?,?)')
               ->execute([$sender, 'message_reply', $m['app_id'] ? (int)$m['app_id'] : null,
                          mb_substr('[ผ่าน ' . $client['name'] . '] ' . $body, 0, 500)]);
            $db->commit();
            return ['sent' => true, 'message_id' => $msgId, 'to' => mcp_name($m),
                    'note' => 'สมาชิกจะเห็นแจ้งเตือนที่เมนู "ข่าวสาร"'];
        },
    ],

    'mg_slip_queue' => [
        'title' => 'สลิปกลุ่ม 1 รอยืนยัน',
        'description' => 'รายชื่อกลุ่ม 1 ที่ส่งสลิปแล้วแต่ยังไม่ยืนยัน (ไม่มีรูปสลิป — ต้องเปิด admin_url ดูบนเว็บ) '
            . '+ จำนวนกลุ่ม 1 ที่ยังไม่ส่งสลิป',
        'schema' => $obj(['limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 200, 'description' => 'ไม่ส่ง = 50']]),
        'annotations' => $ro,
        'run' => function (array $a) {
            $rows = mcp_apps("a.group_code LIKE '1.%' AND a.verify_method IS NULL");
            $wait = []; $noSlip = 0;
            $ev = db()->prepare('SELECT COUNT(*), MAX(created_at) FROM evidence WHERE application_id = ?');
            foreach ($rows as $r) {
                $ev->execute([$r['id']]);
                [$n, $at] = $ev->fetch(PDO::FETCH_NUM);
                if (!(int)$n) { $noSlip++; continue; }
                $wait[] = ['user_id' => (int)$r['user_id'], 'name' => mcp_name($r), 'group' => $r['group_code'],
                           'slip_sent' => $at, 'admin_url' => mcp_admin_url('/admin/member.php?id=' . (int)$r['id'])];
            }
            return ['waiting' => count($wait), 'no_slip_yet' => $noSlip,
                    'list' => array_slice($wait, 0, $a['limit'] ?? 50),
                    'list_url' => mcp_admin_url('/admin/members.php?group=1')];
        },
    ],

    'mg_pickup' => [
        'title' => 'ยอดจองรอบรับพระ',
        'description' => 'ยอดจองต่อวัน × รอบ (จอง/รับได้) ของกลุ่ม 1 หรือ 2 + จำนวนคนรับที่วัดที่ยังไม่เลือกรอบ',
        'schema' => $obj(['group' => ['type' => 'string', 'enum' => ['1', '2'], 'description' => 'ไม่ส่ง = 1']]),
        'annotations' => $ro,
        'run' => function (array $a) {
            $g = (int)($a['group'] ?? '1');
            $slots = array_map(fn($s) => [
                'date' => $s['slot_date'], 'round' => round_text($s), 'booked' => (int)$s['booked'],
                'capacity' => (int)$s['capacity'], 'open' => (bool)$s['is_open'],
            ], slots_for_group($g, '2000-01-01'));
            $st = db()->prepare("SELECT COUNT(*) FROM applications WHERE group_code = ? AND pickup_slot_id IS NULL
                                 AND status IN ('completed','pending_review','approved')");
            $st->execute([$g . '.1']);
            return ['group' => $g, 'slots' => $slots,
                    'booked_total' => array_sum(array_column($slots, 'booked')),
                    'capacity_total' => array_sum(array_column($slots, 'capacity')),
                    'ready_not_booked' => (int)$st->fetchColumn(),
                    'admin_url' => mcp_admin_url('/admin/slots.php')];
        },
    ],

    ];
    return $tools;
}
