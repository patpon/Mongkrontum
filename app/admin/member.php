<?php
// หลังบ้าน — รายละเอียดสมาชิก 1 คน: บันทึกปฏิบัติ · สลิป · อนุมัติ/ไม่ผ่าน · ตั้ง PIN ใหม่ · กรอกแทน
require dirname(__DIR__) . '/lib/core.php';
require dirname(__DIR__) . '/lib/admin.php';
require dirname(__DIR__) . '/lib/admin_layout.php';

require_admin();
$db  = db();
$id  = (int)($_GET['id'] ?? 0);
$a   = $id ? load_application($id) : null;
if (!$a) { http_response_code(404); admin_head('ไม่พบ', 'members'); echo '<div class="empty">ไม่พบใบสมัคร — <a href="/admin/members.php">กลับรายชื่อ</a></div>'; admin_foot(); exit; }

$a    = recheck_completion($a);   // ครบตามเกณฑ์เก่าแต่ไม่ครบเกณฑ์ใหม่ → กลับไปกำลังปฏิบัติ
$p    = calc_progress($a, false);
$isG1 = $a['group_code'][0] === '1';
$self = '/admin/member.php?id=' . $id;

$ev = $db->prepare('SELECT id, file_path, note, created_at FROM evidence WHERE application_id=? ORDER BY id');
$ev->execute([$id]);
$evidence = $ev->fetchAll();

// บันทึกรายวัน → แถวละวัน
$lg = $db->prepare('SELECT * FROM practice_logs WHERE user_id=? ORDER BY log_date DESC, type');
$lg->execute([$a['user_id']]);
$days = [];
foreach ($lg->fetchAll() as $r) {
    $d = &$days[$r['log_date']];
    $d['date'] = $r['log_date'];
    if ($r['type'] === 'sila5' || $r['type'] === 'sila8') $d['sila'] = $r['type'] === 'sila5' ? 'ศีล 5' : 'ศีล 8';
    if ($r['type'] === 'meditation') $d['med'] = (int)$r['minutes'];
    if ($r['type'] === 'donation')   { $d['dana'] = (float)$r['amount']; if ($r['photo_path']) { $d['photo'] = (int)$r['id']; $d['photo_pdf'] = str_ends_with(strtolower($r['photo_path']), '.pdf'); } }
    if ($r['entered_by']) $d['by_admin'] = true;
    elseif (($d['at'] ?? '') < $r['updated_at']) $d['at'] = $r['updated_at'];   // เวลาที่สมาชิกบันทึกเองล่าสุดของวันนั้น
    unset($d);
}
// หมายเหตุรายวัน (ถ้ายังไม่ได้รัน migration 2026-12-02 ก็ข้ามไป)
try {
    $nt = $db->prepare('SELECT log_date, note, entered_by, updated_at FROM daily_notes WHERE user_id=?');
    $nt->execute([$a['user_id']]);
    foreach ($nt->fetchAll() as $r) {
        $d = &$days[$r['log_date']];
        $d['date'] = $r['log_date']; $d['note'] = $r['note'];
        if (!$r['entered_by'] && ($d['at'] ?? '') < $r['updated_at']) $d['at'] = $r['updated_at'];
        unset($d);
    }
    krsort($days);
} catch (PDOException $e) { /* ยังไม่มีตาราง daily_notes */ }

$au = $db->prepare("SELECT l.*, u.display_name AS admin_name FROM audit_logs l LEFT JOIN users u ON u.id=l.admin_id
                     WHERE l.target_id=? AND l.action NOT IN ('settings','stock_total','registration','announce_create','announce_update','export','out_of_stock','auto_close_registration')
                     ORDER BY l.id DESC LIMIT 50");
$au->execute([$id]);
$history = $au->fetchAll();

$names = [];
foreach ([$a['approved_by'], $a['verified_by']] as $uidx) if ($uidx && !isset($names[$uidx])) {
    $s = $db->prepare('SELECT display_name FROM users WHERE id=?'); $s->execute([$uidx]); $names[$uidx] = (string)$s->fetchColumn();
}
$stock  = stock_row();
$remain = max(0, (int)$stock['total'] - (int)$stock['allocated']);
$blocked = $isG1 && !$a['verify_method'] && !$evidence;
$hidden = fn(string $do) => csrf_field() . '<input type="hidden" name="do" value="' . $do . '"><input type="hidden" name="id" value="' . $id . '"><input type="hidden" name="back" value="' . h($self) . '">';

admin_head(full_name($a), $a['status'] === 'pending_review' ? 'review' : 'members');
?>
    <div class="admin-head">
      <div>
        <div class="admin-sub"><a href="<?= $a['status'] === 'pending_review' ? '/admin/review.php' : '/admin/members.php' ?>">← กลับรายการ</a></div>
        <h1 class="admin-title"><?= h(full_name($a)) ?><?= $a['nickname'] ? ' <span class="muted" style="font-size:18px">(' . h($a['nickname']) . ')</span>' : '' ?></h1>
        <div class="btn-row" style="margin-top:6px"><?= status_badge($a['status']) ?> <?= group_badge($a['group_code']) ?>
          <?php if ($a['queue_no']): ?><span class="badge badge-blue">เลขคิว <?= queue_label($a['queue_no']) ?></span><?php endif; ?>
          <?php if ($a['role'] === 'admin'): ?><span class="badge badge-gold">Admin</span><?php endif; ?></div>
      </div>
    </div>

    <?php notice(flash()); ?>

    <div class="detail-grid">
      <div>
        <!-- ความคืบหน้า -->
        <section class="panel">
          <div class="panel-head"><h2 class="panel-title">ความคืบหน้า</h2>
            <span class="muted">เริ่ม <?= h(thai_date_short($a['start_date'])) ?>
              <?= $a['completed_at'] ? ' · ครบ ' . h(thai_date_short(substr($a['completed_at'], 0, 10))) . ' (' . (int)$a['days_used'] . ' วัน)' : '' ?></span></div>
          <div class="panel-body">
            <?php if (empty($p['started'])): ?>
              <div class="muted">ยังไม่มีวันเริ่มปฏิบัติ</div>
            <?php else: ?>
            <div class="mini-metrics">
              <div><small>ทาน <?= $p['dana_ok'] ? '<span class="ok-text">ครบ</span>' : '' ?></small><b><?= number_format($p['dana']) ?> ฿</b>
                <small>จาก <?= REQ_DONATION_BAHT ?> บาท</small></div>
              <?php if ($p['sila_exempt']): ?>
              <div><small>บันทึกทุกวัน <?= $p['sila_ok'] ? '<span class="ok-text">ครบ</span>' : '' ?></small><b><?= $p['sila_days'] ?>/<?= $p['sila_req'] ?> วัน</b>
                <small>ศีลยกเว้น (ถือศีล <?= $p['sila_exempt'] ?>) · นับวันที่มีทาน หรือ ภาวนา ≥ <?= MIN_MEDITATION_SESSION ?> น.</small></div>
              <?php else: ?>
              <div><small>ศีล <?= $p['sila_ok'] ? '<span class="ok-text">ครบ</span>' : '' ?></small><b><?= $p['sila_days'] ?>/<?= $p['sila_req'] ?></b>
                <small>ศีล 5: <?= $p['sila5'] ?> · ศีล 8: <?= $p['sila8'] ?><?= $p['sila8'] < REQ_SILA8_DAYS ? ' <span class="warn-text">(ศีล 8 ต้อง ≥ ' . REQ_SILA8_DAYS . ')</span>' : '' ?></small></div>
              <?php endif; ?>
              <div><small>ภาวนา<?= $p['med_ok'] ? '<span class="ok-text">ครบ</span>' : '' ?></small><b><?= fmt_hours($p['med_min']) ?> ชม.</b>
                <small>จาก <?= REQ_MEDITATION_MIN / 60 ?> ชม.<?= $p['med_short_min'] ? ' · ไม่นับ ' . $p['med_short_min'] . ' น.' : '' ?></small></div>
            </div>
            <?php endif; ?>
          </div>
        </section>

        <!-- สลิปกลุ่ม 1 -->
        <?php if ($isG1): ?>
        <section class="panel" id="evidence">
          <div class="panel-head"><h2 class="panel-title">สลิปเคยทำบุญกับกลุ่ม (กลุ่ม 1)</h2>
            <span><?= $a['verify_method'] === 'monk' ? '<span class="ok-text">หลวงพี่รับรอง</span>' . (isset($names[$a['verified_by']]) ? ' <span class="muted">โดย ' . h($names[$a['verified_by']]) . '</span>' : '')
                   : ($a['verify_method'] === 'slip' ? '<span class="ok-text">ยืนยันด้วยสลิปแล้ว</span>' . (isset($names[$a['verified_by']]) ? ' <span class="muted">โดย ' . h($names[$a['verified_by']]) . '</span>' : '')
                   : '<span class="warn-text">' . ($evidence ? 'มีสลิป · รอยืนยัน' : 'ยังไม่ยืนยัน') . '</span>') ?></span></div>
          <div class="panel-body">
            <?php if (!$evidence): ?><div class="muted">ยังไม่ได้แนบสลิป</div>
            <?php else: ?>
              <div class="thumbs">
              <?php foreach ($evidence as $e): $isPdf = str_ends_with(strtolower($e['file_path']), '.pdf'); $u = '/media.php?k=evidence&amp;id=' . (int)$e['id']; ?>
                <a href="<?= $u ?>" data-viewer="<?= $isPdf ? 'pdf' : 'img' ?>" data-viewer-title="สลิปของ <?= h(full_name($a)) ?>" title="<?= h($e['note'] ?? '') ?>">
                  <?= $isPdf ? '<span class="file">' . icon('file') . ' PDF</span>' : '<img src="' . $u . '" alt="สลิป" loading="lazy">' ?></a>
              <?php endforeach; ?>
              </div>
              <?php foreach ($evidence as $e) if ($e['note']) echo '<div class="small">หมายเหตุ: ' . h($e['note']) . '</div>'; ?>
              <?php if (!in_array($a['status'], ['approved', 'received', 'shipped'], true)): ?>
                <div class="btn-row" style="margin-top:12px">
                <?php if (!$a['verify_method']): ?>
                  <form method="post" action="/admin/action.php"><?= $hidden('slip_verify') ?>
                    <button class="btn-sm primary" data-confirm="ยืนยันว่าสลิปของ <?= h(full_name($a)) ?> ถูกต้อง? (ระบบจะแจ้งสมาชิก)"><?= icon('check', 18) ?>ยืนยันสลิป ถูกต้อง</button></form>
                <?php elseif ($a['verify_method'] === 'slip'): ?>
                  <form method="post" action="/admin/action.php"><?= $hidden('slip_unverify') ?>
                    <button class="btn-sm" data-confirm="ยกเลิกการยืนยันสลิป?">ยกเลิกยืนยันสลิป (กดผิด)</button></form>
                <?php endif; ?>
                </div>
                <?php if (!$a['verify_method']): ?><div class="small muted" style="margin-top:6px">กดรูปเพื่อดูสลิปขนาดเต็ม · ถ้าสลิปไม่ถูกต้อง กด "ข้อความกับสมาชิกคนนี้" ให้แนบใหม่ หรือใช้ "หลวงพี่รับรอง"</div><?php endif; ?>
              <?php endif; ?>
            <?php endif; ?>
          </div>
        </section>
        <?php endif; ?>

        <!-- บันทึกรายวัน -->
        <section class="panel">
          <div class="panel-head"><h2 class="panel-title">บันทึกรายวัน (<?= count($days) ?> วัน)</h2>
            <div class="btn-row">
            <?php if ($a['start_date']): ?><a class="btn-sm" href="/report.php?u=<?= (int)$a['user_id'] ?>" target="_blank" rel="noopener"><?= icon('file', 18) ?>พิมพ์รายงาน (A4)</a><?php endif; ?>
            <?php if ($a['completed_at']): ?><a class="btn-sm" href="/certificate.php?u=<?= (int)$a['user_id'] ?>" target="_blank" rel="noopener"><?= icon('shield-check', 18) ?>ใบบันทึกความภาคภูมิใจ</a><?php endif; ?>
            </div></div>
          <?php if (!$days): ?><div class="empty">ยังไม่มีบันทึก</div><?php else: ?>
          <div class="table-wrap">
            <table class="tbl" style="min-width:560px">
              <thead><tr><th>วันที่</th><th class="num">ทาน (บาท)</th><th>ศีล</th><th class="num">ภาวนา (นาที)</th><th>บันทึกสั้นๆ</th><th>บันทึกเมื่อ</th></tr></thead>
              <tbody>
              <?php foreach ($days as $d): ?>
                <tr<?= $a['start_date'] && $d['date'] < $a['start_date'] ? ' style="opacity:.5" title="ก่อนวันเริ่ม — ไม่นับ"' : '' ?>>
                  <td><?= h(thai_date_short($d['date'])) ?></td>
                  <td class="num"><?= isset($d['dana']) ? number_format($d['dana']) : '-' ?>
                    <?= isset($d['photo']) ? ' <a href="/media.php?k=practice&amp;id=' . $d['photo'] . '" data-viewer="' . (!empty($d['photo_pdf']) ? 'pdf' : 'img') . '" data-viewer-title="หลักฐานทำบุญ ' . h(thai_date_short($d['date'])) . '" title="ดูรูปหลักฐานการทำบุญ" style="display:inline-flex; align-items:center; gap:4px; margin-left:8px; font-size:13px; white-space:nowrap">' . icon('camera', 16) . 'ดูรูป</a>' : '' ?></td>
                  <td><?= h($d['sila'] ?? '-') ?></td>
                  <td class="num"><?= isset($d['med']) ? ($d['med'] < MIN_MEDITATION_SESSION ? '<span class="warn-text" title="ต่ำกว่า ' . MIN_MEDITATION_SESSION . ' นาที ไม่นับ">' . $d['med'] . '</span>' : $d['med']) : '-' ?></td>
                  <td class="small" style="max-width:260px"><?= isset($d['note']) ? h($d['note']) : '<span class="muted">-</span>' ?></td>
                  <td class="muted small" style="white-space:nowrap"><?php
                    // บันทึกตรงวัน = แสดงแค่เวลา · บันทึกย้อนหลัง = แสดงวันที่ที่กดบันทึกด้วย
                    if (!empty($d['at'])) echo (substr($d['at'], 0, 10) === $d['date'] ? '' : h(thai_date_short(substr($d['at'], 0, 10))) . ' ') . substr($d['at'], 11, 5) . ' น.';
                    if (!empty($d['by_admin'])) echo (!empty($d['at']) ? '<br>' : '') . 'ทีมงานกรอกแทน'; ?></td>
                </tr>
              <?php endforeach; ?>
              </tbody>
            </table>
          </div>
          <?php endif; ?>
        </section>

        <!-- ประวัติ -->
        <section class="panel">
          <div class="panel-head"><h2 class="panel-title">ประวัติการดำเนินการ</h2></div>
          <?php if (!$history): ?><div class="empty">ยังไม่มี</div><?php else: ?>
          <div class="panel-body" style="gap:8px">
            <?php foreach ($history as $hrow): ?>
              <div class="small"><span class="muted"><?= h(thai_date_short(substr($hrow['created_at'], 0, 10))) ?> <?= h(substr($hrow['created_at'], 11, 5)) ?></span>
                · <b><?= h(AUDIT_LABEL[$hrow['action']] ?? $hrow['action']) ?></b><?= $hrow['detail'] ? ' — ' . h($hrow['detail']) : '' ?>
                <span class="muted">(<?= h($hrow['admin_name'] ?? 'ระบบ') ?>)</span></div>
            <?php endforeach; ?>
          </div>
          <?php endif; ?>
        </section>
      </div>

      <div>
        <!-- ดำเนินการ -->
        <section class="panel">
          <div class="panel-head"><h2 class="panel-title">ดำเนินการ</h2></div>
          <div class="panel-body">
            <?php if ($a['status'] === 'pending_review'): ?>
              <?php if ($blocked): ?>
                <div class="warn-line">กลุ่ม 1 ยังไม่มีสลิป — ให้หลวงพี่รับรอง หรือให้สมาชิกแนบสลิปก่อน</div>
              <?php endif; ?>
              <form method="post" action="/admin/action.php"><?= $hidden('approve') ?>
                <button class="btn-sm primary" style="width:100%; height:48px" <?= $blocked || $remain <= 0 ? 'disabled' : '' ?>>อนุมัติ + ให้เลขคิว</button>
              </form>
              <?php if ($remain <= 0): ?><div class="warn-text small">พระหมดแล้ว</div><?php endif; ?>
            <?php elseif ($a['status'] === 'approved'): ?>
              <div>อนุมัติเมื่อ <?= h(thai_date_short(substr((string)$a['approved_at'], 0, 10))) ?><?= isset($names[$a['approved_by']]) ? ' โดย ' . h($names[$a['approved_by']]) : '' ?></div>
              <form method="post" action="/admin/action.php"><?= $hidden('unapprove') ?>
                <button class="btn-sm danger" data-confirm="ยกเลิกอนุมัติ? เลขคิว <?= queue_label($a['queue_no']) ?> จะถูกคืน และคืนสต็อก 1 องค์">ยกเลิกอนุมัติ (กดผิด)</button>
              </form>
              <details class="more"><summary>สละสิทธิ์ (ไม่ชำระค่าส่ง / ขอสละเอง)</summary>
                <form method="post" action="/admin/action.php" style="display:flex; flex-direction:column; gap:8px; margin-top:8px"><?= $hidden('withdraw') ?>
                  <label for="wreason" class="small">เหตุผล (สมาชิกจะเห็น)</label>
                  <input id="wreason" class="ctl" name="reason" required maxlength="300" placeholder="เช่น ไม่ได้ชำระค่าจัดส่งภายในกำหนด / สมาชิกขอสละสิทธิ์">
                  <button class="btn-sm danger" data-confirm="บันทึกสละสิทธิ์? คืนพระเข้าสต็อก 1 องค์ คืนที่นั่งรอบ และแจ้งสมาชิก">บันทึกสละสิทธิ์</button>
                </form>
              </details>
            <?php elseif ($a['status'] === 'withdrawn'): ?>
              <?php if ($a['admin_note']): ?><div class="small">เหตุผล: <?= h($a['admin_note']) ?></div><?php endif; ?>
              <form method="post" action="/admin/action.php"><?= $hidden('unwithdraw') ?>
                <button class="btn-sm" data-confirm="ยกเลิกสละสิทธิ์? กลับเป็นอนุมัติแล้ว (เลขคิว <?= queue_label($a['queue_no']) ?>) และตัดสต็อก 1 องค์">ยกเลิกสละสิทธิ์ (กดผิด)</button>
              </form>
            <?php elseif (in_array($a['status'], ['rejected', 'out_of_stock'], true)): ?>
              <?php if ($a['admin_note']): ?><div class="small">เหตุผล: <?= h($a['admin_note']) ?></div><?php endif; ?>
              <form method="post" action="/admin/action.php"><?= $hidden('reopen') ?>
                <button class="btn-sm" data-confirm="นำกลับไปรอตรวจอีกครั้ง?">กลับไปรอตรวจ</button>
              </form>
            <?php else: ?>
              <div class="muted small"><?= $a['status'] === 'completed' ? 'ปฏิบัติครบแล้ว — รอสมาชิกกด "ส่งขอรับพระ"' : 'ยังปฏิบัติไม่ครบ' ?></div>
            <?php endif; ?>

            <?php if ($isG1 && !in_array($a['status'], ['approved', 'received', 'shipped'], true)): ?>
              <?php if ($a['verify_method'] === 'monk'): ?>
                <form method="post" action="/admin/action.php"><?= $hidden('monk_unverify') ?>
                  <button class="btn-sm" data-confirm="ยกเลิก หลวงพี่รับรอง?">ยกเลิก "หลวงพี่รับรอง"</button></form>
              <?php else: ?>
                <form method="post" action="/admin/action.php"><?= $hidden('monk_verify') ?>
                  <button class="btn-sm" data-confirm="บันทึกว่าหลวงพี่รับรองคนนี้ (ไม่ต้องใช้สลิป)?">หลวงพี่รับรอง (ไม่ต้องใช้สลิป)</button></form>
              <?php endif; ?>
            <?php endif; ?>

            <?php if (in_array($a['status'], ['pending_review', 'completed'], true)): ?>
              <form method="post" action="/admin/action.php" id="reject" style="display:flex; flex-direction:column; gap:8px; border-top:1px solid var(--border); padding-top:14px"><?= $hidden('reject') ?>
                <label for="reason" class="small"><b>ไม่ผ่าน</b> — เหตุผล (สมาชิกจะเห็น)</label>
                <textarea id="reason" name="reason" class="ctl-area" style="min-height:70px" maxlength="400" required placeholder="เช่น ชื่อซ้ำกับใบสมัครอื่น / สลิปไม่ใช่ของกลุ่ม"></textarea>
                <button class="btn-sm danger" data-confirm="ยืนยัน ไม่ผ่าน? ระบบจะแจ้งเหตุผลถึงสมาชิก">บันทึก ไม่ผ่าน</button>
              </form>
            <?php endif; ?>
          </div>
        </section>

        <?php if (in_array($a['status'], ['approved', 'received', 'shipped'], true)):
            $pk = is_pickup_group($a['group_code']);
            $sl = $pk ? load_slot((int)$a['pickup_slot_id']) : null;
            $dv = $pk ? null : load_delivery($id);
            $done = $a['status'] !== 'approved'; ?>
        <!-- รับพระ / จัดส่ง (Phase 3) -->
        <section class="panel" id="pickup">
          <div class="panel-head"><h2 class="panel-title"><?= $pk ? 'นัดรับพระที่วัด' : 'จัดส่งทางไปรษณีย์' ?></h2>
            <?php if ($done): ?><span class="ok-text"><?= h(APP_STATUS[$a['status']]) ?> <?= h(thai_date_short(substr((string)$a['received_at'], 0, 10))) ?></span><?php endif; ?></div>
          <div class="panel-body">
          <?php if ($pk): ?>
            <div><?= $sl ? '<b>' . h(thai_date_long($sl['slot_date'])) . '</b><br>' . h(round_text($sl)) : '<span class="warn-text">ยังไม่ได้เลือกวัน/รอบ</span>' ?></div>
            <?php if (!$done): ?>
              <form method="post" action="/admin/action.php" class="btn-row"><?= $hidden('book_slot') ?>
                <select name="slot_id" class="ctl" required aria-label="เลือกรอบแทนสมาชิก">
                  <option value="">— เลือกรอบแทน —</option>
                  <?php foreach (slots_for_group((int)$a['group_code'][0]) as $o):
                      $left = (int)$o['capacity'] - (int)$o['booked']; ?>
                    <option value="<?= (int)$o['id'] ?>" <?= $left <= 0 && (int)$o['id'] !== (int)$a['pickup_slot_id'] ? 'disabled' : '' ?>>
                      <?= h(thai_date_short($o['slot_date']) . ' ' . ROUND_LABEL[$o['round_code']]) ?> (เหลือ <?= max(0, $left) ?>)<?= (int)$o['is_open'] ? '' : ' · ปิด' ?></option>
                  <?php endforeach; ?>
                </select>
                <button class="btn-sm">จองแทน</button>
              </form>
              <?php if ($sl): ?>
                <form method="post" action="/admin/action.php"><?= $hidden('release_slot') ?>
                  <button class="btn-sm" data-confirm="ยกเลิกรอบที่จองไว้ (คืนที่นั่ง) และแจ้งสมาชิกให้เลือกใหม่?">ยกเลิกรอบที่จอง</button></form>
              <?php endif; ?>
              <form method="post" action="/admin/action.php" style="display:flex; flex-direction:column; gap:8px"><?= $hidden('mark_done') ?>
                <?= amulet_field('amulet-m') ?>
                <button class="btn-sm green" style="width:100%; height:48px" data-confirm="ตรวจชื่อ + เบอร์โทรตรงกับผู้มารับแล้ว และโค้ดองค์พระตรงกับองค์ที่มอบ? (รับแทนกันไม่ได้)">รับพระแล้ว</button></form>
            <?php endif; ?>
            <a class="btn-sm" style="align-self:flex-start" href="/admin/checkin.php?id=<?= $id ?>"><?= icon('check', 18) ?>เปิดหน้าเช็กอิน</a>
          <?php else: ?>
            <?php if (delivery_ready($dv)): ?>
              <div class="addr"><b><?= h($dv['recipient_name']) ?></b> · <?= h(format_phone($dv['recipient_phone'])) ?><br><?= nl2br(h($dv['address'])) ?> <?= h($dv['postcode']) ?></div>
              <?php if ($dv['tracking_no']): ?><div>เลขพัสดุ <b class="tracking"><?= h($dv['tracking_no']) ?></b><?= $dv['carrier'] ? ' · ' . h($dv['carrier']) : '' ?></div><?php endif; ?>
            <?php else: ?><div class="warn-text">สมาชิกยังไม่ได้กรอกที่อยู่</div><?php endif; ?>
            <?php if (!$done): ?>
              <details class="more"<?= delivery_ready($dv) ? '' : ' open' ?>><summary>กรอก/แก้ที่อยู่แทน</summary>
                <form method="post" action="/admin/action.php" class="form-grid" style="margin-top:8px"><?= $hidden('delivery_save') ?>
                  <label>ชื่อผู้รับ<input class="ctl" name="recipient_name" required maxlength="120" value="<?= h($dv['recipient_name'] ?? full_name($a)) ?>"></label>
                  <label>เบอร์โทร<input class="ctl" name="recipient_phone" required maxlength="12" value="<?= h($dv['recipient_phone'] ?? $a['phone']) ?>"></label>
                  <label>ที่อยู่<textarea class="ctl-area" name="address" required maxlength="500" style="min-height:70px"><?= h($dv['address'] ?? '') ?></textarea></label>
                  <label>รหัสไปรษณีย์<input class="ctl" name="postcode" required maxlength="5" inputmode="numeric" value="<?= h($dv['postcode'] ?? '') ?>"></label>
                  <button class="btn-sm">บันทึกที่อยู่</button>
                </form>
              </details>
              <?php if (delivery_ready($dv)): ?>
                <form method="post" action="/admin/action.php" class="btn-row"><?= $hidden('mark_done') ?>
                  <?= amulet_field('amulet-m', true) ?>
                  <input class="ctl" name="carrier" list="carriers" placeholder="ขนส่ง" maxlength="40" style="width:130px" aria-label="ขนส่ง">
                  <input class="ctl" name="tracking_no" required placeholder="เลขพัสดุ" maxlength="60" style="width:180px" aria-label="เลขพัสดุ">
                  <button class="btn-sm green">ส่งแล้ว</button>
                </form>
                <datalist id="carriers"><option value="ไปรษณีย์ไทย"><option value="Kerry"><option value="Flash"><option value="J&amp;T"></datalist>
              <?php endif; ?>
            <?php endif; ?>
          <?php endif; ?>
          <?php if ($done): ?>
            <div style="font-size:18px">โค้ดองค์พระ <span class="amulet-code"><?= $a['amulet_no'] ? amulet_label($a['amulet_no']) : '—' ?></span></div>
            <details class="more"><summary>แก้โค้ดองค์พระ (กรอกผิด)</summary>
              <form method="post" action="/admin/action.php" class="form-grid" style="margin-top:8px"><?= $hidden('amulet_edit') ?>
                <?= amulet_field('amulet-e') ?>
                <label>เหตุผล<input class="ctl" name="reason" required maxlength="200" placeholder="เช่น อ่านเลขบนองค์พระผิด"></label>
                <button class="btn-sm" data-confirm="แก้โค้ดองค์พระ? (บันทึกเหตุผลในประวัติ)">บันทึกโค้ดองค์พระใหม่</button>
              </form>
            </details>
            <form method="post" action="/admin/action.php"><?= $hidden('undo_done') ?>
              <button class="btn-sm danger" data-confirm="ยกเลิก &quot;<?= h(APP_STATUS[$a['status']]) ?>&quot;? (กดผิด) — กลับเป็นอนุมัติแล้ว">ยกเลิก <?= h(APP_STATUS[$a['status']]) ?> (กดผิด)</button></form>
          <?php endif; ?>
          </div>
        </section>
        <?php endif; ?>

        <?php $fd = load_delivery($id);
          $fs = $fd['fee_status'] ?? null;
          $shipGroup = !is_pickup_group($a['group_code']);
          if ($fs || ($shipGroup && $a['status'] === 'approved' && fee_on())):
            $feeOp = fn(string $op) => $hidden('fee') . '<input type="hidden" name="op" value="' . $op . '">'; ?>
        <!-- ค่าจัดส่ง (lib/shipfee.php) -->
        <section class="panel" id="fee">
          <div class="panel-head"><h2 class="panel-title">ค่าจัดส่ง</h2>
            <?php if ($fs): ?><span class="badge <?= ['unpaid' => 'badge-gold', 'pending' => 'badge-blue', 'paid' => 'badge-green', 'rejected' => 'badge-red', 'waived' => 'badge-gray'][$fs] ?>"><?= h(FEE_STATUS[$fs]) ?></span><?php endif; ?></div>
          <div class="panel-body">
            <?php if (!$fs): ?>
              <div class="muted small">ยังไม่เริ่มเก็บ — เริ่มนับเมื่อมีที่อยู่จัดส่ง (ชำระภายใน <?= fee_days() ?> วัน)</div>
            <?php else: ?>
              <?php if ($fd['fee_amount'] !== null && $fs !== 'waived'): ?><div style="font-size:20px"><b><?= h(fee_baht($fd['fee_amount'])) ?></b></div><?php endif; ?>
              <?php if (in_array($fs, ['unpaid', 'rejected'], true) && $fd['fee_due_date']): ?><div class="<?= $fd['fee_due_date'] < today() ? 'warn-text' : '' ?>">ชำระภายใน <?= h(thai_date_short($fd['fee_due_date'])) ?><?= $fd['fee_due_date'] < today() ? ' (เลยกำหนด)' : '' ?></div><?php endif; ?>
              <?php if ($fs === 'paid'): ?><div class="small">ชำระแล้ว (<?= $fd['fee_method'] === 'cash' ? 'เงินสด' : 'สลิป' ?>) · <?= h(thai_date_short(substr((string)$fd['fee_paid_at'], 0, 10))) ?></div><?php endif; ?>
              <?php if ($fd['fee_note']): ?><div class="small">หมายเหตุ: <?= h($fd['fee_note']) ?></div><?php endif; ?>
              <?php if ($fd['fee_slip_path']): ?><a class="btn-sm" style="align-self:flex-start" href="/media.php?k=shipfee&amp;id=<?= $id ?>" data-viewer="<?= str_ends_with(strtolower($fd['fee_slip_path']), '.pdf') ? 'pdf' : 'img' ?>" data-viewer-title="สลิปค่าจัดส่ง"><?= icon('eye', 18) ?>ดูสลิปค่าจัดส่ง</a><?php endif; ?>
            <?php endif; ?>

            <?php if ($fs === 'pending'): ?>
              <form method="post" action="/admin/action.php"><?= $feeOp('slip_ok') ?><button class="btn-sm green" style="width:100%">สลิปถูกต้อง</button></form>
              <form method="post" action="/admin/action.php" style="display:flex; flex-direction:column; gap:8px"><?= $feeOp('slip_bad') ?>
                <input class="ctl" name="note" required maxlength="255" placeholder="เหตุผล (สมาชิกเห็น)" aria-label="เหตุผลสลิปไม่ถูกต้อง">
                <button class="btn-sm danger">สลิปไม่ถูกต้อง</button></form>
            <?php endif; ?>
            <?php if (in_array($fs, FEE_OPEN, true)): ?>
              <form method="post" action="/admin/action.php"><?= $feeOp('cash') ?><button class="btn-sm" data-confirm="บันทึกว่ารับเงินสดค่าจัดส่งแล้ว?">รับเงินสดแล้ว</button></form>
            <?php endif; ?>
            <?php if ($fs !== 'paid' && $fs !== 'waived' && in_array($a['status'], ['approved', 'pending_review', 'completed', 'practicing'], true)): ?>
              <form method="post" action="/admin/action.php" class="btn-row"><?= $feeOp('waive') ?>
                <input class="ctl" name="note" maxlength="255" placeholder="เหตุผลที่ยกเว้น (ไม่บังคับ)" aria-label="เหตุผลยกเว้นค่าส่ง">
                <button class="btn-sm" data-confirm="ยกเว้นค่าจัดส่งให้คนนี้?">ยกเว้นค่าส่ง</button></form>
            <?php endif; ?>
            <?php if ($fs === 'waived'): ?>
              <form method="post" action="/admin/action.php"><?= $feeOp('unwaive') ?><button class="btn-sm" data-confirm="ยกเลิกการยกเว้น? (ต้องชำระค่าส่ง)">ยกเลิกยกเว้น</button></form>
            <?php endif; ?>
            <?php if ($fs === 'paid' && $a['status'] !== 'shipped' && !$fd['refunded_at']): ?>
              <form method="post" action="/admin/action.php"><?= $feeOp('undo') ?><button class="btn-sm danger" data-confirm="ยกเลิก &quot;ชำระแล้ว&quot;? (กดผิด)">ยกเลิกชำระแล้ว (กดผิด)</button></form>
            <?php endif; ?>

            <?php if (fee_refund_case($a, $fd)): ?>
              <div style="border-top:1px solid var(--border); padding-top:12px">
                <b>ชำระแล้วแต่ไม่ได้ส่งไปรษณีย์</b><br>
                <?php if ($fd['refunded_at']): ?><span class="ok-text">โอนคืนแล้ว <?= h(thai_date_short(substr((string)$fd['refunded_at'], 0, 10))) ?></span>
                <?php elseif ($fd['refund_choice'] === 'donate'): ?><span class="ok-text">สมาชิกบริจาคแล้ว</span>
                <?php else: ?>
                  <?php if ($fd['refund_choice'] === 'refund'): ?><div class="small"><b>ขอโอนคืน:</b> <?= nl2br(h((string)$fd['refund_account'])) ?></div>
                  <?php else: ?><div class="small muted">รอสมาชิกเลือก บริจาค / ขอโอนคืน (ที่บัตรคิว)</div><?php endif; ?>
                  <div class="btn-row" style="margin-top:8px">
                    <?php if ($fd['refund_choice'] !== 'refund'): ?><form method="post" action="/admin/action.php"><?= $feeOp('refund_donate') ?><button class="btn-sm" data-confirm="บันทึกว่าสมาชิกบริจาคค่าจัดส่ง?">บริจาค (บันทึกแทน)</button></form><?php endif; ?>
                    <form method="post" action="/admin/action.php"><?= $feeOp('refund_done') ?><button class="btn-sm green" data-confirm="บันทึกว่าโอนคืนแล้ว? (แจ้งสมาชิก)">โอนคืนแล้ว</button></form>
                  </div>
                <?php endif; ?>
              </div>
            <?php endif; ?>
          </div>
        </section>
        <?php endif; ?>

        <!-- ข้อมูลติดต่อ -->
        <section class="panel">
          <div class="panel-head"><h2 class="panel-title">ข้อมูลติดต่อ</h2></div>
          <div class="panel-body" style="gap:4px">
            <div class="kv"><span>เบอร์โทร</span><b><a href="tel:<?= h($a['phone']) ?>"><?= h(format_phone($a['phone'])) ?></a></b></div>
            <div class="kv"><span>LINE</span><b><?= h($a['line_id'] ?: '-') ?></b></div>
            <div class="kv"><span>จังหวัด</span><b><?= h($a['province'] ?: '-') ?></b></div>
            <div class="kv"><span>สมัครเมื่อ</span><b><?= h(thai_date_short(substr($a['created_at'], 0, 10))) ?></b></div>
            <div class="kv"><span>บันทึกล่าสุด</span><b><?php
              $lastAt = $days ? max(array_map(fn($d) => $d['at'] ?? '', $days)) : '';
              echo $lastAt ? h(thai_date_short(substr($lastAt, 0, 10))) . ' ' . substr($lastAt, 11, 5) . ' น. <span class="muted" style="font-weight:400">(' . days_ago_label(days_since($lastAt)) . ')</span>' : '-'; ?></b></div>
            <div class="kv"><span>ส่งขอรับพระ</span><b><?= $a['submitted_at'] ? h(thai_date_short(substr($a['submitted_at'], 0, 10))) : '-' ?></b></div>
            <a class="btn-sm" style="margin-top:8px; align-self:flex-start" href="/admin/messages.php?u=<?= (int)$a['user_id'] ?>"><?= icon('message', 18) ?>ข้อความกับสมาชิกคนนี้</a>
          </div>
        </section>

        <!-- เครื่องมือทีมงาน -->
        <section class="panel">
          <div class="panel-head"><h2 class="panel-title">เครื่องมือทีมงาน</h2></div>
          <div class="panel-body">
            <?php $fixDate = valid_ymd((string)($_GET['d'] ?? '')) ? (string)$_GET['d'] : ''; ?>
            <details class="more" id="logfor"<?= $fixDate ? ' open' : '' ?>>
              <summary>กรอกบันทึกแทน / แก้บันทึกเก่า</summary>
              <form method="post" action="/admin/action.php" class="form-grid" style="margin-top:10px"><?= $hidden('log_for_member') ?>
                <label>วันที่<input class="ctl" type="date" name="log_date" required min="<?= h($a['start_date'] ?? '') ?>" max="<?= today() ?>" value="<?= h($fixDate ?: today()) ?>"></label>
                <label>ทาน (บาท)<input class="ctl" type="number" name="amount" min="0" step="1" placeholder="ว่าง = ไม่แก้"></label>
                <label>ศีล<select class="ctl" name="sila"><option value="keep">ไม่แก้</option><option value="sila5">ศีล 5</option><option value="sila8">ศีล 8</option><option value="none">ไม่ได้ถือ (ลบ)</option></select></label>
                <label>ภาวนา (นาที)<input class="ctl" type="number" name="minutes" min="0" max="1440" placeholder="ว่าง = ไม่แก้"></label>
                <button class="btn-sm primary">บันทึกแทน</button>
              </form>
              <div class="muted small" style="margin-top:6px">0 = ลบรายการวันนั้น · ระบบบันทึกว่าทีมงานกรอกแทน</div>
            </details>

            <details class="more">
              <summary>แก้วันเริ่มปฏิบัติ</summary>
              <?php if (in_array($a['status'], ['practicing', 'completed'], true)): ?>
              <form method="post" action="/admin/action.php" class="btn-row" style="margin-top:10px"><?= $hidden('edit_start_date') ?>
                <input class="ctl" type="date" name="start_date" required max="<?= today() ?>" value="<?= h($a['start_date'] ?? '') ?>" aria-label="วันเริ่มปฏิบัติ">
                <button class="btn-sm" data-confirm="เปลี่ยนวันเริ่มปฏิบัติ? ระบบจะคำนวณว่าครบหรือยังใหม่">บันทึก</button>
              </form>
              <?php else: ?><div class="muted small" style="margin-top:6px">แก้ได้เฉพาะคนที่ยังไม่ได้ส่งขอรับพระ</div><?php endif; ?>
            </details>

            <details class="more" id="group">
              <summary>เปลี่ยนกลุ่ม · ตอนนี้ <?= h($a['group_code']) ?></summary>
              <?php if (!in_array($a['status'], GROUP_LOCKED_STATUS, true)): ?>
              <form method="post" action="/admin/action.php" class="form-grid" style="margin-top:10px"><?= $hidden('change_group') ?>
                <label>กลุ่มใหม่<select class="ctl" name="group_code" required>
                  <?php foreach (GROUP_LABEL as $gk => $gl): ?><option value="<?= h($gk) ?>"<?= $a['group_code'] === $gk ? ' selected' : '' ?>><?= h($gk . ' ' . ($gk[0] === '1' ? 'ศิษย์พระต้นธาตุ' : 'ผู้มาใหม่') . ' · ' . ($gk[2] === '1' ? 'รับที่วัด' : 'ไปรษณีย์')) ?></option><?php endforeach; ?>
                </select></label>
                <label>เหตุผล (ไม่บังคับ · สมาชิกเห็น)<input class="ctl" type="text" name="reason" maxlength="200" placeholder="เช่น สมาชิกขอเปลี่ยนเป็นรับที่วัด"></label>
                <button class="btn-sm primary" data-confirm="เปลี่ยนกลุ่มของ <?= h(full_name($a)) ?>? ระบบจะแจ้งสมาชิกที่หน้าข่าวสาร">บันทึก</button>
              </form>
              <div class="muted small" style="margin-top:6px">
                ย้ายเข้ากลุ่ม 1 = ต้องมีสลิปหรือหลวงพี่รับรองก่อนอนุมัติ
                <?php if ($a['status'] === 'approved'): ?> · <b>อนุมัติแล้ว:</b> เลขคิว <?= queue_label($a['queue_no']) ?> คงเดิม แต่วันรับ/วิธีรับเปลี่ยนตามกลุ่มใหม่<?php endif; ?>
              </div>
              <?php else: ?><div class="muted small" style="margin-top:6px">เปลี่ยนไม่ได้ — สถานะ "<?= h(APP_STATUS[$a['status']] ?? $a['status']) ?>" (เรื่องจบแล้ว)</div><?php endif; ?>
            </details>

            <details class="more">
              <summary>ตั้ง PIN ใหม่ (ลืม PIN)</summary>
              <form method="post" action="/admin/action.php" style="margin-top:10px"><?= $hidden('reset_pin') ?>
                <div class="muted small" style="margin-bottom:8px">ระบบสุ่ม PIN 4 หลักใหม่ แสดงครั้งเดียว — โทรยืนยันตัวตนก่อนแจ้ง</div>
                <button class="btn-sm" data-confirm="ตั้ง PIN ใหม่ให้ <?= h(full_name($a)) ?>? PIN เดิมจะใช้ไม่ได้">สุ่ม PIN ใหม่</button>
              </form>
            </details>

            <details class="more">
              <summary>แก้ชื่อ / คำนำหน้า (พิมพ์ผิด)</summary>
              <form method="post" action="/admin/action.php" class="form-grid" style="margin-top:10px"><?= $hidden('edit_profile') ?>
                <label>คำนำหน้า<select class="ctl" name="prefix" required>
                  <?php foreach (NAME_PREFIX as $pk => $pl): ?><option value="<?= h($pk) ?>"<?= $a['name_prefix'] === $pk ? ' selected' : '' ?>><?= h($pl) ?></option><?php endforeach; ?>
                </select></label>
                <label>ชื่อ-นามสกุล<input class="ctl" type="text" name="name" required minlength="4" maxlength="120" value="<?= h($a['display_name']) ?>"></label>
                <label>ชื่อใน Facebook<input class="ctl" type="text" name="nickname" maxlength="120" value="<?= h($a['nickname'] ?? '') ?>"></label>
                <button class="btn-sm primary" data-confirm="บันทึกชื่อใหม่?">บันทึก</button>
              </form>
              <div class="muted small" style="margin-top:6px">คำนำหน้า พระ / สามเณร / แม่ชี = ยกเว้นข้อศีล · สมาชิกแก้ชื่อเองได้ที่ "ข้อมูลของฉัน" (ยกเว้นคำนำหน้า)</div>
            </details>

            <details class="more">
              <summary>สิทธิ์ Admin (ทีมงานหลังบ้าน)<?= $a['role'] === 'admin' ? ' · <span class="ok-text">เป็น Admin</span>' : '' ?></summary>
              <?php if ($a['role'] === 'admin'): ?>
                <?php if ((int)$a['user_id'] === uid()): ?>
                  <div class="muted small" style="margin-top:8px">นี่คือบัญชีของคุณเอง — ถอดสิทธิ์ตัวเองไม่ได้</div>
                <?php else: ?>
                <form method="post" action="/admin/action.php" style="margin-top:10px"><?= $hidden('unset_admin') ?>
                  <div class="muted small" style="margin-bottom:8px">ถอดแล้วจะเข้าหลังบ้านไม่ได้ ใช้แอปได้แบบสมาชิกปกติ</div>
                  <button class="btn-sm danger" data-confirm="ถอดสิทธิ์ Admin ของ <?= h(full_name($a)) ?>?">ถอด Admin</button>
                </form>
                <?php endif; ?>
              <?php else: ?>
                <form method="post" action="/admin/action.php" style="margin-top:10px"><?= $hidden('set_admin') ?>
                  <div class="muted small" style="margin-bottom:8px">Admin อนุมัติพระ ดูเบอร์โทร และแก้ข้อมูลทุกคนได้ — ตั้งเฉพาะทีมงานที่ไว้ใจ</div>
                  <button class="btn-sm primary" data-confirm="ตั้ง <?= h(full_name($a)) ?> เป็น Admin? จะเข้าหลังบ้านได้ทุกเมนู">ตั้งเป็น Admin</button>
                </form>
              <?php endif; ?>
            </details>

            <?php if ($a['role'] === 'admin'): $aoBlock = admin_only_block($a); ?>
            <details class="more" id="admin-only">
              <summary>ไม่ร่วมโครงการ · บัญชีผู้ดูแลอย่างเดียว</summary>
              <div class="muted small" style="margin:8px 0">สำหรับ Admin ที่ทำงานหลังบ้านอย่างเดียว ไม่ได้ปฏิบัติ (เช่น พระอาจารย์) · ลบใบสมัครออก จะ<b>ไม่ถูกนับในสถิติ</b>ทุกหน้า (ภาพรวม · สมาชิก · Export · Hermes) · เข้าระบบด้วยเบอร์และ PIN เดิม ใช้หลังบ้านได้ตามปกติ · ถ้าภายหลังจะร่วมโครงการ สมัครใหม่ได้</div>
              <?php if ($aoBlock === null): ?>
                <form method="post" action="/admin/action.php"><?= $hidden('admin_only') ?>
                  <button class="btn-sm danger" data-confirm="เปลี่ยน <?= h(full_name($a)) ?> เป็นบัญชีผู้ดูแลอย่างเดียว? ใบสมัครจะถูกลบ (ไม่มีบันทึกการปฏิบัติ) และไม่ถูกนับในสถิติอีก">เปลี่ยนเป็นบัญชีผู้ดูแลอย่างเดียว</button>
                </form>
              <?php else: ?>
                <div class="muted small">ทำไม่ได้: <?= h($aoBlock) ?></div>
              <?php endif; ?>
            </details>
            <?php endif; ?>

            <?php $isStaff = $a['role'] === 'staff'; $staffOn = $isStaff && (int)$a['staff_enabled'] === 1; ?>
            <details class="more" id="staff">
              <summary>ทีมงานวันรับพระ (Staff)<?= $a['role'] === 'admin' ? ' · <span class="muted">เป็น Admin</span>' : ($staffOn ? ' · <span class="ok-text">เป็นทีมงาน</span>' : ($isStaff ? ' · <span class="muted">ปิดสิทธิ์อยู่</span>' : '')) ?></summary>
              <?php if ($a['role'] === 'admin'): ?>
                <div class="muted small" style="margin-top:8px">Admin เข้าเช็กอิน / มอบพระได้อยู่แล้ว ไม่ต้องตั้ง</div>
              <?php elseif ($staffOn): ?>
                <form method="post" action="/admin/action.php" style="margin-top:10px"><?= $hidden('staff_off') ?>
                  <div class="muted small" style="margin-bottom:8px">เห็นเมนูเช็กอิน (ทางเข้า) และมอบพระ (ทางออก) · ปิดสิทธิ์หลังงานวันรับพระ — ใช้แอปแบบสมาชิกได้ตามเดิม</div>
                  <button class="btn-sm danger" data-confirm="ปิดสิทธิ์ทีมงานของ <?= h(full_name($a)) ?>?">ปิดสิทธิ์</button>
                </form>
              <?php elseif ($isStaff): ?>
                <form method="post" action="/admin/action.php" style="margin-top:10px"><?= $hidden('staff_on') ?>
                  <div class="muted small" style="margin-bottom:8px">ปิดสิทธิ์อยู่ — เปิดอีกครั้งแล้วจะเห็นเมนูเช็กอิน / มอบพระ (ใช้ PIN เดิม)</div>
                  <button class="btn-sm primary" data-confirm="เปิดสิทธิ์ทีมงานให้ <?= h(full_name($a)) ?> อีกครั้ง?">เปิดสิทธิ์อีกครั้ง</button>
                </form>
              <?php else: ?>
                <form method="post" action="/admin/action.php" style="margin-top:10px"><?= $hidden('set_staff') ?>
                  <div class="muted small" style="margin-bottom:8px">ช่วยงานวันรับพระ: เห็นแค่เมนูเช็กอิน (ทางเข้า) และมอบพระ (ทางออก) · ใช้ PIN เดิม · ยังบันทึกการปฏิบัติของตัวเองได้ตามเดิม</div>
                  <button class="btn-sm primary" data-confirm="ตั้ง <?= h(full_name($a)) ?> เป็นทีมงานวันรับพระ?">ตั้งเป็นทีมงานวันรับพระ</button>
                </form>
              <?php endif; ?>
              <div class="small" style="margin-top:8px"><a href="/admin/staff.php">ดูทีมงานทั้งหมด →</a></div>
            </details>

            <details class="more"<?= $a['admin_note'] && !in_array($a['status'], ['rejected', 'out_of_stock'], true) ? ' open' : '' ?>>
              <summary>หมายเหตุทีมงาน</summary>
              <form method="post" action="/admin/action.php" style="margin-top:10px; display:flex; flex-direction:column; gap:8px"><?= $hidden('admin_note') ?>
                <textarea name="note" class="ctl-area" style="min-height:70px" maxlength="500" aria-label="หมายเหตุ"><?= h($a['admin_note'] ?? '') ?></textarea>
                <div class="muted small">ถ้าบันทึก "ไม่ผ่าน" ช่องนี้จะถูกแทนด้วยเหตุผล</div>
                <button class="btn-sm">บันทึกหมายเหตุ</button>
              </form>
            </details>
          </div>
        </section>
      </div>
    </div>
<?php admin_foot();
