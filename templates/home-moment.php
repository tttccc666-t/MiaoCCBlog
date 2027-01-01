<?php
use Miao\{Art,Entries,Markdown};

$path = Entries::path($post);
$long = $post['characters'] > 320 || substr_count($post['body'],"\n") > 8;
$sticker = $post === $items[0] && !$post['cover'] && $post['characters'] < 90 && !str_contains($post['body'],'![')
    && !$long && Art::cached('rest');
?>
<article class="stream-moment <?= $sticker ? 'with-sticker' : '' ?>">
    <div>
        <header>
            <img src="<?= h($logo) ?>" alt="" width="46" height="46">
            <div>
                <h3><?= h($author) ?></h3>
                <a href="<?= h($path) ?>"><time datetime="<?= date(DATE_ATOM,$post['published_at']) ?>"><?= date('Y.m.d H:i',$post['published_at']) ?></time></a>
            </div>
            <a href="/moments" class="moment-source" title="全部说说"><?= glyph('messagesquaretext') ?>说说</a>
        </header>
        <div class="prose">
            <?php if ($long): ?><p><?= h(Markdown::excerpt($post['body']) ?: '查看这条说说') ?></p>
            <?php else: ?><?= Markdown::moment($post['body'],$post['id']) ?><?php endif ?>
            <?php if ($post['cover']): ?><img loading="lazy" src="<?= h($post['cover']) ?>" alt="<?= h($frames[$post['cover']]['alt'] ?? '说说配图') ?>"><?php endif ?>
        </div>
        <a class="moment-open" href="<?= h($path) ?>"><?= $long ? '阅读全文' : '查看详情' ?> <?= glyph('arrowright') ?></a>
    </div>
    <?php if ($sticker): ?>
        <a class="sleep-art" href="<?= Art::link('rest') ?>" target="_blank" rel="noopener noreferrer" title="みくにゃん · Meloha">
            <img src="<?= Art::path('rest') ?>" width="2244" height="1602" loading="lazy" alt="Meloha 的插画《みくにゃん》，打盹的猫耳初音">
        </a>
    <?php endif ?>
</article>
