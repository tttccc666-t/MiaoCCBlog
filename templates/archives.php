<?php use Miao\Posts; ?>
<?php heading('归档', 'ARCHIVE', true, true) ?>
<?php if (!$list['items']): ?>
    <?php emptyView('还没有文章，猫耳初音正在等稿', $config['guestbook']) ?>
<?php else: ?>
    <p class="archive-count">共 <?= $list['total'] ?> 篇文章，按发布时间排序。</p>
    <div class="timeline">
        <?php $year = ''; foreach ($list['items'] as $entry): ?>
            <?php $stamp = date('Y', $entry['published_at']); if ($year !== $stamp): $year = $stamp; ?>
                <h2><?= $year ?></h2>
            <?php endif ?>
            <a href="<?= h(Posts::path($entry['slug'])) ?>">
                <time datetime="<?= date(DATE_ATOM, $entry['published_at']) ?>"><?= date('m.d', $entry['published_at']) ?></time>
                <strong><?= h($entry['title']) ?></strong><span><?= h($entry['category']) ?></span>
            </a>
        <?php endforeach ?>
    </div>
<?php endif ?>
<?php pageLinks($list, $path) ?>
