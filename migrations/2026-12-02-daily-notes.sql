-- ═════════════════════════════════════════════════════════════
--  2 ธ.ค. 2569 · หมายเหตุรายวัน (บันทึกสั้นๆ ในหน้าบันทึก — พระอาจารย์ขอ)
--  รันใน phpMyAdmin → แท็บ Import หรือ SQL · รันครั้งเดียว
-- ═════════════════════════════════════════════════════════════

CREATE TABLE IF NOT EXISTS daily_notes (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id     INT UNSIGNED NOT NULL,
  log_date    DATE         NOT NULL,
  note        VARCHAR(500) NOT NULL                COMMENT 'บันทึกสั้นๆ ของวันนั้น (สมาชิกเขียนเอง)',
  entered_by  INT UNSIGNED NULL                    COMMENT 'admin ที่กรอกแทน — NULL = เขียนเอง',
  created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_note_day (user_id, log_date),
  CONSTRAINT fk_note_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
