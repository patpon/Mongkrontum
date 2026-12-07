<?php
// หลังบ้าน — โค้ดองค์พระ: ค้น "โค้ด 0001 → ใครรับไป" · รายการที่แจกแล้ว · พิมพ์สติกเกอร์ QR ติดหลังกล่อง
//   + เลือกแบบหน้าตรวจสอบพระ (#verify) ดูตัวอย่างจริงย่อส่วนผ่าน iframe /v.php?demo=1&style=x
//   ?c=0001 ค้นโค้ด · ?print=1&from=1&to=100 สติกเกอร์ (ครั้งละไม่เกิน 300)
require dirname(__DIR__) . '/lib/core.php';
require dirname(__DIR__) . '/lib/admin.php';
require dirname(__DIR__) . '/lib/admin_layout.php';

require_admin();
$db  = db();
$min = setting_int('amulet_no_min', 1);
$max = setting_int('amulet_no_max', 1250);

// ── สติกเกอร์ QR ติดกล่องพระ: 3 แบบ × 2 ขนาด (7 ธ.ค. 69) ──────────
// แบบ: พระอาจารย์ติ๊กเลือกที่หน้านี้ → เก็บใน settings.amulet_sticker_style · ขนาดเลือกตอนพิมพ์
// ข้อความ "สร้างถวายเป็นพุทธบูชา ปี ๖๙ · โดย กลุ่มศิษย์พระต้นธาตุ" ตามที่พิมพ์บนกล่องพระจริง
const STICKER_STYLES = [
    'a' => ['ก', 'ขาวดำ กรอบเส้นคู่', 'พิมพ์เองได้ด้วยเครื่องพิมพ์ขาวดำ'],
    'b' => ['ข', 'น้ำเงิน-ทอง', 'ต้องพิมพ์สี (ร้านพิมพ์ / เครื่องสี)'],
    'c' => ['ค', 'ตราประทับวงกลม', 'พิมพ์ขาวดำได้ · ตัดเป็นวงกลม'],
];
const STICKER_SIZES = [
    's' => 'เล็ก — กล่องพลาสติกฝาใส 4×6 ซม. (แดง / เขียว / เหลือง)',
    'l' => 'ใหญ่ — กล่องไม้สัก 7×7 ซม. / กล่องกำมะหยี่',
];
const STICKER_MM = ['a' => ['32×42', '43×57'], 'b' => ['32×42', '43×57'], 'c' => ['ø36', 'ø49']];

/** เลขบนสติกเกอร์: "เลขที่ ๐๒๓๑" (เลขไทยเฉพาะข้อความที่พิมพ์ · QR / หลังบ้าน ยังใช้ 0231) */
function sticker_no(string $code): string {
    return '<div class="no"><span class="no-lbl">เลขที่</span> ' . h(thai_digits($code)) . '</div>';
}

function sticker_html(string $style, string $code, string $url, bool $large): string {
    $qr  = '<div class="qr" data-qr="' . h($url) . '"></div>';
    $by  = $large ? '<div class="by">สร้างถวายเป็นพุทธบูชา ปี ๖๙<br>โดย กลุ่มศิษย์พระต้นธาตุ</div>' : '';
    $cls = 'stk stk-' . $style . ($large ? ' lg' : '');
    switch ($style) {
        case 'b':
            return '<div class="' . $cls . '"><div class="in">'
                 . '<div class="kick">ของแท้จากพระอาจารย์</div>'
                 . '<div class="title">พระกริ่ง<span>มงคลธรรม</span></div>'
                 . '<div class="qrbox">' . $qr . '</div>'
                 . sticker_no($code)
                 . ($by ?: '<div class="foot">สแกนตรวจสอบองค์พระ</div>')
                 . '</div></div>';
        case 'c':
            return '<div class="' . $cls . '"><div class="in">'
                 . '<div class="title">พระกริ่งมงคลธรรม</div>'
                 . '<div class="kick">ตรารับรองของแท้</div>'
                 . $qr
                 . sticker_no($code)
                 . ($large ? '<div class="by">กลุ่มศิษย์พระต้นธาตุ</div>' : '')
                 . '</div></div>';
        default:
            return '<div class="' . $cls . '"><div class="in">'
                 . '<div class="kick">ของแท้ · ตรวจสอบได้</div>'
                 . '<div class="title">พระกริ่งมงคลธรรม</div>'
                 . '<div class="rule"></div>'
                 . $qr
                 . sticker_no($code)
                 . '<div class="foot">ศีล · ทาน · ภาวนา</div>'
                 . $by
                 . '</div></div>';
    }
}

function sticker_qr_script(): void { ?>
    <script src="/assets/qrcode.min.js?v=1"></script>
    <script>
      document.querySelectorAll('[data-qr]').forEach(function (el) {
        new QRCode(el, { text: el.getAttribute('data-qr'), width: 290, height: 290, correctLevel: QRCode.CorrectLevel.M });
      });
    </script>
<?php }

$savedStyle = setting('amulet_sticker_style', 'a');
if (!isset(STICKER_STYLES[$savedStyle])) $savedStyle = 'a';
$savedVerify = setting('verify_page_style', 'b');
if (!isset(VERIFY_STYLES[$savedVerify])) $savedVerify = 'b';
$base = (is_https() ? 'https' : 'http') . '://' . preg_replace('/[^A-Za-z0-9.:\-]/', '', (string)($_SERVER['HTTP_HOST'] ?? '')) . '/v.php?c=';

// ── หน้าพิมพ์สติกเกอร์ ───────────────────────────────────────────
if (isset($_GET['print'])) {
    $from  = max($min, (int)($_GET['from'] ?? $min));
    $to    = min($max, (int)($_GET['to'] ?? $from + 99), $from + 299);
    $style = isset(STICKER_STYLES[$_GET['style'] ?? '']) ? $_GET['style'] : $savedStyle;
    $size  = ($_GET['size'] ?? 's') === 'l' ? 'l' : 's';
    $self  = fn(array $p) => '/admin/amulets.php?' . http_build_query(array_merge(['print' => 1, 'from' => $from, 'to' => $to, 'style' => $style, 'size' => $size], $p));
    admin_head('สติกเกอร์ QR โค้ดองค์พระ', 'amulets'); ?>
    <div class="no-print" style="display:flex; flex-direction:column; gap:10px; margin-bottom:14px">
      <div class="btn-row">
        <button type="button" class="btn-sm primary big-btn" onclick="window.print()"><?= icon('file', 20) ?>พิมพ์ <?= amulet_label($from) ?>–<?= amulet_label($to) ?> (<?= $to - $from + 1 ?> ดวง)</button>
        <a class="btn-sm" href="/admin/amulets.php#sticker">กลับ</a>
      </div>
      <div class="btn-row">
        <span class="muted">แบบ</span>
        <?php foreach (STICKER_STYLES as $k => $s): ?>
          <a class="btn-sm<?= $k === $style ? ' primary' : '' ?>" href="<?= h($self(['style' => $k])) ?>"><?= $s[0] ?> · <?= $s[1] ?><?= $k === $savedStyle ? ' (แบบที่เลือกไว้)' : '' ?></a>
        <?php endforeach; ?>
      </div>
      <div class="btn-row">
        <span class="muted">ขนาด</span>
        <?php foreach (STICKER_SIZES as $k => $label): ?>
          <a class="btn-sm<?= $k === $size ? ' primary' : '' ?>" href="<?= h($self(['size' => $k])) ?>"><?= h($label) ?></a>
        <?php endforeach; ?>
      </div>
      <div class="muted small">ขนาดสติกเกอร์ <b><?= STICKER_MM[$style][$size === 'l' ? 1 : 0] ?> มม.</b> · ตอนพิมพ์ตั้ง "ขนาดจริง / 100%" ไม่ย่อ · ติ๊ก "กราฟิกพื้นหลัง" (Background graphics) ด้วย
        <?php if ($style === 'b'): ?> · <b class="warn-text">แบบนี้ต้องพิมพ์สี</b> — เครื่องขาวดำจะออกเป็นสีเทา ให้กด "บันทึกเป็น PDF" แล้วส่งร้านพิมพ์<?php endif; ?></div>
    </div>
    <div class="sticker-sheet">
      <?php for ($n = $from; $n <= $to; $n++): $code = amulet_label($n); ?>
        <?= sticker_html($style, $code, $base . $code, $size === 'l') ?>
      <?php endfor; ?>
    </div>
    <?php sticker_qr_script();
    admin_foot();
    exit;
}

// ── ค้นโค้ด ──────────────────────────────────────────────────
$raw = trim((string)($_GET['c'] ?? ''));
$found = null; $err = ''; $no = 0;
if ($raw !== '') {
    $p = parse_amulet($raw);
    if (!$p['ok']) $err = $p['msg'];
    else { $no = $p['no']; $found = amulet_owner($no); }
}
$hist = [];
if ($no) {   // ประวัติของโค้ดนี้ (รับ/ส่ง/แก้/ยกเลิก) จาก audit
    $st = $db->prepare("SELECT l.*, u.display_name AS admin_name FROM audit_logs l LEFT JOIN users u ON u.id=l.admin_id
                         WHERE l.action IN ('mark_received','mark_shipped','amulet_edit','undo_done')
                           AND (l.detail LIKE ? OR l.detail LIKE ? OR l.detail LIKE ?)
                         ORDER BY l.id DESC LIMIT 20");
    $c = amulet_label($no);
    $st->execute(["%โค้ดองค์พระ $c%", "$c → %", "%→ $c %"]);
    $hist = $st->fetchAll();
}

$given = (int)$db->query('SELECT COUNT(*) FROM applications WHERE amulet_no IS NOT NULL')->fetchColumn();
$recent = $db->query("SELECT a.id, a.amulet_no, a.queue_no, a.status, a.received_at, a.received_by, u.name_prefix, u.display_name, u.phone, r.display_name AS by_name
                        FROM applications a JOIN users u ON u.id=a.user_id LEFT JOIN users r ON r.id=a.received_by
                       WHERE a.amulet_no IS NOT NULL ORDER BY a.amulet_no LIMIT 2000")->fetchAll();

admin_head('โค้ดองค์พระ', 'amulets');
?>
    <div class="admin-head">
      <div>
        <h1 class="admin-title">โค้ดองค์พระ — องค์ไหนใครรับไป</h1>
        <div class="admin-sub">ช่วงเลข <?= amulet_label($min) ?>–<?= amulet_label($max) ?> (แก้ที่ <a href="/admin/settings.php">ตั้งค่า</a>) · แจกแล้ว <b><?= number_format($given) ?></b> องค์ · ผูกโค้ดตอนกด "รับพระแล้ว/ส่งแล้ว"</div>
      </div>
    </div>
    <?php notice(flash()); ?>

    <form method="get" class="panel"><div class="panel-body" style="flex-direction:row; flex-wrap:wrap; gap:8px; align-items:center">
      <div class="amulet-row">
        <input id="c" name="c" class="ctl amulet-input" value="<?= h($raw) ?>" placeholder="<?= amulet_label($min) ?>" data-amulet="<?= setting_int('amulet_digits', 4) ?>" autocomplete="off" autofocus aria-label="ค้นโค้ดองค์พระ">
        <button type="button" class="btn-sm" data-scan-for="c"><?= icon('camera', 18) ?>สแกน</button>
      </div>
      <button class="btn-sm primary big-btn"><?= icon('search', 20) ?>ค้นโค้ดองค์พระ</button>
    </div></form>

    <?php if ($err) notice(['type' => 'error', 'msg' => h($err)]); ?>
    <?php if ($no): ?>
      <section class="panel checkin-card">
        <div class="panel-body" style="gap:8px">
          <div>โค้ดองค์พระ <span class="amulet-code" style="font-size:32px"><?= amulet_label($no) ?></span></div>
          <?php if ($found): ?>
            <div class="checkin-name"><?= h(full_name($found)) ?></div>
            <div style="font-size:18px">โทร <b><?= h(format_phone($found['phone'])) ?></b><?= $found['province'] ? ' · ' . h($found['province']) : '' ?> · คิว <b><?= queue_label($found['queue_no']) ?></b></div>
            <div class="btn-row"><?= status_badge($found['status']) ?> <?= group_badge($found['group_code']) ?>
              <span class="muted">เมื่อ <?= h(thai_date_short(substr((string)$found['received_at'], 0, 10))) ?> <?= h(substr((string)$found['received_at'], 11, 5)) ?> น.</span></div>
            <a class="btn-sm" style="align-self:flex-start" href="/admin/member.php?id=<?= (int)$found['id'] ?>#pickup">ดูข้อมูลสมาชิก</a>
          <?php else: ?>
            <div class="warn-text" style="font-size:20px"><b>ยังไม่ได้แจก</b> — องค์นี้ยังไม่ถูกผูกกับผู้รับ</div>
          <?php endif; ?>
          <?php if ($hist): ?>
            <details class="more"<?= $found ? '' : ' open' ?>><summary>ประวัติของโค้ดนี้ (<?= count($hist) ?>)</summary>
              <ul class="small" style="margin:6px 0 0; padding-left:18px">
                <?php foreach ($hist as $hrow): ?>
                  <li><?= h(thai_date_short(substr($hrow['created_at'], 0, 10))) ?> <?= h(substr($hrow['created_at'], 11, 5)) ?> ·
                    <b><?= h(AUDIT_LABEL[$hrow['action']] ?? $hrow['action']) ?></b> · <?= h($hrow['detail']) ?> <span class="muted">(<?= h($hrow['admin_name'] ?? '-') ?>)</span></li>
                <?php endforeach; ?>
              </ul>
            </details>
          <?php endif; ?>
        </div>
      </section>
    <?php endif; ?>

    <section class="panel" id="sticker">
      <div class="panel-head"><h2 class="panel-title">สติกเกอร์ QR ติดกล่องพระ</h2></div>
      <div class="panel-body">
        <form method="post" action="/admin/action.php" style="display:flex; flex-direction:column; gap:12px">
          <?= csrf_field() ?>
          <input type="hidden" name="do" value="sticker_style">
          <input type="hidden" name="back" value="/admin/amulets.php#sticker">
          <div><b>1. พระอาจารย์ติ๊กเลือกแบบ</b> <span class="muted">— แบบที่เลือกไว้ตอนนี้: <b><?= STICKER_STYLES[$savedStyle][0] ?> · <?= STICKER_STYLES[$savedStyle][1] ?></b></span></div>
          <div class="stk-picks">
            <?php foreach (STICKER_STYLES as $k => $s): ?>
              <label class="stk-pick">
                <span class="stk-pick-art"><?= sticker_html($k, amulet_label($min), $base . amulet_label($min), false) ?></span>
                <span class="stk-pick-name"><input type="radio" name="style" value="<?= $k ?>"<?= $k === $savedStyle ? ' checked' : '' ?>> แบบ <?= $s[0] ?> · <?= $s[1] ?></span>
                <span class="muted small"><?= h($s[2]) ?></span>
              </label>
            <?php endforeach; ?>
          </div>
          <button class="btn-sm primary big-btn" style="align-self:flex-start"><?= icon('check', 20) ?>บันทึกแบบที่เลือก</button>
        </form>

        <form method="get" style="display:flex; flex-direction:column; gap:10px; border-top:1px solid var(--border); padding-top:14px">
          <input type="hidden" name="print" value="1">
          <div><b>2. พิมพ์สติกเกอร์</b> <span class="muted">(ใช้แบบที่เลือกไว้ — เปลี่ยนดูแบบอื่นได้ในหน้าพิมพ์)</span></div>
          <div class="btn-row">
            <label>ตั้งแต่ <input class="ctl" type="number" name="from" min="<?= $min ?>" max="<?= $max ?>" value="<?= $min ?>" style="width:110px"></label>
            <label>ถึง <input class="ctl" type="number" name="to" min="<?= $min ?>" max="<?= $max ?>" value="<?= min($max, $min + 99) ?>" style="width:110px"></label>
          </div>
          <div class="btn-row">
            <?php foreach (STICKER_SIZES as $k => $label): ?>
              <label class="choice-inline"><input type="radio" name="size" value="<?= $k ?>"<?= $k === 's' ? ' checked' : '' ?>> <?= h($label) ?></label>
            <?php endforeach; ?>
          </div>
          <button class="btn-sm big-btn" style="align-self:flex-start"><?= icon('file', 20) ?>เปิดหน้าพิมพ์</button>
          <div class="muted small">ครั้งละไม่เกิน 300 ดวง · QR = ลิงก์หน้าตรวจสอบพระ (<code>/v.php?c=0001</code>) · ทีมงานยิง/สแกน QR นี้เข้าช่องโค้ดองค์พระตอนเช็กอินได้เลย · ขนาดใหญ่มีข้อความ "สร้างถวายเป็นพุทธบูชา ปี ๖๙ โดย กลุ่มศิษย์พระต้นธาตุ" เพิ่ม</div>
        </form>
      </div>
    </section>

    <section class="panel" id="verify">
      <div class="panel-head"><h2 class="panel-title">แบบหน้าตรวจสอบพระ (หลังสแกน QR)</h2></div>
      <div class="panel-body">
        <form method="post" action="/admin/action.php" style="display:flex; flex-direction:column; gap:12px">
          <?= csrf_field() ?>
          <input type="hidden" name="do" value="verify_style">
          <input type="hidden" name="back" value="/admin/amulets.php#verify">
          <div><b>พระอาจารย์ติ๊กเลือกแบบ</b> <span class="muted">— แบบที่เลือกไว้ตอนนี้: <b><?= VERIFY_STYLES[$savedVerify][0] ?> · <?= h(VERIFY_STYLES[$savedVerify][1]) ?></b></span></div>
          <div class="muted small">ตัวอย่างคือหน้าจริงที่ผู้สแกน QR หลังกล่องจะเห็นบนมือถือ (องค์ที่มอบแล้ว) · ใช้ข้อมูลสมมติ ไม่ใช่สมาชิกจริง</div>
          <div class="vf-picks">
            <?php foreach (VERIFY_STYLES as $k => $s): ?>
              <label class="stk-pick vf-pick">
                <span class="vf-pick-phone"><iframe src="/v.php?demo=1&amp;style=<?= $k ?>" title="ตัวอย่างแบบ <?= $s[0] ?>" loading="lazy" tabindex="-1" scrolling="no"></iframe></span>
                <span class="stk-pick-name"><input type="radio" name="style" value="<?= $k ?>"<?= $k === $savedVerify ? ' checked' : '' ?>> แบบ <?= $s[0] ?> · <?= h($s[1]) ?></span>
                <span class="muted small"><?= h($s[2]) ?></span>
                <a class="small" href="/v.php?demo=1&amp;style=<?= $k ?>" target="_blank" rel="noopener">เปิดดูเต็มจอ</a>
              </label>
            <?php endforeach; ?>
          </div>
          <button class="btn-sm primary big-btn" style="align-self:flex-start"><?= icon('check', 20) ?>บันทึกแบบที่เลือก</button>
        </form>
      </div>
    </section>

    <section class="panel">
      <div class="panel-head"><h2 class="panel-title">แจกแล้ว <?= number_format($given) ?> องค์ (เรียงตามโค้ดองค์พระ)</h2>
        <a class="btn-sm" href="/admin/export.php?format=xlsx&amp;status=queue"><?= icon('download', 18) ?>Export</a></div>
      <?php if (!$recent): ?><div class="empty">ยังไม่มีการแจก</div><?php else: ?>
      <div class="table-wrap"><table class="tbl">
        <thead><tr><th>โค้ดองค์พระ</th><th>ผู้รับ</th><th>คิว</th><th>สถานะ</th><th>เมื่อ</th><th>ผู้มอบ</th></tr></thead>
        <tbody><?php foreach ($recent as $r): ?>
          <tr>
            <td><a class="amulet-code" href="/admin/amulets.php?c=<?= amulet_label($r['amulet_no']) ?>"><?= amulet_label($r['amulet_no']) ?></a></td>
            <td class="who"><a href="/admin/member.php?id=<?= (int)$r['id'] ?>"><?= h(full_name($r)) ?></a><small><?= h(mask_phone($r['phone'])) ?></small></td>
            <td class="q"><?= queue_label($r['queue_no']) ?></td>
            <td><?= status_badge($r['status']) ?></td>
            <td><?= h(thai_date_short(substr((string)$r['received_at'], 0, 10))) ?></td>
            <td class="muted"><?= h($r['by_name'] ?? '-') ?></td>
          </tr>
        <?php endforeach; ?></tbody>
      </table></div>
      <?php endif; ?>
    </section>
<?php sticker_qr_script();
admin_foot();
