<?php
use Miao\{Art,Input,Series};
$logo = $config['logo'] ?: Art::path('avatar');
$banner = $config['banner'] ?: Art::path('day');
$night = $config['nightBanner'] ?: Art::path('night');
$longProfile = mb_strlen($config['name']) > 7 || mb_strwidth($config['tagline']) > 42 || mb_strwidth($config['author']) > 10;
?>
<!doctype html>
<html lang="zh-CN" data-accent="<?= h($config['accent']) ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
    <title><?= h($title) ?></title>
    <meta name="description" content="<?= h($description) ?>">
    <meta name="author" content="<?= h($config['author']) ?>">
    <meta name="theme-color" content="#39c5bb">
    <?php if ($canonical !== ''): ?>
        <link rel="canonical" href="<?= h($canonical) ?>">
        <meta property="og:url" content="<?= h($canonical) ?>">
    <?php endif ?>
    <meta property="og:type" content="<?= $article ? 'article' : 'website' ?>">
    <meta property="og:title" content="<?= h($title) ?>">
    <meta property="og:description" content="<?= h($description) ?>">
    <meta property="og:site_name" content="<?= h($config['name']) ?>">
    <meta property="og:image" content="<?= h($site->base . $picture) ?>">
    <meta name="twitter:card" content="summary_large_image">
    <?php if ($channel = $series ?? $membership): ?>
        <link rel="alternate" type="application/rss+xml" title="<?= h($channel['title']) ?> · 专栏 RSS" href="<?= h(Series::path($channel['slug'])) ?>/feed.xml">
    <?php endif ?>
    <?php if ($category!=='' || $tag!==''): ?>
        <link rel="alternate" type="application/rss+xml" title="<?= h($category!==''?$category:'#'.$tag) ?> · RSS" href="<?= h(Miao\Feeds::rssPath($category,$tag)) ?>">
    <?php endif ?>
    <link rel="alternate" type="application/rss+xml" title="<?= h($config['name']) ?> RSS" href="/feed.xml">
    <link rel="alternate" type="application/atom+xml" title="<?= h($config['name']) ?> Atom" href="/atom.xml">
    <link rel="alternate" type="application/feed+json" title="<?= h($config['name']) ?> JSON Feed" href="/feed.json">
    <link rel="icon" href="<?= h($logo) ?>">
    <?php if ($article): ?>
        <script type="application/ld+json"><?= Input::json([
            '@context' => 'https://schema.org', '@type' => 'BlogPosting',
            'headline' => $article['title'], 'url' => $canonical, 'image' => $site->base . $picture,
            'datePublished' => date(DATE_ATOM, $article['published_at']),
            'dateModified' => date(DATE_ATOM, max($article['published_at'], $article['updated_at'])),
            'author' => ['@type'=>'Person','name'=>$config['author'],'url'=>$site->base.'/about'],
            'description' => $description, 'inLanguage' => 'zh-CN',
        ]) ?></script>
    <?php endif ?>
    <?php assets('theme'); assets('site') ?>
</head>
<body class="<?= $home ? 'home' : 'inner' ?>"<?php if ($config['analytics'] && !in_array($view,['missing','library','preview'],true)): ?>
 data-section="<?= h($section) ?>" data-target="<?= $article['id'] ?? $entry['id'] ?? $series['id'] ?? 0 ?>"<?= $config['audience'] ? ' data-audience' : '' ?><?php endif ?>>
<a href="#main" class="skip">跳至正文</a>
<header class="sky <?= $home ? ($longProfile ? 'hero expanded' : 'hero') : 'mast' ?>">
    <?php if ($home): ?>
        <div class="hero-visual <?= $config['banner'] ? 'custom-day' : '' ?> <?= $config['nightBanner'] ? 'custom-night' : '' ?>"
             style="--day:url('<?= h($banner) ?>');--night:url('<?= h($night) ?>');--day-pos:<?= h($frames[$banner]['position'] ?? 'center') ?>;--night-pos:<?= h($frames[$night]['position'] ?? 'center') ?>" role="img" aria-label="<?= !$config['banner'] && Art::cached('day') ? '猫耳初音未来' : '首页横幅' ?>"></div>
        <div class="hud" aria-hidden="true"><i></i><i></i><i></i><i></i>
            <svg class="circuit" viewBox="0 0 286 25" fill="none" aria-hidden="true">
                <path d="M1 24L22 3H144L158 17H267" stroke="currentColor" stroke-width="1.5"/>
                <path class="circuit-light" pathLength="100" d="M1 24L22 3H144L158 17H267" stroke="var(--aqua)" stroke-dasharray="12 100" stroke-width="2"/>
                <circle cx="271" cy="17" r="3.6" fill="var(--paper)" stroke="var(--aqua)" stroke-width="1.5"/>
                <path d="M22 0L25.2 3L22 6L18.8 3Z" fill="currentColor"/>
            </svg>
        </div>
    <?php endif ?>
    <div class="top wrap">
        <a class="identity <?= mb_strlen($config['name']) > 7 ? 'long' : '' ?>" href="/" title="<?= h($config['name']) ?>">
            <img src="<?= h($logo) ?>" width="50" height="50" alt="" fetchpriority="high">
            <span><?= h($config['name']) ?></span>
        </a>
        <nav class="main-nav" aria-label="主导航">
            <?php foreach ($navItems as $href => $name): ?>
                <a href="<?= h($href) ?>" <?= $nav === $href ? 'aria-current="page"' : '' ?>><?= h($name) ?></a>
            <?php endforeach ?>
            <?php if ($more): ?>
                <details class="extra-pages">
                    <summary <?= isset($more[$nav]) ? 'class="active"' : '' ?>>更多 <?= glyph('chevrondown') ?></summary>
                    <div>
                        <?php foreach ($more as $href=>$name): ?>
                            <a href="<?= h($href) ?>" <?= $nav===$href ? 'aria-current="page"' : '' ?>><?= h($name) ?></a>
                        <?php endforeach ?>
                    </div>
                </details>
            <?php endif ?>
        </nav>
        <div id="site-tools"<?php if ($article || $entry || $series): ?>
             data-kind="<?= h($section) ?>" data-id="<?= (int)($article['id'] ?? $entry['id'] ?? $series['id']) ?>"<?php endif ?>
             data-nav="<?= h(Input::json($navItems + $more + ['/library'=>'我的书架','/subscribe'=>'订阅博客'])) ?>" data-active="<?= h($nav) ?>">
            <a class="nav-tool" href="/search" aria-label="搜索文章"><?= glyph('search') ?></a>
        </div>
    </div>
    <?php if ($home): ?>
        <div class="profile wrap">
            <h1 class="<?= mb_strwidth($config['author']) > 10 ? 'name-long' : '' ?>">
                <span><?= str_replace('_','<em>_</em>',h($config['author'])) ?></span>
                <svg class="spark" viewBox="0 0 65 60" aria-hidden="true">
                    <path d="M21 0Q23 18 42 21Q23 23 21 42Q18 23 0 21Q18 18 21 0Z"/>
                    <path d="M46 18Q49 35 64 37Q49 39 46 57Q43 39 27 37Q43 35 46 18Z"/>
                </svg>
            </h1>
            <div class="track" aria-hidden="true"><span></span><i></i><b></b><b></b><b></b><b></b><b></b></div>
            <?php if ($config['tagline'] !== ''): ?><p class="<?= mb_strwidth($config['tagline']) > 42 ? 'tagline-long' : '' ?>"><?= h($config['tagline']) ?></p><?php endif ?>
            <?php linkBar($site->links, true) ?>
            <div id="sound-dock"></div>
        </div>
    <?php endif ?>
    <svg viewBox="0 0 1536 64" preserveAspectRatio="none" aria-hidden="true" class="divider">
        <path fill="var(--paper)" d="M0 5H166L195 26H488L516 49H1055L1077 30H1233L1270 2H1536V64H0Z"/>
        <path stroke="var(--aqua)" fill="none" stroke-width="1.6" d="M0 12H163L192 33H485L513 56H1057L1080 37H1236L1266 13M1350 11H1536"/>
        <path fill="var(--aqua)" d="M1263 33l22-22h13l-22 22zm24 0 22-22h13l-22 22zm24 0 22-22h13l-22 22z"/>
    </svg>
</header>
<main id="main" class="wrap <?= !$home && $view !== 'listing' ? 'narrow' : '' ?>">
    <?php require __DIR__ . '/' . $view . '.php' ?>
</main>
<footer class="footer wrap">
    <span>© <?= date('Y') ?> <?= h($config['name']) ?> · <?= h($config['author']) ?></span>
    <a href="/about#credits" aria-label="开源与署名" title="开源与署名">
        <svg viewBox="0 0 13 11" aria-hidden="true"><path fill="#fe5085" d="M2 0H5V1H8V0H11V1H12V2H13V5H12V6H11V7H10V8H9V9H8V10H7V11H6V10H5V9H4V8H3V7H2V6H1V5H0V2H1V1H2Z"/><path fill="#ffacc5" d="M2 2H4V3H3V4H2Z"/></svg>
    </a>
    <?php if ($config['footer']): ?><span><?= h($config['footer']) ?></span><?php endif ?>
    <a href="/subscribe">订阅</a>
    <?php if ($config['analytics']): ?><a href="/about#privacy">访问统计</a><?php endif ?>
</footer>
</body>
</html>
