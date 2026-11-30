<?php
// ข่าวสาร + แจ้งเตือนส่วนตัว (Phase 2) — ใช้ทั้งฝั่งสมาชิกและ Admin

/** ส่งแจ้งเตือนถึงสมาชิก 1 คน (แสดงในหน้าข่าวสาร + จุดแดง) */
function notify(int $user_id, string $type, string $message): void {
    db()->prepare('INSERT INTO notifications (user_id, type, message) VALUES (?,?,?)')
        ->execute([$user_id, $type, mb_substr($message, 0, 500)]);
}

/** จำนวนข่าวที่ยังไม่ได้เปิดดู = แจ้งเตือนที่ยังไม่อ่าน + ประกาศใหม่กว่าครั้งล่าสุดที่เปิดหน้าข่าว */
function unread_news_count(): int {
    if (!uid()) return 0;
    static $n = null;
    if ($n === null) {
        try {
            $st = db()->prepare("SELECT
                    (SELECT COUNT(*) FROM notifications WHERE user_id = ? AND read_at IS NULL)
                  + (SELECT COUNT(*) FROM announcements a, users u
                      WHERE u.id = ? AND a.is_published = 1 AND a.published_at <= NOW()
                        AND a.published_at > COALESCE(u.news_seen_at, '1970-01-01'))");
            $st->execute([uid(), uid()]);
            $n = (int)$st->fetchColumn();
        } catch (PDOException $e) {
            $n = 0;   // ยังไม่ได้รัน migration Phase 2 — ไม่ให้หน้าอื่นพัง
        }
    }
    return $n;
}

/** ข้อความหลายบรรทัด → HTML (escape + ขึ้นบรรทัดใหม่ + ลิงก์ http ให้กดได้) */
function text_html(string $s): string {
    $s = h($s);
    $s = preg_replace('~https?://[^\s<]+~u', '<a href="$0" target="_blank" rel="noopener">$0</a>', $s);
    return nl2br($s);
}
