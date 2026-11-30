<?php
// กติกาฉบับเต็ม (สาธารณะ) — เนื้อหาจาก mongkrontum-webapp-plan.md ข้อ 2
require __DIR__ . '/lib/core.php';
require __DIR__ . '/lib/layout.php';

$video = setting('video_url', '');
$g1s = setting('pickup_start_g1', '');
$g1  = thai_date_range($g1s, setting('pickup_end_g1', ''));
$g2  = setting('pickup_start_g2', '') ? thai_date_short(setting('pickup_start_g2')) : 'รอพระอาจารย์ประกาศ';
$rounds = [
    'รอบเช้า' => setting('round_morning', '08:00–10:00'),
    'รอบบ่าย' => setting('round_afternoon', '13:00–16:00'),
    'รอบค่ำ'  => setting('round_evening', '17:00–20:00'),
];
$latestStart = $g1s ? thai_date_short(date('Y-m-d', strtotime($g1s . ' -' . (REQ_SILA5_DAYS + REQ_SILA8_DAYS) . ' days'))) : '';
$teacherMsg  = setting('teacher_message', '');

page_head('กติกา');
top_bar('กติกาฉบับเต็ม', '/');
?>
  <div class="form-body prose">
    <?php if ($video && preg_match('~^https://~', $video)): ?>
      <a href="<?= h($video) ?>" class="btn btn-outline" target="_blank" rel="noopener"><?= icon('play', 22) ?>ดูคลิปอธิบายกติกา</a>
    <?php endif; ?>

    <h2>จำนวนพระ</h2>
    <p style="margin:0">พระกริ่งมงคลธรรม สร้าง 1,250 องค์ — บรรจุกรุ 100 องค์ ถวายพระอาจารย์ธีรศักดิ์ 500 องค์
      <b>มอบแด่สาธุชน 650 องค์</b> (1 คน ได้ 1 องค์)</p>

    <h2>กลุ่มผู้รับ</h2>
    <table>
      <tr><th>กลุ่ม</th><th>รับพระ</th></tr>
      <tr><td><b>กลุ่ม 1 ศิษย์พระต้นธาตุ</b> (มีสิทธิ์รับก่อน)<br>เคยทำบุญ/ร่วมกิจกรรมกับกลุ่มก่อนวันประกาศ — แนบสลิปยืนยัน (คนที่หลวงพี่รู้จักไม่ต้องแนบ)</td><td><?= h($g1) ?></td></tr>
      <tr><td><b>กลุ่ม 2 ผู้มาใหม่</b><br>ได้รับเมื่อพระเหลือจากกลุ่ม 1</td><td><?= h($g2) ?></td></tr>
    </table>
    <p style="margin:0"><b>รับที่วัด วันละ 3 รอบ</b> — <?= h(implode(' · ', array_map(fn($n, $t) => "$n $t น.", array_keys($rounds), $rounds))) ?>
      เลือกวันและรอบที่สะดวกได้เอง</p>
    <ul>
      <li>ควร<b>มารับองค์พระกับมือพระอาจารย์</b> · <b>รับแทนกันไม่ได้</b> ต้องมารับด้วยตัวเอง</li>
      <li>กลุ่ม 1 เลือกรับทางไปรษณีย์ได้ · กลุ่ม 2 ส่งไปรษณีย์ได้ถ้าพระยังเหลือ</li>
      <li>พระอาจารย์เป็นผู้อนุมัติคิว และกำหนดจำนวนรับพระในแต่ละรอบ</li>
    </ul>

    <h2>เงื่อนไข 3 ข้อ</h2>
    <ol>
      <li><b>ทาน</b> — ทำบุญวัดไหนก็ได้ รวมอย่างน้อย <?= REQ_DONATION_BAHT ?> บาท (แนบรูป/สลิปได้ ไม่บังคับ)</li>
      <li><b>ศีล 30 วัน</b> — ศีล 5 จำนวน <?= REQ_SILA5_DAYS ?> วัน และศีล 8 จำนวน <?= REQ_SILA8_DAYS ?> วัน (ไม่ต้องติดกัน) · <b>พระภิกษุ สามเณร และแม่ชี ได้รับการยกเว้นข้อนี้</b> (ทำ 2 ข้อ คือ ทาน และภาวนา)</li>
      <li><b>ภาวนา</b> — นั่งสมาธิ รวม <?= REQ_MEDITATION_MIN / 60 ?> ชั่วโมง นับเฉพาะครั้งที่นั่ง <?= MIN_MEDITATION_SESSION ?> นาทีขึ้นไป (แนววิชชาธรรมกาย)</li>
    </ol>

    <h2>การนับวัน</h2>
    <ul>
      <li>นับ 30 วัน <b>ตั้งแต่วันที่สมัคร</b></li>
      <li>ถ้า<b>ปฏิบัติมาก่อนสมัคร</b> เลือกวันที่เริ่มจริงตอนสมัครได้ และกรอกบันทึกช่วงก่อนสมัครได้ภายใน <?= setting_int('catchup_days', 7) ?> วันหลังสมัคร</li>
      <li>ถ้า 30 วันยังไม่ครบ <b>ทำต่อได้จนครบ</b> ไม่ต้องเริ่มใหม่</li>
      <li>บันทึกย้อนหลังได้ไม่เกิน <?= setting_int('backdate_limit_days', 3) ?> วัน</li>
      <?php if ($latestStart): ?><li>อยากทันรับวันแรก ควรเริ่มปฏิบัติภายใน <?= h($latestStart) ?></li><?php endif; ?>
    </ul>

    <?php notice(['type' => 'warn', 'msg' => 'โปรแกรมนี้ช่วยบันทึก ทาน ศีล ภาวนา เท่านั้น <b>สิทธิ์ในการรับพระอยู่ที่พระอาจารย์กำหนด</b>'
        . ' · แม้ปฏิบัติครบแล้ว <b>หากองค์พระหมดก่อน ก็จะไม่ได้รับ</b> · เงื่อนไขทั้งหมดถือสัจจะเป็นสำคัญ พระอาจารย์อาจสุ่มตรวจ']); ?>

    <?php if ($teacherMsg): ?>
      <h2>ข้อความจากพระอาจารย์</h2>
      <p style="margin:0"><?= nl2br(h($teacherMsg)) ?></p>
    <?php endif; ?>

    <h2>ข้อมูลส่วนบุคคล</h2>
    <p style="margin:0">ระบบเก็บชื่อ เบอร์โทร LINE ID จังหวัด และรูป/สลิปที่ท่านแนบ เพื่อใช้แจกพระเท่านั้น
      ไม่เก็บเลขบัตรประชาชน และจะลบข้อมูลเมื่อแจกพระเสร็จ</p>
  </div>

  <div class="action-bar">
    <a href="/" class="btn btn-outline">กลับหน้าแรก</a>
  </div>
<?php page_foot();
