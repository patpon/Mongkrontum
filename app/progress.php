<?php
// ความคืบหน้า — แบบ: design_handoff/screens/progress.html
require __DIR__ . '/lib/core.php';
require __DIR__ . '/lib/layout.php';
require __DIR__ . '/lib/progress.php';
require __DIR__ . '/lib/messages.php';

$app = recheck_completion(ensure_start_date(application_required()));   // เกณฑ์ใหม่ 9 ธ.ค. 69
$p   = calc_progress($app);
if (!empty($p['just_completed'])) {   // เพิ่งครบตอนเปิดหน้านี้ → โหลดใบสมัครใหม่
    $st = db()->prepare('SELECT * FROM applications WHERE id=?');
    $st->execute([$app['id']]);
    $app = $st->fetch();
}

// ── ส่งขอรับพระ (Phase 2): ครบ 3 ข้อแล้ว → รอทีมงานตรวจ ──────────
$submitOpen = setting('submit_open', '1') === '1';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'submit') {
    csrf_check();
    if (!$submitOpen) {
        flash('ยังไม่เปิดให้ส่งขอรับพระ ทีมงานจะประกาศในเมนูข่าวสาร', 'warn');
    } elseif (empty($_POST['truth'])) {
        flash('กรุณาติ๊กยืนยันว่าปฏิบัติครบตามจริงก่อนกดส่ง', 'error');
    } elseif ($app['status'] !== 'completed' || !$p['all']) {
        flash('ส่งขอรับพระได้เมื่อปฏิบัติครบทุกข้อ', 'error');
    } else {
        db()->prepare("UPDATE applications SET status='pending_review', submitted_at=NOW() WHERE id=? AND status='completed'")
            ->execute([$app['id']]);
        notify((int)$app['user_id'], 'info', 'ได้รับคำขอรับพระของท่านแล้ว ทีมงานกำลังตรวจ — ผลจะแจ้งที่เมนูข่าวสาร และบัตรคิว');
        flash('<b>ส่งขอรับพระแล้ว</b> อนุโมทนาบุญ — ทีมงานจะตรวจและแจ้งผลที่เมนู "ข่าวสาร"', 'ok');
        redirect('/ticket.php');
    }
    redirect('/progress.php');
}

// กลุ่ม 1 ยังไม่มีสลิป/ยังไม่ได้รับรอง → เตือนก่อนส่ง (ทีมงานอนุมัติไม่ได้จนกว่าจะมี)
$needSlip = false;
if ($app['group_code'][0] === '1' && !$app['verify_method']) {
    $st = db()->prepare('SELECT COUNT(*) FROM evidence WHERE application_id=?');
    $st->execute([$app['id']]);
    $needSlip = (int)$st->fetchColumn() === 0;
}

// วันเริ่มรับพระของกลุ่มตัวเอง → ต้องครบก่อน 1 วัน (กลุ่ม 2 ว่าง = รอพระอาจารย์ประกาศ)
$isG1        = $app['group_code'][0] === '1';
$pickupDate  = setting($isG1 ? 'pickup_start_g1' : 'pickup_start_g2', '');
$deadline    = $pickupDate ? date('Y-m-d', strtotime($pickupDate . ' -1 day')) : null;

page_head('ความคืบหน้า');
?>
  <header class="page-head">
    <div class="page-sub">
      <?= $p['started'] ? 'เริ่มปฏิบัติ ' . h(thai_date_short($app['start_date'])) : h(GROUP_LABEL[$app['group_code']] ?? '') ?>
    </div>
    <h1 class="page-title">ความคืบหน้า</h1>
  </header>

  <div class="page-pad" style="padding-bottom:16px">
    <?php notice(flash()); ?>

<?php if (!$p['started']): ?>
    <div class="card">
      <div class="card-head"><?= icon('info', 22, '#1F4FD1') ?><div class="card-title">ยังไม่มีวันเริ่มปฏิบัติ</div></div>
      <p class="muted" style="margin:0">ระบบนับ ทาน ศีล ภาวนา ตั้งแต่วันที่สมัคร — ไปหน้าบันทึกเพื่อเริ่มบันทึก</p>
      <a href="/log.php" class="btn btn-primary">ไปหน้าบันทึก</a>
    </div>
<?php else:
    $danaLeft = max(0, REQ_DONATION_BAHT - $p['dana']);
    $medLeft  = max(0, REQ_MEDITATION_MIN - $p['med_min']);
    $days     = $p['all'] && $app['days_used'] ? (int)$app['days_used'] : $p['days_elapsed'];
?>
    <section class="summary-card" aria-label="สรุป">
      <div class="ring" style="--p: <?= $p['pct'] ?>" role="img" aria-label="ความคืบหน้ารวม <?= $p['pct'] ?> เปอร์เซ็นต์">
        <div<?= $p['pct'] >= 100 ? ' style="font-size:18px"' : '' ?>><?= $p['pct'] ?>%</div>
      </div>
      <div style="display:flex; flex-direction:column; gap:4px">
        <div class="lbl"><?= $p['all'] ? 'ปฏิบัติครบใน' : 'ปฏิบัติมาแล้ว' ?></div>
        <div class="val"><?= $days ?> วัน</div>
        <div class="sub"><?= $p['all'] ? 'ครบทั้ง ' . $p['total'] . ' ข้อแล้ว อนุโมทนาบุญ' : 'ครบ ' . $p['done'] . ' ใน ' . $p['total'] . ' ข้อ · ทำต่อได้จนครบ' ?></div>
      </div>
    </section>

    <!-- 1. ทาน -->
    <section class="card metric">
      <div class="metric-top">
        <b>1. ทาน</b>
        <?php if ($p['dana_ok']): ?><span class="badge badge-green">ครบแล้ว</span>
        <?php else: ?><span>เหลือ <?= number_format($danaLeft) ?> บาท</span><?php endif; ?>
      </div>
      <div class="metric-val"><div class="big-num"><?= number_format($p['dana']) ?> ฿</div><span>จาก <?= REQ_DONATION_BAHT ?> บาท</span></div>
      <div class="bar gold"><div style="width: <?= min(100, round($p['dana'] / REQ_DONATION_BAHT * 100)) ?>%"></div></div>
    </section>

    <!-- 2. ศีล 30 วัน (ศีล 8 ≥ 3 วัน) · พระ/สามเณร/แม่ชี = บันทึกทาน หรือ ภาวนา ทุกวันให้ครบ 30 วัน (9 ธ.ค. 69) -->
    <section class="card metric">
      <div class="metric-top">
        <b>2. <?= $p['sila_exempt'] ? 'บันทึกทุกวัน' : 'ศีล' ?></b>
        <?php if ($p['sila_ok']): ?><span class="badge badge-green">ครบแล้ว</span>
        <?php elseif ($p['sila_exempt']): ?><span>เหลือ <?= $p['sila_req'] - $p['sila_days'] ?> วัน</span>
        <?php else: ?><span>ศีล 5: <?= $p['sila5'] ?> วัน · ศีล 8: <?= $p['sila8'] ?> วัน</span><?php endif; ?>
      </div>
      <div class="metric-val"><div class="big-num"><?= $p['sila_days'] ?> วัน</div><span>จาก <?= $p['sila_req'] ?> วัน</span></div>
      <div class="bar"><div style="width: <?= round($p['sila_days'] / $p['sila_req'] * 100) ?>%"></div></div>
      <?php if ($p['sila_exempt']): ?>
        <div class="muted small">ข้อศีลได้รับการยกเว้น (ท่านถือศีล <?= $p['sila_exempt'] ?> อยู่แล้ว) · นับวันที่มีทาน หรือ ภาวนา <?= MIN_MEDITATION_SESSION ?> นาทีขึ้นไป</div>
        <a class="small" href="#logcal"><?= icon('calendar', 16) ?> ดูปฏิทินวันที่นับแล้ว</a>
      <?php elseif (!$p['sila_ok']): ?>
        <div class="muted small">รักษาศีลทุกวัน · ศีล 8 อย่างน้อย <?= REQ_SILA8_DAYS ?> วัน (มากกว่าก็ได้)<?= $p['sila8'] < REQ_SILA8_DAYS ? ' — ศีล 8 อีก ' . (REQ_SILA8_DAYS - $p['sila8']) . ' วัน' : '' ?></div>
      <?php endif; ?>
    </section>

    <!-- 3. ภาวนา -->
    <section class="card metric">
      <div class="metric-top">
        <b>3. ภาวนา</b>
        <?php if ($p['med_ok']): ?><span class="badge badge-green">ครบแล้ว</span>
        <?php else: ?><span>เหลือ <?= fmt_hours($medLeft) ?> ชม.</span><?php endif; ?>
      </div>
      <div class="metric-val"><div class="big-num"><?= fmt_hours($p['med_min']) ?> ชม.</div><span>จาก <?= REQ_MEDITATION_MIN / 60 ?> ชั่วโมง</span></div>
      <div class="bar green"><div style="width: <?= min(100, round($p['med_min'] / REQ_MEDITATION_MIN * 100)) ?>%"></div></div>
      <?php if ($p['med_short_min'] > 0): ?>
        <div class="muted small">ไม่นับ <?= number_format($p['med_short_min']) ?> นาที (วันที่นั่งต่ำกว่า <?= MIN_MEDITATION_SESSION ?> นาที)</div>
      <?php endif; ?>
    </section>

    <?php if ($p['sila_exempt']):   // นักบวช: ปฏิทินวันบันทึก (10 ธ.ค. 69) — เห็นวันที่นับแล้ว / วันที่ขาด
        $counted  = log_day_dates((int)$app['user_id'], $app['start_date'], today());
        $calCanLog = can_log($app);
        $editFrom = loggable_range($app)[0];
        $missed   = $p['days_elapsed'] - count($counted) - (isset($counted[today()]) ? 0 : 1);   // วันนี้ยังไม่จบวัน ไม่นับเป็นขาด
    ?>
    <section class="card metric" id="logcal" aria-labelledby="t-logcal">
      <div class="metric-top">
        <b id="t-logcal">ปฏิทินวันบันทึก</b>
        <span>นับแล้ว <?= count($counted) ?> วัน<?= $missed > 0 ? ' · ขาด ' . $missed . ' วัน' : '' ?></span>
      </div>
      <div class="lcal-legend">
        <span><i class="ok"></i>นับแล้ว</span>
        <span><i class="miss"></i>ยังไม่นับ</span>
        <span><i class="today"></i>วันนี้</span>
      </div>
      <div class="lcal"><?= log_day_calendar($app, $counted, $calCanLog, $editFrom) ?></div>
      <?php if ($calCanLog): ?>
        <div class="muted small">แตะวันที่เพื่อบันทึก · ย้อนหลังได้ถึง <b><?= h(thai_date_short($editFrom)) ?></b> (ไม่เกิน <?= setting_int('backdate_limit_days', 3) ?> วัน)</div>
      <?php endif; ?>
    </section>
    <?php endif; ?>

    <?php if ($p['all'] && $app['status'] === 'completed'): ?>
      <?php notice(['type' => 'ok', 'msg' => 'ครบเงื่อนไขเมื่อ <b>' . h(thai_date_short(substr((string)$app['completed_at'], 0, 10))) . '</b>']); ?>
      <?php if (!$submitOpen): ?>
        <?php notice(['type' => 'info', 'msg' => 'ขั้นตอนถัดไป "ส่งขอรับพระ" จะเปิดให้ใช้เร็วๆ นี้ ทีมงานจะประกาศในเมนูข่าวสาร']); ?>
      <?php else: ?>
        <form method="post" class="card start-card">
          <?= csrf_field() ?><input type="hidden" name="action" value="submit">
          <div class="card-head"><?= icon('shield-check', 24, '#F5C451') ?><div class="card-title">ส่งขอรับพระ</div></div>
          <p>ส่งให้ทีมงานตรวจ เมื่ออนุมัติแล้วจะได้ <b>เลขคิว</b> ที่เมนูบัตรคิว · <?= setting('continue_log_after_approval', '1') === '1' ? 'ส่งแล้วแก้บันทึกเดิมไม่ได้ · บันทึกวันต่อไปได้ (ไม่มีผลกับคิว)' : 'ส่งแล้วบันทึกเพิ่มไม่ได้' ?></p>
          <?php if ($needSlip): ?>
            <div class="warn-line">กลุ่ม 1: ยังไม่ได้แนบสลิป — <a href="/register.php?step=2">แนบสลิปก่อน</a> ไม่งั้นทีมงานอนุมัติไม่ได้</div>
          <?php endif; ?>
          <label class="check-row" for="truth" style="color:#fff">
            <input id="truth" name="truth" type="checkbox" value="1" required>
            <span>ข้าพเจ้าปฏิบัติ ทาน ศีล ภาวนา ครบตามจริง ด้วยสัจจะ</span>
          </label>
          <button type="submit" class="btn btn-primary" style="background:var(--gold-ring); color:var(--gold-ink)">ส่งขอรับพระ</button>
        </form>
      <?php endif; ?>
    <?php elseif ($p['all']): ?>
      <?php notice(['type' => 'info', 'msg' => 'สถานะ: <b>' . h(APP_STATUS[$app['status']] ?? $app['status']) . '</b> — <a href="/ticket.php">ดูบัตรคิว</a>']); ?>
    <?php elseif ($deadline && today() <= $deadline): ?>
      <div class="notice notice-warn">
        <?= icon('calendar', 22, '#7C4A03') ?>
        <div>อยากทันรับวันแรก <b><?= h(thai_date_short($pickupDate)) ?></b> ต้องครบภายใน <b><?= h(thai_date_short($deadline)) ?></b></div>
      </div>
    <?php endif; ?>
    <?php if (!$isG1 && !$pickupDate) notice(['type' => 'info', 'msg' =>
        'กลุ่ม 2 จะได้รับองค์พระ <b>เมื่อมียอดคงเหลือจากกลุ่ม 1</b> — วันและเวลารับ พระอาจารย์จะประกาศอีกครั้ง']); ?>
<?php endif; ?>

    <?php if (!empty($p['all'])): ?>
      <a href="/certificate.php" class="btn btn-primary" style="margin-top:8px; background:var(--navy)"><?= icon('shield-check', 22) ?> ใบบันทึกความภาคภูมิใจ (A4)</a>
    <?php endif; ?>
    <?php if ($p['started']): ?>
      <a href="/report.php" class="btn btn-outline" style="margin-top:8px"><?= icon('file', 22) ?> พิมพ์รายงานผลการปฏิบัติ (A4)</a>
    <?php endif; ?>
    <?php if ($p['started'] && in_array($app['status'], ['practicing', 'completed'], true)): ?>
      <a href="/log.php#recent" class="link-center"><?= icon('edit', 18) ?> แก้ไขบันทึกย้อนหลัง (ได้ <?= setting_int('backdate_limit_days', 3) ?> วัน)</a>
    <?php elseif ($p['started'] && can_log($app)): ?>
      <a href="/log.php" class="link-center"><?= icon('edit', 18) ?> บันทึกต่อเนื่อง · ไม่มีผลกับเลขคิว</a>
    <?php endif; ?>
    <?php $msgUnread = msg_unread_for_member(uid()); ?>
    <?php if ($msgUnread): ?>
      <a href="/messages.php#latest" class="link-center"><?= icon('message', 18) ?> ทีมงานตอบข้อความแล้ว · เปิดอ่าน <span class="badge badge-red">ใหม่ <?= $msgUnread ?></span></a>
    <?php else: ?>
      <a href="/messages.php" class="link-center"><?= icon('message', 18) ?> ข้อความถึงทีมงาน · ส่ง / อ่านคำตอบ</a>
    <?php endif; ?>
    <a href="/profile.php" class="link-center"><?= icon('users', 18) ?> ข้อมูลของฉัน · แก้ชื่อ / Facebook / LINE / จังหวัด</a>
    <?php if ((current_user()['role'] ?? '') === 'admin'): ?>
      <a href="/admin/" class="link-center"><?= icon('settings', 18) ?> หลังบ้าน (ทีมงาน)</a>
    <?php elseif (is_active_staff()): ?>
      <a href="/admin/checkin.php" class="link-center"><?= icon('check', 18) ?> ทีมงานวันรับพระ · เช็กอิน / มอบพระ</a>
    <?php endif; ?>
    <form method="post" action="/auth.php" style="text-align:center; margin-top:8px">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="logout">
      <button type="submit" class="link-plain"><?= icon('logout', 18) ?>ออกจากระบบ</button>
    </form>
  </div>

<?php bottom_nav('progress'); page_foot();
