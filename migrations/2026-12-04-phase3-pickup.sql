-- Phase 3 รอบรับพระ + QR + จัดส่ง (4 ธ.ค. 2569) — รันใน phpMyAdmin (ฐาน ajpatpon_mongkol) ครั้งเดียว ก่อนอัปโหลดไฟล์ชุดใหม่
-- 1) pickup_slots: รอบ (เช้า/บ่าย/ค่ำ) + กลุ่ม + เปิด/ปิดรอบ · 1 วัน 1 รอบ มีแถวเดียว
-- 2) applications: QR token + เวลาจองรอบ + รับพระแล้วเมื่อไร/ใครกด
-- 3) ค่าตั้งใหม่: pickup_booking_open, shipping_note
-- ⚠️ ตาราง pickup_slots ยังไม่เคยใช้ (ว่าง) — ถ้ามีข้อมูลทดสอบค้าง ให้ TRUNCATE ก่อน
-- ถ้าขึ้น "Duplicate column name" = เคยรันแล้ว ข้ามข้อนั้นได้

SET NAMES utf8mb4;

ALTER TABLE pickup_slots
  ADD COLUMN round_code ENUM('morning','afternoon','evening') NOT NULL DEFAULT 'morning' COMMENT 'เช้า / บ่าย / ค่ำ' AFTER slot_date,
  ADD COLUMN group_no   TINYINT UNSIGNED NOT NULL DEFAULT 1 COMMENT 'วันนี้ของกลุ่ม 1 หรือ 2' AFTER slot_time,
  ADD COLUMN is_open    TINYINT(1)       NOT NULL DEFAULT 1 COMMENT '0 = ปิดรอบนี้ (คนที่จองไว้แล้วยังอยู่)' AFTER booked,
  MODIFY capacity SMALLINT UNSIGNED NOT NULL DEFAULT 30,
  ADD UNIQUE KEY uq_slot_round (slot_date, round_code);

ALTER TABLE applications
  ADD COLUMN slot_booked_at DATETIME   NULL COMMENT 'เลือกวัน/รอบเมื่อไร' AFTER pickup_slot_id,
  ADD COLUMN qr_token       CHAR(32)   NULL COMMENT 'ใน QR บัตรคิว (สุ่ม — ไม่มีข้อมูลส่วนตัว)' AFTER slot_booked_at,
  ADD COLUMN received_at    DATETIME   NULL COMMENT 'รับพระแล้ว / ส่งแล้ว เมื่อไร' AFTER qr_token,
  ADD COLUMN received_by    INT UNSIGNED NULL COMMENT 'admin ที่กด' AFTER received_at,
  ADD UNIQUE KEY uq_app_qr (qr_token),
  ADD KEY idx_app_slot (pickup_slot_id);

INSERT IGNORE INTO settings (`key`, `value`, note) VALUES
  ('pickup_booking_open', '1', 'เปิด(1)/ปิด(0) ให้สมาชิกที่อนุมัติแล้วเลือก/เปลี่ยนวัน-รอบรับพระ และกรอกที่อยู่จัดส่ง'),
  ('shipping_note',       '',  'ข้อความแจ้งเรื่องจัดส่ง (ค่าส่ง / ส่งทางไหน) — รอพระอาจารย์ยืนยัน · ว่าง = ไม่แสดง');
