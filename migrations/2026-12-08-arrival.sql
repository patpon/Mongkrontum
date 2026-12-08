-- ═════════════════════════════════════════════════════════════
--  8 ธ.ค. 2569 · วันรับพระแบบ 2 จุด: ทางเข้า "เช็กอินเข้า — นั่งรอ" → ทางออก "จุดมอบพระ" (สแกนสติกเกอร์)
--  เพิ่มเวลาที่มาถึง (arrived_at) + ทีมงานที่กด (arrived_by) · ทางออกเรียงคนถัดไปตาม arrived_at
--  รันใน phpMyAdmin → แท็บ SQL · รันครั้งเดียว · ต้องรันก่อนอัปโหลดไฟล์ชุดนี้
-- ═════════════════════════════════════════════════════════════

ALTER TABLE applications
  ADD COLUMN arrived_at DATETIME     NULL COMMENT 'วันรับพระ: เช็กอินทางเข้าแล้ว (นั่งรอ) เมื่อไร' AFTER qr_token,
  ADD COLUMN arrived_by INT UNSIGNED NULL COMMENT 'admin ที่กดเช็กอินเข้า' AFTER arrived_at,
  ADD KEY idx_app_arrived (arrived_at);
