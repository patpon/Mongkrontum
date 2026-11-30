-- Phase 2 Admin (1 ธ.ค. 2569) — รันใน phpMyAdmin (ฐาน ajpatpon_mongkol) ครั้งเดียว ก่อนอัปโหลดไฟล์ชุดใหม่
-- 1) ตารางประกาศข่าว + แจ้งเตือนส่วนตัว
-- 2) users.news_seen_at (จุดแดง "ข่าวใหม่")
-- 3) ค่าตั้งใหม่: submit_open, queue_order
-- 4) ตั้ง Admin คนแรก (แก้เบอร์แล้วรันเอง — ดูท้ายไฟล์)
-- ถ้าขึ้น "Duplicate column name 'news_seen_at'" = ข้อ 2 เคยรันแล้ว ข้ามได้

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS announcements (
  id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  title           VARCHAR(160) NOT NULL,
  body            TEXT         NOT NULL,
  pinned          TINYINT(1)   NOT NULL DEFAULT 0,
  is_published    TINYINT(1)   NOT NULL DEFAULT 1   COMMENT '0 = ซ่อน (ไม่ลบทิ้ง)',
  published_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  created_by      INT UNSIGNED NULL,
  updated_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_ann_pub (is_published, pinned, published_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS notifications (
  id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id         INT UNSIGNED NOT NULL,
  type            VARCHAR(30)  NOT NULL               COMMENT 'approved / rejected / out_of_stock / review / info',
  message         VARCHAR(500) NOT NULL,
  read_at         DATETIME     NULL,
  created_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_noti_user (user_id, read_at),
  CONSTRAINT fk_noti_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE users
  ADD COLUMN news_seen_at DATETIME NULL COMMENT 'เปิดหน้าข่าวสารล่าสุดเมื่อไร (จุดแดง)' AFTER pdpa_consent_at;

INSERT IGNORE INTO settings (`key`, `value`, note) VALUES
  ('submit_open', '1',            'เปิด(1)/ปิด(0) ปุ่ม "ส่งขอรับพระ" ของสมาชิกที่ปฏิบัติครบ'),
  ('queue_order', 'submitted_at', 'เรียงรายการรอตรวจ + "อนุมัติทั้งหมด" ตาม submitted_at (ส่งขอรับก่อน) / completed_at (ปฏิบัติครบก่อน) — รอพระอาจารย์ยืนยัน');

-- ─────────────────────────────────────────────────────────────
--  ตั้ง Admin (พี่ลภแก้เบอร์เป็นของจริง แล้วลบ -- หน้าบรรทัด UPDATE ก่อนรัน)
--  ต้องสมัครในแอปด้วยเบอร์นั้นก่อน · แนะนำ Admin ตั้ง PIN 6 หลัก
-- ─────────────────────────────────────────────────────────────
-- UPDATE users SET role = 'admin' WHERE phone = '08xxxxxxxx';
