<?php if ($home): ?>
<section id="posts">
    <?php heading('最新文章', 'POSTS', true) ?>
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
    <?php heading('标签', 'TAGS', true, true) ?>
    <div class="filters tags">
        <?php if ($tags): ?><a href="/tags" <?= $tag === '' ? 'aria-current="page"' : '' ?>>全部</a><?php endif ?>
        <?php foreach ($tags as $entry): ?>
            <a href="/tags?tag=<?= rawurlencode($entry['tag']) ?>" <?= $tag === $entry['tag'] ? 'aria-current="page"' : '' ?>>#<?= h($entry['tag']) ?> <small><?= $entry['count'] ?></small></a>
        <?php endforeach ?>
    </div>
<?php else: ?>
<section>
    <?php heading('搜索', 'SEARCH', false, true) ?>
    <form method="get" action="/search" class="search-form">
        <input type="search" name="q" aria-label="搜索文章" value="<?= h($q) ?>" placeholder="搜索标题、正文、分类或标签" maxlength="80">
        <button class="button">搜索</button>
    </form>
    <?php if ($q !== ''): ?><p class="muted">找到 <?= $list['total'] ?> 篇与「<?= h($q) ?>」相关的文章</p><?php endif ?>
<?php endif ?>
    <?php if ($list['items']): ?>
        <?php cards($list['items'], $home) ?>
    <?php elseif ($q !== '' || $tag !== '' || $category !== '' || $page > 1): ?>
        <?php emptyView('这里还没有匹配的文章。', false, false) ?>
        <a class="center-link" href="/#posts">查看全部文章 <?= glyph('arrowright') ?></a>
    <?php else: ?>
        <?php emptyView('还没有文章，猫耳初音正在等稿', $config['guestbook']) ?>
    <?php endif ?>
    <?php pageLinks($list, $path, $filters, $anchor) ?>
</section>
