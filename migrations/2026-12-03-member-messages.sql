-- ═════════════════════════════════════════════════════════════
--  3 ธ.ค. 2569 · ข้อความสมาชิก ↔ ทีมงาน (ขอแก้บันทึกเก่า / สอบถาม)
--  รันใน phpMyAdmin → แท็บ Import หรือ SQL · รันครั้งเดียว
-- ═════════════════════════════════════════════════════════════

CREATE TABLE IF NOT EXISTS member_messages (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id     INT UNSIGNED  NOT NULL               COMMENT 'สมาชิกเจ้าของเรื่อง (1 คน = 1 ห้องสนทนากับทีมงาน)',
  from_admin  TINYINT(1)    NOT NULL DEFAULT 0     COMMENT '1 = ทีมงานตอบ · 0 = สมาชิกเขียน',
  sender_id   INT UNSIGNED  NULL                   COMMENT 'ผู้เขียนจริง (admin คนไหนตอบ)',
  topic       VARCHAR(20)   NOT NULL DEFAULT 'general' COMMENT 'edit = ขอแก้บันทึก · general = สอบถาม/แจ้งเรื่องอื่น',
  ref_date    DATE          NULL                   COMMENT 'วันที่ของบันทึกที่ขอแก้ (topic = edit)',
  body        VARCHAR(1000) NOT NULL,
  read_at     DATETIME      NULL                   COMMENT 'อีกฝั่งเปิดอ่านแล้ว',
  created_at  DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_msg_user (user_id, id),
  KEY idx_msg_unread (from_admin, read_at),
  CONSTRAINT fk_msg_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
