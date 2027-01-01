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
<section id="privacy" class="credits">
    <h2>阅读与隐私</h2>
    <p>主题、书架、阅读进度和字号偏好保存在当前浏览器。你可以在<a href="/library">我的书架</a>关闭阅读记录或删除数据。给文章点赞时，浏览器会保存一个用于识别点赞状态的随机标识。留言通过审核后会公开，请勿填写私人信息。</p>
    <?php if ($config['analytics']): ?>
        <p>本站按日期、页面和内容编号汇总浏览次数，不记录搜索词。访问统计不设置跟踪 Cookie。浏览器启用“请勿跟踪”后不会发送浏览计数。</p>
    <?php endif ?>
</section>
