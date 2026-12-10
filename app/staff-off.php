<?php
// ทีมงานวันรับพระ (Staff) ที่ถูกปิดสิทธิ์ — ข้อความนุ่มนวลแทน 403 / หน้าสมัคร · 10 ธ.ค. 69
//   มาจาก: require_staff() (เปิดหน้าเช็กอิน/มอบพระ) และ application_required() (ทีมงานที่ไม่ได้สมัครโครงการ)
require __DIR__ . '/lib/core.php';
require __DIR__ . '/lib/layout.php';

auth_required();
$me = current_user();
if (($me['role'] ?? '') !== 'staff') redirect('/');                 // ไม่ใช่ทีมงาน → หน้าแรก
if (is_active_staff()) redirect('/admin/checkin.php');              // เปิดสิทธิ์คืนแล้ว → ไปทำงานต่อ
$hasApp = (bool)my_application();

page_head('วันนี้ทีมงานครบแล้ว');
?>
  <div style="min-height:100vh; display:flex; align-items:center; justify-content:center; padding:24px 16px">
    <div class="card" style="max-width:380px; width:100%; text-align:center; align-items:center; padding:32px 20px 24px; gap:14px">
      <div style="width:72px; height:72px; border-radius:50%; background:var(--gold-tint); border:1px solid var(--gold-border); display:flex; align-items:center; justify-content:center">
        <?= icon('heart', 36, 'var(--gold)') ?>
      </div>
      <h1 style="margin:4px 0 0; font-family:var(--font-head); font-weight:600; font-size:24px; color:var(--navy)">วันนี้ทีมงานครบแล้ว</h1>
      <p style="margin:0; font-size:17px; line-height:1.7; color:var(--text-2)">วันนี้เจ้าหน้าที่ช่วยงานรับองค์พระครบจำนวนแล้ว</p>
      <p style="margin:0; font-size:17px; line-height:1.7; color:var(--text-2)">ขออนุโมทนาบุญกับความตั้งใจของท่าน หากมีรอบถัดไป ทีมงานจะติดต่อท่านอีกครั้ง</p>
      <div style="width:100%; background:var(--gold-tint); border:1px solid var(--gold-border); color:var(--gold-text); border-radius:14px; padding:12px; font-size:17px; font-weight:600">สาธุ อนุโมทนาบุญ</div>
      <?php if ($hasApp): ?>
        <a href="/progress.php" class="btn btn-primary" style="margin-top:4px"><?= icon('home', 22) ?>กลับหน้าของฉัน</a>
      <?php endif; ?>
      <form method="post" action="/auth.php" style="width:100%; margin:0">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="logout">
        <button type="submit" class="btn btn-outline"><?= icon('logout', 22) ?>ออกจากระบบ</button>
      </form>
    </div>
  </div>
<?php page_foot();
