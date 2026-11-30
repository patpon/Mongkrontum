<?php
// หลังบ้าน — ตั้งค่าระบบ (เฉพาะ key ใน ADMIN_SETTINGS) · ทุกการแก้บันทึกใน audit_logs
require dirname(__DIR__) . '/lib/core.php';
require dirname(__DIR__) . '/lib/admin.php';
require dirname(__DIR__) . '/lib/admin_layout.php';

require_admin();
$db = db();
$errors = [];

$current = $db->query('SELECT `key`, `value` FROM settings')->fetchAll(PDO::FETCH_KEY_PAIR);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $in = $_POST['s'] ?? [];
    $changes = [];
    foreach (ADMIN_SETTINGS as $section => $items) {
        foreach ($items as $key => $meta) {
            [$type, $label] = $meta;
            $v = $type === 'bool' ? (!empty($in[$key]) ? '1' : '0') : trim((string)($in[$key] ?? ''));
            if ($type === 'date' && $v !== '' && !valid_ymd($v))                     { $errors[] = "$label: วันที่ไม่ถูกต้อง"; continue; }
            if ($type === 'int' && ($v === '' || !ctype_digit($v) || (int)$v > 100000)) { $errors[] = "$label: ต้องเป็นตัวเลข"; continue; }
            if ($type === 'select' && !array_key_exists($v, $meta[3]))              { $errors[] = "$label: ค่าไม่ถูกต้อง"; continue; }
            $v = mb_substr($v, 0, 500);
            if (($current[$key] ?? null) !== $v) $changes[$key] = $v;
        }
    }
    if (!empty($changes['pickup_end_g1']) && !empty($in['pickup_start_g1']) && $changes['pickup_end_g1'] < $in['pickup_start_g1']) {
        $errors[] = 'กลุ่ม 1 วันสุดท้าย ต้องไม่ก่อนวันแรก';
    }
    if (!$errors) {
        $up = $db->prepare('INSERT INTO settings (`key`, `value`) VALUES (?, ?) ON DUPLICATE KEY UPDATE `value`=VALUES(`value`)');
        foreach ($changes as $k => $v) {
            $up->execute([$k, $v]);
            audit('settings', null, "$k: " . mb_substr((string)($current[$k] ?? ''), 0, 80) . ' → ' . mb_substr($v, 0, 80));
        }
        flash($changes ? 'บันทึกค่าตั้งแล้ว ' . count($changes) . ' รายการ' : 'ไม่มีอะไรเปลี่ยน', $changes ? 'ok' : 'info');
        redirect('/admin/settings.php');
    }
    $current = array_merge($current, $changes);
}

admin_head('ตั้งค่า', 'settings');
?>
    <div class="admin-head"><div><h1 class="admin-title">ตั้งค่าระบบ</h1>
      <div class="admin-sub">จำนวนพระทั้งหมด แก้ได้ที่หน้า <a href="/admin/">ภาพรวม</a></div></div></div>

    <?php notice(flash()); ?>
    <?php if ($errors) notice(['type' => 'error', 'msg' => implode('<br>', array_map('h', $errors))]); ?>

    <form method="post" style="display:flex; flex-direction:column; gap:20px">
      <?= csrf_field() ?>
      <?php foreach (ADMIN_SETTINGS as $section => $items): ?>
        <section class="panel">
          <div class="panel-head"><h2 class="panel-title"><?= h($section) ?></h2></div>
          <div class="panel-body" style="gap:0">
          <?php foreach ($items as $key => $meta): [$type, $label, $hint] = $meta; $v = (string)($current[$key] ?? ''); $fid = 's_' . $key; ?>
            <div class="set-row">
              <label for="<?= $fid ?>"><?= h($label) ?><?php if ($hint): ?><small><?= h($hint) ?></small><?php endif; ?></label>
              <div>
              <?php if ($type === 'bool'): ?>
                <label class="check-row" style="align-items:center"><input id="<?= $fid ?>" type="checkbox" name="s[<?= $key ?>]" value="1"<?= $v === '1' ? ' checked' : '' ?>><span><?= $v === '1' ? 'เปิด' : 'ปิด' ?></span></label>
              <?php elseif ($type === 'select'): ?>
                <select id="<?= $fid ?>" name="s[<?= $key ?>]" class="ctl">
                  <?php foreach ($meta[3] as $ov => $ol): ?><option value="<?= h($ov) ?>"<?= $v === $ov ? ' selected' : '' ?>><?= h($ol) ?></option><?php endforeach; ?>
                </select>
              <?php elseif ($type === 'textarea'): ?>
                <textarea id="<?= $fid ?>" name="s[<?= $key ?>]" class="ctl-area" maxlength="500"><?= h($v) ?></textarea>
              <?php else: ?>
                <input id="<?= $fid ?>" name="s[<?= $key ?>]" class="ctl" value="<?= h($v) ?>"
                       type="<?= $type === 'date' ? 'date' : ($type === 'int' ? 'number' : 'text') ?>"<?= $type === 'int' ? ' min="0"' : '' ?>>
              <?php endif; ?>
              </div>
            </div>
          <?php endforeach; ?>
          </div>
        </section>
      <?php endforeach; ?>
      <div class="btn-row"><button class="btn-sm primary" style="height:48px; padding:0 24px" data-confirm="บันทึกค่าตั้ง? มีผลกับสมาชิกทันที">บันทึกค่าตั้ง</button></div>
    </form>
<?php admin_foot();
