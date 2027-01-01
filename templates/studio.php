<?php use Miao\{Art,Input}; ?>
<!doctype html>
<html lang="zh-CN" data-studio>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <meta name="robots" content="noindex,nofollow,noarchive">
    <title>管理中心 · <?= h($config['name']) ?></title>
    <link rel="icon" href="<?= h($config['logo'] ?: Art::path('avatar')) ?>">
    <?php assets('theme'); assets('studio') ?>
</head>
<body class="studio">
<div id="studio" data-state="<?= h(Input::json($studio->data())) ?>"><noscript>管理中心需要 JavaScript 才能运行。</noscript></div>
</body>
</html>
