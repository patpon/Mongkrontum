-- ─────────────────────────────────────────────────────────────
--  ระบบรับพระกริ่งมงคลธรรม — โครงสร้างฐานข้อมูล (MySQL 5.7+/MariaDB 10.3+)
--  ตามแผนข้อ 5 · Import ผ่าน phpMyAdmin ได้ทันที
--  ⚠️ ไม่เก็บเลขบัตรประชาชน (PDPA) — ใช้เบอร์โทรกันซ้ำ
-- ─────────────────────────────────────────────────────────────
SET NAMES utf8mb4;
SET time_zone = '+07:00';

-- ผู้สมัคร + Admin
CREATE TABLE IF NOT EXISTS users (
  id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name_prefix     ENUM('mr','mrs','miss','monk','novice','nun') NULL COMMENT 'คำนำหน้า: นาย/นาง/นางสาว/พระ/สามเณร/แม่ชี',
  display_name    VARCHAR(120) NOT NULL                COMMENT 'ชื่อ-นามสกุล (ไม่รวมคำนำหน้า)',
  nickname        VARCHAR(120) NULL                    COMMENT 'ชื่อเล่น / ชื่อ Facebook',
  phone           CHAR(10)     NOT NULL                COMMENT 'เบอร์โทร 10 หลัก ใช้ login + กันซ้ำ 1 คน 1 องค์',
  line_id         VARCHAR(60)  NULL,
  province        VARCHAR(60)  NULL,
  role            ENUM('user','admin','staff') NOT NULL DEFAULT 'user' COMMENT 'staff = ทีมงานวันรับพระ (เห็นแค่เช็กอิน/มอบพระ)',
  staff_enabled   TINYINT(1)   NOT NULL DEFAULT 1      COMMENT 'Staff: 1 = ใช้งานได้ · 0 = ปิดสิทธิ์',
  password_hash   VARCHAR(255) NOT NULL                COMMENT 'hash ของ PIN 4 หลัก (บัญชีก่อน 1 ธ.ค. 69 อาจเป็น 6 หลัก)',
  pdpa_consent_at DATETIME     NULL                    COMMENT 'เวลาที่กดยินยอมเก็บข้อมูล',
  news_seen_at    DATETIME     NULL                    COMMENT 'เปิดหน้าข่าวสารล่าสุดเมื่อไร (จุดแดง)',
  created_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_users_phone (phone),
  KEY idx_users_name (display_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ใบสมัครรับพระ (1 คน 1 ใบ)
CREATE TABLE IF NOT EXISTS applications (
  id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id         INT UNSIGNED NOT NULL,
  group_code      ENUM('1.1','1.2','2.1','2.2') NOT NULL COMMENT '1=ศิษย์พระต้นธาตุ 2=ผู้มาใหม่ / .1=รับที่วัด .2=จัดส่ง',
  status          ENUM('practicing','completed','pending_review','approved','received','shipped',
                       'rejected','out_of_stock','withdrawn') NOT NULL DEFAULT 'practicing',
  start_date      DATE         NULL                    COMMENT 'วันเริ่มนับปฏิบัติ — ตั้งต้น = วันที่สมัคร หรือวันที่ปฏิบัติมาก่อน (ล็อก — Admin แก้ได้เท่านั้น)',
  completed_at    DATETIME     NULL                    COMMENT 'เวลาที่ระบบเห็นว่าครบ 3 ข้อ',
  days_used       SMALLINT UNSIGNED NULL               COMMENT 'จำนวนวันที่ใช้จนครบ',
  verify_method   ENUM('slip','monk') NULL             COMMENT 'กลุ่ม 1: ยืนยันด้วยสลิป / หลวงพี่รับรอง',
  verified_by     INT UNSIGNED NULL                    COMMENT 'admin users.id ที่ยืนยันกลุ่ม 1',
  ack_rules_at    DATETIME     NOT NULL                COMMENT 'กดรับทราบ "พระหมดก่อน = ไม่ได้รับ"',
  submitted_at    DATETIME     NULL                    COMMENT 'ส่งขอรับพระ (Phase 2)',
  queue_no        SMALLINT UNSIGNED NULL,
  approved_at     DATETIME     NULL,
  approved_by     INT UNSIGNED NULL,
  pickup_slot_id  INT UNSIGNED NULL                    COMMENT 'Phase 3: รอบรับที่วัด (pickup_slots.id)',
  slot_booked_at  DATETIME     NULL                    COMMENT 'เลือกวัน/รอบเมื่อไร',
  qr_token        CHAR(32)     NULL                    COMMENT 'ใน QR บัตรคิว (สุ่ม — ไม่มีข้อมูลส่วนตัว)',
  arrived_at      DATETIME     NULL                    COMMENT 'วันรับพระ: เช็กอินทางเข้าแล้ว (นั่งรอ) เมื่อไร',
  arrived_by      INT UNSIGNED NULL                    COMMENT 'admin ที่กดเช็กอินเข้า',
  received_at     DATETIME     NULL                    COMMENT 'รับพระแล้ว / ส่งแล้ว เมื่อไร',
  received_by     INT UNSIGNED NULL                    COMMENT 'admin ที่กด',
  amulet_no       SMALLINT UNSIGNED NULL               COMMENT 'โค้ดองค์พระ (เลขบนองค์พระ) — 1 องค์ 1 คน',
  admin_note      VARCHAR(500) NULL,
  created_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_app_user (user_id),
  UNIQUE KEY uq_app_queue (queue_no),
  UNIQUE KEY uq_app_qr (qr_token),
  UNIQUE KEY uq_app_amulet (amulet_no),
  KEY idx_app_slot (pickup_slot_id),
  KEY idx_app_arrived (arrived_at),
  KEY idx_app_status (status),
  KEY idx_app_group (group_code),
  CONSTRAINT fk_app_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- สลิปเคยทำบุญกับกลุ่ม (กลุ่ม 1)
CREATE TABLE IF NOT EXISTS evidence (
  id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  application_id  INT UNSIGNED NOT NULL,
  file_path       VARCHAR(255) NOT NULL                COMMENT 'path ใน STORAGE_DIR (ไม่ใช่ public)',
  note            VARCHAR(255) NULL,
  created_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_evidence_app (application_id),
  CONSTRAINT fk_evidence_app FOREIGN KEY (application_id) REFERENCES applications(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- บันทึกปฏิบัติรายวัน (1 คน 1 วัน 1 ประเภท — แก้ซ้ำได้ในวันเดียวกัน)
--   sila5 / sila8 : 1 แถว = 1 วัน (วันเดียวกันมีได้อย่างใดอย่างหนึ่ง — คุมในโค้ด)
--   meditation    : minutes = นาทีรวมของวันนั้น (นับเข้าเงื่อนไขเฉพาะ ≥ 30)
--   donation      : amount = ยอดทำบุญของวันนั้น
CREATE TABLE IF NOT EXISTS practice_logs (
  id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id         INT UNSIGNED NOT NULL,
  log_date        DATE         NOT NULL,
  type            ENUM('sila5','sila8','meditation','donation') NOT NULL,
  minutes         SMALLINT UNSIGNED NULL,
  amount          DECIMAL(10,2) NULL,
  photo_path      VARCHAR(255) NULL,
  note            VARCHAR(255) NULL,
  entered_by      INT UNSIGNED NULL                    COMMENT 'admin ที่กรอกแทน (ผู้สูงอายุ) — NULL = กรอกเอง',
  created_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_log_day_type (user_id, log_date, type),
  KEY idx_log_user_type (user_id, type, log_date),
  CONSTRAINT fk_log_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- หมายเหตุรายวัน (บันทึกสั้นๆ — 2 ธ.ค. 69)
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

-- ข้อความสมาชิก ↔ ทีมงาน (3 ธ.ค. 69)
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

-- รอบนัดรับที่วัด (Phase 3)
CREATE TABLE IF NOT EXISTS pickup_slots (
  id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  slot_date       DATE         NOT NULL,
  round_code      ENUM('morning','afternoon','evening') NOT NULL DEFAULT 'morning' COMMENT 'เช้า / บ่าย / ค่ำ',
  slot_time       VARCHAR(30)  NOT NULL                COMMENT 'เช่น 08:00–10:00 (คัดจากค่าตั้งตอนสร้างรอบ)',
  group_no        TINYINT UNSIGNED NOT NULL DEFAULT 1  COMMENT 'วันนี้ของกลุ่ม 1 หรือ 2',
  capacity        SMALLINT UNSIGNED NOT NULL DEFAULT 30,
  booked          SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  is_open         TINYINT(1)   NOT NULL DEFAULT 1      COMMENT '0 = ปิดรอบนี้ (คนที่จองไว้แล้วยังอยู่)',
  created_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_slot_round (slot_date, round_code),
  KEY idx_slot_date (slot_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ข้อมูลจัดส่ง (Phase 3)
CREATE TABLE IF NOT EXISTS deliveries (
  id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  application_id  INT UNSIGNED NOT NULL,
  recipient_name  VARCHAR(120) NULL,
  recipient_phone CHAR(10)     NULL,
  address         TEXT         NULL,
  postcode        CHAR(5)      NULL,
  carrier         VARCHAR(40)  NULL,
  tracking_no     VARCHAR(60)  NULL,
  shipped_at      DATETIME     NULL,
  -- ค่าจัดส่ง (7 ธ.ค. 69 · migrations/2026-12-07-shipping-fee.sql)
  fee_amount      DECIMAL(10,2) NULL                 COMMENT 'ค่าส่งที่แจ้งสมาชิก (บาท) — ล็อกเมื่อส่งสลิปแล้ว',
  fee_status      VARCHAR(12)  NULL                  COMMENT 'NULL=ไม่เก็บ · unpaid · pending(รอตรวจสลิป) · paid · rejected(สลิปไม่ถูกต้อง) · waived(ยกเว้น)',
  fee_due_date    DATE         NULL                  COMMENT 'ต้องชำระภายในวันนี้',
  fee_slip_path   VARCHAR(255) NULL                  COMMENT 'สลิปค่าส่ง — path ใน STORAGE_DIR (เปิดผ่าน media.php)',
  fee_slip_at     DATETIME     NULL,
  fee_method      VARCHAR(10)  NULL                  COMMENT 'slip / cash',
  fee_note        VARCHAR(255) NULL                  COMMENT 'เหตุผลสลิปไม่ถูกต้อง / ยกเว้น (สมาชิกเห็น)',
  fee_paid_at     DATETIME     NULL,
  fee_checked_by  INT UNSIGNED NULL                  COMMENT 'users.id ผู้ตรวจ',
  refund_choice   VARCHAR(10)  NULL                  COMMENT 'จ่ายแล้วแต่ส่งไม่ได้: donate / refund',
  refund_account  VARCHAR(255) NULL                  COMMENT 'บัญชี/พร้อมเพย์ที่ขอรับเงินคืน (เห็นเฉพาะ Admin)',
  refunded_at     DATETIME     NULL,
  created_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_delivery_app (application_id),
  KEY idx_delivery_fee (fee_status, fee_due_date),
  CONSTRAINT fk_delivery_app FOREIGN KEY (application_id) REFERENCES applications(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- สต็อกพระ (แถวเดียว id=1)
-- ⚠️ ตอนอนุมัติ/ให้คิว: BEGIN; SELECT … FROM stock WHERE id=1 FOR UPDATE; … COMMIT;
CREATE TABLE IF NOT EXISTS stock (
  id              TINYINT UNSIGNED PRIMARY KEY,
  total           SMALLINT UNSIGNED NOT NULL           COMMENT 'จำนวนที่แจกสาธุชน',
  allocated       SMALLINT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'อนุมัติ/จองแล้ว',
  delivered       SMALLINT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'รับแล้ว/ส่งแล้ว',
  updated_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT chk_stock CHECK (allocated <= total AND delivered <= allocated)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ตั้งค่าระบบ
CREATE TABLE IF NOT EXISTS settings (
  `key`           VARCHAR(60)  PRIMARY KEY,
  `value`         VARCHAR(500) NOT NULL DEFAULT '',
  note            VARCHAR(255) NULL,
  updated_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ใครทำอะไรเมื่อไร (Admin)
CREATE TABLE IF NOT EXISTS audit_logs (
  id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  admin_id        INT UNSIGNED NULL                    COMMENT 'NULL = ระบบทำเอง',
  action          VARCHAR(60)  NOT NULL,
  target_id       INT UNSIGNED NULL,
  detail          VARCHAR(500) NULL,
  created_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_audit_created (created_at),
  KEY idx_audit_target (action, target_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ประกาศข่าวจากพระอาจารย์/ทีมงาน (Phase 2)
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

-- แจ้งเตือนส่วนตัว เช่น "อนุมัติแล้ว เลขคิว 12" (Phase 2)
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

-- login ค้าง (ยกมาจาก TumDee)
CREATE TABLE IF NOT EXISTS remember_tokens (
  id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id         INT UNSIGNED NOT NULL,
  token_hash      CHAR(64)     NOT NULL,
  expires_at      DATETIME     NOT NULL,
  created_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_token (token_hash),
  KEY idx_token_user (user_id),
  CONSTRAINT fk_token_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- กันเดา PIN (ล็อก 15 นาทีเมื่อผิด 5 ครั้ง)
CREATE TABLE IF NOT EXISTS login_attempts (
  id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  phone           CHAR(10)     NOT NULL DEFAULT '',
  ip              VARCHAR(45)  NOT NULL DEFAULT '',
  success         TINYINT(1)   NOT NULL DEFAULT 0,
  attempted_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_attempt_time (attempted_at),
  KEY idx_attempt_phone (phone, attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ─────────────────────────────────────────────────────────────
--  ข้อมูลตั้งต้น
-- ─────────────────────────────────────────────────────────────
INSERT IGNORE INTO stock (id, total, allocated, delivered) VALUES (1, 650, 0, 0);

INSERT IGNORE INTO settings (`key`, `value`, note) VALUES
  ('registration_open',      '1',          'เปิด(1)/ปิด(0) รับสมัครใหม่ — คนเดิมยังบันทึกต่อได้'),
  ('submit_open',            '1',          'เปิด(1)/ปิด(0) ปุ่ม "ส่งขอรับพระ" ของสมาชิกที่ปฏิบัติครบ'),
  ('continue_log_after_approval', '1',     'เปิด(1)/ปิด(0) ให้สมาชิกที่อนุมัติแล้วบันทึกปฏิบัติต่อได้ (ไม่มีผลกับการตรวจ/เลขคิว)'),
  ('queue_order',            'submitted_at', 'เรียงรายการรอตรวจ + "อนุมัติทั้งหมด" ตาม submitted_at (ส่งขอรับก่อน) / completed_at (ปฏิบัติครบก่อน) — รอพระอาจารย์ยืนยัน'),
  ('pickup_start_g1',        '2027-03-21', 'วันแรกรับพระ กลุ่ม 1 (21 มี.ค. 2570)'),
  ('pickup_end_g1',          '2027-03-27', 'วันสุดท้ายรับพระ กลุ่ม 1 (27 มี.ค. 2570)'),
  ('pickup_start_g2',        '',           'วันเริ่มรับพระ กลุ่ม 2 — ว่าง = รอพระอาจารย์กำหนด (รับได้ถ้าพระเหลือจากกลุ่ม 1)'),
  ('pickup_g2_open',         '0',          'เปิด(1)/ปิด(0) ให้กลุ่ม 2 เลือกวัน/รอบรับพระ'),
  ('amulet_no_min',          '1',          'โค้ดองค์พระ เลขแรก'),
  ('amulet_no_max',          '1250',       'โค้ดองค์พระ เลขสุดท้าย (สร้าง 1,250 องค์ — รอยืนยันช่วงเลขจริง)'),
  ('amulet_digits',          '4',          'จำนวนหลักของโค้ดองค์พระ เช่น 4 = 0001'),
  ('amulet_sticker_style',   'a',          'แบบสติกเกอร์ QR ติดกล่องพระ a/b/c (พระอาจารย์เลือกที่หน้าโค้ดองค์พระ)'),
  ('verify_page_style',      'b',          'แบบหน้าตรวจสอบพระ a=ใบรับรอง / b=น้ำเงิน-ทอง / c=ผลตรวจสอบเรียบ (พระอาจารย์เลือกที่หน้าตั้งค่า)'),
  ('pickup_booking_open',    '1',          'เปิด(1)/ปิด(0) ให้สมาชิกที่อนุมัติแล้วเลือก/เปลี่ยนวัน-รอบรับพระ และกรอกที่อยู่จัดส่ง'),
  ('shipping_note',          '',           'ข้อความเรื่องจัดส่ง — แสดงในหน้ากรอกที่อยู่ · ว่าง = ไม่แสดง'),
  ('shipping_fee_enabled',   '0',          'เก็บค่าจัดส่งทางไปรษณีย์ 1/0 (ปิด = ส่งฟรี)'),
  ('shipping_fee',           '0',          'ค่าจัดส่งต่อ 1 องค์ (บาท) — กลุ่ม 1 และ 2 เท่ากัน'),
  ('shipping_pay_info',      '',           'วิธีโอนค่าส่ง: ชื่อบัญชี / ธนาคาร / พร้อมเพย์ (พระอาจารย์กรอก)'),
  ('shipping_fee_days',      '7',          'ต้องชำระค่าส่งภายในกี่วัน (เลยกำหนด = ถือว่าสละสิทธิ์ — พระอาจารย์กดเอง)'),
  ('postal_groups',          '1,2',        'กลุ่มที่รับทางไปรษณีย์ได้ (กลุ่ม 2 ใช้ได้เมื่อเปิด pickup_g2_open เท่านั้น)'),
  ('default_round_capacity', '30',         'ยอดรับพระตั้งต้นต่อรอบ — พระอาจารย์ให้ ~30–50 รอยืนยัน (7 วัน × 3 รอบ × 30 = 630)'),
  ('round_morning',          '08:00–10:00', 'เวลารอบเช้า'),
  ('round_afternoon',        '13:00–16:00', 'เวลารอบบ่าย'),
  ('round_evening',          '17:00–20:00', 'เวลารอบค่ำ'),
  ('teacher_message',        'หากปฏิบัติกิจกรรมครบแล้วไม่ได้รับองค์พระ ก็อย่าเสียใจ เวลาเราจากโลกนี้ไป เอาไปได้แค่บุญกุศล ที่ติดตัวไปข้ามภพข้ามชาติ จึงให้โอกาสในการสะสมความดีของเรา และร่วมมุทิตาจิตยินดีกับกลุ่มที่ 1 ที่ได้สะสมบุญมาก่อน', 'ข้อความจากพระอาจารย์ แสดงในแอป'),
  ('earliest_start_date',    '',           'วันเริ่มปฏิบัติย้อนหลังได้เร็วสุด (สำหรับคนที่ปฏิบัติมาก่อนสมัคร) — ว่าง = ย้อนได้ตาม backdate_limit_days'),
  ('backdate_limit_days',    '3',          'บันทึกย้อนหลังได้ไม่เกินกี่วัน'),
  ('catchup_days',           '7',          'กี่วันแรกหลังสมัคร ที่กรอกย้อนถึง start_date ได้ (คนที่ปฏิบัติมาก่อนสมัคร)'),
  ('near_full_percent',      '80',         'ขึ้นป้าย "ใกล้เต็ม" เมื่อ (อนุมัติ+รอตรวจ) ≥ % ของสต็อก'),
  ('auto_close_enabled',     '0',          'ปิดรับสมัครเองอัตโนมัติ (1=เปิดใช้)'),
  ('reserve_quota',          '50',         'โควตาสำรองก่อนปิดอัตโนมัติ'),
  ('sila8_counts_as_sila5',  '0',          'ศีล 8 ส่วนเกิน 3 วัน นับแทนศีล 5 ได้ไหม (รอพระอาจารย์ยืนยัน)'),
  ('video_url',              '',           'ลิงก์คลิปอธิบายกติกา'),
  ('facebook_group_url',     '',           'ลิงก์กลุ่ม Facebook สำหรับติดต่อทีมงาน');
