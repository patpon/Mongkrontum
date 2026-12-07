-- ═════════════════════════════════════════════════════════════
--  7 ธ.ค. 2569 · ค่าจัดส่งทางไปรษณีย์ — พระอาจารย์ตั้งยอด · สมาชิกแนบสลิป · พระอาจารย์ตรวจเอง
--  รันใน phpMyAdmin → แท็บ SQL · รันครั้งเดียว **ก่อน** อัปโหลดไฟล์ชุดใหม่
--  ถ้าขึ้น "Duplicate column name 'fee_amount'" = เคยรันแล้ว ข้ามส่วน ALTER ได้ (INSERT IGNORE รันซ้ำได้)
--  ค่าเริ่ม: ปิดเก็บค่าส่ง (shipping_fee_enabled = 0) → ส่งฟรีเหมือนเดิม จนพระอาจารย์เปิดที่หน้า "ตั้งค่า"
-- ═════════════════════════════════════════════════════════════

SET NAMES utf8mb4;

ALTER TABLE deliveries
  ADD COLUMN fee_amount     DECIMAL(10,2) NULL COMMENT 'ค่าส่งที่แจ้งสมาชิก (บาท) — ล็อกเมื่อส่งสลิปแล้ว' AFTER shipped_at,
  ADD COLUMN fee_status     VARCHAR(12)   NULL COMMENT 'NULL=ไม่เก็บ · unpaid · pending(รอตรวจสลิป) · paid · rejected(สลิปไม่ถูกต้อง) · waived(ยกเว้น)' AFTER fee_amount,
  ADD COLUMN fee_due_date   DATE          NULL COMMENT 'ต้องชำระภายในวันนี้ (นับจากวันบันทึกที่อยู่ / วันเปิดเก็บค่าส่ง)' AFTER fee_status,
  ADD COLUMN fee_slip_path  VARCHAR(255)  NULL COMMENT 'สลิปค่าส่ง — path ใน STORAGE_DIR (เปิดผ่าน media.php)' AFTER fee_due_date,
  ADD COLUMN fee_slip_at    DATETIME      NULL AFTER fee_slip_path,
  ADD COLUMN fee_method     VARCHAR(10)   NULL COMMENT 'slip / cash' AFTER fee_slip_at,
  ADD COLUMN fee_note       VARCHAR(255)  NULL COMMENT 'เหตุผลสลิปไม่ถูกต้อง / ยกเว้น (สมาชิกเห็น)' AFTER fee_method,
  ADD COLUMN fee_paid_at    DATETIME      NULL AFTER fee_note,
  ADD COLUMN fee_checked_by INT UNSIGNED  NULL COMMENT 'users.id ผู้ตรวจ' AFTER fee_paid_at,
  ADD COLUMN refund_choice  VARCHAR(10)   NULL COMMENT 'จ่ายแล้วแต่ส่งไม่ได้: donate / refund' AFTER fee_checked_by,
  ADD COLUMN refund_account VARCHAR(255)  NULL COMMENT 'บัญชี/พร้อมเพย์ที่ขอรับเงินคืน (เห็นเฉพาะ Admin)' AFTER refund_choice,
  ADD COLUMN refunded_at    DATETIME      NULL AFTER refund_account,
  ADD KEY idx_delivery_fee (fee_status, fee_due_date);

INSERT IGNORE INTO settings (`key`, `value`, note) VALUES
  ('shipping_fee_enabled', '0',  'เก็บค่าจัดส่งทางไปรษณีย์ 1/0 (ปิด = ส่งฟรี)'),
  ('shipping_fee',         '0',  'ค่าจัดส่งต่อ 1 องค์ (บาท) — กลุ่ม 1 และ 2 เท่ากัน'),
  ('shipping_pay_info',    '',   'วิธีโอนค่าส่ง: ชื่อบัญชี / ธนาคาร / พร้อมเพย์ (พระอาจารย์กรอก)'),
  ('shipping_fee_days',    '7',  'ต้องชำระค่าส่งภายในกี่วัน (เลยกำหนด = ถือว่าสละสิทธิ์ — พระอาจารย์กดเอง)'),
  ('shipping_note',        '',   'ข้อความเรื่องจัดส่ง — แสดงในหน้ากรอกที่อยู่');
