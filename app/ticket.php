<?php
// บัตรคิว — Phase 2: สถานะ + เลขคิว · Phase 3 จะเพิ่ม QR + วัน/รอบนัดรับ (แบบเต็ม: design_handoff/screens/ticket.html)
require __DIR__ . '/lib/core.php';
require __DIR__ . '/lib/layout.php';

$app = application_required();
$me  = current_user();
$s   = $app['status'];
$isPickup = $app['group_code'][2] === '1';

page_head('บัตรคิว');
?>
  <header class="page-head">
    <div class="page-sub"><?= h(GROUP_LABEL[$app['group_code']] ?? '') ?></div>
    <h1 class="page-title">บัตรคิว</h1>
  </header>
  <div class="page-pad">
    <?php notice(flash()); ?>

<?php if (in_array($s, ['approved', 'received', 'shipped'], true) && $app['queue_no']): ?>
    <section class="card queue-hero" aria-label="เลขคิว">
      <div class="q-label">เลขคิวรับพระ</div>
      <div class="q-num"><?= (int)$app['queue_no'] ?></div>
      <div class="q-name"><?= h(full_name($me)) ?></div>
      <span class="badge" style="background:var(--navy-3); color:#fff"><?= h(APP_STATUS[$s]) ?></span>
    </section>
    <div class="card" style="gap:4px">
      <div class="kv"><span>เบอร์โทร</span><b><?= h(format_phone($me['phone'])) ?></b></div>
      <div class="kv"><span>วิธีรับ</span><b><?= $isPickup ? 'รับกับมือพระอาจารย์ที่วัด' : 'จัดส่งทางไปรษณีย์' ?></b></div>
      <div class="kv"><span>อนุมัติเมื่อ</span><b><?= h(thai_date_short(substr((string)$app['approved_at'], 0, 10))) ?></b></div>
    </div>
    <?php if ($s === 'approved') notice(['type' => 'info', 'msg' => $isPickup
        ? 'วันและรอบนัดรับ ทีมงานจะเปิดให้เลือกเร็วๆ นี้ ติดตามที่เมนู <a href="/news.php">ข่าวสาร</a> · <b>รับแทนกันไม่ได้</b> ต้องมารับด้วยตัวเอง (เช็กชื่อ + เบอร์โทร)'
        : 'ทีมงานจะแจ้งขั้นตอนกรอกที่อยู่จัดส่ง ติดตามที่เมนู <a href="/news.php">ข่าวสาร</a>']); ?>

<?php elseif ($s === 'pending_review'): ?>
    <div class="card">
      <div class="card-head"><?= icon('clock', 24, '#A16207') ?><div class="card-title">ส่งขอรับพระแล้ว · รอทีมงานตรวจ</div></div>
      <p class="muted" style="margin:0">ส่งเมื่อ <?= h(thai_date_short(substr((string)$app['submitted_at'], 0, 10))) ?>
        · เมื่ออนุมัติแล้ว เลขคิวจะแสดงที่นี่ และมีแจ้งเตือนที่เมนูข่าวสาร</p>
    </div>

<?php elseif ($s === 'rejected'): ?>
    <div class="card">
      <div class="card-head"><?= icon('alert', 24, '#B91C1C') ?><div class="card-title">ใบขอรับพระยังไม่ผ่าน</div></div>
      <?php if ($app['admin_note']): ?><p style="margin:0">เหตุผล: <?= h($app['admin_note']) ?></p><?php endif; ?>
      <p class="muted" style="margin:0">สอบถามทีมงานในกลุ่ม Facebook<?php if ($fb = setting('facebook_group_url')): ?> — <a href="<?= h($fb) ?>" target="_blank" rel="noopener">เปิดกลุ่ม</a><?php endif; ?></p>
    </div>

<?php elseif ($s === 'out_of_stock'): ?>
    <div class="card">
      <div class="card-head"><?= icon('heart', 24, '#A16207') ?><div class="card-title">องค์พระหมดแล้ว</div></div>
      <p style="margin:0"><?= h(setting('teacher_message', '')) ?></p>
    </div>

<?php else: ?>
    <div class="card">
      <div class="card-head"><?= icon('ticket', 22, '#1F4FD1') ?><div class="card-title"><?= h(full_name($me)) ?></div></div>
      <div class="metric-top"><span>สถานะ</span><b><?= h(APP_STATUS[$s] ?? $s) ?></b></div>
      <p class="muted" style="margin:0">บัตรคิวจะแสดงที่นี่เมื่อปฏิบัติครบ กด "ส่งขอรับพระ" และทีมงานอนุมัติแล้ว
        (เลขคิว · วันนัดรับ หรือเลขพัสดุ)</p>
      <?php if ($s === 'completed'): ?><a href="/progress.php" class="btn btn-primary">ไปส่งขอรับพระ</a><?php endif; ?>
    </div>
<?php endif; ?>
  </div>
<?php bottom_nav('ticket'); page_foot();
