<?php
// บัตรคิว — Phase 3 (ตอนนี้แสดงสถานะใบสมัครแทน) · แบบเต็ม: design_handoff/screens/ticket.html
require __DIR__ . '/lib/core.php';
require __DIR__ . '/lib/layout.php';

$app = application_required();
$me  = current_user();

page_head('บัตรคิว');
?>
  <header class="page-head">
    <div class="page-sub"><?= h(GROUP_LABEL[$app['group_code']] ?? '') ?></div>
    <h1 class="page-title">บัตรคิว</h1>
  </header>
  <div class="page-pad">
    <div class="card">
      <div class="card-head"><?= icon('ticket', 22, '#1F4FD1') ?><div class="card-title"><?= h($me['display_name']) ?></div></div>
      <div class="metric-top"><span>สถานะ</span><b><?= h(APP_STATUS[$app['status']] ?? $app['status']) ?></b></div>
      <?php if ($app['queue_no']): ?>
        <div class="metric-top"><span>เลขคิว</span><b class="big-num" style="font-size:30px"><?= (int)$app['queue_no'] ?></b></div>
      <?php else: ?>
        <p class="muted" style="margin:0">บัตรคิวจะแสดงที่นี่เมื่อปฏิบัติครบ และทีมงานอนุมัติแล้ว
          (เลขคิว · QR Code · วันนัดรับ หรือเลขพัสดุ)</p>
      <?php endif; ?>
    </div>
  </div>
<?php bottom_nav('ticket'); page_foot();
