-- เพิ่มช่อง "เพศ" (ชาย / หญิง / นักบวช) ในตาราง users (30 พ.ย. 2569)
-- ใช้กับ DB ที่ import schema.sql รุ่นก่อนหน้าไปแล้ว
-- ถ้าขึ้น "Duplicate column name 'gender'" = เคยรันแล้ว ไม่ต้องทำอะไร
-- PIN 4 หลัก: ไม่ต้องแก้ DB (เก็บเป็น hash) — บัญชีเดิมที่ตั้ง 6 หลักยังเข้าระบบได้

ALTER TABLE users
  ADD COLUMN gender ENUM('male','female','clergy') NULL COMMENT 'เพศ: ชาย / หญิง / นักบวช' AFTER nickname;
