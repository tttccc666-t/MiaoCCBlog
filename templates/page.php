<?php use Miao\{FileLinks,Markdown}; ?>
<article class="page-content">
    <?php heading($entry['title'], 'PAGE', false, true) ?>
    <?php if ($entry['cover']): ?>
        <img class="article-cover" alt="<?= h($frames[$entry['cover']]['alt'] ?? '') ?>"
             style="object-position:<?= h($frames[$entry['cover']]['position'] ?? 'center') ?>" src="<?= h($entry['cover']) ?>" fetchpriority="high">
    <?php endif ?>
    <div class="prose"><?= Markdown::html($entry['body']) ?></div>
    <?php if ($entry['cards']): ?>
        <div class="link-grid">
            <?php foreach ($entry['cards'] as $card): ?>
                <?php if (FileLinks::url($card['url'])): ?>
                    <div data-filetrans data-label="<?= h($card['title']) ?>" data-note="<?= h($card['description']) ?>">
                        <a href="<?= h($card['url']) ?>" target="_blank" rel="noopener noreferrer"><?= h($card['title']) ?></a>
                    </div>
                <?php continue; endif ?>
                <a href="<?= h($card['url']) ?>" target="_blank" rel="noopener noreferrer">
                    <?php if ($card['image']): ?>
                        <img width="48" height="48" loading="lazy" src="<?= h($card['image']) ?>" alt="">
                    <?php else: ?><span aria-hidden="true"><?= h(mb_strtoupper(mb_substr($card['title'],0,1))) ?></span><?php endif ?>
                    <div><h2><?= h($card['title']) ?></h2><?php if ($card['description']!==''): ?><p><?= h($card['description']) ?></p><?php endif ?></div>
                    <?= glyph('arrowupright') ?>
                </a>
            <?php endforeach ?>
        </div>
    <?php endif ?>
</article>
