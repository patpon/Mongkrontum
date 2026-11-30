-- เพิ่มช่อง "คำนำหน้าชื่อ" (นาย/นาง/นางสาว/พระ/สามเณร/แม่ชี) ในตาราง users (30 พ.ย. 2569)
-- แทนช่อง "เพศ" ที่ตัดออก · ใช้กับ DB ที่ import schema.sql รุ่นก่อนหน้าไปแล้ว
-- ถ้าขึ้น "Duplicate column name 'name_prefix'" = เคยรันแล้ว ไม่ต้องทำอะไร
-- PIN 4 หลัก: ไม่ต้องแก้ DB (เก็บเป็น hash) — บัญชีเดิมที่ตั้ง 6 หลักยังเข้าระบบได้

ALTER TABLE users
  ADD COLUMN name_prefix ENUM('mr','mrs','miss','monk','novice','nun') NULL
    COMMENT 'คำนำหน้า: นาย/นาง/นางสาว/พระ/สามเณร/แม่ชี' AFTER id;

-- เฉพาะกรณีเคยรันไฟล์เดิม (เพิ่มช่อง gender) ไปแล้ว ให้รันบรรทัดนี้ด้วย:
-- ALTER TABLE users DROP COLUMN gender;
