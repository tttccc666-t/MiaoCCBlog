<?php heading('搜索', 'SEARCH', false, true) ?>
<form method="get" action="/search" class="search-form">
    <input type="search" name="q" aria-label="站内搜索" value="<?= h($q) ?>" placeholder="搜索文章、专栏、标签、说说和页面" maxlength="80">
    <button class="button">搜索</button>
</form>
<?php if ($q !== ''): ?><p class="muted">找到 <?= $list['total'] ?> 条与「<?= h($q) ?>」相关的内容</p>
<?php elseif ($list['items']): ?><p class="muted">最近发布</p><?php endif ?>
<?php if ($list['items']): ?>
    <section class="search-hits" aria-label="搜索结果">
        <?php foreach ($list['items'] as $hit): ?>
            <a href="<?= h($hit['url']) ?>">
                <span><?= h($hit['category']) ?> · <time datetime="<?= date(DATE_ATOM,$hit['published_at']) ?>"><?= date('Y.m.d',$hit['published_at']) ?></time></span>
                <h2><?= matched($hit['title'],$q) ?> <?= glyph('arrowupright') ?></h2>
                <?php if ($hit['excerpt']!==''): ?><p><?= matched($hit['excerpt'],$q) ?></p><?php endif ?>
            </a>
        <?php endforeach ?>
    </section>
<?php else: ?>
    <?php emptyView($q===''?'还没有发布内容。':'没有找到匹配的内容，换个关键词试试。',false,false) ?>
<?php endif ?>
<?php pageLinks($list, '/search', $filters) ?>
