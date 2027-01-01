<?php use Miao\{Art,Markdown}; ?>
<?php heading('关于', 'ABOUT', false, true) ?>
<section class="intro">
    <img src="<?= h($logo) ?>" width="86" height="86" alt="">
    <div><h2><?= h($config['author']) ?></h2><p><?= h($config['tagline']) ?></p></div>
</section>
<div class="prose"><?= Markdown::html($config['about']) ?></div>
<?php linkBar($site->links) ?>
<section id="credits" class="credits">
    <h2>插画署名</h2>
    <p>本站为非官方、非商业个人博客。主题插画选自 <a target="_blank" rel="noopener noreferrer" href="https://www.mikupara.com/">MIKUPARA</a>，作品版权归各自的画师所有。点击作品名可前往 Pixiv 原作。</p>
    <dl>
        <?php foreach (Art::WORKS as $key => [$id, $work, $artist, $orientation, $position]): ?>
        <div><dt><?= h($position) ?></dt>
            <dd><a href="<?= Art::link($key) ?>" target="_blank" rel="noopener noreferrer"><?= h($work) ?> <?= glyph('arrowupright') ?></a>
                <span><?= h($artist) ?></span></dd>
        </div>
        <?php endforeach ?>
    </dl>
    <p>初音ミク © Crypton Future Media, INC. <a href="https://piapro.net/" target="_blank" rel="noopener noreferrer">piapro.net</a></p>
</section>
