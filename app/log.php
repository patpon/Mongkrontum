<?php
// บันทึกวันนี้ — แบบ: design_handoff/screens/daily-log.html
require __DIR__ . '/lib/core.php';
require __DIR__ . '/lib/layout.php';
require __DIR__ . '/lib/upload.php';
require __DIR__ . '/lib/progress.php';
require __DIR__ . '/lib/practice_report.php';

$app = recheck_completion(ensure_start_date(application_required()));   // เกณฑ์ใหม่ 9 ธ.ค. 69 · start_date = วันสมัคร / วันที่ปฏิบัติมาก่อน (ตั้งตอนสมัคร)
$db  = db();
$canLog = can_log($app);
$continued = continue_logging($app);   // อนุมัติแล้ว → บันทึกต่อเนื่อง (ไม่มีผลกับการตรวจ/เลขคิว)
$silaExempt = sila_exempt(current_user()['name_prefix'] ?? null);   // พระ 227 / สามเณร 10 → ไม่ต้องบันทึกศีล

// ═══════════ บันทึกของวัน ═══════════
[$from, $to] = loggable_range($app);
$catchupUntil = catchup_until($app);
$date = (string)($_GET['d'] ?? $_POST['d'] ?? $to);
if (!valid_ymd($date) || $date < $from || $date > $to) $date = $to;

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save' && $app['start_date']) {
    csrf_check();
    $postedDate = (string)($_POST['d'] ?? '');
    $sila    = (string)($_POST['sila'] ?? '');
    $minutes = (int)($_POST['minutes'] ?? 0);
    $amtSel  = (string)($_POST['amount'] ?? '0');
    $custom  = trim(str_replace(',', '', (string)($_POST['amount_custom'] ?? '')));
    $isOther = $amtSel === 'other' || $custom !== '';      // "อื่นๆ" = ระบุยอดเอง
    $amount  = $isOther ? (float)$custom : (float)$amtSel;
    $note    = trim(preg_replace('/\s+/u', ' ', (string)($_POST['note'] ?? '')));

    if (!$canLog) {
        $error = 'สถานะใบสมัครนี้บันทึกเพิ่มไม่ได้แล้ว';
    } elseif ($postedDate !== $date) {
        $error = 'วันที่นี้บันทึกไม่ได้ — บันทึกได้ตั้งแต่ ' . thai_date_short($from) . ' ถึงวันนี้'
               . ' (ย้อนหลังได้ไม่เกิน ' . setting_int('backdate_limit_days', 3) . ' วัน และห้ามบันทึกวันล่วงหน้า)';
    } elseif (!$silaExempt && !in_array($sila, ['sila5', 'sila8', 'none'], true)) {
        $error = 'กรุณาเลือกว่าวันนี้ถือศีลแบบไหน';
    } elseif ($minutes < 0 || $minutes > 1440) {
        $error = 'จำนวนนาทีสมาธิไม่ถูกต้อง';
    } elseif ($isOther && ($custom === '' || !is_numeric($custom) || $amount <= 0)) {
        $error = 'เลือก "อื่นๆ" แล้ว กรุณาระบุยอดทำบุญเป็นตัวเลข (บาท)';
    } elseif ($amount < 0 || $amount > 1000000) {
        $error = 'ยอดทำบุญไม่ถูกต้อง';
    } elseif (mb_strlen($note) > NOTE_MAX) {
        $error = 'หมายเหตุยาวเกิน ' . NOTE_MAX . ' ตัวอักษร';
    } else {
        $up = save_upload('photo', 'practice');
        if (!$up['ok']) {
            $error = $up['error'];
        } elseif (!empty($up['path']) && $amount <= 0) {
            $error = 'กรุณาเลือกยอดทำบุญก่อนแนบสลิป';
        }
    }

    if (!$error) {
        $uid = uid();
        $db->beginTransaction();
        // ศีล: วันละ 1 แบบ (พระ/สามเณร ยกเว้น → ไม่แตะ)
        if (!$silaExempt) {
            $db->prepare("DELETE FROM practice_logs WHERE user_id=? AND log_date=? AND type IN ('sila5','sila8')")
               ->execute([$uid, $date]);
        }
        if (!$silaExempt && $sila !== 'none') {
            $db->prepare('INSERT INTO practice_logs (user_id, log_date, type) VALUES (?,?,?)')
               ->execute([$uid, $date, $sila]);
        }
        // สมาธิ: นาทีรวมของวัน
        if ($minutes > 0) {
            $db->prepare("INSERT INTO practice_logs (user_id, log_date, type, minutes) VALUES (?,?,'meditation',?)
                          ON DUPLICATE KEY UPDATE minutes=VALUES(minutes)")
               ->execute([$uid, $date, $minutes]);
        } else {
            $db->prepare("DELETE FROM practice_logs WHERE user_id=? AND log_date=? AND type='meditation'")->execute([$uid, $date]);
        }
        // ทาน: ยอดของวัน (+ รูป/สลิป ถ้ามี)
        $old = $db->prepare("SELECT photo_path FROM practice_logs WHERE user_id=? AND log_date=? AND type='donation'");
        $old->execute([$uid, $date]);
        $oldPhoto = $old->fetchColumn() ?: null;
        $dropPhoto = null;                                   // ลบไฟล์เก่าหลัง commit เท่านั้น
        if ($amount > 0) {
            $photo = $up['path'] ?? $oldPhoto;
            $db->prepare("INSERT INTO practice_logs (user_id, log_date, type, amount, photo_path) VALUES (?,?,'donation',?,?)
                          ON DUPLICATE KEY UPDATE amount=VALUES(amount), photo_path=VALUES(photo_path)")
               ->execute([$uid, $date, $amount, $photo]);
            if (!empty($up['path']) && $oldPhoto) $dropPhoto = $oldPhoto;
        } else {
            $db->prepare("DELETE FROM practice_logs WHERE user_id=? AND log_date=? AND type='donation'")->execute([$uid, $date]);
            $dropPhoto = $oldPhoto;
        }
        // หมายเหตุ: ว่าง = ลบ
        if ($note !== '') {
            $db->prepare('INSERT INTO daily_notes (user_id, log_date, note) VALUES (?,?,?)
                          ON DUPLICATE KEY UPDATE note=VALUES(note), entered_by=NULL')
               ->execute([$uid, $date, $note]);
        } else {
            $db->prepare('DELETE FROM daily_notes WHERE user_id=? AND log_date=?')->execute([$uid, $date]);
        }

        // ครบเงื่อนไขแล้ว (ได้วันที่ครบ/ใบภาคภูมิใจไปแล้ว) → แก้ได้ แต่ต้องยังครบอยู่
        if (!empty($app['completed_at']) && empty(calc_progress($app, false)['all'])) {
            $db->rollBack();
            if (!empty($up['path']) && ($abs = storage_abs($up['path']))) @unlink($abs);
            $error = 'ท่านปฏิบัติครบเงื่อนไขแล้ว — แก้แบบนี้จะทำให้ไม่ครบ ระบบจึงไม่บันทึกให้'
                   . ' ถ้าบันทึกเดิมผิดจริง กรุณาส่งข้อความถึงทีมงานให้ตรวจและแก้ให้';
        } else {
            $db->commit();
            if ($dropPhoto && ($abs = storage_abs($dropPhoto))) @unlink($abs);

            $p = calc_progress($app);
            logday_milestone_notify($app, $p);   // นักบวช: แจ้งเตือนเหลือ 5 วัน / ครบ 30 วัน (10 ธ.ค. 69)
            if ($p['just_completed']) {
                flash('<b>ครบเงื่อนไขทั้ง ' . $p['total'] . ' ข้อแล้ว</b> อนุโมทนาบุญ', 'ok');
                redirect('/progress.php');
            }
            redirect('/log.php?d=' . $date . '&saved=1');
        }
    }
}

// ── โหลดบันทึกของวันที่เลือก (เติมค่าในฟอร์ม) ──
$cur = ['sila' => '', 'minutes' => 0, 'amount' => 0.0, 'photo_id' => null, 'note' => ''];
if ($app['start_date']) {
    $st = $db->prepare('SELECT note FROM daily_notes WHERE user_id=? AND log_date=?');
    $st->execute([uid(), $date]);
    $cur['note'] = (string)($st->fetchColumn() ?: '');

    $st = $db->prepare('SELECT id, type, minutes, amount, photo_path FROM practice_logs WHERE user_id=? AND log_date=?');
    $st->execute([uid(), $date]);
    $hasAny = false;
    foreach ($st->fetchAll() as $r) {
        $hasAny = true;
        if ($r['type'] === 'sila5' || $r['type'] === 'sila8') $cur['sila'] = $r['type'];
        if ($r['type'] === 'meditation') $cur['minutes'] = (int)$r['minutes'];
        if ($r['type'] === 'donation') {
            $cur['amount'] = (float)$r['amount'];
            if ($r['photo_path']) {
                $cur['photo_id']  = (int)$r['id'];
                $cur['photo_pdf'] = str_ends_with(strtolower($r['photo_path']), '.pdf');
            }
        }
    }
    if ($hasAny && $cur['sila'] === '') $cur['sila'] = 'none';
}
// นักบวช: ตัวนับวันบันทึก (10 ธ.ค. 69) — นับแล้วกี่วัน · วันที่เลือกนับหรือยัง · เป็นวันที่เท่าไร
$ld = null;
if ($silaExempt && $app['start_date']) {
    $cnt = log_day_dates(uid(), $app['start_date'], today());
    $ld  = ['total' => count($cnt), 'counted' => isset($cnt[$date]),
            'ord'   => count(array_filter(array_keys($cnt), fn($x) => $x <= $date))];   // วันที่เลือกเป็นวันนับที่เท่าไร
    $ld['left'] = max(0, REQ_DAYS - $ld['total']);
    $ld['lbl']  = $date === today() ? 'วันนี้' : 'วันที่ ' . thai_date_short($date);
}
// ค่าที่ส่งมาแต่บันทึกไม่ผ่าน → แสดงค่าที่ผู้ใช้เลือกไว้
if ($error) {
    $cur['sila']    = (string)($_POST['sila'] ?? $cur['sila']);
    $cur['minutes'] = max(0, (int)($_POST['minutes'] ?? $cur['minutes']));
    $cur['amount']  = $isOther ? (float)$custom : (float)$amtSel;
    $cur['note']    = $note;
}
$presets   = [0, 20, 50, 100];
$isPreset  = in_array((int)$cur['amount'], $presets, true) && floor($cur['amount']) == $cur['amount'];
$showOther = ($error && $isOther) || (!$isPreset && $cur['amount'] > 0);
if ($showOther) $isPreset = false;
$pg        = calc_progress($app, false);                 // ยอดทานสะสมทั้งหมด (ตั้งแต่วันเริ่ม)
$saved     = isset($_GET['saved']) && !$error;
$dayNo     = $app['start_date'] ? days_inclusive($app['start_date'], $date) : 0;
$hasRecord = !empty($hasAny) || $cur['note'] !== '';
$editUntil = edit_until($app, $date);

// ── รายการวันที่ยังแก้เองได้ (ล่าสุด 7 วัน) ──
$recent = [];
if ($app['start_date'] && $canLog) {
    $rFrom  = max($from, date('Y-m-d', strtotime($to . ' -6 days')));
    $recent = array_reverse(practice_days(uid(), $rFrom, $to), true);
}

// กลุ่ม 1 ยังไม่แนบสลิป / ยังไม่ได้รับรอง
$needSlip = false;
if ($app['group_code'][0] === '1' && !$app['verify_method']) {
    $st = $db->prepare('SELECT COUNT(*) FROM evidence WHERE application_id=?');
    $st->execute([$app['id']]);
    $needSlip = (int)$st->fetchColumn() === 0;
}

page_head('บันทึกวันนี้');
?>
  <header class="page-head">
    <div class="page-sub">
      <?= h(thai_date_long($date)) ?><?php if ($dayNo): ?> · วันที่ <?= $dayNo ?> ของการปฏิบัติ<?php endif; ?>
    </div>
    <h1 class="page-title"><?= $date === today() ? 'บันทึกวันนี้' : 'บันทึกย้อนหลัง' ?></h1>
  </header>

  <div class="page-pad">
    <?php notice(flash()); ?>
    <?php if ($error) notice(['type' => 'error', 'msg' => h($error)]); ?>
    <?php if ($saved && $ld) notice($ld['counted']
        ? ['type' => 'ok', 'msg' => '<b>บันทึกแล้ว</b> · ' . h($ld['lbl']) . 'นับเป็น<b>วันที่ ' . $ld['ord'] . '</b> จาก ' . REQ_DAYS . ' วัน'
                                   . ($ld['left'] ? ' · เหลืออีก ' . $ld['left'] . ' วัน' : ' · <b>ครบ ' . REQ_DAYS . ' วันแล้ว</b> อนุโมทนาบุญ')]
        : ['type' => 'warn', 'msg' => '<b>บันทึกแล้ว</b> แต่' . h($ld['lbl']) . '<b>ยังไม่นับวัน</b> — ต้องมีทาน หรือภาวนา ' . MIN_MEDITATION_SESSION . ' นาทีขึ้นไป']); ?>
    <?php if ($needSlip) notice(['type' => 'warn', 'msg' => 'กลุ่ม 1 ศิษย์พระต้นธาตุ: ยังไม่ได้แนบสลิปยืนยัน — <a href="/register.php?step=2">แนบสลิปตอนนี้</a>']); ?>
    <?php if ($continued && $canLog) notice(['type' => 'info', 'msg' =>
        '<b>บันทึกต่อเนื่อง</b> — สถานะ: ' . h(APP_STATUS[$app['status']] ?? $app['status'])
        . ($app['status'] === 'rejected'
            ? ' · ปฏิบัติและบันทึกต่อได้ <b>ทีมงานจะตรวจรวมให้ใหม่</b> · บันทึกถึงวันส่งขอรับพระแก้ไม่ได้'
            : ' · ปฏิบัติและบันทึกต่อได้ <b>ไม่มีผลกับการตรวจหรือเลขคิว</b> · บันทึกถึงวันส่งขอรับพระแก้ไม่ได้')]); ?>
    <?php if ($continued && !$canLog) notice(['type' => 'info', 'msg' =>
        'ส่งขอรับพระแล้ว — <b>บันทึกต่อเนื่องได้ตั้งแต่ ' . h(thai_date_short(continue_from($app))) . '</b> (วันถัดจากวันส่ง)']); ?>
    <?php
    if (!$continued && !$canLog) {
        notice(['type' => 'info', 'msg' => 'สถานะ: <b>' . h(APP_STATUS[$app['status']] ?? $app['status']) . '</b> — ไม่ต้องบันทึกเพิ่มแล้ว']);
    } ?>

    <?php if ($catchupUntil && $canLog) notice(['type' => 'info', 'msg' =>
        'ท่านเริ่มปฏิบัติก่อนสมัคร — <b>กรอกบันทึกย้อนหลังถึง ' . h(thai_date_short($app['start_date']))
        . ' ได้ถึงวันที่ ' . h(thai_date_short($catchupUntil)) . '</b> (อีก ' . days_inclusive(today(), $catchupUntil) . ' วัน)'
        . ' หลังจากนั้นบันทึกย้อนหลังได้ไม่เกิน ' . setting_int('backdate_limit_days', 3) . ' วัน']); ?>
    <?php if ($from < $to): ?>
      <form method="get" class="date-switch">
        <label for="d">บันทึกของวัน</label>
        <select id="d" name="d" onchange="this.form.submit()">
          <?php for ($t = strtotime($to); $t >= strtotime($from); $t -= 86400):
              $ymd = date('Y-m-d', $t);
              $lbl = $ymd === today() ? 'วันนี้' : ($ymd === date('Y-m-d', strtotime('-1 day')) ? 'เมื่อวาน' : '');
              $lbl = ($lbl ? $lbl . ' · ' : '') . thai_date_short($ymd); ?>
            <option value="<?= $ymd ?>" <?= $ymd === $date ? 'selected' : '' ?>><?= h($lbl) ?></option>
          <?php endfor; ?>
        </select>
        <noscript><button type="submit">ไป</button></noscript>
      </form>
    <?php endif; ?>
    <?php if ($canLog && $hasRecord && !$saved && !$error) notice(['type' => 'info', 'msg' =>
        '<b>วันนี้บันทึกไว้แล้ว</b> — แก้ช่องที่ต้องการ แล้วกดบันทึกอีกครั้ง · แก้ไขได้ถึง <b>' . h(thai_date_short($editUntil)) . '</b>'
        . (!empty($app['completed_at']) ? '<br>ท่านครบเงื่อนไขแล้ว แก้ได้ แต่ต้องยังครบอยู่' : '')]); ?>
  </div>

  <form method="post" enctype="multipart/form-data" id="logForm" class="form-wrap" novalidate>
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="save">
    <input type="hidden" name="d" value="<?= h($date) ?>">
    <fieldset <?= $canLog ? '' : 'disabled' ?> style="border:0; margin:0; min-width:0" class="page-pad">

      <!-- 1. ทาน -->
      <div class="card lc lc-dana" role="group" aria-labelledby="t-dana">
        <div class="card-head">
          <span class="lc-num" aria-hidden="true">1</span>
          <div class="card-title" id="t-dana">ทาน<span class="card-sub">ทำบุญวัดไหนก็ได้</span></div>
          <?= icon('heart', 24, '#A16207') ?>
        </div>
        <div class="muted small" style="margin:-4px 0 2px">
          รวมให้ได้ <?= REQ_DONATION_BAHT ?> บาทขึ้นไป · สะสมแล้ว <b><?= number_format($pg['dana'] ?? 0) ?> บาท</b>
          <?= !empty($pg['dana_ok']) ? '(ครบแล้ว ทำเพิ่มได้)' : '(เหลือ ' . number_format(max(0, REQ_DONATION_BAHT - ($pg['dana'] ?? 0))) . ' บาท)' ?>
        </div>
        <div class="choice-grid cols-4">
          <?php foreach ($presets as $p): ?>
            <label class="choice">
              <input type="radio" name="amount" value="<?= $p ?>" <?= ($isPreset && (int)$cur['amount'] === $p) ? 'checked' : '' ?>>
              <span class="chip"><?= $p === 0 ? 'ไม่มี' : $p . ' ฿' ?></span>
            </label>
          <?php endforeach; ?>
          <label class="choice" style="grid-column: 1 / -1">
            <input type="radio" name="amount" value="other" id="amountOther" <?= $showOther ? 'checked' : '' ?>>
            <span class="chip">อื่นๆ (ระบุยอดเอง)</span>
          </label>
        </div>
        <div class="field" id="customBox" <?= $showOther ? '' : 'hidden' ?>>
          <label for="amount_custom">ระบุยอดทำบุญ (บาท)</label>
          <input id="amount_custom" name="amount_custom" type="number" inputmode="decimal" min="1" step="any"
                 placeholder="เช่น 30 หรือ 199" value="<?= $showOther && $cur['amount'] > 0 ? h(rtrim(rtrim(number_format($cur['amount'], 2, '.', ''), '0'), '.')) : '' ?>">
        </div>
        <div class="card-hint" style="text-align:left">แนบรูป/สลิปได้ ไม่บังคับ</div>
        <label class="attach <?= $cur['photo_id'] ? 'has-file' : '' ?>" id="photoBox">
          <?= icon('camera', 20) ?>
          <span id="photoName"><?= $cur['photo_id'] ? 'แนบสลิปแล้ว · แตะเพื่อเปลี่ยน' : 'ถ่ายรูป / แนบสลิป' ?></span>
          <input type="file" name="photo" id="photoInput" accept="image/*,application/pdf" data-resize data-resize-label="photoName">
        </label>
        <?php if ($cur['photo_id']): ?>
          <a href="/media.php?k=practice&amp;id=<?= $cur['photo_id'] ?>" data-viewer="<?= !empty($cur['photo_pdf']) ? 'pdf' : 'img' ?>" data-viewer-title="สลิปที่แนบไว้" class="small" style="text-align:center">ดูสลิปที่แนบไว้</a>
        <?php endif; ?>
      </div>

      <!-- 2. ศีล -->
      <?php if ($silaExempt): ?>
      <div class="card lc lc-sila" role="group" aria-labelledby="t-sila">
        <div class="card-head"><span class="lc-num" aria-hidden="true">2</span><div class="card-title" id="t-sila">ศีล<span class="card-sub">ได้รับการยกเว้น</span></div><?= icon('shield-check', 24, '#1F4FD1') ?></div>
        <div class="muted small" style="margin:0">ท่านถือศีล <?= $silaExempt ?> อยู่แล้ว ไม่ต้องบันทึกศีล · ขอให้บันทึกทาน หรือ ภาวนา (<?= MIN_MEDITATION_SESSION ?> นาทีขึ้นไป) ทุกวันให้ครบ <?= REQ_DAYS ?> วัน</div>
        <?php if ($ld): $ldIcon = fn($n) => icon($n, 20, 'currentColor', 2.2); ?>
        <div class="ld" id="ldBox" data-counted="<?= $ld['counted'] ? 1 : 0 ?>">
          <div class="ld-top">
            <span>บันทึกแล้ว</span><b class="big-num"><?= $ld['total'] ?></b><span>/ <?= REQ_DAYS ?> วัน</span>
            <?php if ($ld['left']): ?><span class="ld-left">เหลือ <?= $ld['left'] ?> วัน</span>
            <?php else: ?><span class="badge badge-green ld-left">ครบ <?= REQ_DAYS ?> วันแล้ว</span><?php endif; ?>
          </div>
          <div class="bar"><div style="width: <?= min(100, round($ld['total'] / REQ_DAYS * 100)) ?>%"></div></div>
          <div class="ld-state ok"   data-ld="ok"   <?= $ld['counted'] ? '' : 'hidden' ?>><?= $ldIcon('check') ?><span><?= h($ld['lbl']) ?>นับแล้ว — เป็นวันที่ <b><?= $ld['ord'] ?></b> จาก <?= REQ_DAYS ?></span></div>
          <div class="ld-state no"   data-ld="no"   <?= $ld['counted'] ? 'hidden' : '' ?>><?= $ldIcon('clock') ?><span><?= h($ld['lbl']) ?>ยังไม่นับ — ใส่ทาน หรือภาวนา <?= MIN_MEDITATION_SESSION ?> นาทีขึ้นไป แล้วกดบันทึก</span></div>
          <div class="ld-state will" data-ld="will" hidden><?= $ldIcon('check') ?><span>กดบันทึกแล้ว <?= h($ld['lbl']) ?>จะนับเป็นวันที่ <b><?= $ld['ord'] + 1 ?></b></span></div>
          <div class="ld-state lose" data-ld="lose" hidden><?= $ldIcon('alert') ?><span>ถ้าบันทึกแบบนี้ <?= h($ld['lbl']) ?>จะไม่นับ — ต้องมีทาน หรือภาวนา <?= MIN_MEDITATION_SESSION ?> นาทีขึ้นไป</span></div>
          <a class="ld-link" href="/progress.php#logcal"><?= icon('calendar', 18) ?> ดูปฏิทินวันที่นับแล้ว</a>
        </div>
        <?php endif; ?>
      </div>
      <?php else: ?>
      <div class="card lc lc-sila" role="group" aria-labelledby="t-sila">
        <div class="card-head"><span class="lc-num" aria-hidden="true">2</span><div class="card-title" id="t-sila">ศีล<span class="card-sub">วันนี้ถือศีลแบบไหน</span></div><?= icon('shield', 24, '#1F4FD1') ?></div>
        <div class="choice-grid cols-3">
          <?php foreach (['sila5' => 'ศีล 5', 'sila8' => 'ศีล 8', 'none' => 'ไม่ได้ถือ'] as $val => $lbl): ?>
            <label class="choice">
              <input type="radio" name="sila" value="<?= $val ?>" <?= $cur['sila'] === $val ? 'checked' : '' ?>>
              <span class="chip"><?= $lbl ?></span>
            </label>
          <?php endforeach; ?>
        </div>
      </div>
      <?php endif; ?>

      <!-- 3. ภาวนา -->
      <div class="card lc lc-med" role="group" aria-labelledby="t-med">
        <div class="card-head">
          <span class="lc-num" aria-hidden="true">3</span>
          <div class="card-title" id="t-med">ภาวนา<span class="card-sub">นั่งสมาธิ แนวทางวิชชาธรรมกาย</span></div>
          <?= icon('clock', 24, '#15803D') ?>
        </div>
        <div class="muted small" style="margin:-4px 0 2px">นับเฉพาะวันที่นั่ง <?= MIN_MEDITATION_SESSION ?> นาทีขึ้นไป · รวมให้ได้ <?= REQ_MEDITATION_MIN / 60 ?> ชั่วโมง</div>
        <div class="stepper">
          <button type="button" class="minus" data-step="-10" aria-label="ลด 10 นาที">−</button>
          <label class="stepper-val">
            <input class="big-num big-input" type="number" inputmode="numeric" pattern="[0-9]*" min="0" max="1440" step="1"
                   name="minutes" id="minInput" value="<?= (int)$cur['minutes'] ?>" aria-label="จำนวนนาทีที่นั่งสมาธิ (พิมพ์เองได้)">
            <span>นาที</span>
          </label>
          <button type="button" class="plus" data-step="10" aria-label="เพิ่ม 10 นาที">+</button>
        </div>
        <div class="muted small" style="text-align:center; margin-top:6px">ปุ่ม − / + ทีละ 10 นาที · แตะตัวเลขเพื่อพิมพ์เอง เช่น 35</div>
        <div class="warn-line" id="minWarn" <?= ($cur['minutes'] > 0 && $cur['minutes'] < MIN_MEDITATION_SESSION) ? '' : 'hidden' ?>>
          ต่ำกว่า <?= MIN_MEDITATION_SESSION ?> นาที จะไม่นับรวมในเงื่อนไข
        </div>
      </div>

      <!-- หมายเหตุ (บันทึกสั้นๆ) -->
      <div class="card lc lc-note" role="group" aria-labelledby="t-note">
        <div class="card-head">
          <?= icon('file', 24, '#6D28D9') ?>
          <div class="card-title" id="t-note">บันทึกความประทับใจ วันนี้<span class="card-sub">หมายเหตุของวันนี้ · ไม่บังคับ</span></div>
        </div>
        <textarea name="note" id="noteInput" class="ctl-area" maxlength="<?= NOTE_MAX ?>" rows="3"
                  placeholder="เช่น ทำบุญที่วัดไหน · ใส่บาตรตอนเช้า · นั่งสมาธิกับกลุ่ม"
                  aria-label="บันทึกความประทับใจ วันนี้"><?= h($cur['note']) ?></textarea>
        <div class="muted small" style="text-align:right"><span id="noteCount"><?= mb_strlen($cur['note']) ?></span>/<?= NOTE_MAX ?></div>
      </div>
    </fieldset>

    <div class="action-inline">
      <div class="btn btn-done" id="savedBox" <?= $saved ? '' : 'hidden' ?>><?= icon('check', 22, 'currentColor', 2.5) ?>บันทึกแล้ว อนุโมทนาบุญ</div>
      <div class="edit-hint" id="editHint" <?= $saved ? '' : 'hidden' ?>>
        กรอกผิด? <a href="#logForm" id="editBtn"><?= icon('edit', 18) ?>แก้ไขบันทึกนี้</a>
        <span>แก้ได้ถึง <?= h(thai_date_short($editUntil)) ?></span>
      </div>
      <button type="submit" class="btn btn-primary" id="saveBtn" <?= $saved ? 'hidden' : '' ?> <?= $canLog ? '' : 'disabled' ?>>
        <?= $hasRecord ? 'บันทึกการแก้ไข' : ($date === today() ? 'บันทึกวันนี้' : 'บันทึกวันที่ ' . h(thai_date_short($date))) ?>
      </button>
    </div>
  </form>

  <?php if ($recent): ?>
  <section class="page-pad recent" id="recent" aria-labelledby="t-recent">
    <h2 class="recent-title" id="t-recent"><?= icon('calendar', 20) ?>บันทึกล่าสุด · แก้ไขได้</h2>
    <ul class="recent-list">
      <?php foreach ($recent as $ymd => $v):
          $parts = [];
          if ($v['dana'] > 0) $parts[] = 'ทาน ' . rp_baht($v['dana']) . ' ฿';
          if ($v['sila8']) $parts[] = 'ศีล 8'; elseif ($v['sila5']) $parts[] = 'ศีล 5';
          if ($v['med'] > 0) $parts[] = 'สมาธิ ' . $v['med'] . ' นาที';
          $has   = $parts || $v['note'] !== '';
          $lbl   = $ymd === today() ? 'วันนี้' : ($ymd === date('Y-m-d', strtotime('-1 day')) ? 'เมื่อวาน' : '');
          $isCur = $ymd === $date; ?>
      <li class="recent-row<?= $isCur ? ' cur' : '' ?>">
        <div class="recent-main">
          <b><?= h(($lbl ? $lbl . ' · ' : '') . thai_date_short($ymd)) ?></b>
          <span class="<?= $has ? '' : 'muted' ?>"><?= $has ? h($parts ? implode(' · ', $parts) : 'มีบันทึกสั้นๆ') : 'ยังไม่ได้บันทึก' ?></span>
          <small><?php if ($ld): ?><b class="<?= ($v['dana'] > 0 || $v['med'] >= MIN_MEDITATION_SESSION) ? 'ok-text">นับวันแล้ว' : 'warn-text">ยังไม่นับวัน' ?></b> · <?php endif; ?>แก้ได้ถึง <?= h(thai_date_short(edit_until($app, $ymd))) ?></small>
        </div>
        <?php if ($isCur): ?>
          <span class="badge badge-blue">กำลังดู</span>
        <?php else: ?>
          <a class="btn-sm<?= $has ? '' : ' primary' ?>" href="/log.php?d=<?= $ymd ?>"><?= $has ? icon('edit', 18) . 'แก้ไข' : 'บันทึก' ?></a>
        <?php endif; ?>
      </li>
      <?php endforeach; ?>
    </ul>
    <?php if ($from > $app['start_date']): ?>
    <div class="recent-older">
      วันที่ก่อน <?= h(thai_date_short($from)) ?> แก้เองไม่ได้แล้ว —
      <a href="/messages.php?topic=edit">ส่งข้อความขอให้ทีมงานแก้</a> บอกวันที่และสิ่งที่ต้องแก้
    </div>
    <?php else: ?>
    <div class="recent-older">มีปัญหาหรือสงสัย <a href="/messages.php">ส่งข้อความถึงทีมงาน</a></div>
    <?php endif; ?>
  </section>
  <?php endif; ?>

  <script src="/assets/resize.js?v=1"></script>
  <script>
  (function () {
    var form = document.getElementById('logForm');
    var minInput = document.getElementById('minInput'),
        minWarn = document.getElementById('minWarn'), custom = document.getElementById('amount_custom');

    // นาทีสมาธิ: กด −/+ หรือพิมพ์เอง (0–1440)
    function setMin(v) {
      v = Math.min(1440, Math.max(0, v || 0));
      minInput.value = v;
      minWarn.hidden = !(v > 0 && v < <?= MIN_MEDITATION_SESSION ?>);
    }
    minInput.addEventListener('focus', function () { minInput.select(); });
    minInput.addEventListener('input', function () {
      var v = parseInt(minInput.value.replace(/\D/g, ''), 10);
      minWarn.hidden = !(v > 0 && v < <?= MIN_MEDITATION_SESSION ?>);
    });
    minInput.addEventListener('blur', function () { setMin(parseInt(minInput.value, 10)); });

    function dirty() {   // แก้ไขอะไรก็ตาม → กลับมาแสดงปุ่มบันทึก (ตามแบบ)
      document.getElementById('savedBox').hidden = true;
      document.getElementById('editHint').hidden = true;
      document.getElementById('saveBtn').hidden = false;
    }
    // "แก้ไขบันทึกนี้" → เลื่อนขึ้นไปที่ฟอร์ม + แสดงปุ่มบันทึก
    document.getElementById('editBtn').addEventListener('click', function (e) {
      e.preventDefault();
      dirty();
      form.scrollIntoView({ behavior: 'smooth', block: 'start' });
    });
    form.addEventListener('change', dirty);
    form.addEventListener('input', dirty);

    form.querySelectorAll('[data-step]').forEach(function (b) {
      b.addEventListener('click', function () {
        var v = (parseInt(minInput.value, 10) || 0) + parseInt(b.dataset.step, 10);
        if (v % 10 && b.dataset.step < 0) v = Math.ceil(v / 10) * 10;   // 35 → กด − → 30
        setMin(v);
        dirty();
      });
    });

    // ปุ่มลัด ↔ "อื่นๆ (ระบุยอดเอง)"
    var customBox = document.getElementById('customBox');
    form.querySelectorAll('input[name=amount]').forEach(function (r) {
      r.addEventListener('change', function () {
        var other = r.value === 'other';
        customBox.hidden = !other;
        if (other) { custom.focus(); } else { custom.value = ''; }
      });
    });

    // นักบวช: วันนี้จะนับไหม (ทาน > 0 หรือ ภาวนา ≥ 30 นาที) — แสดงทันทีที่เลือก ก่อนกดบันทึก
    var ld = document.getElementById('ldBox');
    if (ld) {
      var ldUpdate = function () {
        var sel = form.querySelector('input[name=amount]:checked');
        var amt = sel ? (sel.value === 'other' ? parseFloat(custom.value) || 0 : parseFloat(sel.value) || 0) : 0;
        var min = parseInt(minInput.value, 10) || 0;
        var will = amt > 0 || min >= <?= MIN_MEDITATION_SESSION ?>, was = ld.dataset.counted === '1';
        var st = was ? (will ? 'ok' : 'lose') : (will ? 'will' : 'no');
        ld.querySelectorAll('[data-ld]').forEach(function (el) { el.hidden = el.dataset.ld !== st; });
      };
      form.addEventListener('input', ldUpdate);
      form.addEventListener('change', ldUpdate);
      form.querySelectorAll('[data-step]').forEach(function (b) { b.addEventListener('click', ldUpdate); });
      ldUpdate();
    }

    var note = document.getElementById('noteInput'), noteCount = document.getElementById('noteCount');
    note.addEventListener('input', function () { noteCount.textContent = note.value.length; });

    document.getElementById('photoInput').addEventListener('change', function () {
      var f = this.files[0];
      if (f) {
        document.getElementById('photoName').textContent = 'เลือกแล้ว: ' + f.name;
        document.getElementById('photoBox').classList.add('has-file');
      }
    });

    form.addEventListener('submit', function (e) {
      if (form.querySelector('input[name=sila]') && !form.querySelector('input[name=sila]:checked')) {
        e.preventDefault();
        alert('กรุณาเลือกว่าวันนี้ถือศีลแบบไหน (ศีล 5 / ศีล 8 / ไม่ได้ถือ)');
        return;
      }
      var btn = document.getElementById('saveBtn');
      btn.disabled = true; btn.textContent = 'กำลังบันทึก…';
    });
  })();
  </script>

<?php bottom_nav('log'); page_foot();
