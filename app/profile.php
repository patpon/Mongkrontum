<?php
// ข้อมูลของฉัน — สมาชิกแก้ ชื่อ-นามสกุล / ชื่อใน Facebook / LINE / จังหวัด เองได้ (พิมพ์ชื่อผิดตอนสมัคร)
// คำนำหน้าชื่อ + เบอร์โทร แก้เองไม่ได้ (คำนำหน้ามีผลกับการยกเว้นข้อศีล) → ติดต่อทีมงาน
// หลังได้รับอนุมัติแล้ว (ชื่อใช้พิมพ์บัตรรับประกัน) → ติดต่อทีมงาน
require __DIR__ . '/lib/core.php';
require __DIR__ . '/lib/layout.php';
require __DIR__ . '/lib/provinces.php';

$me  = current_user();
if (!$me) redirect('/auth.php?next=' . rawurlencode('/profile.php'));
$app = my_application();
$locked = $app && in_array($app['status'], ['approved', 'received', 'shipped'], true);

$v = ['name' => $me['display_name'], 'nickname' => $me['nickname'] ?? '', 'line_id' => $me['line_id'] ?? '', 'province' => $me['province'] ?? ''];
$err = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$locked) {
    csrf_check();
    foreach (array_keys($v) as $k) $v[$k] = trim(preg_replace('/\s+/u', ' ', (string)($_POST[$k] ?? '')));
    if (mb_strlen($v['name']) < 4)    $err['name'] = 'กรุณากรอกชื่อ-นามสกุล';
    if (mb_strlen($v['name']) > 120)  $err['name'] = 'ชื่อยาวเกินไป';
    if ($v['nickname'] === '')           $err['nickname'] = 'กรุณากรอกชื่อใน Facebook';
    if (mb_strlen($v['nickname']) > 120) $err['nickname'] = 'ชื่อใน Facebook ยาวเกินไป';
    if (mb_strlen($v['line_id']) > 60)   $err['line_id'] = 'LINE ID ยาวเกินไป';
    if (!$v['province'] || mb_strlen($v['province']) > 60) $err['province'] = 'กรุณากรอกจังหวัด';

    if (!$err) {
        db()->prepare('UPDATE users SET display_name=?, nickname=?, line_id=?, province=? WHERE id=?')
            ->execute([$v['name'], $v['nickname'] ?: null, $v['line_id'] ?: null, $v['province'], uid()]);
        flash('บันทึกข้อมูลแล้ว', 'ok');
        redirect('/profile.php');
    }
}

function perr(array $err, string $k): string {
    return isset($err[$k]) ? '<div class="err">' . h($err[$k]) . '</div>' : '';
}
$cls = fn(string $k) => isset($err[$k]) ? 'field has-err' : 'field';

page_head('ข้อมูลของฉัน');
top_bar('ข้อมูลของฉัน', '/progress.php');
?>
  <form method="post" class="form-wrap" novalidate>
    <?= csrf_field() ?>
    <div class="form-body">
      <?php notice(flash()); ?>
      <?php if ($err) notice(['type' => 'error', 'msg' => 'กรุณาตรวจสอบช่องที่มีข้อความสีแดง']); ?>
      <?php if ($locked) notice(['type' => 'info', 'msg' => 'ได้รับอนุมัติแล้ว ชื่อนี้ใช้ทำบัตรรับประกันพระ — ถ้าต้องแก้ <b>ติดต่อทีมงานในกลุ่ม Facebook</b>']); ?>

      <div class="kv"><span>คำนำหน้า</span><b><?= h(NAME_PREFIX[$me['name_prefix'] ?? ''] ?? '-') ?></b></div>
      <div class="kv"><span>เบอร์โทร (ใช้เข้าระบบ)</span><b><?= h(format_phone($me['phone'])) ?></b></div>
      <p class="muted small" style="margin:0">คำนำหน้าหรือเบอร์โทรผิด แจ้งทีมงานในกลุ่ม Facebook ให้แก้ให้</p>

      <fieldset <?= $locked ? 'disabled' : '' ?> style="border:0; padding:0; margin:0; display:flex; flex-direction:column; gap:16px">
        <div class="<?= $cls('name') ?>">
          <label for="name">ชื่อ-นามสกุล <span class="opt">(ไม่ต้องใส่คำนำหน้า)</span></label>
          <input id="name" name="name" type="text" autocomplete="name" maxlength="120" required value="<?= h($v['name']) ?>">
          <?= perr($err, 'name') ?>
        </div>
        <div class="<?= $cls('nickname') ?>">
          <label for="nickname">ชื่อใน Facebook</label>
          <input id="nickname" name="nickname" type="text" maxlength="120" required value="<?= h($v['nickname']) ?>">
          <?= perr($err, 'nickname') ?>
        </div>
        <div class="grid-2">
          <div class="<?= $cls('line_id') ?>">
            <label for="line_id">LINE ID</label>
            <input id="line_id" name="line_id" type="text" maxlength="60" placeholder="ไม่บังคับ" value="<?= h($v['line_id']) ?>">
            <?= perr($err, 'line_id') ?>
          </div>
          <div class="<?= $cls('province') ?>">
            <label for="province">จังหวัด</label>
            <input id="province" name="province" type="text" list="provinces" maxlength="60" required value="<?= h($v['province']) ?>">
            <?= perr($err, 'province') ?>
          </div>
        </div>
        <datalist id="provinces"><?php foreach (PROVINCES as $p) echo '<option value="' . h($p) . '">'; ?></datalist>
      </fieldset>
    </div>

    <?php if (!$locked): ?>
    <div class="action-bar">
      <button type="submit" class="btn btn-primary">บันทึกข้อมูล</button>
    </div>
    <?php endif; ?>
  </form>
<?php page_foot();
