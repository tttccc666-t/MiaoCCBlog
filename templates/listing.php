<?php if ($home): ?>
<?php if ($page===1 && !$filters && $config['notice']!=='' && (!$config['noticeUntil'] || $config['noticeUntil']>time())): ?>
    <aside class="home-notice" data-note="<?= hash('sha256', Miao\Input::json([$config['notice'],$config['noticeLink'],$config['noticeUntil']])) ?>" aria-label="站点公告">
        <?= glyph('megaphone') ?>
        <p><?= h($config['notice']) ?>
            <?php if ($config['noticeLink']): ?><a rel="noopener noreferrer" target="_blank" href="<?= h($config['noticeLink']) ?>">查看详情 <?= glyph('arrowupright') ?></a><?php endif ?>
        </p>
        <button aria-label="关闭公告" hidden><?= glyph('circlex') ?></button>
    </aside>
<?php endif ?>
<div id="posts" class="<?= $highlights ? 'with-highlights' : '' ?> <?= $mixed ? 'has-moments' : '' ?>">
<?php if (!$list['items'] && $highlights): ?>
    <?php require __DIR__.'/highlights.php' ?>
</div>
<?php return; endif ?>
<section class="home-stream" aria-label="首页动态">
    <?php heading($mixed ? '最新动态' : '最新文章',$mixed ? 'FEED' : 'POSTS',!$mixed,false,Miao\Feeds::rssPath($category)) ?>
    <?php if ($mixed && $categories): ?>
        <nav aria-label="按内容类型查看" class="stream-tabs">
            <a <?= $type==='' ? 'aria-current="page"' : '' ?> href="/#posts"><?= glyph('radio') ?>全部</a>
            <a <?= $type==='posts' ? 'aria-current="page"' : '' ?> href="/?type=posts#posts"><?= glyph('filetext') ?>文章</a>
            <a <?= $type==='moments' ? 'aria-current="page"' : '' ?> href="/?type=moments#posts"><?= glyph('messagesquaretext') ?>说说</a>
            <?php if ($highlights): ?><a class="jump-spots" href="#home-highlights"><?= glyph('panelstopleft') ?>精选</a><?php endif ?>
            <a href="<?= h(Miao\Feeds::rssPath($category)) ?>" aria-label="订阅文章 RSS" title="订阅文章 RSS"><?= glyph('rss') ?></a>
        </nav>
    <?php endif ?>
    <?php if (($type==='posts' || !$mixed) && (count($categories)>1 || $category !== '')): ?>
        <nav aria-label="按分类查看" class="filters">
            <a <?= $category === '' ? 'aria-current="page"' : '' ?> href="<?= $mixed ? '/?type=posts#posts' : '/#posts' ?>">全部分类</a>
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
        <?php cards($list['items'], $home, $frames, $config['author'], $logo) ?>
    <?php elseif ($tag !== '' || $category !== '' || $page > 1 || ($home && $type!=='')): ?>
        <?php emptyView($home && $mixed ? '这里还没有匹配的动态。' : '这里还没有匹配的文章。', false, false) ?>
        <a class="center-link" href="/#posts"><?= $home && $mixed ? '查看全部动态' : '查看全部文章' ?> <?= glyph('arrowright') ?></a>
    <?php else: ?>
        <?php emptyView(noPosts(), $config['guestbook']) ?>
    <?php endif ?>
    <?php pageLinks($list, $path, $filters, $anchor) ?>
</section>
<?php if ($home): ?>
    <?php if ($highlights) require __DIR__.'/highlights.php' ?>
</div>
<?php endif ?>
