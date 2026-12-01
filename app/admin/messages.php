<?php
// หลังบ้าน — ข้อความจากสมาชิก (ขอแก้บันทึกเก่า / สอบถาม) · ตอบแล้วสมาชิกได้แจ้งเตือนที่ "ข่าวสาร"
require dirname(__DIR__) . '/lib/core.php';
require dirname(__DIR__) . '/lib/admin.php';
require dirname(__DIR__) . '/lib/admin_layout.php';
require_once dirname(__DIR__) . '/lib/messages.php';

require_admin();
$db    = db();
$u     = (int)($_GET['u'] ?? $_POST['u'] ?? 0);
$error = '';

/** สมาชิก + ใบสมัคร (ถ้ามี) */
$member = null;
if ($u) {
    $st = $db->prepare('SELECT us.id, us.name_prefix, us.display_name, us.nickname, us.phone, us.line_id,
                               a.id AS app_id, a.status, a.start_date
                        FROM users us LEFT JOIN applications a ON a.user_id = us.id WHERE us.id = ?');
    $st->execute([$u]);
    $member = $st->fetch() ?: null;
    if (!$member) { http_response_code(404); exit('ไม่พบสมาชิก'); }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $member && ($_POST['action'] ?? '') === 'delete_thread') {
    // ลบบทสนทนาที่จบแล้ว — ลบข้อความทั้งหมดของสมาชิกคนนี้ (ทั้งสองฝั่ง) + แจ้งเตือน "ทีมงานตอบ" ที่ชี้มาหน้านี้ · กู้คืนไม่ได้ · มี audit
    csrf_check();
    $db->beginTransaction();
    $del = $db->prepare('DELETE FROM member_messages WHERE user_id=?');
    $del->execute([$u]);
    $n = $del->rowCount();
    $db->prepare("DELETE FROM notifications WHERE user_id=? AND (type='message' OR message LIKE 'ทีมงานตอบข้อความของท่าน%')")->execute([$u]);
    $db->commit();
    audit('message_delete', $member['app_id'] ? (int)$member['app_id'] : null, 'ลบบทสนทนากับ ' . full_name($member) . ' · ' . $n . ' ข้อความ');
    flash('ลบบทสนทนากับ ' . h(full_name($member)) . ' แล้ว (' . $n . ' ข้อความ)', 'ok');
    redirect('/admin/messages.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $member) {
    csrf_check();
    $body = trim(str_replace("\r\n", "\n", (string)($_POST['body'] ?? '')));
    if ($body === '') {
        $error = 'กรุณาพิมพ์คำตอบ';
    } elseif (mb_strlen($body) > MSG_MAX) {
        $error = 'คำตอบยาวเกิน ' . MSG_MAX . ' ตัวอักษร';
    } else {
        $db->beginTransaction();
        $db->prepare("INSERT INTO member_messages (user_id, from_admin, sender_id, topic, body) VALUES (?,1,?,'general',?)")
           ->execute([$u, uid(), $body]);
        $db->prepare('UPDATE member_messages SET read_at=NOW() WHERE user_id=? AND from_admin=0 AND read_at IS NULL')->execute([$u]);
        notify($u, 'message', msg_notice_text($body));
        $db->commit();
        audit('message_reply', $member['app_id'] ? (int)$member['app_id'] : null, mb_substr($body, 0, 120));
        flash('ส่งคำตอบแล้ว — สมาชิกจะเห็นแจ้งเตือนที่เมนู "ข่าวสาร"', 'ok');
        redirect('/admin/messages.php?u=' . $u . '#reply');
    }
}

if ($member) {
    $thread = msg_thread($u);
    $db->prepare('UPDATE member_messages SET read_at=NOW() WHERE user_id=? AND from_admin=0 AND read_at IS NULL')->execute([$u]);
} else {
    // รายการห้องสนทนา: ยังไม่อ่านขึ้นก่อน แล้วเรียงตามข้อความล่าสุด
    $threads = $db->query("SELECT t.user_id, t.last_id, t.unread, t.n, m.body, m.topic, m.ref_date, m.from_admin, m.created_at,
                                  us.name_prefix, us.display_name, us.nickname, a.id AS app_id
                           FROM (SELECT user_id, MAX(id) AS last_id, COUNT(*) AS n,
                                        SUM(from_admin = 0 AND read_at IS NULL) AS unread
                                 FROM member_messages GROUP BY user_id) t
                           JOIN member_messages m ON m.id = t.last_id
                           JOIN users us ON us.id = t.user_id
                           LEFT JOIN applications a ON a.user_id = t.user_id
                           ORDER BY (t.unread > 0) DESC, t.last_id DESC
                           LIMIT 200")->fetchAll();
}

admin_head('ข้อความสมาชิก', 'messages');
?>
<?php if (!$member): ?>
    <div class="admin-head"><div><h1 class="admin-title">ข้อความสมาชิก</h1>
      <div class="admin-sub">สมาชิกส่งจากหน้า "ข้อความถึงทีมงาน" ในแอป · ตอบแล้วสมาชิกได้แจ้งเตือนที่เมนู "ข่าวสาร"</div></div></div>
    <?php notice(flash()); ?>

    <section class="panel">
      <div class="panel-head"><h2 class="panel-title">ห้องสนทนา (<?= count($threads) ?>)</h2></div>
      <?php if (!$threads): ?><div class="empty">ยังไม่มีข้อความจากสมาชิก</div><?php endif; ?>
      <?php foreach ($threads as $t): ?>
        <a class="msg-row<?= $t['unread'] ? ' is-unread' : '' ?>" href="/admin/messages.php?u=<?= (int)$t['user_id'] ?>">
          <div class="msg-row-main">
            <b><?= h(full_name($t)) ?></b><?= $t['nickname'] ? ' <span class="muted">(' . h($t['nickname']) . ')</span>' : '' ?>
            <?php if ($t['unread']): ?><span class="badge badge-red">ใหม่ <?= (int)$t['unread'] ?></span><?php endif; ?>
            <?php if (!$t['from_admin'] && $t['topic'] === 'edit'): ?><span class="badge badge-gold">ขอแก้บันทึก<?= $t['ref_date'] ? ' ' . h(thai_date_short($t['ref_date'])) : '' ?></span><?php endif; ?>
            <div class="msg-row-text"><?= $t['from_admin'] ? '<span class="muted">ทีมงาน:</span> ' : '' ?><?= h(mb_strimwidth(str_replace("\n", ' ', $t['body']), 0, 140, '…')) ?></div>
          </div>
          <div class="muted small" style="white-space:nowrap"><?= h(msg_when($t['created_at'])) ?></div>
        </a>
      <?php endforeach; ?>
    </section>

<?php else: ?>
    <div class="admin-head"><div>
      <a href="/admin/messages.php" class="small"><?= icon('back', 16) ?> ข้อความทั้งหมด</a>
      <h1 class="admin-title"><?= h(full_name($member)) ?><?= $member['nickname'] ? ' <span class="muted" style="font-size:18px">(' . h($member['nickname']) . ')</span>' : '' ?></h1>
      <div class="admin-sub">
        <?= $member['status'] ? status_badge($member['status']) : '<span class="badge badge-gray">ยังไม่สมัครรับพระ</span>' ?>
        <?= $member['phone'] ? ' · โทร ' . h($member['phone']) : '' ?><?= $member['line_id'] ? ' · LINE ' . h($member['line_id']) : '' ?>
      </div></div>
      <?php if ($member['app_id']): ?>
        <?php $lastEdit = null; foreach ($thread as $m) if (!$m['from_admin'] && $m['ref_date']) $lastEdit = $m['ref_date']; ?>
        <a class="btn-sm" href="/admin/member.php?id=<?= (int)$member['app_id'] ?><?= $lastEdit ? '&d=' . $lastEdit : '' ?>#logfor"><?= icon('edit', 18) ?><?= $lastEdit ? 'แก้บันทึกวันที่ ' . h(thai_date_short($lastEdit)) : 'เปิดหน้าสมาชิก' ?></a>
      <?php endif; ?>
    </div>
    <?php notice(flash()); ?>

    <section class="panel">
      <div class="panel-body msg-thread">
        <?php foreach ($thread as $m): ?>
          <div class="msg <?= $m['from_admin'] ? 'msg-out' : 'msg-in' ?>">
            <?php if (!$m['from_admin'] && $m['topic'] === 'edit'): ?>
              <div class="msg-tag"><?= icon('edit', 14) ?>ขอแก้บันทึก<?= $m['ref_date'] ? 'วันที่ ' . h(thai_date_short($m['ref_date'])) : '' ?></div>
            <?php endif; ?>
            <div class="msg-body"><?= msg_html($m['body']) ?></div>
            <div class="msg-meta"><?= $m['from_admin'] ? 'ทีมงาน · ' . h($m['sender_name'] ?? '-') : 'สมาชิก' ?> · <?= h(msg_when($m['created_at'])) ?></div>
          </div>
        <?php endforeach; ?>
        <?php if (!$thread): ?><div class="empty">ยังไม่มีข้อความ — พิมพ์ด้านล่างเพื่อส่งถึงสมาชิกคนนี้</div><?php endif; ?>
      </div>
    </section>

    <form method="post" class="panel" id="reply">
      <?= csrf_field() ?><input type="hidden" name="u" value="<?= (int)$member['id'] ?>">
      <div class="panel-head"><h2 class="panel-title">ตอบกลับ</h2></div>
      <div class="panel-body">
        <?php if ($error) notice(['type' => 'error', 'msg' => h($error)]); ?>
        <textarea name="body" class="ctl-area" maxlength="<?= MSG_MAX ?>" required
                  placeholder="เช่น แก้บันทึกวันที่ 2 ธ.ค. เป็นสมาธิ 60 นาทีให้แล้ว อนุโมทนาบุญ"><?= $error ? h((string)($_POST['body'] ?? '')) : '' ?></textarea>
        <div class="btn-row"><button class="btn-sm primary"><?= icon('send', 18) ?>ส่งคำตอบ</button>
          <span class="muted small">แก้บันทึกให้ที่หน้าสมาชิก → "บันทึกแทน" แล้วค่อยตอบว่าแก้ให้แล้ว</span></div>
      </div>
    </form>

    <?php if ($thread): ?>
    <form method="post" class="panel">
      <?= csrf_field() ?><input type="hidden" name="u" value="<?= (int)$member['id'] ?>"><input type="hidden" name="action" value="delete_thread">
      <div class="panel-body btn-row">
        <button class="btn-sm danger" data-confirm="ลบบทสนทนากับ <?= h(full_name($member)) ?> ทั้งหมด <?= count($thread) ?> ข้อความ? ทั้งทีมงานและสมาชิกจะไม่เห็นอีก และกู้คืนไม่ได้"><?= icon('trash', 18) ?>ลบบทสนทนานี้</button>
        <span class="muted small">ใช้เมื่อเรื่องจบแล้ว · ลบทั้งสองฝั่ง กู้คืนไม่ได้ · มีบันทึกในประวัติการทำงาน</span>
      </div>
    </form>
    <?php endif; ?>
<?php endif; ?>
<?php admin_foot();
