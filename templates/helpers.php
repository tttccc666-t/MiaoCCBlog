<?php
declare(strict_types=1);

use Miao\{Art,Posts};

function h(mixed $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function glyph(string $name, string $extra = ''): string
{
    static $version;
    $version ??= filemtime(dirname(__DIR__) . '/public/build/icons.svg');
    return '<svg width="24" height="24" aria-hidden="true" class="glyph ' . h($extra)
        . '"><use href="/build/icons.svg?v=' . $version . '#' . h($name) . '"></use></svg>';
}

function assets(string $entry, bool $home = false): void
{
    static $files;
    $files ??= json_decode(file_get_contents(dirname(__DIR__) . '/public/build/.vite/manifest.json'), true, 32, JSON_THROW_ON_ERROR);
    $bundle = $files["resources/$entry.ts"];
    if ($entry === 'theme') {
        echo '<script src="/build/' . h($bundle['file']) . '"></script>';
        return;
    }
    if ($entry==='site') {
        foreach ($bundle['assets'] ?? [] as $asset) {
            if (str_ends_with($asset,'.woff2') && ($home || !str_contains($asset,'orbitron-'))) {
                echo '<link rel="preload" as="font" type="font/woff2" crossorigin href="/build/'.h($asset).'">';
            }
        }
    }
    // Let the browser and Vite share the same preload for this entry. Without
    // it WebKit can request the studio bundle again on opening an editor tool.
    if ($entry==='studio') {
        echo '<link rel="modulepreload" href="/build/' . h($bundle['file']) . '">';
    }
    $css = [];
    $loaded = [];
    $collect = function ($chunk) use (&$collect, $files, &$css, &$loaded) {
        foreach (($chunk['imports'] ?? []) as $key) {
            if (isset($loaded[$key])) {
                continue;
            }
            $loaded[$key] = true;
            $collect($files[$key]);
            echo '<link rel="modulepreload" href="/build/' . h($files[$key]['file']) . '">';
        }
        foreach ($chunk['css'] ?? [] as $file) {
            $css[$file] = true;
        }
    };
    $collect($bundle);
    foreach (array_keys($css) as $file) {
        echo '<link rel="stylesheet" href="/build/' . h($file) . '">';
    }
    echo '<script type="module" src="/build/' . h($bundle['file']) . '"></script>';
}

function iconLink(array $link): string
{
    $icon = $link['icon'];
    $image = str_starts_with($icon, '/') ? '<img class="glyph" alt="" src="' . h($icon) . '">' : glyph($icon, 'brand-' . $icon);
    return '<a class="profile-link" href="' . h($link['url']) . '" title="' . h($link['name']) . '" target="_blank" rel="noopener noreferrer me">'
        . $image . '<span>' . h($link['name']) . '</span>' . glyph('arrowupright', 'out-arrow') . '</a>';
}

function linkBar(array $links, bool $hero = false): void
{
    if (!$links) {
        return;
    }
    echo '<div class="profile-links">';
    foreach ($hero ? array_slice($links, 0, 3) : $links as $link) {
        echo iconLink($link);
    }
    if ($hero && count($links) > 3) {
        echo '<details class="more-links"><summary class="profile-link" aria-label="更多个人链接">' . glyph('ellipsis') . '</summary><div>';
        foreach (array_slice($links, 3) as $link) {
            echo iconLink($link);
        }
        echo '</div></details>';
    }
    echo '</div>';
}

function heading(string $title, string $label, bool $rss = false, bool $main = false, string $feed='/feed.xml'): void
{
    $tag = $main ? 'h1' : 'h2';
    ?>
    <div class="section-head">
        <span class="signal" aria-hidden="true"><i></i><i></i><i></i><i></i><i></i><i></i><i></i></span>
        <<?= $tag ?>><?= h($title) ?></<?= $tag ?>>
        <span class="section-code" aria-hidden="true">// <?= h($label) ?></span>
        <span class="trace" aria-hidden="true"></span>
        <?php if ($rss): ?>
            <a class="rss" href="<?= h($feed) ?>" target="_blank" rel="noopener"><?= glyph('rss') ?><span><?= $feed==='/feed.xml'?'订阅 RSS':'订阅此主题' ?></span></a>
        <?php endif ?>
    </div>
    <?php
}

function pageLinks(array $list, string $path, array $params = [], string $anchor = ''): void
{
    if ($list['pages'] <= 1 && $list['page'] <= 1) {
        return;
    }
    $current = $list['page'];
    $last = max(1,$list['pages']);
    $url = function (int $page) use ($params, $path, $anchor) {
        unset($params['page']);
        if ($page > 1) {
            $params['page'] = $page;
        }
        return h($path . (!$params ? '' : '?' . http_build_query($params)) . $anchor);
    };
    echo '<nav aria-label="翻页" class="pages">';
    if ($current > 1) {
        echo '<a rel="prev" href="' . $url(min($current-1,$last)) . '">' . glyph('chevronleft') . '上一页</a>';
    }
    echo '<span>' . $current . ' / ' . $last . '</span>';
    if ($current < $last) {
        echo '<a rel="next" href="' . $url($current+1) . '">下一页' . glyph('chevronright') . '</a>';
    }
    echo '</nav>';
}

function noPosts(): string
{
    return Art::cached('rest') ? '还没有文章，猫耳初音正在等稿' : '还没有发布文章。';
}

function emptyView(string $text, bool $guestbook = false, bool $showLink = true): void
{
    $peaks = [2,4,7,11,16,10,6,11,19,32,54,76,49,28,14,7,5,9,15,8,5,3,2];
    ?>
    <div class="empty-view">
        <div class="empty-stage">
            <?php foreach (['aqua', 'pink'] as $color): ?>
                <span class="waveform <?= $color ?>" aria-hidden="true">
                    <?php foreach ($peaks as $v): ?><i style="height:<?= $v ?>%"></i><?php endforeach ?>
                </span>
            <?php endforeach ?>
            <?php if (Art::cached('rest')): ?>
            <a class="sleep-art" href="<?= Art::link('rest') ?>" target="_blank" rel="noopener noreferrer" title="みくにゃん · Meloha">
                <img src="<?= Art::path('rest') ?>" width="2244" height="1602" alt="Meloha 的插画《みくにゃん》，打盹的猫耳初音">
            </a>
            <?php else: ?>
            <span class="sleep-art"><img src="<?= Art::path('rest') ?>" width="420" height="300" alt=""></span>
            <?php endif ?>
        </div>
        <p><?= h($text) ?></p>
        <?php if ($showLink): ?>
            <a class="empty-link" href="<?= $guestbook ? '/guestbook' : '/about' ?>"><?= $guestbook ? '去留言板打个招呼' : '关于我' ?><?= glyph('arrowright') ?></a>
        <?php endif ?>
    </div>
    <?php
}

function metadata(array $post, bool $category = false): void
{
    $length = $post['characters'] ?? mb_strlen($post['body']);
    ?>
    <div class="meta">
        <span><?= glyph('calendardays') ?><time datetime="<?= date(DATE_ATOM, $post['published_at']) ?>"><?= date('Y.m.d', $post['published_at']) ?></time></span>
        <?php if ($category): ?><a href="/?category=<?= rawurlencode($post['category']) ?>#posts"><?= glyph('folder') ?><?= h($post['category']) ?></a><?php endif ?>
        <span><?= glyph('clock3') ?>约 <?= max(1,(int)ceil($length / 450)) ?> 分钟阅读</span>
    </div>
    <?php
}

/** 64 measured amplitudes per cue. These are visual accents, never audio requests. */
function waveCover(int $id): void
{
    static $levels;
    $levels ??= json_decode(file_get_contents(__DIR__.'/waves.json'),true,8,JSON_THROW_ON_ERROR);
    $cue = array_keys($levels)[$id % count($levels)];
    $bars = '';
    foreach ($levels[$cue] as $i=>$height) {
        $length = max(1, (int)round($height * .88));
        $bars .= 'M'.(4+8*$i).' '.(156-$length).'v'.(2*$length);
    }
    $name = 'spectrum-'.$id;
    ?>
    <div class="wave-plot" aria-hidden="true">
        <svg viewBox="0 0 512 288" fill="none">
            <defs>
                <linearGradient id="<?= $name ?>" x1="0" x2="1" y1="0" y2="0">
                    <stop stop-color="#00cec2"/><stop offset=".33" stop-color="#2ea5ff"/>
                    <stop offset=".61" stop-color="#956eff"/><stop offset="1" stop-color="#ff6ecc"/>
                </linearGradient>
            </defs>
            <path stroke="url(#<?= $name ?>)" stroke-width="5" stroke-linecap="round" d="<?= $bars ?>"/>
            <path fill="currentColor" d="M396 37Q396 46 405 46Q396 46 396 55Q396 46 387 46Q396 46 396 37ZM164 232Q164 242 174 242Q164 242 164 252Q164 242 154 242Q164 242 164 232Z"/>
            <path opacity=".72" d="M22 91h18m-9-9v18M464 238h20m-10-10v20M225 53h10m-5-5v10" stroke="currentColor"/>
        </svg>
    </div>
    <?php
}

function cards(array $items, bool $home, array $frames, string $author = '', string $logo = ''): void
{
    $heading = $home ? 'h3' : 'h2';
    echo '<div class="post-grid">';
    foreach ($items as $post) {
        if (($post['kind'] ?? '')==='moment') {
            require __DIR__.'/home-moment.php';
            continue;
        }
        $color = $post['cover'] ? abs(crc32($post['category']))%4 : ($post['id']+2)%3;
        ?>
        <article class="preview">
            <a href="<?= h(Posts::path($post['slug'])) ?>">
                <div class="cover <?= $post['cover'] ? '' : 'default-cover variant-'.$color ?>">
                    <?php if ($post['cover']): ?>
                        <img loading="lazy" alt="" src="<?= h($post['cover']) ?>" style="object-position:<?= h($frames[$post['cover']]['position'] ?? 'center') ?>">
                    <?php else: ?>
                        <?php waveCover($post['id']) ?>
                    <?php endif ?>
                    <span class="category cat-<?= $color ?>"><?= $post['pinned'] ? glyph('pin') : '<i></i>' ?><?= h($post['category']) ?></span>
                </div>
                <<?= $heading ?>><?= h($post['title']) ?></<?= $heading ?>>
                <?php if ($post['summary'] !== ''): ?><p><?= h($post['summary']) ?></p><?php endif ?>
                <?php metadata($post) ?>
            </a>
        </article>
        <?php
    }
    echo '</div>';
}

function matched(string $value, string $term): string
{
    if ($term==='') {
        return h($value);
    }
    $parts = preg_split('/(' . preg_quote($term,'/') . ')/iu',$value,-1,PREG_SPLIT_DELIM_CAPTURE);
    $html = '';
    foreach ($parts as $i=>$piece) {
        $html .= $i%2 ? '<mark>' . h($piece) . '</mark>' : h($piece);
    }
    return $html;
}
