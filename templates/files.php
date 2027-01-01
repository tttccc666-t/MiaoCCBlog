<?php heading('文件分享','FILETRANS',false,true) ?>
<p class="files-intro">下载和提交都在 FileTrans 完成。需要访问码时，请在打开链接后输入。</p>
<div class="file-collection">
    <?php foreach ($list['items'] as $file): ?>
        <div data-filetrans data-label="<?= h($file['title']) ?>" data-note="<?= h($file['note']) ?>"
             <?= $file['pinned'] ? 'data-pinned' : '' ?>>
            <a href="<?= h($file['url']) ?>" target="_blank" rel="noopener noreferrer nofollow">
                <?= h($file['title'] ?: '打开 FileTrans 分享') ?> <?= glyph('arrowupright') ?>
            </a>
            <?php if ($file['note']): ?><p><?= h($file['note']) ?></p><?php endif ?>
        </div>
    <?php endforeach ?>
</div>
<?php pageLinks($list, '/files') ?>
