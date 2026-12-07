<?php
// บัตรคิว — เลขคิว + วัน/รอบนัดรับ + QR (รับที่วัด) หรือ ที่อยู่/เลขพัสดุ (จัดส่ง) · แบบเต็ม: design_handoff/screens/ticket.html
require __DIR__ . '/lib/core.php';
require __DIR__ . '/lib/layout.php';
require __DIR__ . '/lib/pickup.php';

$app = application_required();
$me  = current_user();
$s   = $app['status'];
$isPickup = is_pickup_group($app['group_code']);
$feeD = load_delivery((int)$app['id']);   // ค่าจัดส่ง (lib/shipfee.php) — ใช้ทั้งกล่องชำระ และกล่องคืนเงิน

/** สีป้ายสถานะค่าส่ง */
$feeBadge = fn(string $fs) => '<span class="badge ' . ['unpaid' => 'badge-gold', 'pending' => 'badge-blue', 'paid' => 'badge-green',
    'rejected' => 'badge-red', 'waived' => 'badge-green'][$fs] . '">' . h(FEE_STATUS[$fs]) . '</span>';

page_head('บัตรคิว');
?>
  <header class="page-head">
    <div class="page-sub"><?= h(GROUP_LABEL[$app['group_code']] ?? '') ?></div>
    <h1 class="page-title">บัตรคิว</h1>
  </header>
  <div class="page-pad">
    <?php notice(flash()); ?>

<?php if (in_array($s, ['approved', 'received', 'shipped'], true) && $app['queue_no']):
    $state = member_booking_state($app);
    $slot  = $isPickup ? load_slot((int)$app['pickup_slot_id']) : null;
    $deliv = $isPickup ? null : load_delivery((int)$app['id']); ?>
    <section class="card queue-hero" aria-label="เลขคิว">
      <div class="q-label">เลขคิวรับพระ</div>
      <div class="q-num"><?= queue_label($app['queue_no']) ?></div>
      <div class="q-name"><?= h(full_name($me)) ?></div>
      <span class="badge" style="background:var(--navy-3); color:#fff"><?= h(APP_STATUS[$s]) ?></span>
    </section>

  <?php if ($s === 'received'): ?>
    <div class="card">
      <div class="card-head"><?= icon('check', 24, '#15803D') ?><div class="card-title">รับพระเรียบร้อยแล้ว</div></div>
      <p style="margin:0">อนุโมทนาบุญ · รับเมื่อ <?= h(thai_date_short(substr((string)$app['received_at'], 0, 10))) ?></p>
      <?php if ($app['amulet_no']): ?><div class="kv"><span>โค้ดองค์พระของท่าน</span><b class="amulet-code" style="font-size:22px"><?= amulet_label($app['amulet_no']) ?></b></div>
        <a class="btn btn-outline" href="/v.php?c=<?= amulet_label($app['amulet_no']) ?>"><?= icon('shield-check', 22) ?>ใบรับรององค์พระ · บันทึก PDF</a><?php endif; ?>
      <a class="btn btn-outline" href="/certificate.php"><?= icon('file', 22) ?>ใบบันทึกความภาคภูมิใจ · บันทึก PDF</a>
    </div>

  <?php elseif ($s === 'shipped'): ?>
    <div class="card" style="gap:4px">
      <div class="card-head"><?= icon('send', 24, '#15803D') ?><div class="card-title">จัดส่งแล้ว</div></div>
      <?php if ($app['amulet_no']): ?><div class="kv"><span>โค้ดองค์พระของท่าน</span><b class="amulet-code" style="font-size:22px"><?= amulet_label($app['amulet_no']) ?></b></div><?php endif; ?>
      <?php if ($app['amulet_no']): ?><a class="btn btn-outline" style="margin:6px 0" href="/v.php?c=<?= amulet_label($app['amulet_no']) ?>"><?= icon('shield-check', 22) ?>ใบรับรององค์พระ · บันทึก PDF</a><?php endif; ?>
      <a class="btn btn-outline" style="margin:0 0 6px" href="/certificate.php"><?= icon('file', 22) ?>ใบบันทึกความภาคภูมิใจ · บันทึก PDF</a>
      <div class="kv"><span>เลขพัสดุ</span><b class="tracking"><?= h($deliv['tracking_no'] ?? '-') ?></b></div>
      <?php if (!empty($deliv['carrier'])): ?><div class="kv"><span>ขนส่ง</span><b><?= h($deliv['carrier']) ?></b></div><?php endif; ?>
      <div class="kv"><span>ส่งเมื่อ</span><b><?= h(thai_date_short(substr((string)($deliv['shipped_at'] ?? $app['received_at']), 0, 10))) ?></b></div>
    </div>

  <?php elseif ($isPickup && $slot): ?>
    <div class="card appt">
      <div class="card-head"><?= icon('calendar', 24, '#1F4FD1') ?><div class="card-title">นัดรับพระที่วัด</div></div>
      <b class="appt-date"><?= h(thai_date_long($slot['slot_date'])) ?></b>
      <div class="appt-round"><?= h(round_text($slot)) ?></div>
      <?php if ($state['ok'] && slot_changeable($slot)): ?><a href="/pickup.php" class="btn btn-outline">เปลี่ยนวัน/รอบ</a><?php endif; ?>
    </div>
    <div class="card qr-card">
      <div id="qr" class="qr-box" data-url="<?= h(checkin_url(ensure_qr_token($app))) ?>" role="img" aria-label="QR Code บัตรคิว"></div>
      <b>แสดง QR นี้ให้ทีมงานในวันรับพระ</b>
      <small class="muted">รับแทนกันไม่ได้ ต้องมารับด้วยตัวเอง · ไม่มีมือถือ แจ้งเลขคิว + เบอร์โทรที่สมัครได้</small>
    </div>
    <script src="/assets/qrcode.min.js?v=1"></script>
    <script>
      (function () {
        var el = document.getElementById('qr');
        try { new QRCode(el, { text: el.getAttribute('data-url'), width: 220, height: 220, correctLevel: QRCode.CorrectLevel.M }); }
        catch (e) { el.textContent = 'แสดง QR ไม่ได้ — แจ้งเลขคิว + เบอร์โทรกับทีมงานแทน'; }
      })();
    </script>

  <?php elseif ($isPickup): ?>
    <div class="card">
      <div class="card-head"><?= icon('calendar', 24, '#1F4FD1') ?><div class="card-title">ยังไม่ได้เลือกวันและรอบรับพระ</div></div>
      <?php if ($state['ok']): ?>
        <p class="muted" style="margin:0">เลือกวันและรอบที่สะดวกมารับกับมือพระอาจารย์ด้วยตัวเอง (รับแทนกันไม่ได้)</p>
        <a href="/pickup.php" class="btn btn-primary">เลือกวันและรอบรับพระ</a>
      <?php else: ?>
        <p class="muted" style="margin:0"><?= h($state['why']) ?></p>
      <?php endif; ?>
    </div>

  <?php else: ?>
    <div class="card" style="gap:4px">
      <div class="card-head"><?= icon('send', 24, '#1F4FD1') ?><div class="card-title">จัดส่งทางไปรษณีย์</div></div>
      <?php if (delivery_ready($deliv)): ?>
        <div class="addr"><b><?= h($deliv['recipient_name']) ?></b> · <?= h(format_phone($deliv['recipient_phone'])) ?><br>
          <?= nl2br(h($deliv['address'])) ?> <?= h($deliv['postcode']) ?></div>
        <?php if (fee_blocks($deliv)): ?>
          <p class="muted" style="margin:6px 0 0">ชำระค่าจัดส่งด้านล่างก่อน แล้วทีมงานจึงจัดส่งได้ — เลขพัสดุจะแสดงที่นี่และที่เมนูข่าวสาร</p>
        <?php else: ?>
          <p class="muted" style="margin:6px 0 0">รอทีมงานจัดส่ง — เลขพัสดุจะแสดงที่นี่และที่เมนูข่าวสาร</p>
          <?php if (in_array($deliv['fee_status'], ['paid', 'waived'], true)): ?>
            <div class="kv"><span>ค่าจัดส่ง</span><b><?= $feeBadge($deliv['fee_status']) ?></b></div>
          <?php endif; ?>
        <?php endif; ?>
        <?php if ($state['ok']): ?><a href="/pickup.php" class="btn btn-outline">แก้ที่อยู่</a><?php endif; ?>
      <?php elseif ($state['ok']): ?>
        <p class="muted" style="margin:0">กรุณากรอกที่อยู่สำหรับจัดส่งพระ</p>
        <a href="/pickup.php" class="btn btn-primary">กรอกที่อยู่จัดส่ง</a>
      <?php else: ?>
        <p class="muted" style="margin:0"><?= h($state['why']) ?></p>
      <?php endif; ?>
    </div>

    <?php if ($s === 'approved' && delivery_ready($deliv) && fee_blocks($deliv)):
        // ── ค่าจัดส่ง: ยอด + วิธีโอน + แนบสลิป ──
        $fs = $deliv['fee_status'];
        $payInfo = trim((string)setting('shipping_pay_info', '')); ?>
    <div class="card fee-card" id="fee">
      <div class="card-head"><?= icon('file', 24, '#A16207') ?><div class="card-title">ค่าจัดส่งทางไปรษณีย์</div><?= $feeBadge($fs) ?></div>
      <div class="fee-amt"><?= h(fee_baht($deliv['fee_amount'])) ?></div>
      <?php if ($fs === 'pending'): ?>
        <p style="margin:0">ส่งสลิปแล้วเมื่อ <?= h(thai_date_short(substr((string)$deliv['fee_slip_at'], 0, 10))) ?> · รอพระอาจารย์ตรวจ ผลจะแจ้งที่เมนูข่าวสาร</p>
        <a href="/media.php?k=shipfee&amp;id=<?= (int)$app['id'] ?>" data-viewer="<?= str_ends_with(strtolower((string)$deliv['fee_slip_path']), '.pdf') ? 'pdf' : 'img' ?>" data-viewer-title="สลิปค่าจัดส่ง" class="btn btn-outline"><?= icon('eye', 22) ?>ดูสลิปที่ส่ง</a>
      <?php else: ?>
        <?php if ($fs === 'rejected' && $deliv['fee_note']) notice(['type' => 'error', 'msg' => '<b>สลิปยังไม่ถูกต้อง:</b> ' . h($deliv['fee_note']) . ' — กรุณาแนบใหม่']); ?>
        <div class="kv"><span>โอนภายใน</span><b<?= fee_overdue($deliv) ? ' class="warn-text"' : '' ?>><?= h(thai_date_long($deliv['fee_due_date'])) ?></b></div>
        <?php if (fee_overdue($deliv)) notice(['type' => 'warn', 'msg' => '<b>เลยกำหนดชำระแล้ว</b> — ถ้ายังต้องการรับพระ รีบโอนและแนบสลิป หรือติดต่อทีมงานที่เมนู <a href="/messages.php">ข้อความ</a> · หากไม่ชำระ ถือว่าสละสิทธิ์']); ?>
        <?php if ($payInfo !== ''): ?>
          <div class="pay-info"><?= nl2br(h($payInfo)) ?></div>
          <button type="button" class="btn btn-outline" data-copy-text="<?= h($payInfo) ?>"><?= icon('file', 22) ?><span>คัดลอกข้อมูลบัญชี</span></button>
        <?php endif; ?>
      <?php endif; ?>
      <form method="post" action="/pickup.php" enctype="multipart/form-data" class="fee-form"<?= $fs === 'pending' ? ' hidden id="feeResend"' : '' ?>>
        <?= csrf_field() ?><input type="hidden" name="do" value="fee_slip">
        <label class="attach" id="feeBox">
          <?= icon('camera', 20) ?><span id="feeName"><?= $fs === 'pending' ? 'เลือกสลิปใหม่' : 'ถ่ายรูป / แนบสลิปค่าจัดส่ง' ?></span>
          <input type="file" name="fee_slip" accept="image/*,application/pdf" required data-resize data-resize-label="feeName">
        </label>
        <button type="submit" class="btn btn-primary"><?= icon('upload', 22) ?>ส่งสลิปค่าจัดส่ง</button>
      </form>
      <?php if ($fs === 'pending'): ?>
        <button type="button" class="btn btn-outline" onclick="document.getElementById('feeResend').hidden=false; this.hidden=true">ส่งสลิปใหม่ (แนบผิด)</button>
      <?php endif; ?>
      <small class="muted">โอนไม่สะดวก ชำระเงินสดกับทีมงานได้ — ส่งข้อความที่เมนู <a href="/messages.php">ข้อความ</a></small>
    </div>
    <script src="/assets/resize.js?v=1"></script>
    <?php endif; ?>
  <?php endif; ?>

    <div class="card" style="gap:4px">
      <div class="kv"><span>เบอร์โทร</span><b><?= h(format_phone($me['phone'])) ?></b></div>
      <div class="kv"><span>วิธีรับ</span><b><?= $isPickup ? 'รับกับมือพระอาจารย์ที่วัด' : 'จัดส่งทางไปรษณีย์' ?></b></div>
      <div class="kv"><span>อนุมัติเมื่อ</span><b><?= h(thai_date_short(substr((string)$app['approved_at'], 0, 10))) ?></b></div>
    </div>

<?php elseif ($s === 'pending_review'): ?>
    <div class="card">
      <div class="card-head"><?= icon('clock', 24, '#A16207') ?><div class="card-title">ส่งขอรับพระแล้ว · รอทีมงานตรวจ</div></div>
      <p class="muted" style="margin:0">ส่งเมื่อ <?= h(thai_date_short(substr((string)$app['submitted_at'], 0, 10))) ?>
        · เมื่ออนุมัติแล้ว เลขคิวจะแสดงที่นี่ และมีแจ้งเตือนที่เมนูข่าวสาร</p>
    </div>

<?php elseif ($s === 'rejected'): ?>
    <div class="card">
      <div class="card-head"><?= icon('heart', 24, '#A16207') ?><div class="card-title">ขอให้สะสมบุญเพิ่มเติมอีกนิดนะครับ</div></div>
      <?php if ($app['admin_note']): ?><p style="margin:0">สิ่งที่ต้องเพิ่ม: <?= h($app['admin_note']) ?></p><?php endif; ?>
      <p style="margin:0">บุญที่ทำมาไม่หายไปไหน ปฏิบัติต่อได้ <a href="/log.php">บันทึกต่อเนื่อง</a> แล้วทีมงานจะตรวจให้ใหม่ครับ</p>
      <p class="muted" style="margin:0">สอบถามทีมงานในกลุ่ม Facebook<?php if ($fb = setting('facebook_group_url')): ?> — <a href="<?= h($fb) ?>" target="_blank" rel="noopener">เปิดกลุ่ม</a><?php endif; ?></p>
    </div>

<?php elseif ($s === 'out_of_stock'): ?>
    <?php // พระหมด — การ์ดทอง "อนุโมทนาบุญ" · ข้อความพระอาจารย์ (ถ้ายังไม่เขียน ใช้ข้อความสำรอง) · ใบบันทึกความภาคภูมิใจ
      $msg   = trim((string)setting('teacher_message', ''));
      $nDays = (int)($app['days_used'] ?? 0); ?>
    <div class="card tint-gold" style="border:1px solid var(--gold-border); text-align:center; align-items:center">
      <?= icon('heart', 36, '#A16207') ?>
      <div class="card-title" style="font-size:24px; color:var(--gold-text)">อนุโมทนาบุญ</div>
      <p style="margin:0; color:var(--gold-ink)">องค์พระกริ่งมงคลธรรมได้มอบครบจำนวนแล้ว</p>
      <?php if ($nDays): ?><div class="kv" style="width:100%"><span>ท่านปฏิบัติ ทาน ศีล ภาวนา</span><b><?= $nDays ?> วัน</b></div><?php endif; ?>
      <p style="margin:0; color:var(--gold-ink)"><?= $msg !== '' ? nl2br(h($msg))
        : 'แม้ครั้งนี้ไม่ได้รับองค์พระ แต่บุญจากการให้ทาน รักษาศีล และภาวนาทุกวัน เป็นของท่านอย่างแท้จริง ไม่มีวันหมด ขอให้ปฏิบัติต่อเนื่องเป็นมงคลแก่ชีวิตตลอดไป' ?></p>
      <a class="btn btn-primary" href="/certificate.php"><?= icon('file', 22) ?>ใบบันทึกความภาคภูมิใจ · บันทึก PDF</a>
    </div>

<?php elseif ($s === 'withdrawn'): ?>
    <div class="card">
      <div class="card-head"><?= icon('heart', 24, '#A16207') ?><div class="card-title">สละสิทธิ์รับพระแล้ว</div></div>
      <?php if ($app['admin_note']): ?><p style="margin:0">เหตุผล: <?= h($app['admin_note']) ?></p><?php endif; ?>
      <p style="margin:0">อนุโมทนาบุญที่ร่วมปฏิบัติ ทาน ศีล ภาวนา บุญนี้เป็นของท่านเสมอ</p>
      <p class="muted" style="margin:0">หากมีข้อสงสัย ส่งข้อความถึงทีมงานที่เมนู <a href="/messages.php">ข้อความ</a></p>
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

<?php if (fee_refund_case($app, $feeD)):
    // ── จ่ายค่าส่งแล้วแต่ส่งไม่ได้ → เลือก บริจาค / ขอโอนคืน ──
    $ch = $feeD['refund_choice']; ?>
    <div class="card" id="refund">
      <div class="card-head"><?= icon('heart', 24, '#A16207') ?><div class="card-title">ค่าจัดส่งที่ท่านชำระไว้ <?= h(fee_baht($feeD['fee_amount'])) ?></div></div>
      <?php if ($feeD['refunded_at']): ?>
        <p style="margin:0"><b>พระอาจารย์โอนคืนแล้ว</b> เมื่อ <?= h(thai_date_short(substr((string)$feeD['refunded_at'], 0, 10))) ?></p>
      <?php elseif ($ch === 'donate'): ?>
        <p style="margin:0"><b>อนุโมทนาบุญ</b> ท่านบริจาคค่าจัดส่งนี้แล้ว</p>
      <?php else: ?>
        <?php if ($ch === 'refund'): ?>
          <p style="margin:0">ท่านขอโอนคืน — <b>รอพระอาจารย์โอนคืน</b> (แจ้งผลที่เมนูข่าวสาร)</p>
          <div class="pay-info"><?= nl2br(h((string)$feeD['refund_account'])) ?></div>
        <?php else: ?>
          <p style="margin:0">พระไม่ได้จัดส่งทางไปรษณีย์ กรุณาเลือกว่าจะทำอย่างไรกับค่าจัดส่งนี้</p>
        <?php endif; ?>
        <form method="post" action="/pickup.php" class="fee-form">
          <?= csrf_field() ?><input type="hidden" name="do" value="fee_refund">
          <div class="choice-grid cols-2">
            <label class="choice"><input type="radio" name="choice" value="donate"<?= $ch === 'donate' ? ' checked' : '' ?> required><span class="choice-card"><b>บริจาค</b><small>ร่วมบุญกับวัด</small></span></label>
            <label class="choice"><input type="radio" name="choice" value="refund"<?= $ch === 'refund' ? ' checked' : '' ?>><span class="choice-card"><b>ขอโอนคืน</b><small>กรอกบัญชีด้านล่าง</small></span></label>
          </div>
          <div class="field">
            <label for="racc">บัญชีรับเงินคืน (เฉพาะขอโอนคืน)</label>
            <textarea id="racc" name="account" class="ctl-area" rows="3" maxlength="255" placeholder="ชื่อบัญชี · ธนาคาร · เลขบัญชี หรือเบอร์พร้อมเพย์"><?= h((string)$feeD['refund_account']) ?></textarea>
            <small class="muted">เห็นเฉพาะพระอาจารย์และทีมงาน</small>
          </div>
          <button type="submit" class="btn btn-primary"><?= $ch ? 'บันทึกการเปลี่ยนแปลง' : 'บันทึก' ?></button>
        </form>
      <?php endif; ?>
    </div>
<?php endif; ?>
  </div>
  <script>
    // คัดลอกข้อมูลบัญชีโอนค่าจัดส่ง
    document.addEventListener('click', function (e) {
      var b = e.target.closest && e.target.closest('[data-copy-text]');
      if (!b) return;
      var t = b.getAttribute('data-copy-text'), lbl = b.querySelector('span');
      var done = function () { if (lbl) { lbl.textContent = 'คัดลอกแล้ว'; setTimeout(function () { lbl.textContent = 'คัดลอกข้อมูลบัญชี'; }, 2000); } };
      if (navigator.clipboard) navigator.clipboard.writeText(t).then(done, function () { window.prompt('คัดลอกข้อมูลบัญชี', t); });
      else window.prompt('คัดลอกข้อมูลบัญชี', t);
    });
  </script>
<?php bottom_nav('ticket'); page_foot();
