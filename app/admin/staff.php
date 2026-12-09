<?php
// หลังบ้าน — ทีมงานวันรับพระ (Staff) · 9 ธ.ค. 69
//   Staff เห็นแค่ 2 เมนู: เช็กอิน (ทางเข้า) + มอบพระ (ทางออก) · ไม่ต้องสมัครโครงการ
//   Admin เพิ่มด้วย ชื่อ + เบอร์ → ระบบสุ่ม PIN 4 หลักให้ (เบอร์ที่เป็นสมาชิกอยู่แล้ว = เพิ่มสิทธิ์ให้บัญชีเดิม ใช้ PIN เดิม)
//   ปิด/เปิดสิทธิ์รายคน (บัญชียังอยู่) · ตั้ง PIN ใหม่
require dirname(__DIR__) . '/lib/core.php';
require dirname(__DIR__) . '/lib/admin.php';
require dirname(__DIR__) . '/lib/admin_layout.php';

require_admin();
$db   = db();
$self = '/admin/staff.php';
$newPin = fn() => str_pad((string)random_int(0, 9999), 4, '0', STR_PAD_LEFT);
$pinMsg = fn(string $who, string $pin) => 'PIN ของ ' . h($who) . ': <b style="font-size:22px; letter-spacing:4px">' . $pin . '</b> — แจ้งทีมงานเอง (ระบบจะไม่แสดงซ้ำ)';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $do  = (string)($_POST['do'] ?? '');
    $uid = (int)($_POST['uid'] ?? 0);

    if ($do === 'add') {
        $name  = trim(mb_substr(preg_replace('/\s+/u', ' ', (string)($_POST['name'] ?? '')), 0, 120));
        $phone = normalize_phone((string)($_POST['phone'] ?? ''));
        if ($name === '' || !$phone) { flash('กรอกชื่อ และเบอร์โทร 10 หลักให้ถูกต้อง', 'error'); redirect($self); }
        $st = $db->prepare('SELECT * FROM users WHERE phone=?');
        $st->execute([$phone]);
        $u = $st->fetch();
        if ($u && $u['role'] === 'admin') {
            flash(h(full_name($u)) . ' เป็น Admin อยู่แล้ว (เห็นทุกเมนูรวมเช็กอิน/มอบพระ)', 'warn');
        } elseif ($u && $u['role'] === 'staff') {
            $db->prepare('UPDATE users SET staff_enabled=1 WHERE id=?')->execute([$u['id']]);
            audit('staff_on', null, full_name($u) . ' · ' . $phone);
            flash(h(full_name($u)) . ' เป็นทีมงานอยู่แล้ว — เปิดสิทธิ์ให้แล้ว', 'ok');
        } elseif ($u) {   // สมาชิกที่สมัครโครงการอยู่แล้ว → เพิ่มสิทธิ์ Staff ใช้ PIN เดิม
            $db->prepare("UPDATE users SET role='staff', staff_enabled=1 WHERE id=? AND role='user'")->execute([$u['id']]);
            audit('staff_add', null, full_name($u) . ' · ' . $phone . ' · สมาชิกเดิม');
            flash('เพิ่ม ' . h(full_name($u)) . ' เป็นทีมงานแล้ว — เป็นสมาชิกอยู่แล้ว <b>ใช้ PIN เดิม</b> (ลืม PIN กด "ตั้ง PIN ใหม่")', 'ok');
        } else {
            $pin = $newPin();
            $db->prepare("INSERT INTO users (display_name, phone, role, staff_enabled, password_hash) VALUES (?, ?, 'staff', 1, ?)")
               ->execute([$name, $phone, password_hash($pin, PASSWORD_DEFAULT)]);
            audit('staff_add', null, $name . ' · ' . $phone);
            flash('เพิ่ม ' . h($name) . ' เป็นทีมงานแล้ว · เข้าระบบด้วยเบอร์ ' . h(format_phone($phone)) . ' · ' . $pinMsg($name, $pin), 'ok');
        }
        redirect($self);
    }

    $st = $db->prepare("SELECT * FROM users WHERE id=? AND role='staff'");
    $st->execute([$uid]);
    $u = $st->fetch();
    if (!$u) { flash('ไม่พบทีมงานคนนี้', 'error'); redirect($self); }

    if ($do === 'off' || $do === 'on') {
        $db->prepare('UPDATE users SET staff_enabled=? WHERE id=?')->execute([$do === 'on' ? 1 : 0, $u['id']]);
        audit('staff_' . $do, null, full_name($u) . ' · ' . $u['phone']);
        flash(($do === 'on' ? 'เปิด' : 'ปิด') . 'สิทธิ์ ' . h(full_name($u)) . ' แล้ว', 'ok');
    } elseif ($do === 'pin') {
        $pin = $newPin();
        $db->prepare('UPDATE users SET password_hash=? WHERE id=?')->execute([password_hash($pin, PASSWORD_DEFAULT), $u['id']]);
        audit('staff_pin', null, full_name($u) . ' · ' . $u['phone']);
        flash('ตั้ง PIN ใหม่แล้ว · ' . $pinMsg(full_name($u), $pin), 'ok');
    } else {
        flash('ไม่รู้จักคำสั่งนี้', 'error');
    }
    redirect($self);
}

// รายชื่อทีมงาน + สมัครโครงการไหม + ทำงานล่าสุด (จากประวัติการทำงาน)
$rows = $db->query("SELECT u.*, a.id AS app_id,
                           (SELECT COUNT(*) FROM audit_logs l WHERE l.admin_id = u.id AND l.action IN ('mark_arrived','mark_received')) AS n_done,
                           (SELECT MAX(l.created_at) FROM audit_logs l WHERE l.admin_id = u.id) AS last_at
                      FROM users u LEFT JOIN applications a ON a.user_id = u.id
                     WHERE u.role = 'staff' ORDER BY u.staff_enabled DESC, u.display_name")->fetchAll();
$hid = fn(string $do, int $uid) => csrf_field() . '<input type="hidden" name="do" value="' . $do . '"><input type="hidden" name="uid" value="' . $uid . '">';

admin_head('ทีมงานวันรับพระ', 'staff');
?>
    <div class="admin-head">
      <div>
        <h1 class="admin-title">ทีมงานวันรับพระ</h1>
        <div class="admin-sub">ทีมงานเข้าระบบด้วย <b>เบอร์โทร + PIN</b> แล้วเห็นแค่ 2 เมนู: <b>เช็กอิน (ทางเข้า)</b> และ <b>มอบพระ (ทางออก)</b> · ไม่ต้องสมัครโครงการ · ทุกครั้งที่กดจะบันทึกชื่อทีมงานไว้ใน "ประวัติการทำงาน"</div>
      </div>
    </div>
    <?php notice(flash()); ?>

    <section class="panel">
      <div class="panel-head"><h2 class="panel-title">เพิ่มทีมงาน</h2></div>
      <form method="post" class="panel-body" style="gap:10px">
        <?= csrf_field() ?><input type="hidden" name="do" value="add">
        <div style="display:flex; flex-wrap:wrap; gap:10px; align-items:flex-end">
          <div style="flex:2; min-width:200px"><label class="small" for="name" style="display:block"><b>ชื่อ</b></label>
            <input id="name" name="name" class="ctl" maxlength="120" required placeholder="เช่น สมชาย ใจดี (ทีมทางเข้า)"></div>
          <div style="flex:1; min-width:170px"><label class="small" for="phone" style="display:block"><b>เบอร์โทร</b></label>
            <input id="phone" name="phone" class="ctl" type="tel" inputmode="numeric" maxlength="12" required placeholder="08x-xxx-xxxx"></div>
          <button class="btn-sm primary"><?= icon('plus', 18) ?>เพิ่มทีมงาน</button>
        </div>
        <small class="muted">ระบบสุ่ม PIN 4 หลักให้ แสดงครั้งเดียว — จดแล้วแจ้งทีมงานเอง · ถ้าเบอร์นี้เป็นสมาชิกที่สมัครโครงการอยู่แล้ว จะเพิ่มสิทธิ์ให้บัญชีเดิม (ใช้ PIN เดิม และยังใช้หน้าสมาชิกของตัวเองได้)</small>
      </form>
    </section>

    <section class="panel">
      <div class="panel-head"><h2 class="panel-title">รายชื่อทีมงาน · <?= count($rows) ?> คน</h2></div>
      <?php if (!$rows): ?>
        <div class="empty">ยังไม่มีทีมงาน — เพิ่มด้วยฟอร์มด้านบน</div>
      <?php else: ?>
      <div class="table-wrap"><table class="tbl">
        <thead><tr><th>ชื่อ</th><th>เบอร์โทร</th><th>สิทธิ์</th><th>สมัครโครงการ</th><th>เช็กอิน/มอบพระ</th><th>ใช้งานล่าสุด</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($rows as $r): $on = (int)$r['staff_enabled'] === 1; ?>
          <tr>
            <td class="who"><?= $r['app_id'] ? '<a href="/admin/member.php?id=' . (int)$r['app_id'] . '">' . h(full_name($r)) . '</a>' : h(full_name($r)) ?></td>
            <td><?= h(format_phone($r['phone'])) ?></td>
            <td><?= $on ? '<span class="badge badge-green">ใช้งานได้</span>' : '<span class="badge badge-gray">ปิดสิทธิ์</span>' ?></td>
            <td><?= $r['app_id'] ? 'สมัครแล้ว' : '<span class="muted">ไม่ได้สมัคร</span>' ?></td>
            <td><?= (int)$r['n_done'] ?> ครั้ง</td>
            <td class="muted"><?= $r['last_at'] ? h(thai_date_short(substr($r['last_at'], 0, 10))) . ' ' . h(substr($r['last_at'], 11, 5)) . ' น.' : '-' ?></td>
            <td><div class="btn-row" style="justify-content:flex-end">
              <form method="post"><?= $hid('pin', (int)$r['id']) ?><button class="btn-sm" data-confirm="ตั้ง PIN ใหม่ให้ <?= h(full_name($r)) ?>? (PIN เดิมใช้ไม่ได้อีก)">ตั้ง PIN ใหม่</button></form>
              <?php if ($on): ?>
                <form method="post"><?= $hid('off', (int)$r['id']) ?><button class="btn-sm danger" data-confirm="ปิดสิทธิ์ <?= h(full_name($r)) ?>? (เข้าหน้าเช็กอิน/มอบพระไม่ได้ · บัญชียังอยู่ เปิดคืนได้)">ปิดสิทธิ์</button></form>
              <?php else: ?>
                <form method="post"><?= $hid('on', (int)$r['id']) ?><button class="btn-sm green">เปิดสิทธิ์</button></form>
              <?php endif; ?>
            </div></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table></div>
      <?php endif; ?>
    </section>
<?php admin_foot();
