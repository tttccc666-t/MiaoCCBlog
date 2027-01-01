<?php use Miao\Series; ?>
<?php heading('订阅博客','FEEDS',false,true) ?>
<p class="guest-lead">将下方地址添加到订阅阅读器，即可收到最近 30 篇公开文章的摘要。</p>
<section class="feed-list">
    <?php foreach (['/feed.xml'=>'RSS 2.0','/atom.xml'=>'Atom 1.0','/feed.json'=>'JSON Feed 1.1'] as $url=>$name): ?>
        <div>
            <?= glyph('rss') ?>
            <div><h2><?= $name ?></h2><a target="_blank" rel="noopener" href="<?= $url ?>"><?= h($site->base) ?><wbr><?= h($url) ?></a></div>
            <button class="copy-feed" data-feed="<?= $url ?>" aria-label="复制 <?= $name ?> 地址" hidden><?= glyph('copy') ?><span>复制</span></button>
        </div>
    <?php endforeach ?>
</section>
<?php if ($hasSeries): ?>
    <section id="series-feeds">
        <h2>按专栏订阅</h2>
        <div class="feed-list">
            <?php foreach ($list['items'] as $item): $url=Series::path($item['slug']).'/feed.xml'; ?>
                <div>
                    <?= glyph('rss') ?>
                    <div>
                        <h3><?= h($item['title']) ?></h3>
                        <a target="_blank" rel="noopener" href="<?= h($url) ?>"><?= h($site->base) ?><wbr>/series/<wbr><?= h($item['slug']) ?><wbr>/feed.xml</a>
                    </div>
                    <button class="copy-feed" data-feed="<?= h($url) ?>" aria-label="复制专栏《<?= h($item['title']) ?>》的订阅地址" hidden><?= glyph('copy') ?><span>复制</span></button>
                </div>
            <?php endforeach ?>
        </div>
        <?php pageLinks($list,$path,[],'#series-feeds') ?>
    </section>
<?php endif ?>
