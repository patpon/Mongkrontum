<?php
// ความคืบหน้า — แบบ: design_handoff/screens/progress.html
require __DIR__ . '/lib/core.php';
require __DIR__ . '/lib/layout.php';
require __DIR__ . '/lib/progress.php';

$app = ensure_start_date(application_required());
$p   = calc_progress($app);
if (!empty($p['just_completed'])) {   // เพิ่งครบตอนเปิดหน้านี้ → โหลดใบสมัครใหม่
    $st = db()->prepare('SELECT * FROM applications WHERE id=?');
    $st->execute([$app['id']]);
    $app = $st->fetch();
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
      <p class="muted" style="margin:0">ระบบนับศีล ทาน สมาธิ ตั้งแต่วันที่สมัคร — ไปหน้าบันทึกเพื่อเริ่มบันทึก</p>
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
        <div class="sub"><?= $p['all'] ? 'ครบทั้ง 3 ข้อแล้ว อนุโมทนาบุญ' : 'ครบ ' . $p['done'] . ' ใน 3 ข้อ · ทำต่อได้จนครบ' ?></div>
      </div>
    </section>

    <!-- ศีล -->
    <section class="card metric">
      <div class="metric-top">
        <b>ศีล</b>
        <?php if ($p['sila_ok']): ?><span class="badge badge-green">ครบแล้ว</span>
        <?php else: ?><span>ศีล 5: <?= min($p['sila5_eff'], REQ_SILA5_DAYS) ?>/<?= REQ_SILA5_DAYS ?> · ศีล 8: <?= min($p['sila8'], REQ_SILA8_DAYS) ?>/<?= REQ_SILA8_DAYS ?></span><?php endif; ?>
      </div>
      <div class="metric-val"><div class="big-num"><?= $p['sila_days'] ?> วัน</div><span>จาก <?= $p['sila_req'] ?> วัน</span></div>
      <div class="bar"><div style="width: <?= round($p['sila_days'] / $p['sila_req'] * 100) ?>%"></div></div>
    </section>

    <!-- ทาน -->
    <section class="card metric">
      <div class="metric-top">
        <b>ทาน</b>
        <?php if ($p['dana_ok']): ?><span class="badge badge-green">ครบแล้ว</span>
        <?php else: ?><span>เหลือ <?= number_format($danaLeft) ?> บาท</span><?php endif; ?>
      </div>
      <div class="metric-val"><div class="big-num"><?= number_format($p['dana']) ?> ฿</div><span>จาก <?= REQ_DONATION_BAHT ?> บาท</span></div>
      <div class="bar gold"><div style="width: <?= min(100, round($p['dana'] / REQ_DONATION_BAHT * 100)) ?>%"></div></div>
    </section>

    <!-- สมาธิ -->
    <section class="card metric">
      <div class="metric-top">
        <b>สมาธิ</b>
        <?php if ($p['med_ok']): ?><span class="badge badge-green">ครบแล้ว</span>
        <?php else: ?><span>เหลือ <?= fmt_hours($medLeft) ?> ชม.</span><?php endif; ?>
      </div>
      <div class="metric-val"><div class="big-num"><?= fmt_hours($p['med_min']) ?> ชม.</div><span>จาก <?= REQ_MEDITATION_MIN / 60 ?> ชั่วโมง</span></div>
      <div class="bar green"><div style="width: <?= min(100, round($p['med_min'] / REQ_MEDITATION_MIN * 100)) ?>%"></div></div>
      <?php if ($p['med_short_min'] > 0): ?>
        <div class="muted small">ไม่นับ <?= number_format($p['med_short_min']) ?> นาที (วันที่นั่งต่ำกว่า <?= MIN_MEDITATION_SESSION ?> นาที)</div>
      <?php endif; ?>
    </section>

    <?php if ($p['all']): ?>
      <?php notice(['type' => 'ok', 'msg' => 'ครบเงื่อนไขเมื่อ <b>' . h(thai_date_short(substr((string)$app['completed_at'], 0, 10))) . '</b>'
            . ' · ขั้นตอนถัดไป "ส่งขอรับพระ" จะเปิดให้ใช้เร็วๆ นี้ ทีมงานจะประกาศในกลุ่ม']); ?>
    <?php elseif ($deadline && today() <= $deadline): ?>
      <div class="notice notice-warn">
        <?= icon('calendar', 22, '#7C4A03') ?>
        <div>อยากทันรับวันแรก <b><?= h(thai_date_short($pickupDate)) ?></b> ต้องครบภายใน <b><?= h(thai_date_short($deadline)) ?></b></div>
      </div>
    <?php endif; ?>
    <?php if (!$isG1 && !$pickupDate) notice(['type' => 'info', 'msg' =>
        'กลุ่ม 2 จะได้รับองค์พระ <b>เมื่อมียอดคงเหลือจากกลุ่ม 1</b> — วันและเวลารับ พระอาจารย์จะประกาศอีกครั้ง']); ?>
<?php endif; ?>

    <form method="post" action="/auth.php" style="text-align:center; margin-top:8px">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="logout">
      <button type="submit" class="link-plain"><?= icon('logout', 18) ?>ออกจากระบบ</button>
    </form>
  </div>

<?php bottom_nav('progress'); page_foot();
