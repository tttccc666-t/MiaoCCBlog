<?php if ($home): ?>
<?php if ($page===1 && $category==='' && $config['notice']!=='' && (!$config['noticeUntil'] || $config['noticeUntil']>time())): ?>
    <aside class="home-notice" data-note="<?= hash('sha256', Miao\Input::json([$config['notice'],$config['noticeLink'],$config['noticeUntil']])) ?>" aria-label="站点公告">
        <?= glyph('megaphone') ?>
        <p><?= h($config['notice']) ?>
            <?php if ($config['noticeLink']): ?><a rel="noopener noreferrer" target="_blank" href="<?= h($config['noticeLink']) ?>">查看详情 <?= glyph('arrowupright') ?></a><?php endif ?>
        </p>
        <button aria-label="关闭公告" hidden><?= glyph('circlex') ?></button>
    </aside>
<?php endif ?>
<section id="posts">
    <?php heading('最新文章', 'POSTS', true, false, Miao\Feeds::rssPath($category)) ?>
    <?php if (count($categories)>1 || $category !== ''): ?>
        <nav aria-label="按分类查看" class="filters">
            <a <?= $category === '' ? 'aria-current="page"' : '' ?> href="/#posts">全部</a>
            <?php foreach ($categories as $name): ?>
            <a <?= $category === $name ? 'aria-current="page"' : '' ?> href="/?category=<?= rawurlencode($name) ?>#posts"><?= h($name) ?></a>
            <?php endforeach ?>
        </nav>
    <?php endif ?>
<?php elseif ($path === '/tags'): ?>
<section>
    <?php heading('标签', 'TAGS', true, true, Miao\Feeds::rssPath(tag:$tag)) ?>
    <div class="filters tags">
        <?php if ($tags): ?><a href="/tags" <?= $tag === '' ? 'aria-current="page"' : '' ?>>全部</a><?php endif ?>
        <?php foreach ($tags as $entry): ?>
            <a href="/tags?tag=<?= rawurlencode($entry['tag']) ?>" <?= $tag === $entry['tag'] ? 'aria-current="page"' : '' ?>>#<?= h($entry['tag']) ?> <small><?= $entry['count'] ?></small></a>
        <?php endforeach ?>
    </div>
<?php endif ?>
    <?php if ($list['items']): ?>
        <?php cards($list['items'], $home, $frames) ?>
    <?php elseif ($tag !== '' || $category !== '' || $page > 1): ?>
        <?php emptyView('这里还没有匹配的文章。', false, false) ?>
        <a class="center-link" href="/#posts">查看全部文章 <?= glyph('arrowright') ?></a>
    <?php else: ?>
        <?php emptyView(noPosts(), $config['guestbook']) ?>
    <?php endif ?>
    <?php pageLinks($list, $path, $filters, $anchor) ?>
</section>
