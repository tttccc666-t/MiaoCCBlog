<?php heading('留言板', 'GUESTBOOK', false, true) ?>
<p class="guest-lead">路过这里，有什么想对 <?= h($config['author']) ?> 说的吗？</p>
<?php require __DIR__ . '/thread.php' ?>
