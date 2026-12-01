<?php
// ข้อความถึงทีมงาน — สมาชิกส่งเรื่อง (ขอแก้บันทึกเก่า / สอบถาม) · ทีมงานตอบในหน้านี้ + แจ้งเตือนที่ "ข่าวสาร"
require __DIR__ . '/lib/core.php';
require __DIR__ . '/lib/layout.php';
require __DIR__ . '/lib/messages.php';

auth_required();
$db  = db();
$app = my_application();
$minDate = $app['start_date'] ?? null;

$error = '';
$form  = [
    'topic' => array_key_exists((string)($_GET['topic'] ?? ''), MSG_TOPIC) ? (string)$_GET['topic'] : 'general',
    'date'  => valid_ymd((string)($_GET['d'] ?? '')) ? (string)$_GET['d'] : '',
    'body'  => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $form['topic'] = (string)($_POST['topic'] ?? '');
    $form['date']  = trim((string)($_POST['ref_date'] ?? ''));
    $form['body']  = trim(str_replace("\r\n", "\n", (string)($_POST['body'] ?? '')));

    $st = $db->prepare('SELECT COUNT(*) FROM member_messages WHERE user_id=? AND from_admin=0 AND created_at > NOW() - INTERVAL 1 DAY');
    $st->execute([uid()]);

    if (!array_key_exists($form['topic'], MSG_TOPIC)) {
        $error = 'กรุณาเลือกเรื่องที่ต้องการแจ้ง';
    } elseif ($form['topic'] === 'edit' && ($form['date'] === '' || !valid_ymd($form['date'])
              || $form['date'] > today() || ($minDate && $form['date'] < $minDate))) {
        $error = 'กรุณาเลือกวันที่ของบันทึกที่ต้องการแก้'
               . ($minDate ? ' (ตั้งแต่ ' . thai_date_short($minDate) . ' ถึงวันนี้)' : '');
    } elseif ($form['body'] === '') {
        $error = 'กรุณาพิมพ์ข้อความ';
    } elseif (mb_strlen($form['body']) > MSG_MAX) {
        $error = 'ข้อความยาวเกิน ' . MSG_MAX . ' ตัวอักษร';
    } elseif ((int)$st->fetchColumn() >= MSG_PER_DAY_MAX) {
        $error = 'วันนี้ส่งข้อความครบ ' . MSG_PER_DAY_MAX . ' ข้อความแล้ว — ทีมงานจะตอบกลับเร็วๆ นี้ ส่งเพิ่มได้พรุ่งนี้';
    } else {
        $db->prepare('INSERT INTO member_messages (user_id, from_admin, sender_id, topic, ref_date, body) VALUES (?,0,?,?,?,?)')
           ->execute([uid(), uid(), $form['topic'], $form['topic'] === 'edit' ? $form['date'] : null, $form['body']]);
        flash('ส่งถึงทีมงานแล้ว — เมื่อทีมงานตอบ จะมีแจ้งเตือนที่เมนู "ข่าวสาร"', 'ok');
        redirect('/messages.php#end');
    }
}

$thread = msg_thread(uid());
// เปิดหน้านี้ = อ่านคำตอบของทีมงานแล้ว
$db->prepare('UPDATE member_messages SET read_at=NOW() WHERE user_id=? AND from_admin=1 AND read_at IS NULL')->execute([uid()]);

page_head('ข้อความถึงทีมงาน');
top_bar('ข้อความถึงทีมงาน', $app ? '/progress.php' : '/');
?>
  <div class="page-pad" style="padding-bottom:16px">
    <?php notice(flash()); ?>

    <?php if (!$thread): ?>
      <div class="card">
        <div class="card-head"><?= icon('message', 22, '#1F4FD1') ?><div class="card-title">ส่งเรื่องถึงทีมงานได้ที่นี่</div></div>
        <p class="muted" style="margin:0">เช่น ขอแก้บันทึกที่เกิน 3 วันแล้ว · สอบถามเรื่องรับพระ · แจ้งปัญหาการใช้งาน ทีมงานจะตอบกลับในหน้านี้</p>
      </div>
    <?php else: ?>
      <div class="msg-thread">
        <?php $lastId = (int)end($thread)['id']; foreach ($thread as $m): ?>
          <div class="msg <?= $m['from_admin'] ? 'msg-in' : 'msg-out' ?>"<?= (int)$m['id'] === $lastId ? ' id="latest"' : '' ?>>
            <?php if (!$m['from_admin'] && $m['topic'] === 'edit'): ?>
              <div class="msg-tag"><?= icon('edit', 14) ?>ขอแก้บันทึก<?= $m['ref_date'] ? 'วันที่ ' . h(thai_date_short($m['ref_date'])) : '' ?></div>
            <?php endif; ?>
            <div class="msg-body"><?= msg_html($m['body']) ?></div>
            <div class="msg-meta"><?= $m['from_admin'] ? 'ทีมงาน' : 'ท่าน' ?> · <?= h(msg_when($m['created_at'])) ?>
              <?php if (!$m['from_admin']): ?> · <?= $m['read_at'] ? 'ทีมงานอ่านแล้ว' : 'ส่งแล้ว' ?><?php endif; ?></div>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>

  <form method="post" class="page-pad msg-form" id="end" novalidate>
    <?= csrf_field() ?>
    <?php if ($error) notice(['type' => 'error', 'msg' => h($error)]); ?>
    <div class="field">
      <span class="field-label">เรื่อง</span>
      <div class="choice-grid cols-2">
        <?php foreach (MSG_TOPIC as $k => $lbl): ?>
          <label class="choice">
            <input type="radio" name="topic" value="<?= $k ?>" <?= $form['topic'] === $k ? 'checked' : '' ?>>
            <span class="chip"><?= h($lbl) ?></span>
          </label>
        <?php endforeach; ?>
      </div>
    </div>
    <div class="field" id="dateBox" <?= $form['topic'] === 'edit' ? '' : 'hidden' ?>>
      <label for="ref_date">บันทึกของวันที่</label>
      <input type="date" id="ref_date" name="ref_date" value="<?= h($form['date']) ?>"
             <?= $minDate ? 'min="' . h($minDate) . '"' : '' ?> max="<?= h(today()) ?>">
    </div>
    <div class="field">
      <label for="body">ข้อความ</label>
      <textarea id="body" name="body" class="ctl-area" rows="4" maxlength="<?= MSG_MAX ?>"
                placeholder="เช่น วันที่ 2 ธ.ค. นั่งสมาธิ 60 นาที แต่กรอกผิดเป็น 6 นาที"><?= h($form['body']) ?></textarea>
    </div>
    <button type="submit" class="btn btn-primary"><?= icon('send', 22) ?>ส่งถึงทีมงาน</button>
  </form>

  <script>
  (function () {
    var box = document.getElementById('dateBox');
    document.querySelectorAll('input[name=topic]').forEach(function (r) {
      r.addEventListener('change', function () { box.hidden = r.value !== 'edit' || !r.checked; });
    });
  })();
  </script>
<?php page_foot();
