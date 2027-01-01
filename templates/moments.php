<?php use Miao\{Entries,Markdown}; ?>
<?php heading('说说','MOMENTS',false,true) ?>
<?php if ($entry): ?>
    <a class="back" href="/moments"><?= glyph('chevronleft') ?>全部说说</a>
<?php elseif (!$list['items']): ?>
    <?php emptyView('还没有发布说说。',false,false) ?>
<?php endif ?>
<div class="moment-list">
    <?php foreach ($entry ? [$entry] : $list['items'] as $moment): ?>
        <article>
            <header>
                <img src="<?= h($logo) ?>" width="48" height="48" alt="">
                <div><h2><?= h($config['author']) ?></h2>
                    <a href="<?= h(Entries::path($moment)) ?>" title="查看这条说说">
                        <time datetime="<?= date(DATE_ATOM,$moment['published_at']) ?>"><?= date('Y.m.d H:i',$moment['published_at']) ?></time> <?= glyph('link2') ?>
                    </a>
                </div>
            </header>
            <div class="prose">
                <?php // Scope Markdown footnotes and headings to one item in a timeline.
                    $fragment = Markdown::html($moment['body']);
                    echo preg_replace('/ (id="|href="#)(content-|fn:|fnref:)/', ' $1moment-' . $moment['id'] . '-$2', $fragment);
                ?>
                <?php if ($moment['cover']): ?><img loading="lazy" src="<?= h($moment['cover']) ?>" alt="说说配图"><?php endif ?>
            </div>
        </article>
    <?php endforeach ?>
</div>
<?php if (!$entry) pageLinks($list, '/moments') ?>
