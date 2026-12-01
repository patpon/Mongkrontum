-- โค้ดองค์พระ (5 ธ.ค. 2569) — รันใน phpMyAdmin ครั้งเดียว (หลัง 2026-12-04-phase3-pickup.sql) ก่อนอัปโหลดไฟล์ชุดใหม่
-- องค์พระมีเลขตอก/เลเซอร์ + QR หลังกล่อง → จับคู่กับผู้รับตอนส่งมอบ (รับแล้ว/ส่งแล้ว)
-- ถ้าขึ้น "Duplicate column name 'amulet_no'" = เคยรันแล้ว ข้ามได้

SET NAMES utf8mb4;

ALTER TABLE applications
  ADD COLUMN amulet_no SMALLINT UNSIGNED NULL COMMENT 'โค้ดองค์พระ (เลขบนองค์พระ) — 1 องค์ 1 คน' AFTER received_by,
  ADD UNIQUE KEY uq_app_amulet (amulet_no);

INSERT IGNORE INTO settings (`key`, `value`, note) VALUES
  ('amulet_no_min', '1',    'โค้ดองค์พระ เลขแรก'),
  ('amulet_no_max', '1250', 'โค้ดองค์พระ เลขสุดท้าย (สร้าง 1,250 องค์ — รอยืนยันช่วงเลขจริง)'),
  ('amulet_digits', '4',    'จำนวนหลักของโค้ดองค์พระ เช่น 4 = 0001');
