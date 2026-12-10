<?php
// ข่าวสาร — ประกาศจากพระอาจารย์/ทีมงาน + แจ้งเตือนส่วนตัว (Phase 2) · เปิดหน้านี้ = อ่านแล้ว (จุดแดงหาย)
require __DIR__ . '/lib/core.php';
require __DIR__ . '/lib/layout.php';
require __DIR__ . '/lib/messages.php';

auth_required();
$db = db();
$me = current_user();

$st = $db->prepare('SELECT news_seen_at FROM users WHERE id=?');
$st->execute([uid()]);
$seen = (string)($st->fetchColumn() ?: '1970-01-01');

$notes = $db->prepare('SELECT * FROM notifications WHERE user_id=? ORDER BY id DESC LIMIT 30');
$notes->execute([uid()]);
$notes = $notes->fetchAll();

$news = $db->query('SELECT * FROM announcements WHERE is_published=1 AND published_at <= NOW()
                    ORDER BY pinned DESC, published_at DESC LIMIT 50')->fetchAll();

// อ่านแล้ว
$db->prepare('UPDATE notifications SET read_at=NOW() WHERE user_id=? AND read_at IS NULL')->execute([uid()]);
$db->prepare('UPDATE users SET news_seen_at=NOW() WHERE id=?')->execute([uid()]);

$when = fn(string $dt) => thai_date_short(substr($dt, 0, 10)) . ' ' . substr($dt, 11, 5) . ' น.';
$noteIcon = ['approved' => ['check', '#15803D'], 'rejected' => ['alert', '#B91C1C'], 'out_of_stock' => ['heart', '#A16207'],
             'logday_near' => ['bell', '#A16207'], 'logday_30' => ['check', '#15803D']];

page_head('ข่าวสาร');
?>
  <header class="page-head">
    <div class="page-sub">จากพระอาจารย์และทีมงาน</div>
    <h1 class="page-title">ข่าวสาร</h1>
  </header>
  <div class="page-pad" style="padding-bottom:16px">

<?php if ($notes): ?>
    <h2 class="h-section">แจ้งเตือนของท่าน</h2>
    <?php foreach ($notes as $n):
        $isMsg = msg_is_reply_notice($n);   // ทีมงานตอบข้อความ → แตะแล้วไปอ่านที่หน้าข้อความ
        [$ic, $col] = $isMsg ? ['message', '#1F4FD1'] : ($noteIcon[$n['type']] ?? ['bell', '#1F4FD1']);
        $tag = $isMsg ? 'a href="/messages.php#latest"' : 'div'; ?>
      <<?= $tag ?> class="card news-item<?= $isMsg ? ' news-link' : '' ?><?= $n['read_at'] ? '' : ' is-new' ?>" style="flex-direction:row; align-items:flex-start">
        <?= icon($ic, 24, $col) ?>
        <div style="display:flex; flex-direction:column; gap:4px; flex:1; min-width:0">
          <div class="news-body" style="font-size:16px"><?= h($isMsg ? preg_replace('/\s—\sเปิดอ่านที่.*$/u', '', $n['message']) : $n['message']) ?></div>
          <div class="news-meta"><?= h($when($n['created_at'])) ?><?= $n['read_at'] ? '' : ' <span class="badge badge-blue">ใหม่</span>' ?></div>
          <?php if ($isMsg): ?><span class="news-go">เปิดอ่านคำตอบ<?= icon('chevron', 18) ?></span><?php endif; ?>
        </div>
      </<?= $isMsg ? 'a' : 'div' ?>>
    <?php endforeach; ?>
<?php endif; ?>

    <h2 class="h-section"<?= $notes ? ' style="margin-top:8px"' : '' ?>>ประกาศ</h2>
<?php if (!$news): ?>
    <div class="card"><p class="muted" style="margin:0">ยังไม่มีประกาศ — เมื่อมีข่าวใหม่ จะมีจุดแดงที่เมนู "ข่าวสาร"</p></div>
<?php endif; ?>
<?php foreach ($news as $a): $isNew = $a['published_at'] > $seen; ?>
    <article class="card news-item<?= $a['pinned'] ? ' pinned' : '' ?><?= $isNew ? ' is-new' : '' ?>">
      <div class="news-meta">
        <?php if ($a['pinned']): ?><span class="badge badge-gold"><?= icon('pin', 14) ?>ปักหมุด</span><?php endif; ?>
        <?php if ($isNew): ?><span class="badge badge-blue">ใหม่</span><?php endif; ?>
        <?= h($when($a['published_at'])) ?>
      </div>
      <h3 class="news-title"><?= h($a['title']) ?></h3>
      <div class="news-body"><?= text_html($a['body']) ?></div>
    </article>
<?php endforeach; ?>
  </div>
<?php bottom_nav('news'); page_foot();
