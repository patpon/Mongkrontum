<?php
// หลังบ้าน — โค้ดองค์พระ: ค้น "โค้ด 0001 → ใครรับไป" · รายการที่แจกแล้ว · พิมพ์สติกเกอร์ QR ติดหลังกล่อง
//   ?c=0001 ค้นโค้ด · ?print=1&from=1&to=100 สติกเกอร์ (ครั้งละไม่เกิน 300)
require dirname(__DIR__) . '/lib/core.php';
require dirname(__DIR__) . '/lib/admin.php';
require dirname(__DIR__) . '/lib/admin_layout.php';

require_admin();
$db  = db();
$min = setting_int('amulet_no_min', 1);
$max = setting_int('amulet_no_max', 1250);

// ── พิมพ์สติกเกอร์ QR ─────────────────────────────────────────
if (isset($_GET['print'])) {
    $from = max($min, (int)($_GET['from'] ?? $min));
    $to   = min($max, (int)($_GET['to'] ?? $from + 99), $from + 299);
    $base = (is_https() ? 'https' : 'http') . '://' . preg_replace('/[^A-Za-z0-9.:\-]/', '', (string)($_SERVER['HTTP_HOST'] ?? '')) . '/v.php?c=';
    admin_head('สติกเกอร์ QR โค้ดองค์พระ', 'amulets'); ?>
    <div class="btn-row no-print" style="margin-bottom:12px">
      <button type="button" class="btn-sm primary" onclick="window.print()"><?= icon('file', 18) ?>พิมพ์ <?= amulet_label($from) ?>–<?= amulet_label($to) ?> (<?= $to - $from + 1 ?> ดวง)</button>
      <a class="btn-sm" href="/admin/amulets.php">กลับ</a>
      <span class="muted small">สติกเกอร์ 34×40 มม. · ตอนพิมพ์ตั้ง "ขนาดจริง / 100%" ไม่ย่อ · สแกนแล้วเปิดหน้าตรวจสอบพระ + ใช้ยิงเข้าช่องโค้ดองค์พระตอนเช็กอินได้</span>
    </div>
    <div class="sticker-sheet">
      <?php for ($n = $from; $n <= $to; $n++): $code = amulet_label($n); ?>
        <div class="sticker"><div class="qr" data-qr="<?= h($base . $code) ?>"></div><b><?= $code ?></b><small>พระกริ่งมงคลธรรม</small></div>
      <?php endfor; ?>
    </div>
    <script src="/assets/qrcode.min.js?v=1"></script>
    <script>
      document.querySelectorAll('[data-qr]').forEach(function (el) {
        new QRCode(el, { text: el.getAttribute('data-qr'), width: 160, height: 160, correctLevel: QRCode.CorrectLevel.M });
      });
    </script>
    <?php admin_foot();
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

    <form method="get" class="panel">
      <input type="hidden" name="print" value="1">
      <div class="panel-head"><h2 class="panel-title">พิมพ์สติกเกอร์ QR ติดหลังกล่องพระ</h2></div>
      <div class="panel-body">
        <div class="btn-row">
          <label>ตั้งแต่ <input class="ctl" type="number" name="from" min="<?= $min ?>" max="<?= $max ?>" value="<?= $min ?>" style="width:110px"></label>
          <label>ถึง <input class="ctl" type="number" name="to" min="<?= $min ?>" max="<?= $max ?>" value="<?= min($max, $min + 99) ?>" style="width:110px"></label>
          <button class="btn-sm"><?= icon('file', 18) ?>เปิดหน้าพิมพ์</button>
        </div>
        <div class="muted small">ครั้งละไม่เกิน 300 ดวง · QR = ลิงก์หน้าตรวจสอบพระ (<code>/v.php?c=0001</code>) · ทีมงานยิง/สแกน QR นี้เข้าช่องโค้ดองค์พระตอนเช็กอินได้เลย</div>
      </div>
    </form>

    <section class="panel">
      <div class="panel-head"><h2 class="panel-title">แจกแล้ว <?= number_format($given) ?> องค์ (เรียงตามโค้ดองค์พระ)</h2>
        <a class="btn-sm" href="/admin/export.php?format=csv&amp;status=queue"><?= icon('download', 18) ?>Export</a></div>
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
<?php admin_foot();
