<?php
// สมัครรับพระ — แบบ: design_handoff/screens/register.html
// ขั้น 1 = ข้อมูลผู้สมัคร + ตั้ง PIN · ขั้น 2 = แนบสลิป (เฉพาะกลุ่ม 1)
require __DIR__ . '/lib/core.php';
require __DIR__ . '/lib/layout.php';
require __DIR__ . '/lib/upload.php';
require __DIR__ . '/lib/provinces.php';
require __DIR__ . '/lib/progress.php';

$db   = db();
$step = (int)($_GET['step'] ?? 1);
$me   = (uid() && current_user()) ? current_user() : null;
$app  = $me ? my_application() : null;

// ═══════════════════════ ขั้น 2: แนบสลิป (กลุ่ม 1) ═══════════════════════
if ($step === 2) {
    if (!$me) redirect('/auth.php?next=' . rawurlencode('/register.php?step=2'));
    if (!$app) redirect('/register.php');
    if ($app['group_code'][0] !== '1') redirect('/log.php');

    $error = '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check();
        if (($_POST['action'] ?? '') === 'skip') {
            flash('สมัครเรียบร้อย อนุโมทนาบุญ — แนบสลิปภายหลังได้ที่หน้าบันทึก', 'ok');
            redirect('/log.php');
        }
        $up = save_upload('slip', 'slips');
        if (!$up['ok']) {
            $error = $up['error'];
        } elseif (!empty($up['empty'])) {
            $error = 'กรุณาเลือกรูปสลิปก่อนกดส่ง';
        } else {
            $note = mb_substr(trim($_POST['note'] ?? ''), 0, 255);
            $db->prepare('INSERT INTO evidence (application_id, file_path, note) VALUES (?,?,?)')
               ->execute([$app['id'], $up['path'], $note ?: null]);
            flash('ได้รับสลิปแล้ว ทีมงานจะตรวจสอบ · เริ่มบันทึกการปฏิบัติได้เลย', 'ok');
            redirect('/log.php');
        }
    }

    $st = $db->prepare('SELECT COUNT(*) FROM evidence WHERE application_id=?');
    $st->execute([$app['id']]);
    $hasSlip = (int)$st->fetchColumn() > 0;

    page_head('แนบสลิป');
    top_bar('สมัครรับพระ', '/log.php', 'ขั้นที่ 2/2');
    ?>
    <div class="stepbar"><div style="width:100%"></div></div>
    <form method="post" enctype="multipart/form-data" class="form-wrap" novalidate>
      <?= csrf_field() ?>
      <div class="form-body">
        <h2 class="h-section">แนบสลิปยืนยันกลุ่ม 1 ศิษย์พระต้นธาตุ</h2>
        <p class="muted" style="margin:0">สลิปที่ <b>เคยโอนทำบุญกับทางกลุ่ม</b> ก่อนวันประกาศ (ครั้งเดียวก็ได้)
          ไฟล์นี้ทีมงานเท่านั้นที่เปิดดูได้</p>
        <?php if ($error) notice(['type' => 'error', 'msg' => h($error)]); ?>
        <?php if ($hasSlip) notice(['type' => 'ok', 'msg' => 'ท่านแนบสลิปไว้แล้ว — แนบเพิ่มได้ถ้าต้องการ']); ?>

        <label class="attach" style="height:120px; flex-direction:column" id="slipBox">
          <?= icon('upload', 28) ?><span id="slipName">แตะเพื่อถ่ายรูป / เลือกรูปสลิป</span>
          <input type="file" name="slip" accept="image/*,application/pdf" id="slipInput" data-resize data-resize-label="slipName">
        </label>

        <div class="field">
          <label for="note">หมายเหตุ <span class="opt">(ไม่บังคับ เช่น ทำบุญงานไหน)</span></label>
          <input id="note" name="note" type="text" maxlength="255">
        </div>

        <?php notice(['type' => 'info', 'msg' => 'ถ้า <b>หลวงพี่รู้จักท่านแล้ว</b> ไม่ต้องแนบ กด "ข้ามไปก่อน" ได้ ทีมงานจะยืนยันให้']); ?>
      </div>
      <div class="action-bar">
        <button type="submit" name="action" value="upload" class="btn btn-primary">ส่งสลิป</button>
        <button type="submit" name="action" value="skip" class="link-plain" style="justify-content:center">ข้ามไปก่อน (แนบทีหลัง)</button>
      </div>
    </form>
    <script src="/assets/resize.js?v=1"></script>
    <script>
      document.getElementById('slipInput').addEventListener('change', function () {
        var f = this.files[0];
        document.getElementById('slipName').textContent = f ? 'เลือกแล้ว: ' + f.name : 'แตะเพื่อถ่ายรูป / เลือกรูปสลิป';
        document.getElementById('slipBox').classList.toggle('has-file', !!f);
      });
    </script>
    <?php
    page_foot();
    exit;
}

// ═══════════════════════ ขั้น 1: ข้อมูลผู้สมัคร ═══════════════════════
if ($app) redirect('/log.php');      // สมัครแล้ว
$state = registration_state();

$v = [
    'name' => $me['display_name'] ?? '', 'nickname' => $me['nickname'] ?? '', 'prefix' => $me['name_prefix'] ?? '',
    'phone' => $me ? format_phone($me['phone']) : '', 'line_id' => $me['line_id'] ?? '',
    'province' => $me['province'] ?? '', 'group' => '', 'method' => '',
    'started' => 'today', 'start_date' => '',
];
$err = [];
$formError = '';
$minStart = earliest_start_allowed();
$yesterday = date('Y-m-d', strtotime('-1 day'));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    foreach (['name', 'nickname', 'prefix', 'phone', 'line_id', 'province', 'group', 'method', 'started', 'start_date'] as $k) {
        $v[$k] = trim((string)($_POST[$k] ?? ''));
    }
    // วันเริ่มนับ = วันสมัคร · ปฏิบัติมาก่อนสมัคร เลือกวันเริ่มจริงย้อนหลังได้ (กติกา 30 พ.ย. 69)
    $startDate = today();
    if ($v['started'] === 'before') {
        if (!valid_ymd($v['start_date']) || $v['start_date'] > $yesterday || $v['start_date'] < $minStart) {
            $err['start_date'] = 'กรุณาเลือกวันที่เริ่มปฏิบัติจริง ระหว่าง ' . h(thai_date_short($minStart))
                               . ' ถึง ' . h(thai_date_short($yesterday));
        } else {
            $startDate = $v['start_date'];
        }
    } else {
        $v['started'] = 'today';
    }
    $pin  = (string)($_POST['pin'] ?? '');

    if (!$state['can_register']) $formError = 'ขณะนี้' . $state['label'] . ' จึงสมัครใหม่ไม่ได้';
    if (mb_strlen($v['name']) < 4)           $err['name'] = 'กรุณากรอกชื่อ-นามสกุล';
    if (mb_strlen($v['name']) > 120)         $err['name'] = 'ชื่อยาวเกินไป';
    $v['nickname'] = trim(preg_replace('/\s+/u', ' ', $v['nickname']));
    if ($v['nickname'] === '')               $err['nickname'] = 'กรุณากรอกชื่อใน Facebook';
    if (mb_strlen($v['nickname']) > 120)     $err['nickname'] = 'ชื่อใน Facebook ยาวเกินไป';
    if (!isset(NAME_PREFIX[$v['prefix']]))   $err['prefix'] = 'กรุณาเลือกคำนำหน้าชื่อ';
    if (!$v['province'])                     $err['province'] = 'กรุณากรอกจังหวัด';
    if (!in_array($v['group'], ['1', '2'], true))  $err['group'] = 'กรุณาเลือกกลุ่ม';
    if (!in_array($v['method'], ['1', '2'], true)) $err['method'] = 'กรุณาเลือกวิธีรับพระ';
    if (empty($_POST['ack']))                $err['ack'] = 'กรุณากดรับทราบเงื่อนไขก่อน';

    $phone = $me ? $me['phone'] : normalize_phone($v['phone']);
    if (!$me) {
        if (!$phone) $err['phone'] = 'เบอร์โทรไม่ถูกต้อง (10 หลัก เช่น 081-234-5678)';
        if (!preg_match('/^\d{4}$/', $pin))      $err['pin'] = 'PIN ต้องเป็นตัวเลข 4 หลัก';
        elseif (preg_match('/^(\d)\1{3}$/', $pin) || str_contains('0123456789 9876543210', $pin)) {
            $err['pin'] = 'PIN ง่ายเกินไป กรุณาตั้งใหม่';
        }
        if ($phone && empty($err['phone'])) {
            $st = $db->prepare('SELECT 1 FROM users WHERE phone=?');
            $st->execute([$phone]);
            if ($st->fetchColumn()) $err['phone'] = 'เบอร์นี้สมัครไว้แล้ว — <a href="/auth.php">เข้าสู่ระบบ</a>';
        }
    }

    if (!$err && !$formError) {
        $groupCode = $v['group'] . '.' . $v['method'];
        try {
            $db->beginTransaction();
            if ($me) {
                $userId = (int)$me['id'];
                $db->prepare('UPDATE users SET name_prefix=?, display_name=?, nickname=?, line_id=?, province=?, pdpa_consent_at=NOW() WHERE id=?')
                   ->execute([$v['prefix'], $v['name'], $v['nickname'] ?: null, $v['line_id'] ?: null, $v['province'], $userId]);
            } else {
                $db->prepare('INSERT INTO users (name_prefix, display_name, nickname, phone, line_id, province, password_hash, pdpa_consent_at)
                              VALUES (?,?,?,?,?,?,?,NOW())')
                   ->execute([$v['prefix'], $v['name'], $v['nickname'] ?: null, $phone, $v['line_id'] ?: null, $v['province'],
                              password_hash($pin, PASSWORD_DEFAULT)]);
                $userId = (int)$db->lastInsertId();
            }
            $db->prepare("INSERT INTO applications (user_id, group_code, status, start_date, ack_rules_at) VALUES (?,?,'practicing',?,NOW())")
               ->execute([$userId, $groupCode, $startDate]);
            $db->commit();
        } catch (PDOException $e) {
            $db->rollBack();
            if ($e->getCode() === '23000') {
                $err['phone'] = 'เบอร์นี้สมัครไว้แล้ว — <a href="/auth.php">เข้าสู่ระบบ</a>';
            } else {
                throw $e;
            }
        }
        if (!$err) {
            if (!$me) login_as($userId, true);
            if ($v['group'] === '1') redirect('/register.php?step=2');
            flash('สมัครเรียบร้อย อนุโมทนาบุญ — เริ่มบันทึกการปฏิบัติได้เลย', 'ok');
            redirect('/log.php');
        }
    }
}

/** แสดง error ใต้ช่อง (ข้อความสร้างในโค้ดนี้เท่านั้น) */
function ferr(array $err, string $k): string {
    return isset($err[$k]) ? '<div class="err">' . $err[$k] . '</div>' : '';
}
$cls = fn(string $k) => isset($err[$k]) ? 'field has-err' : 'field';

page_head('สมัครรับพระ');
top_bar('สมัครรับพระ', '/', 'ขั้นที่ 1/2');
?>
  <div class="stepbar"><div style="width:50%"></div></div>
  <form method="post" class="form-wrap" novalidate>
    <?= csrf_field() ?>
    <div class="form-body">
      <?php if ($formError) notice(['type' => 'error', 'msg' => h($formError)]); ?>
      <?php if ($state['code'] === 'near') notice(['type' => 'warn', 'msg' => '<b>ใกล้เต็ม</b> — สมัครได้ แต่อาจไม่ได้รับพระ']); ?>
      <?php if ($err && !$formError) notice(['type' => 'error', 'msg' => 'กรุณาตรวจสอบช่องที่มีข้อความสีแดง']); ?>

      <fieldset class="field" style="border:0; padding:0; margin:0">
        <legend class="field-label" style="padding:0; margin-bottom:8px">คำนำหน้าชื่อ</legend>
        <div class="pill-grid">
          <?php foreach (NAME_PREFIX as $pk => $pl): ?>
          <label class="choice">
            <input type="radio" name="prefix" value="<?= h($pk) ?>" <?= $v['prefix'] === $pk ? 'checked' : '' ?> required>
            <span class="pill"><?= h($pl) ?></span>
          </label>
          <?php endforeach; ?>
        </div>
        <?= ferr($err, 'prefix') ?>
      </fieldset>

      <div class="<?= $cls('name') ?>">
        <label for="name">ชื่อ-นามสกุล <span class="opt">(ไม่ต้องใส่คำนำหน้า)</span></label>
        <input id="name" name="name" type="text" autocomplete="name" maxlength="120" required value="<?= h($v['name']) ?>">
        <?= ferr($err, 'name') ?>
      </div>

      <div class="<?= $cls('nickname') ?>">
        <label for="nickname">ชื่อใน Facebook</label>
        <input id="nickname" name="nickname" type="text" maxlength="120" required value="<?= h($v['nickname']) ?>">
        <?= ferr($err, 'nickname') ?>
      </div>

      <?php if (!$me): ?>
      <div class="<?= $cls('phone') ?>">
        <label for="phone">เบอร์โทรศัพท์ <span class="opt">(ใช้เข้าสู่ระบบ)</span></label>
        <input id="phone" name="phone" type="tel" inputmode="tel" autocomplete="tel" required
               placeholder="08x-xxx-xxxx" value="<?= h($v['phone']) ?>">
        <?= ferr($err, 'phone') ?>
      </div>

      <div class="<?= $cls('pin') ?>">
        <label for="pin">ตั้ง PIN 4 หลัก <span class="opt">(ใช้เข้าสู่ระบบ · จดจำไว้)</span></label>
        <div class="pin-wrap">
          <input id="pin" name="pin" type="password" inputmode="numeric" pattern="\d{4}" maxlength="4"
                 autocomplete="new-password" required placeholder="••••">
          <button type="button" class="pin-eye" id="pinEye" aria-label="แสดง PIN" aria-pressed="false">
            <span class="eye-on"><?= icon('eye', 22) ?></span><span class="eye-off" hidden><?= icon('eye-off', 22) ?></span>
          </button>
        </div>
        <?= ferr($err, 'pin') ?>
      </div>
      <?php endif; ?>

      <div class="grid-2">
        <div class="field">
          <label for="line_id">LINE ID</label>
          <input id="line_id" name="line_id" type="text" maxlength="60" placeholder="ไม่บังคับ" value="<?= h($v['line_id']) ?>">
        </div>
        <div class="<?= $cls('province') ?>">
          <label for="province">จังหวัด</label>
          <input id="province" name="province" type="text" list="provinces" maxlength="60" required value="<?= h($v['province']) ?>">
          <?= ferr($err, 'province') ?>
        </div>
      </div>
      <datalist id="provinces"><?php foreach (PROVINCES as $p) echo '<option value="' . h($p) . '">'; ?></datalist>

      <fieldset class="field" style="border:0; padding:0; margin:0">
        <legend class="field-label" style="padding:0; margin-bottom:8px">ท่านอยู่กลุ่มไหน</legend>
        <div class="choice-grid cols-2">
          <label class="choice">
            <input type="radio" name="group" value="1" <?= $v['group'] === '1' ? 'checked' : '' ?> required>
            <span class="choice-card"><b>กลุ่ม 1 <span style="white-space:nowrap">ศิษย์พระต้นธาตุ</span></b><small>เคยทำบุญกับกลุ่ม · แนบสลิป</small></span>
          </label>
          <label class="choice">
            <input type="radio" name="group" value="2" <?= $v['group'] === '2' ? 'checked' : '' ?>>
            <span class="choice-card"><b>กลุ่ม 2 ผู้มาใหม่</b><small>รับได้ถ้าพระเหลือจากกลุ่ม 1</small></span>
          </label>
        </div>
        <?= ferr($err, 'group') ?>
      </fieldset>

      <fieldset class="field" style="border:0; padding:0; margin:0">
        <legend class="field-label" style="padding:0; margin-bottom:8px">วิธีรับพระ</legend>
        <div class="pill-row">
          <label class="choice">
            <input type="radio" name="method" value="1" <?= $v['method'] === '1' ? 'checked' : '' ?> required>
            <span class="pill">รับกับมือพระอาจารย์</span>
          </label>
          <label class="choice">
            <input type="radio" name="method" value="2" <?= $v['method'] === '2' ? 'checked' : '' ?>>
            <span class="pill">จัดส่งทางไปรษณีย์</span>
          </label>
        </div>
        <div class="muted small" style="margin-top:6px">แนะนำให้มารับกับมือพระอาจารย์ · <b>รับแทนกันไม่ได้</b> ต้องมารับด้วยตัวเอง</div>
        <?= ferr($err, 'method') ?>
      </fieldset>

      <fieldset class="field" style="border:0; padding:0; margin:0">
        <legend class="field-label" style="padding:0; margin-bottom:8px">เริ่มปฏิบัติเมื่อไร</legend>
        <div class="choice-grid cols-2">
          <label class="choice">
            <input type="radio" name="started" value="today" <?= $v['started'] !== 'before' ? 'checked' : '' ?>>
            <span class="choice-card"><b>เริ่มวันนี้</b><small>นับ 30 วันจากวันสมัคร</small></span>
          </label>
          <label class="choice">
            <input type="radio" name="started" value="before" <?= $v['started'] === 'before' ? 'checked' : '' ?>>
            <span class="choice-card"><b>ปฏิบัติมาก่อนแล้ว</b><small>นับจากวันที่เริ่มจริง</small></span>
          </label>
        </div>
        <div class="<?= $cls('start_date') ?>" id="startBox" style="margin-top:10px" <?= $v['started'] === 'before' ? '' : 'hidden' ?>>
          <label for="start_date">วันที่เริ่มปฏิบัติจริง</label>
          <input id="start_date" name="start_date" type="date" min="<?= h($minStart) ?>" max="<?= h($yesterday) ?>"
                 value="<?= h($v['start_date']) ?>">
          <div class="muted small">ย้อนได้ถึง <?= h(thai_date_short($minStart)) ?> · กรอกบันทึกช่วงก่อนสมัครได้ภายใน
            <?= setting_int('catchup_days', 7) ?> วันหลังสมัคร</div>
          <?= ferr($err, 'start_date') ?>
        </div>
      </fieldset>

      <div class="ack-box">
        <label class="check-row" for="ack" style="font-size:15px">
          <input id="ack" name="ack" type="checkbox" value="1" required <?= !empty($_POST['ack']) ? 'checked' : '' ?>>
          <span>รับทราบว่า แม้ปฏิบัติครบแล้ว <b>หากองค์พระหมดก่อน ก็จะไม่ได้รับ</b> เปลี่ยนเป็นบุญกุศล ติดตัวไปแทน และยินยอมให้เก็บข้อมูลเพื่อใช้แจกองค์พระเท่านั้น
            (<a href="/rules.php" target="_blank">อ่านกติกา</a>)</span>
        </label>
        <?= ferr($err, 'ack') ?>
      </div>
    </div>

    <div class="action-bar">
      <button type="submit" class="btn btn-primary" <?= $state['can_register'] ? '' : 'disabled' ?>>
        <?= $state['can_register'] ? 'ถัดไป' : h($state['label']) ?>
      </button>
    </div>
  </form>
  <script>
    document.querySelectorAll('input[name=started]').forEach(function (r) {
      r.addEventListener('change', function () {
        document.getElementById('startBox').hidden = document.querySelector('input[name=started]:checked').value !== 'before';
      });
    });
    // ปุ่มรูปตา: แสดง/ซ่อน PIN (แทนช่องยืนยัน PIN)
    var eye = document.getElementById('pinEye');
    if (eye) eye.addEventListener('click', function () {
      var pin = document.getElementById('pin'), show = pin.type === 'password';
      pin.type = show ? 'text' : 'password';
      eye.setAttribute('aria-pressed', show ? 'true' : 'false');
      eye.setAttribute('aria-label', show ? 'ซ่อน PIN' : 'แสดง PIN');
      eye.querySelector('.eye-on').hidden = show;
      eye.querySelector('.eye-off').hidden = !show;
    });
  </script>
<?php page_foot();
