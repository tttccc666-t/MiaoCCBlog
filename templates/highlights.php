<?php use Miao\{Entries,Series}; ?>
<aside class="home-highlights" id="home-highlights" aria-label="站内精选" tabindex="-1">
    <?php foreach ($highlights['pages'] ?? [] as $spot): ?>
    <section class="spot-page">
        <h2><a href="<?= h(Entries::path($spot)) ?>"><?= glyph('panelstopleft') ?><span><?= h($spot['title']) ?></span><?= glyph('arrowright') ?></a></h2>
        <?php if ($spot['cover'] || $spot['excerpt']!==''): ?>
            <a class="spot-summary" href="<?= h(Entries::path($spot)) ?>">
                <?php if ($spot['cover']): ?><img loading="lazy" src="<?= h($spot['cover']) ?>" alt="" style="object-position:<?= h($frames[$spot['cover']]['position'] ?? 'center') ?>"><?php endif ?>
                <?php if ($spot['excerpt']!==''): ?><span><?= h($spot['excerpt']) ?></span><?php endif ?>
            </a>
        <?php endif ?>
        <?php foreach ($spot['cards'] as $card): ?>
            <a class="spot-link" href="<?= h($card['url']) ?>" target="_blank" rel="noopener noreferrer">
                <?php if ($card['image']): ?>
                    <img width="48" height="48" loading="lazy" src="<?= h($card['image']) ?>" alt="">
                <?php else: ?>
                    <span aria-hidden="true"><?= h(mb_strtoupper(mb_substr($card['title'],0,1))) ?></span>
                <?php endif ?>
                <div>
                    <h3><?= h($card['title']) ?></h3>
                    <?php if ($card['description']!==''): ?><p><?= h($card['description']) ?></p><?php endif ?>
                </div>
                <?= glyph('arrowupright') ?>
            </a>
        <?php endforeach ?>
    </section>
    <?php endforeach ?>
    <?php if (isset($highlights['series'])): ?>
    <section>
        <h2><a href="/series"><?= glyph('librarybig') ?><span>专栏</span><?= glyph('arrowright') ?></a></h2>
        <?php foreach ($highlights['series'] as $column): ?>
            <a class="spot-link" href="<?= h(Series::path($column['slug'])) ?>">
                <?php if ($column['cover']): ?>
                    <img width="48" height="48" loading="lazy" src="<?= h($column['cover']) ?>" alt="" style="object-position:<?= h($frames[$column['cover']]['position'] ?? 'center') ?>">
                <?php else: ?><span aria-hidden="true"><?= glyph('librarybig') ?></span><?php endif ?>
                <div><h3><?= h($column['title']) ?></h3><p><?= $column['status']==='complete' ? '已完结' : '连载中' ?> · <?= $column['total'] ?> 篇</p></div>
                <?= glyph('chevronright') ?>
            </a>
        <?php endforeach ?>
    </section>
    <?php endif ?>
    <?php if (isset($highlights['files'])): ?>
    <section>
        <h2><a href="/files"><?= glyph('foldersync') ?><span>文件分享</span><?= glyph('arrowright') ?></a></h2>
        <?php foreach ($highlights['files'] as $file): ?>
            <a class="spot-link" href="<?= h($file['url']) ?>" target="_blank" rel="noopener noreferrer nofollow">
                <span aria-hidden="true"><?= glyph('folder') ?></span>
                <div>
                    <h3><?= h($file['title'] ?: 'FileTrans 分享') ?></h3>
                    <?php if ($file['note']!==''): ?><p><?= h($file['note']) ?></p><?php endif ?>
                </div>
                <?= glyph('arrowupright') ?>
            </a>
        <?php endforeach ?>
    </section>
    <?php endif ?>
</aside>
