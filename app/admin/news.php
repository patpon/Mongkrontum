<?php
// หลังบ้าน — ประกาศข่าว (สมาชิกเห็นในหน้า "ข่าวสาร" + จุดแดง) · ไม่มีปุ่มลบ ใช้ "ซ่อน" แทน
require dirname(__DIR__) . '/lib/core.php';
require dirname(__DIR__) . '/lib/admin.php';
require dirname(__DIR__) . '/lib/admin_layout.php';

require_admin();
$db = db();
$error = '';
$edit  = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $do  = (string)($_POST['do'] ?? '');
    $aid = (int)($_POST['id'] ?? 0);

    if ($do === 'save') {
        $title  = trim(mb_substr((string)($_POST['title'] ?? ''), 0, 160));
        $body   = trim(mb_substr((string)($_POST['body'] ?? ''), 0, 5000));
        $pinned = !empty($_POST['pinned']) ? 1 : 0;
        if ($title === '' || $body === '') {
            $error = 'กรุณาใส่หัวข้อและเนื้อหา';
            $edit = ['id' => $aid, 'title' => $title, 'body' => $body, 'pinned' => $pinned];
        } elseif ($aid) {
            $db->prepare('UPDATE announcements SET title=?, body=?, pinned=? WHERE id=?')->execute([$title, $body, $pinned, $aid]);
            audit('announce_update', $aid, $title);
            flash('แก้ประกาศแล้ว', 'ok');
            redirect('/admin/news.php');
        } else {
            $db->prepare('INSERT INTO announcements (title, body, pinned, created_by) VALUES (?,?,?,?)')->execute([$title, $body, $pinned, uid()]);
            audit('announce_create', (int)$db->lastInsertId(), $title);
            flash('ลงประกาศแล้ว — สมาชิกจะเห็นจุดแดงที่เมนู "ข่าวสาร"', 'ok');
            redirect('/admin/news.php');
        }
    } elseif (in_array($do, ['pin', 'unpin', 'hide', 'show'], true) && $aid) {
        $sql = [
            'pin'   => 'UPDATE announcements SET pinned=1 WHERE id=?',
            'unpin' => 'UPDATE announcements SET pinned=0 WHERE id=?',
            'hide'  => 'UPDATE announcements SET is_published=0 WHERE id=?',
            'show'  => 'UPDATE announcements SET is_published=1 WHERE id=?',
        ][$do];
        $db->prepare($sql)->execute([$aid]);
        audit('announce_update', $aid, $do);
        flash(['pin' => 'ปักหมุดแล้ว', 'unpin' => 'เลิกปักหมุดแล้ว', 'hide' => 'ซ่อนประกาศแล้ว (สมาชิกไม่เห็น)', 'show' => 'แสดงประกาศอีกครั้งแล้ว'][$do], 'ok');
        redirect('/admin/news.php');
    }
}

if (!$edit && isset($_GET['edit'])) {
    $st = $db->prepare('SELECT * FROM announcements WHERE id=?');
    $st->execute([(int)$_GET['edit']]);
    $edit = $st->fetch() ?: null;
}
$list = $db->query('SELECT a.*, u.display_name AS by_name FROM announcements a LEFT JOIN users u ON u.id=a.created_by
                     ORDER BY a.is_published DESC, a.pinned DESC, a.published_at DESC LIMIT 100')->fetchAll();
$btn = fn(string $do, int $id, string $label, string $cls = '') =>
    '<form method="post">' . csrf_field() . '<input type="hidden" name="do" value="' . $do . '"><input type="hidden" name="id" value="' . $id . '">'
    . '<button class="btn-sm ' . $cls . '">' . $label . '</button></form>';

admin_head('ประกาศข่าว', 'news');
?>
    <div class="admin-head"><div><h1 class="admin-title">ประกาศข่าว</h1>
      <div class="admin-sub">สมาชิกเห็นในเมนู "ข่าวสาร" ของแอป พร้อมจุดแดงเมื่อมีข่าวใหม่ · ลิงก์ http:// กดได้อัตโนมัติ</div></div></div>

    <?php notice(flash()); ?>
    <?php if ($error) notice(['type' => 'error', 'msg' => h($error)]); ?>

    <form method="post" class="panel" id="form">
      <?= csrf_field() ?><input type="hidden" name="do" value="save"><input type="hidden" name="id" value="<?= (int)($edit['id'] ?? 0) ?>">
      <div class="panel-head"><h2 class="panel-title"><?= !empty($edit['id']) ? 'แก้ประกาศ' : 'เขียนประกาศใหม่' ?></h2>
        <?php if (!empty($edit['id'])): ?><a href="/admin/news.php">ยกเลิกการแก้</a><?php endif; ?></div>
      <div class="panel-body">
        <label class="small" for="title"><b>หัวข้อ</b></label>
        <input id="title" name="title" class="ctl" maxlength="160" required value="<?= h($edit['title'] ?? '') ?>" placeholder="เช่น ประกาศวันรับพระกลุ่ม 2">
        <label class="small" for="body"><b>เนื้อหา</b></label>
        <textarea id="body" name="body" class="ctl-area" style="min-height:160px" maxlength="5000" required><?= h($edit['body'] ?? '') ?></textarea>
        <label class="check-row"><input type="checkbox" name="pinned" value="1"<?= !empty($edit['pinned']) ? ' checked' : '' ?>><span>ปักหมุดไว้บนสุด</span></label>
        <div class="btn-row"><button class="btn-sm primary"><?= icon('megaphone', 18) ?><?= !empty($edit['id']) ? 'บันทึกการแก้' : 'ลงประกาศ' ?></button></div>
      </div>
    </form>

    <section class="panel">
      <div class="panel-head"><h2 class="panel-title">ประกาศทั้งหมด (<?= count($list) ?>)</h2></div>
      <?php if (!$list): ?><div class="empty">ยังไม่มีประกาศ</div><?php endif; ?>
      <?php foreach ($list as $n): ?>
        <div class="panel-body" style="border-top:1px solid var(--border); gap:8px<?= $n['is_published'] ? '' : '; opacity:.55' ?>">
          <div class="btn-row" style="justify-content:space-between">
            <div><b style="font-size:17px"><?= h($n['title']) ?></b>
              <?= $n['pinned'] ? ' <span class="badge badge-gold">' . icon('pin', 14) . 'ปักหมุด</span>' : '' ?>
              <?= $n['is_published'] ? '' : ' <span class="badge badge-gray">ซ่อนอยู่</span>' ?>
              <div class="muted small"><?= h(thai_date_short(substr($n['published_at'], 0, 10))) ?> <?= h(substr($n['published_at'], 11, 5)) ?> น.
                · โดย <?= h($n['by_name'] ?? '-') ?></div></div>
            <div class="btn-row">
              <a class="btn-sm" href="/admin/news.php?edit=<?= (int)$n['id'] ?>#form">แก้</a>
              <?= $n['pinned'] ? $btn('unpin', (int)$n['id'], 'เลิกปักหมุด') : $btn('pin', (int)$n['id'], 'ปักหมุด') ?>
              <?= $n['is_published'] ? $btn('hide', (int)$n['id'], 'ซ่อน', 'danger') : $btn('show', (int)$n['id'], 'แสดง') ?>
            </div>
          </div>
          <div class="news-body" style="font-size:16px"><?= text_html($n['body']) ?></div>
        </div>
      <?php endforeach; ?>
    </section>
<?php admin_foot();
