<?php
// หลังบ้าน — เช็กอินวันรับพระ
//   ?t=TOKEN   จาก QR บัตรคิว (สแกนด้วยกล้องมือถือ → เปิดหน้านี้) · ?id=ใบสมัคร
//   ?q=        ค้นเลขคิว / เบอร์ / ชื่อ (ผู้สูงอายุไม่มีมือถือ)
//   ?slot=ID   รายชื่อรอบนั้น · ?unbooked=1|2 อนุมัติแล้วแต่ยังไม่เลือกรอบ
require dirname(__DIR__) . '/lib/core.php';
require dirname(__DIR__) . '/lib/admin.php';
require dirname(__DIR__) . '/lib/admin_layout.php';

require_staff();   // Admin + ทีมงานวันรับพระ (Staff)
$isAdm = is_admin();
$db = db();

$token = preg_match('/^[a-f0-9]{32}$/', (string)($_GET['t'] ?? '')) ? $_GET['t'] : '';
$appId = (int)($_GET['id'] ?? 0);
$q     = trim((string)($_GET['q'] ?? ''));
$slotQ = (int)($_GET['slot'] ?? 0);
$unb   = in_array($_GET['unbooked'] ?? '', ['1', '2'], true) ? $_GET['unbooked'] : '';
// เครื่องยิงบาร์โค้ด (USB/Bluetooth) ยิง QR บัตรคิวเข้าช่องค้นหา = พิมพ์ลิงก์ที่มี ?t=TOKEN → เปิดบัตรนั้นเลย
if ($token === '' && preg_match('/[?&]t=([a-f0-9]{32})\b/', $q, $m)) { $token = $m[1]; $q = ''; }

$base = "SELECT a.*, u.name_prefix, u.display_name, u.nickname, u.phone, u.province,
                s.slot_date, s.round_code
           FROM applications a JOIN users u ON u.id=a.user_id
           LEFT JOIN pickup_slots s ON s.id=a.pickup_slot_id";
$inQueue = "a.status IN ('approved','received','shipped')";

$one = null; $list = null; $listTitle = ''; $notFound = false;
if ($token !== '') {
    $st = $db->prepare("$base WHERE a.qr_token=?");
    $st->execute([$token]);
    $one = $st->fetch() ?: null;
    $notFound = !$one;
} elseif ($appId) {
    $st = $db->prepare("$base WHERE a.id=?");
    $st->execute([$appId]);
    $one = $st->fetch() ?: null;
    $notFound = !$one;
} elseif ($q !== '') {
    $digits = preg_replace('/\D+/', '', $q);
    $where = ['u.display_name LIKE ?', 'u.nickname LIKE ?']; $args = ["%$q%", "%$q%"];
    if ($digits !== '' && strlen($digits) <= 4) { $where[] = 'a.queue_no = ?'; $args[] = (int)$digits; }
    if (strlen($digits) >= 4) { $where[] = 'u.phone LIKE ?'; $args[] = "%$digits%"; }
    $st = $db->prepare("$base WHERE $inQueue AND (" . implode(' OR ', $where) . ') ORDER BY a.queue_no LIMIT 50');
    $st->execute($args);
    $list = $st->fetchAll();
    if (count($list) === 1) { $one = $list[0]; $list = null; }
    $listTitle = 'ผลค้นหา "' . $q . '"';
} elseif ($slotQ) {
    $slot = load_slot($slotQ);
    if ($slot) {
        $st = $db->prepare("$base WHERE a.pickup_slot_id=? ORDER BY a.queue_no");
        $st->execute([$slotQ]);
        $list = $st->fetchAll();
        $listTitle = thai_date_long($slot['slot_date']) . ' · ' . round_text($slot);
    }
} elseif ($unb) {
    $st = $db->prepare("$base WHERE a.status='approved' AND a.group_code=? AND a.pickup_slot_id IS NULL ORDER BY a.queue_no");
    $st->execute([$unb . '.1']);
    $list = $st->fetchAll();
    $listTitle = "กลุ่ม $unb อนุมัติแล้ว ยังไม่เลือกวัน/รอบ";
}

// รอบของวันนี้ (หน้าแรกของเช็กอิน)
$todaySlots = $db->prepare("SELECT s.*, (SELECT COUNT(*) FROM applications a WHERE a.pickup_slot_id=s.id AND a.status='received') AS got
                              FROM pickup_slots s WHERE s.slot_date=? ORDER BY FIELD(s.round_code,'morning','afternoon','evening')");
$todaySlots->execute([today()]);
$todaySlots = $todaySlots->fetchAll();

$self = '/admin/checkin.php' . ($_SERVER['QUERY_STRING'] ? '?' . $_SERVER['QUERY_STRING'] : '');
$hid  = fn(string $do, int $id) => csrf_field() . '<input type="hidden" name="do" value="' . $do . '"><input type="hidden" name="id" value="' . $id . '"><input type="hidden" name="back" value="' . h($self) . '">';
$slotTxt = fn(array $r) => $r['slot_date'] ? thai_date_short($r['slot_date']) . ' ' . ROUND_LABEL[$r['round_code']] : '';

admin_head('เช็กอินรับพระ', 'checkin');
?>
    <div class="admin-head">
      <div>
        <h1 class="admin-title">เช็กอินวันรับพระ (ทางเข้า)</h1>
        <div class="admin-sub">กด <b>"สแกน QR บัตรคิว"</b> → ตรวจชื่อ + เบอร์ → กด <b>"เช็กอินเข้า"</b> → เชิญนั่งรอตามลำดับ · มอบพระ + สแกนสติกเกอร์ที่ <b>จุดมอบพระ (ทางออก)</b> · ใช้เครื่องยิงบาร์โค้ดยิงบัตรคิวเข้าช่องค้นหาได้ · ไม่มีบัตร/มือถือ ค้นเลขคิว/เบอร์</div>
      </div>
      <a class="btn-sm no-print" href="/admin/handout.php"><?= icon('shield', 18) ?>เปิดจุดมอบพระ (ทางออก)</a>
    </div>
    <?php notice(flash()); ?>

    <form method="get" class="panel no-print"><div class="panel-body" style="flex-direction:row; flex-wrap:wrap; gap:8px">
      <label for="q" hidden>ค้นหา</label>
      <input id="q" class="ctl" type="search" name="q" value="<?= h($q) ?>" placeholder="เลขคิว / เบอร์โทร / ชื่อ" style="flex:1; min-width:200px; height:52px; font-size:19px" autofocus>
      <button class="btn-sm big-btn"><?= icon('search', 20) ?>ค้นหา</button>
      <button type="button" class="btn-sm primary big-btn" data-scan-checkin><?= icon('camera', 20) ?>สแกน QR บัตรคิว</button>
    </div></form>

    <?php if ($notFound): ?>
      <?php notice(['type' => 'error', 'msg' => 'ไม่พบบัตรคิวนี้ — QR อาจไม่ถูกต้อง ให้ค้นด้วยเบอร์โทรแทน']); ?>
    <?php endif; ?>

    <?php if ($one):
        $pk = is_pickup_group($one['group_code']);
        $isToday = $one['slot_date'] === today(); ?>
      <section class="panel checkin-card">
        <div class="panel-body" style="gap:10px">
          <div style="display:flex; justify-content:space-between; gap:12px; flex-wrap:wrap; align-items:flex-start">
            <div>
              <div class="checkin-name"><?= h(full_name($one)) ?></div>
              <?php if ($one['nickname']): ?><div class="muted">(<?= h($one['nickname']) ?>)</div><?php endif; ?>
              <div style="font-size:20px; margin-top:4px">โทร <b><?= h(format_phone($one['phone'])) ?></b><?= $one['province'] ? ' · ' . h($one['province']) : '' ?></div>
            </div>
            <div style="text-align:right"><div class="muted small">เลขคิว</div><div class="checkin-q"><?= $one['queue_no'] ? queue_label($one['queue_no']) : '—' ?></div></div>
          </div>
          <div class="btn-row"><?= status_badge($one['status']) ?> <?= group_badge($one['group_code']) ?>
            <?php if ($pk): ?><span class="badge <?= $isToday ? 'badge-green' : 'badge-gold' ?>"><?= $one['slot_date'] ? 'นัด ' . h($slotTxt($one)) . ($isToday ? ' · วันนี้' : '') : 'ยังไม่เลือกรอบ' ?></span><?php endif; ?></div>

          <?php if (!in_array($one['status'], ['approved', 'received', 'shipped'], true)): ?>
            <div class="warn-line">ยังไม่ได้รับอนุมัติ (<?= h(APP_STATUS[$one['status']] ?? $one['status']) ?>) — รับพระไม่ได้</div>
          <?php elseif ($one['status'] !== 'approved'): ?>
            <div class="ok-text" style="font-size:20px"><b><?= h(APP_STATUS[$one['status']]) ?></b> เมื่อ <?= h(thai_date_short(substr((string)$one['received_at'], 0, 10))) ?> <?= h(substr((string)$one['received_at'], 11, 5)) ?> น. — <b>รับซ้ำไม่ได้</b></div>
            <?php if ($one['amulet_no']): ?><div style="font-size:20px">โค้ดองค์พระ <span class="amulet-code"><?= amulet_label($one['amulet_no']) ?></span></div><?php endif; ?>
            <form method="post" action="/admin/action.php"><?= $hid('undo_done', (int)$one['id']) ?>
              <button class="btn-sm danger" data-confirm="ยกเลิก &quot;<?= h(APP_STATUS[$one['status']]) ?>&quot; (กดผิด)?">ยกเลิก (กดผิด)</button></form>
          <?php elseif (!$pk): ?>
            <div class="warn-line">คนนี้เลือก<b>จัดส่งทางไปรษณีย์</b> — ถ้ามารับเองที่วัด <?= $isAdm ? 'ให้เปลี่ยนกลุ่มเป็น "รับที่วัด" ก่อน (หน้าสมาชิก → เครื่องมือทีมงาน)' : 'แจ้ง Admin ให้เปลี่ยนกลุ่มเป็น "รับที่วัด" ก่อน' ?></div>
          <?php else:
              $arr = arrived_today($one); ?>
            <?php if ($one['slot_date'] && !$isToday): ?><div class="warn-line">นัดไว้วันอื่น (<?= h($slotTxt($one)) ?>) — รับได้ แต่ตรวจกับพระอาจารย์ก่อน</div><?php endif; ?>
            <?php if ($arr): ?>
              <div class="arrive-done"><?= icon('check', 30) ?>
                <div><b>เช็กอินเข้าแล้ว · ลำดับที่ <span class="arrive-order"><?= arrival_order((int)$one['id']) ?></span></b>
                  <small>เวลา <?= h(substr((string)$one['arrived_at'], 11, 5)) ?> น. — เชิญนั่งรอรับพระ · บันทึกโค้ดองค์พระที่จุดมอบพระ (ทางออก)</small></div></div>
              <button type="button" class="btn-sm primary big-btn" style="width:100%" data-scan-checkin><?= icon('camera', 22) ?>สแกนคนถัดไป</button>
              <form method="post" action="/admin/action.php"><?= $hid('undo_arrived', (int)$one['id']) ?>
                <button class="btn-sm danger" data-confirm="ยกเลิกเช็กอินของ <?= h(full_name($one)) ?> (กดผิด)?">ยกเลิกเช็กอิน (กดผิด)</button></form>
            <?php else: ?>
              <div class="muted">ตรวจ <b>ชื่อ + เบอร์โทร</b> ให้ตรงกับผู้มารับ — <b>รับแทนกันไม่ได้</b></div>
              <form method="post" action="/admin/action.php"><?= $hid('mark_arrived', (int)$one['id']) ?>
                <button class="btn-sm green big-btn" style="width:100%"><?= icon('check', 22) ?>เช็กอินเข้า — นั่งรอรับพระ</button></form>
            <?php endif; ?>
            <details class="direct-handout">
              <summary>มอบพระที่จุดนี้เลย (ไม่ผ่านที่นั่งรอ — ใช้ตอนคนน้อย)</summary>
              <form method="post" action="/admin/action.php" style="display:flex; flex-direction:column; gap:10px; margin-top:10px"><?= $hid('mark_done', (int)$one['id']) ?>
                <?= amulet_field('amulet') ?>
                <button class="btn-sm green big-btn" style="width:100%" data-confirm="ยืนยัน: <?= h(full_name($one)) ?> (คิว <?= queue_label($one['queue_no']) ?>) มารับพระด้วยตัวเองแล้ว และโค้ดองค์พระตรงกับองค์ที่มอบ?"><?= icon('check', 22) ?>รับพระแล้ว</button></form>
            </details>
          <?php endif; ?>
          <?php if ($isAdm): ?><a href="/admin/member.php?id=<?= (int)$one['id'] ?>" class="small">ดูข้อมูลสมาชิก →</a><?php endif; ?>
        </div>
      </section>
    <?php endif; ?>

    <?php if ($list !== null): ?>
      <section class="panel">
        <div class="panel-head"><h2 class="panel-title"><?= h($listTitle) ?> · <?= count($list) ?> คน</h2>
          <?php if ($isAdm && $slotQ && !empty($slot)): ?><div class="btn-row no-print">
            <a class="btn-sm primary" href="/admin/signsheet.php?slot=<?= $slotQ ?>" target="_blank"><?= icon('file', 18) ?>ใบเซ็นรับพระ (รอบนี้)</a>
            <a class="btn-sm" href="/admin/signsheet.php?date=<?= h($slot['slot_date']) ?>" target="_blank"><?= icon('file', 18) ?>ทั้งวัน</a>
          </div><?php endif; ?></div>
        <?php if (!$list): ?><div class="empty">ไม่พบรายชื่อ</div><?php else: ?>
        <div class="table-wrap"><table class="tbl">
          <thead><tr><th>คิว</th><th>ชื่อ</th><th>เบอร์โทร</th><th>นัด</th><th>สถานะ</th><th class="no-print" style="text-align:right">เช็กอิน</th></tr></thead>
          <tbody>
          <?php foreach ($list as $r): ?>
            <tr>
              <td class="q"><b><?= $r['queue_no'] ? queue_label($r['queue_no']) : '-' ?></b></td>
              <td class="who"><a href="/admin/checkin.php?id=<?= (int)$r['id'] ?>"><?= h(full_name($r)) ?></a><?= $r['nickname'] ? '<small>' . h($r['nickname']) . '</small>' : '' ?></td>
              <td><?= h(format_phone($r['phone'])) ?></td>
              <td><?= is_pickup_group($r['group_code']) ? h($slotTxt($r) ?: '—') : 'ไปรษณีย์' ?></td>
              <td><?= status_badge($r['status']) ?><?= $r['status'] === 'approved' && arrived_today($r) ? ' <span class="badge badge-gold">นั่งรอ</span>' : '' ?></td>
              <td class="no-print"><div class="btn-row end">
                <?php if ($r['amulet_no']): ?><span class="amulet-code"><?= amulet_label($r['amulet_no']) ?></span><?php endif; ?>
                <a class="btn-sm<?= $r['status'] === 'approved' && is_pickup_group($r['group_code']) ? ' green' : '' ?>" href="/admin/checkin.php?id=<?= (int)$r['id'] ?>"><?= $r['status'] === 'approved' && is_pickup_group($r['group_code']) ? 'เช็กอิน' : 'เปิด' ?></a>
              </div></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table></div>
        <?php endif; ?>
      </section>
    <?php endif; ?>

    <?php if (!$one && $list === null && !$notFound): ?>
      <section class="panel">
        <div class="panel-head"><h2 class="panel-title">รอบของวันนี้ — <?= h(thai_date_long(today())) ?></h2><?php if ($isAdm): ?><div class="btn-row"><?php if ($todaySlots): ?><a class="btn-sm primary" href="/admin/signsheet.php?date=<?= h(today()) ?>" target="_blank"><?= icon('file', 18) ?>ใบเซ็นรับพระวันนี้</a><?php endif; ?><a class="btn-sm" href="/admin/slots.php">ตารางรอบทั้งหมด</a></div><?php endif; ?></div>
        <?php if (!$todaySlots): ?><div class="empty">วันนี้ไม่มีรอบรับพระ</div><?php else: ?>
        <div class="table-wrap"><table class="tbl">
          <thead><tr><th>รอบ</th><th>จอง</th><th>รับแล้ว</th><th>ยังไม่มา</th><th></th></tr></thead>
          <tbody><?php foreach ($todaySlots as $s): ?>
            <tr><td><b><?= h(ROUND_LABEL[$s['round_code']]) ?></b> <span class="muted"><?= h(round_time($s['round_code'])) ?></span></td>
              <td><?= (int)$s['booked'] ?></td><td class="ok-text"><?= (int)$s['got'] ?></td><td><?= max(0, (int)$s['booked'] - (int)$s['got']) ?></td>
              <td><a class="btn-sm" href="/admin/checkin.php?slot=<?= (int)$s['id'] ?>">รายชื่อ</a></td></tr>
          <?php endforeach; ?></tbody>
        </table></div>
        <?php endif; ?>
      </section>
    <?php endif; ?>
<?php admin_foot();
