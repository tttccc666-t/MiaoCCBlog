<?php heading('订阅博客','FEEDS',false,true) ?>
<p class="guest-lead">将下方地址添加到订阅阅读器，即可收到最近 30 篇公开文章的摘要。</p>
<section class="feed-list">
    <?php foreach (['/feed.xml'=>'RSS 2.0','/atom.xml'=>'Atom 1.0','/feed.json'=>'JSON Feed 1.1'] as $url=>$name): ?>
        <div>
            <?= glyph('rss') ?>
            <div><h2><?= $name ?></h2><a target="_blank" rel="noopener" href="<?= $url ?>"><?= h($site->base . $url) ?></a></div>
            <button class="copy-feed" data-feed="<?= $url ?>" aria-label="复制 <?= $name ?> 地址" hidden><?= glyph('copy') ?><span>复制</span></button>
        </div>
    <?php endforeach ?>
</section>
