<?php
use Miao\{Series,Posts};

function seriesCover(array $item,array $frames): void
{
    $cover = $item['cover'];
    ?>
    <div class="cover <?= $cover ? '' : 'default-cover variant-'.$item['id']%3 ?>">
        <?php if ($cover): ?>
            <img src="<?= h($cover) ?>" alt="<?= h($frames[$cover]['alt'] ?? '') ?>"
                 style="object-position:<?= h($frames[$cover]['position'] ?? 'center') ?>">
        <?php else: ?>
            <?php waveCover($item['id']) ?>
        <?php endif ?>
    </div>
    <?php
}

function seriesMeta(array $item): void
{
    ?>
    <div class="series-meta">
        <?php if ($item['pinned']): ?><span><?= glyph('pin') ?> 置顶</span><?php endif ?>
        <span class="series-status <?= $item['status']==='complete' ? 'completed' : '' ?>"><?= $item['status']==='complete' ? '已完结' : '连载中' ?></span>
        <span>共 <?= $item['total'] ?> 篇</span>
    </div>
    <?php
}
?>
<?php if (!$series): ?>
    <?php heading('专栏','SERIES',false,true) ?>
    <?php if (!$list['items']): ?>
        <?php emptyView('还没有公开的专栏。',false,false) ?>
    <?php else: ?>
        <div class="series-list">
            <?php foreach ($list['items'] as $item): ?>
                <a href="<?= h(Series::path($item['slug'])) ?>">
                    <?php seriesCover($item,$frames) ?>
                    <div>
                        <?php seriesMeta($item) ?>
                        <h2><?= h($item['title']) ?> <?= glyph('arrowupright') ?></h2>
                        <?php if ($item['summary']!==''): ?><p><?= h($item['summary']) ?></p><?php endif ?>
                        <time datetime="<?= date(DATE_ATOM,$item['published_at']) ?>">最近更新 · <?= date('Y.m.d',$item['published_at']) ?></time>
                    </div>
                </a>
            <?php endforeach ?>
        </div>
        <?php pageLinks($list,$path) ?>
    <?php endif ?>
<?php else: ?>
    <a class="back" href="/series"><?= glyph('chevronleft') ?>全部专栏</a>
    <section data-series-reader>
        <div class="series-info">
            <div>
                <?php seriesMeta($series) ?>
                <h1><?= h($series['title']) ?></h1>
                <?php if ($series['summary']!==''): ?><p><?= h($series['summary']) ?></p><?php endif ?>
                <div class="series-actions">
                    <a class="button" href="<?= h(Posts::path($chapters[0]['slug'])) ?>" data-series-start><span>从第一篇读起</span><?= glyph('arrowright') ?></a>
                    <a class="series-feed" href="<?= h(Series::path($series['slug'])) ?>/feed.xml" type="application/rss+xml"><?= glyph('rss') ?>订阅专栏</a>
                </div>
            </div>
            <?php seriesCover($series,$frames) ?>
        </div>
        <div class="chapter-header">
            <h2>专栏目录</h2>
            <span>约 <?= array_sum(array_map(static fn ($chapter)=>max(1,(int)ceil($chapter['characters']/450)),$chapters)) ?> 分钟</span>
            <span class="series-read" hidden></span>
        </div>
        <?php if (count($chapters)>10): ?>
            <div class="chapter-filter" hidden>
                <label><?= glyph('search') ?><input type="search" placeholder="查找章节标题或序号" aria-label="筛选章节" maxlength="150"></label>
                <label><input type="checkbox">隐藏已读</label>
            </div>
            <p class="chapter-match muted" hidden role="status"></p>
        <?php endif ?>
        <ol class="chapter-list" role="list">
            <?php foreach ($chapters as $i=>$chapter): ?>
            <li>
                <a href="<?= h(Posts::path($chapter['slug'])) ?>" data-chapter-id="<?= $chapter['id'] ?>">
                    <span class="chapter-num"><?= sprintf('%02d',$i+1) ?></span>
                    <strong><?= h($chapter['title']) ?></strong>
                    <span class="chapter-position"></span>
                    <time datetime="<?= date(DATE_ATOM,$chapter['published_at']) ?>"><?= date('Y.m.d',$chapter['published_at']) ?></time>
                    <?= glyph('arrowright') ?>
                </a>
            </li>
            <?php endforeach ?>
        </ol>
    </section>
<?php endif ?>
