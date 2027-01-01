<?php use Miao\{Art,Markdown}; ?>
<?php heading('关于', 'ABOUT', false, true) ?>
<section class="intro">
    <img src="<?= h($logo) ?>" width="86" height="86" alt="">
    <div><h2><?= h($config['author']) ?></h2><p><?= h($config['tagline']) ?></p></div>
</section>
<div class="prose"><?= Markdown::html($config['about']) ?></div>
<?php linkBar($site->links) ?>
<section id="credits" class="credits">
    <h2>开源项目</h2>
    <p>本站使用 <a href="https://github.com/tttccc666-t/MiaoCCBlog" target="_blank" rel="noopener noreferrer">MiaoCCBlog <?= glyph('arrowupright') ?></a> 搭建，程序采用 <a href="/licenses.txt">MIT 许可</a>。站内文章、留言及图片另行保留各自的权利。</p>
    <p><a href="https://github.com/tttccc666-t/MiaoCCBlog/releases/latest" target="_blank" rel="noopener noreferrer">下载免构建部署包 <?= glyph('arrowupright') ?></a>　<a href="https://github.com/tttccc666-t/MiaoCCBlog/blob/main/INSTALL.md" target="_blank" rel="noopener noreferrer">安装与升级 <?= glyph('arrowupright') ?></a></p>
    <?php $works = array_filter(Art::WORKS, [Art::class,'cached'], ARRAY_FILTER_USE_KEY); if ($works): ?>
    <h2>插画署名</h2>
    <p>本站为非官方、非商业个人博客。主题插画选自 <a target="_blank" rel="noopener noreferrer" href="https://www.mikupara.com/">MIKUPARA</a>，作品版权归各自的画师所有。点击作品名可前往 Pixiv 原作。</p>
    <dl>
        <?php foreach ($works as $key => [$id, $work, $artist, $orientation, $position]): ?>
        <div><dt><?= h($position) ?></dt>
            <dd><a href="<?= Art::link($key) ?>" target="_blank" rel="noopener noreferrer"><?= h($work) ?> <?= glyph('arrowupright') ?></a>
                <span><?= h($artist) ?></span></dd>
        </div>
        <?php endforeach ?>
    </dl>
    <p>初音ミク © Crypton Future Media, INC. <a href="https://piapro.net/" target="_blank" rel="noopener noreferrer">piapro.net</a></p>
    <?php endif ?>
</section>
<section id="privacy" class="credits">
    <h2>阅读与隐私</h2>
    <p>主题、书架、阅读进度和字号偏好保存在当前浏览器。你可以在<a href="/library">我的书架</a>暂停阅读记录、迁移书架或删除数据。备份是明文文件，只在你的浏览器里处理。给文章点赞时，浏览器会保存一个用于识别点赞状态的随机标识。留言通过审核后会公开，请勿填写私人信息。</p>
    <?php if ($config['analytics']): ?>
        <p>页面连续可见 2 秒后，本站按日期、页面和内容编号汇总浏览次数。统计不保存搜索词，不设置跟踪 Cookie。如果浏览器启用“请勿跟踪”（DNT）或全局隐私控制（GPC），本站会跳过统计。</p>
        <label data-visit-choice hidden>
            <input type="checkbox" aria-label="本浏览器不计入统计">
            <span>本浏览器不计入统计<small aria-live="polite"></small></span>
        </label>
        <?php if ($config['audience']): ?>
            <p>本站在服务器本地用 IP 估算国家或地区及省级属地，使用站点密钥生成去重标识。统计表按日记录标识、约略属地、次数和最近浏览时间，另行汇总访问时段、来源类型、设备、浏览器、系统和网络协议。统计表不存储原始 IP、完整来源网址或完整浏览器标识，也不把去重标识与页面关联。扩展统计保留最近 90 天，在统计写入或查看报告时清理过期数据。</p>
            <p>属地仅供参考。查询在本站完成，访客 IP 不会发送给属地库提供方。<a href="https://db-ip.com" rel="noopener noreferrer" target="_blank">IP Geolocation by DB-IP</a></p>
        <?php endif ?>
    <?php endif ?>
</section>
