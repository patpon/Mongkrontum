<?php
// Phase 3 — หลังอนุมัติแล้ว: เลือกวัน + รอบรับพระ (กลุ่ม x.1) หรือ กรอกที่อยู่จัดส่ง (กลุ่ม x.2)
require __DIR__ . '/lib/core.php';
require __DIR__ . '/lib/layout.php';
require __DIR__ . '/lib/pickup.php';

$app    = application_required();
$me     = current_user();
$pickup = is_pickup_group($app['group_code']);
$state  = member_booking_state($app);
$slot   = load_slot((int)$app['pickup_slot_id']);
$err    = [];
$form   = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    // ค่าจัดส่ง (ฟอร์มอยู่ในบัตรคิว): แนบสลิป / เลือกบริจาค-โอนคืน
    $do = (string)($_POST['do'] ?? '');
    if ($do === 'fee_slip' || $do === 'fee_refund') {
        $r = $do === 'fee_slip' ? fee_submit_slip($app)
           : fee_refund_choose($app, (string)($_POST['choice'] ?? ''), (string)($_POST['account'] ?? ''));
        flash(h($r['msg']), $r['ok'] ? 'ok' : 'error');
        redirect('/ticket.php#' . ($do === 'fee_slip' ? 'fee' : 'refund'));
    }
    if ($pickup) {
        $r = book_slot((int)$app['id'], (int)($_POST['slot_id'] ?? 0));
        flash(h($r['msg']), $r['ok'] ? 'ok' : 'error');
        redirect($r['ok'] ? '/ticket.php' : '/pickup.php');
    }
    if (!$state['ok']) { flash(h($state['why']), 'error'); redirect('/ticket.php'); }
    $r = save_delivery((int)$app['id'], $_POST);
    if ($r['ok']) { flash('บันทึกที่อยู่จัดส่งแล้ว — ทีมงานจะแจ้งเลขพัสดุเมื่อส่งแล้ว', 'ok'); redirect('/ticket.php'); }
    $err  = $r['err'];
    $form = $r['data'];
}

$ferr = fn(string $k) => isset($err[$k]) ? '<div class="err">' . h($err[$k]) . '</div>' : '';
$fcls = fn(string $k) => isset($err[$k]) ? 'field has-err' : 'field';

page_head($pickup ? 'เลือกวันและรอบรับพระ' : 'ที่อยู่จัดส่ง');
top_bar($pickup ? 'เลือกวันและรอบรับพระ' : 'ที่อยู่จัดส่ง', '/ticket.php', $app['queue_no'] ? 'คิว ' . queue_label($app['queue_no']) : '');
?>
<?php if (!$state['ok']): ?>
  <div class="page-pad">
    <?php notice(flash()); notice(['type' => 'info', 'msg' => h($state['why'])]); ?>
    <a href="/ticket.php" class="btn btn-outline">กลับไปบัตรคิว</a>
  </div>

<?php elseif ($pickup):
    $slots = slots_for_group((int)$app['group_code'][0], date('Y-m-d', strtotime('+1 day')));
    $days  = slots_by_date($slots);
    $locked = $slot && !slot_changeable($slot); ?>
  <form method="post" class="form-wrap">
    <?= csrf_field() ?>
    <div class="form-body">
      <?php notice(flash()); ?>
      <?php notice(['type' => 'warn', 'msg' => '<b>รับแทนกันไม่ได้</b> ต้องมารับกับมือพระอาจารย์ด้วยตัวเอง · วันรับแสดง QR ในบัตรคิว หรือแจ้งเบอร์โทรที่สมัคร']); ?>

      <?php if ($slot): ?>
        <div class="card" style="gap:4px">
          <div class="muted small">รอบที่จองไว้</div>
          <b style="font-size:18px"><?= h(thai_date_long($slot['slot_date'])) ?></b>
          <div><?= h(round_text($slot)) ?></div>
          <?php if ($locked): ?><p class="muted" style="margin:6px 0 0">ถึงวันนัดแล้ว เปลี่ยนรอบเองไม่ได้ — ส่งข้อความถึงทีมงานที่เมนู <a href="/messages.php">ข้อความ</a></p><?php endif; ?>
        </div>
      <?php endif; ?>

      <?php if (!$locked): ?>
        <?php if (!$days): ?>
          <?php notice(['type' => 'info', 'msg' => 'ยังไม่มีรอบให้เลือก ทีมงานกำลังจัดตาราง ติดตามที่เมนู <a href="/news.php">ข่าวสาร</a>']); ?>
        <?php else: ?>
          <p class="muted" style="margin:0"><?= $slot ? 'เลือกรอบใหม่ แล้วกด "ยืนยัน" (ที่นั่งรอบเดิมจะคืนให้คนอื่นอัตโนมัติ)' : 'เลือก 1 รอบที่สะดวกมารับด้วยตัวเอง' ?> · เปลี่ยนเองได้ถึงวันก่อนวันนัด</p>
          <?php foreach ($days as $date => $rounds): ?>
            <fieldset class="field" style="border:0; padding:0; margin:0">
              <legend class="field-label" style="padding:0; margin-bottom:8px"><?= h(thai_date_long($date)) ?></legend>
              <div class="choice-grid cols-3">
                <?php foreach ($rounds as $s):
                    $left = max(0, (int)$s['capacity'] - (int)$s['booked']);
                    $mine = $slot && (int)$slot['id'] === (int)$s['id'];
                    $off  = !$mine && (!(int)$s['is_open'] || $left <= 0); ?>
                  <label class="choice<?= $off ? ' is-off' : '' ?>">
                    <input type="radio" name="slot_id" value="<?= (int)$s['id'] ?>" <?= $mine ? 'checked' : '' ?> <?= $off ? 'disabled' : '' ?> required>
                    <span class="choice-card slot-card">
                      <b><?= h(ROUND_LABEL[$s['round_code']]) ?></b>
                      <small><?= h(round_time($s['round_code'])) ?></small>
                      <small class="slot-left"><?= $mine ? 'รอบของท่าน' : (!(int)$s['is_open'] ? 'ปิดรอบ' : ($left <= 0 ? 'เต็มแล้ว' : 'เหลือ ' . $left . ' ที่')) ?></small>
                    </span>
                  </label>
                <?php endforeach; ?>
              </div>
            </fieldset>
          <?php endforeach; ?>
        <?php endif; ?>
      <?php endif; ?>
    </div>
    <?php if (!$locked && $days): ?>
      <div class="action-bar"><button type="submit" class="btn btn-primary"><?= $slot ? 'ยืนยันเปลี่ยนรอบ' : 'ยืนยันวันและรอบ' ?></button></div>
    <?php endif; ?>
  </form>

<?php else:
    $d = $form ?? (load_delivery((int)$app['id']) ?: []);
    $v = fn(string $k, string $def = '') => h($d[$k] ?? $def);
    $shipped = $app['status'] === 'shipped'; ?>
  <form method="post" class="form-wrap" novalidate>
    <?= csrf_field() ?>
    <div class="form-body">
      <?php notice(flash()); ?>
      <?php if ($err) notice(['type' => 'error', 'msg' => 'กรุณาตรวจข้อมูลที่ขีดเส้นแดง']); ?>
      <?php if ($note = trim((string)setting('shipping_note', ''))) notice(['type' => 'info', 'msg' => nl2br(h($note))]); ?>
      <?php $dFee = load_delivery((int)$app['id']);
        if (fee_on() && !in_array($dFee['fee_status'] ?? null, ['paid', 'waived'], true)):
          $amt = ($dFee['fee_amount'] ?? null) !== null ? $dFee['fee_amount'] : setting_int('shipping_fee');
          notice(['type' => 'warn', 'msg' => '<b>ค่าจัดส่ง ' . h(fee_baht($amt)) . '</b> — หลังบันทึกที่อยู่ กรุณาโอนและแนบสลิปที่เมนู "บัตรคิว" ภายใน ' . fee_days() . ' วัน'
              . ' (เลยกำหนด ถือว่าสละสิทธิ์) · มารับกับมือพระอาจารย์ที่วัด ไม่มีค่าใช้จ่าย']);
        endif; ?>

      <div class="<?= $fcls('recipient_name') ?>">
        <label for="rn">ชื่อ-นามสกุลผู้รับ</label>
        <input id="rn" name="recipient_name" type="text" maxlength="120" autocomplete="name" required value="<?= $v('recipient_name', full_name($me)) ?>">
        <?= $ferr('recipient_name') ?>
      </div>
      <div class="<?= $fcls('recipient_phone') ?>">
        <label for="rp">เบอร์โทรผู้รับ</label>
        <input id="rp" name="recipient_phone" type="tel" inputmode="numeric" maxlength="12" autocomplete="tel" required value="<?= $v('recipient_phone', $me['phone']) ?>">
        <?= $ferr('recipient_phone') ?>
      </div>
      <div class="<?= $fcls('address') ?>">
        <label for="ad">ที่อยู่</label>
        <textarea id="ad" name="address" class="ctl-area" rows="4" maxlength="500" autocomplete="street-address" required
                  placeholder="บ้านเลขที่ หมู่ ซอย ถนน ตำบล อำเภอ จังหวัด"><?= $v('address') ?></textarea>
        <?= $ferr('address') ?>
      </div>
      <div class="<?= $fcls('postcode') ?>" style="max-width:200px">
        <label for="pc">รหัสไปรษณีย์</label>
        <input id="pc" name="postcode" type="text" inputmode="numeric" maxlength="5" autocomplete="postal-code" required value="<?= $v('postcode') ?>">
        <?= $ferr('postcode') ?>
      </div>
      <p class="muted" style="margin:0">พระอาจารย์แนะนำให้มารับกับมือที่วัด — ถ้าสะดวกมารับเอง ส่งข้อความถึงทีมงานที่เมนู <a href="/messages.php">ข้อความ</a> เพื่อเปลี่ยนวิธีรับ</p>
    </div>
    <?php if (!$shipped): ?>
      <div class="action-bar"><button type="submit" class="btn btn-primary">บันทึกที่อยู่จัดส่ง</button></div>
    <?php endif; ?>
  </form>
<?php endif; ?>
<?php page_foot();
