<?php
use Miao\Search;
$filtered = isset($filters['kind']) || isset($filters['period']) || isset($filters['order']);
heading('搜索', 'SEARCH', false, true);
?>
<form method="get" action="/search" class="full-search" role="search">
    <div class="search-form">
        <input type="search" name="q" aria-label="站内搜索" value="<?= h($q) ?>" placeholder="搜索文章、专栏、标签、说说和页面" maxlength="80">
        <button class="button">搜索</button>
    </div>
    <div class="search-filters">
    <?php foreach ([
        'kind'=>['内容类型','全部内容',Search::KINDS],
        'period'=>['发布时间','不限时间',Search::PERIODS],
        'order'=>['结果排序','相关程度',Search::ORDERS],
    ] as $key=>[$label,$default,$choices]): ?>
        <label><?= $label ?>
            <select name="<?= $key ?>">
                <option value=""><?= $default ?></option>
                <?php foreach ($choices as $value=>$name): ?>
                    <option value="<?= $value ?>" <?= ($filters[$key] ?? '')===(string)$value?'selected':'' ?>><?= $name ?></option>
                <?php endforeach ?>
            </select>
        </label>
    <?php endforeach ?>
    </div>
</form>
<div class="search-summary muted">
    <?php if ($q!=='' || $filtered): ?><p>找到 <?= $list['total'] ?> 条<?= $q!==''?'与「'.h($q).'」相关的':'' ?>内容</p>
    <?php elseif ($list['items']): ?><p>最近发布</p><?php endif ?>
    <?php if ($filtered): ?><a href="/search<?= $q!==''?'?q='.rawurlencode($q):'' ?>">清除筛选</a><?php endif ?>
</div>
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
    <?php emptyView($filtered?'没有符合条件的内容，换个筛选范围试试。':($q===''?'还没有发布内容。':'没有找到匹配的内容，换个关键词试试。'),false,false) ?>
<?php endif ?>
<?php pageLinks($list, '/search', $filters) ?>
