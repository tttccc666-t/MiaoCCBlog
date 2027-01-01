<?php use Miao\{Markdown,Posts}; ?>
<article class="post">
    <a class="back" href="/#posts"><?= glyph('chevronleft') ?>返回首页</a>
    <h1><?= h($article['title']) ?></h1>
    <div class="reading-byline">
        <?php metadata($article, true) ?>
        <div id="reading-controls"></div>
    </div>
    <?php if ($article['cover']): ?>
        <img class="article-cover" alt="<?= h($frames[$article['cover']]['alt'] ?? '') ?>"
             style="object-position:<?= h($frames[$article['cover']]['position'] ?? 'center') ?>" src="<?= h($article['cover']) ?>" fetchpriority="high">
    <?php endif ?>
    <?php $content = Markdown::article($article['body']); ?>
    <?php if (count($content['outline']) >= 3): ?>
        <details class="outline">
            <summary>文章目录</summary>
            <nav aria-label="文章目录">
                <?php foreach ($content['outline'] as $section): ?>
                    <a class="level-<?= $section['level'] ?>" href="#<?= h(rawurlencode($section['id'])) ?>"><?= h($section['text']) ?></a>
                <?php endforeach ?>
            </nav>
        </details>
    <?php endif ?>
    <div class="prose" id="article-body"><?= $content['html'] ?></div>
    <div class="post-end">
        <div class="post-tags">
            <?php if ($tags): ?><?= glyph('tag') ?><?php endif ?>
            <?php foreach ($tags as $item): ?><a href="/tags?tag=<?= rawurlencode($item) ?>"><?= h($item) ?></a><?php endforeach ?>
        </div>
        <div id="post-actions" data-post="<?= $article['id'] ?>" data-slug="<?= h($article['slug']) ?>" data-category="<?= h($article['category']) ?>"></div>
    </div>
    <?php if ($prev || $next): ?>
    <nav aria-label="相邻文章" class="adjacent">
        <?php if ($prev): ?><a rel="prev" href="<?= h(Posts::path($prev['slug'])) ?>"><span><?= glyph('chevronleft') ?>上一篇</span><?= h($prev['title']) ?></a><?php endif ?>
        <?php if ($next): ?><a rel="next" href="<?= h(Posts::path($next['slug'])) ?>"><span>下一篇<?= glyph('chevronright') ?></span><?= h($next['title']) ?></a><?php endif ?>
    </nav>
    <?php endif ?>
</article>
<?php if ($related): ?>
    <nav class="related" aria-label="相关阅读">
        <h2>相关阅读</h2>
        <?php foreach ($related as $item): ?>
            <a href="<?= h(Posts::path($item['slug'])) ?>"><span><?= h($item['category']) ?></span><strong><?= h($item['title']) ?></strong><?= glyph('arrowupright') ?></a>
        <?php endforeach ?>
    </nav>
<?php endif ?>
<?php if ($thread): require __DIR__ . '/thread.php'; endif ?>
