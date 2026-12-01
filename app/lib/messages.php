<?php
// ─────────────────────────────────────────────────────────────
//  messages.php — ข้อความสมาชิก ↔ ทีมงาน (1 สมาชิก = 1 ห้องสนทนา)
//  สมาชิก: /messages.php · ทีมงาน: /admin/messages.php
// ─────────────────────────────────────────────────────────────
const MSG_TOPIC = [
    'edit'    => 'ขอแก้บันทึกเก่า',
    'general' => 'สอบถาม / เรื่องอื่น',
];
const MSG_MAX         = 1000;   // ตัวอักษรต่อข้อความ
const MSG_PER_DAY_MAX = 10;     // สมาชิกส่งได้ไม่เกินวันละกี่ข้อความ (กันกดรัว)

/** ข้อความทั้งหมดของสมาชิกคนนี้ (เก่า → ใหม่) */
function msg_thread(int $userId): array {
    $st = db()->prepare('SELECT m.*, s.display_name AS sender_name
                         FROM member_messages m LEFT JOIN users s ON s.id = m.sender_id
                         WHERE m.user_id = ? ORDER BY m.id');
    $st->execute([$userId]);
    return $st->fetchAll();
}

/** จำนวนข้อความจากสมาชิกที่ทีมงานยังไม่เปิดอ่าน (ใช้ในเมนูหลังบ้าน) */
function msg_unread_for_admin(): int {
    static $n = null;
    if ($n === null) {
        try {
            $n = (int)db()->query('SELECT COUNT(*) FROM member_messages WHERE from_admin = 0 AND read_at IS NULL')->fetchColumn();
        } catch (PDOException $e) {
            $n = 0;   // ยังไม่ได้รัน migration 2026-12-03
        }
    }
    return $n;
}

/** 1 ธ.ค. 2569 · 14:05 น. */
function msg_when(string $dt): string {
    return thai_date_short(substr($dt, 0, 10)) . ' · ' . substr($dt, 11, 5) . ' น.';
}

/** ข้อความหลายบรรทัด → HTML ปลอดภัย */
function msg_html(string $s): string {
    return nl2br(h($s), false);
}
