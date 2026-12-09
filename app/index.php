<?php
// หน้าแรก (สาธารณะ) — แบบ: design_handoff/screens/home.html
require __DIR__ . '/lib/core.php';
require __DIR__ . '/lib/layout.php';

$state  = registration_state();
$loggedIn = uid() && current_user();
$hasApp   = $loggedIn && my_application();
$pct      = $state['total'] > 0 ? round($state['remaining'] / $state['total'] * 100) : 0;

page_head('หน้าแรก');
?>
  <section class="hero">
    <div class="hero-brand">
      <img src="/assets/icon-192.png" alt="พระกริ่งมงคลธรรม" width="48" height="48">
      <div>
        <div class="hero-name">พระกริ่งมงคลธรรม</div>
        <div class="hero-org">กลุ่มศิษย์พระต้นธาตุ</div>
      </div>
      <?php if ($loggedIn): ?>
        <a href="/log.php" class="hero-login">บันทึกของฉัน</a>
      <?php else: ?>
        <a href="/auth.php" class="hero-login">เข้าสู่ระบบ</a>
      <?php endif; ?>
    </div>
    <div class="status-pill status-<?= h($state['code']) ?>">
      <span class="status-dot" aria-hidden="true"></span><?= h($state['label']) ?>
    </div>
    <h1 class="hero-title">ปฏิบัติครบ 3 ข้อ<br>รับพระกริ่งบูชา 1 องค์</h1>
  </section>

  <section class="stock-card" aria-label="จำนวนพระคงเหลือ">
    <div class="stock-top">
      <div class="stock-label">พระคงเหลือ</div>
      <div class="stock-time">อัปเดตล่าสุด <?= date('H:i') ?> น.</div>
    </div>
    <div class="stock-num">
      <div class="big-num"><?= number_format($state['remaining']) ?></div>
      <div class="stock-of">/ <?= number_format($state['total']) ?> องค์</div>
    </div>
    <div class="bar thin" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?= $pct ?>">
      <div style="width: <?= $pct ?>%"></div>
    </div>
    <div class="date-tiles">
      <div class="date-tile g1"><small>กลุ่ม 1 ศิษย์พระต้นธาตุ</small><b><?= h(thai_date_range(setting('pickup_start_g1'), setting('pickup_end_g1'))) ?></b></div>
      <div class="date-tile g2"><small>กลุ่ม 2 ผู้มาใหม่</small><b><?= setting('pickup_start_g2') ? h(thai_date_short(setting('pickup_start_g2'))) : 'รอประกาศ' ?></b></div>
    </div>
  </section>

  <?php
  // คลิปหน้าแรก: อัปโหลด video/home.mp4 (+ ภาพปก video/home.jpg ถ้ามี) แล้วขึ้นเอง — ไม่มีไฟล์ = ไม่แสดง
  $vid = __DIR__ . '/video/home.mp4';
  if (is_file($vid)):
      $poster = __DIR__ . '/video/home.jpg';
  ?>
  <section class="video-card" aria-label="คลิปแนะนำ">
    <h2 class="h-section">คลิปแนะนำ</h2>
    <video controls playsinline preload="<?= is_file($poster) ? 'none' : 'metadata' ?>"
      <?= is_file($poster) ? 'poster="/video/home.jpg?v=' . filemtime($poster) . '"' : '' ?>>
      <source src="/video/home.mp4?v=<?= filemtime($vid) ?>" type="video/mp4">
    </video>
  </section>
  <?php endif; ?>

  <section class="cond-list">
    <h2 class="h-section">เงื่อนไข 3 ข้อ</h2>
    <div class="cond">
      <div class="icon-box tint-gold"><?= icon('heart', 24, '#A16207') ?></div>
      <div><b>1. ทาน รวม <?= REQ_DONATION_BAHT ?> บาท</b><span>ทำบุญวัดไหนก็ได้</span></div>
    </div>
    <div class="cond">
      <div class="icon-box tint-blue"><?= icon('shield-check', 24, '#1F4FD1') ?></div>
      <div><b>2. ศีล 30 วัน</b><span>รักษาศีลทุกวัน ศีล 8 อย่างน้อย <?= REQ_SILA8_DAYS ?> วัน · พระภิกษุ/สามเณร/แม่ชี ยกเว้นข้อศีล แต่บันทึกทาน หรือ ภาวนา ทุกวันให้ครบ <?= REQ_DAYS ?> วัน</span></div>
    </div>
    <div class="cond">
      <div class="icon-box tint-green"><?= icon('clock', 24, '#15803D') ?></div>
      <div><b>3. ภาวนา รวม <?= REQ_MEDITATION_MIN / 60 ?> ชั่วโมง</b><span>นั่งสมาธิ ครั้งละอย่างน้อย <?= MIN_MEDITATION_SESSION ?> นาที</span></div>
    </div>
  </section>

  <div class="action-bar">
    <?php if ($hasApp): ?>
      <a href="/log.php" class="btn btn-primary">ไปหน้าบันทึกวันนี้</a>
    <?php elseif ($state['can_register']): ?>
      <?php if ($state['code'] === 'near'): ?>
        <?php notice(['type' => 'warn', 'msg' => '<b>ใกล้เต็ม</b> — สมัครได้ แต่อาจไม่ได้รับพระ']); ?>
      <?php endif; ?>
      <a href="/register.php" class="btn btn-primary">สมัครรับพระ</a>
    <?php else: ?>
      <button type="button" class="btn btn-primary" disabled><?= h($state['label']) ?></button>
      <?php if (!$loggedIn): ?><a href="/auth.php" class="link-center">สมัครไว้แล้ว? เข้าสู่ระบบเพื่อบันทึกต่อ</a><?php endif; ?>
    <?php endif; ?>
    <a href="/rules.php" class="link-center">อ่านกติกาฉบับเต็ม + ดูคลิปอธิบาย</a>
  </div>
<?php page_foot();
