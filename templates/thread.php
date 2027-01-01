<?php use Miao\Posts; ?>
<section class="thread" id="discussion">
    <h2><?= glyph('messagecircle') ?><?= $article ? '发表评论' : '写下留言' ?></h2>
    <div id="message-form" data-post="<?= $article['id'] ?? '' ?>"><noscript>请启用 JavaScript 后提交。</noscript></div>
    <?php if ($thread['total']): ?>
    <h3><?= $article ? '评论' : '留言' ?> <small><?= $thread['total'] ?></small></h3>
    <?php foreach ($thread['items'] as $message): ?>
        <article class="message" id="message-<?= $message['id'] ?>">
            <div>
                <span class="initial"><?= h(mb_substr($message['name'], 0, 1)) ?></span>
                <?php if ($message['url']): ?>
                <a href="<?= h($message['url']) ?>" rel="ugc nofollow noopener noreferrer" target="_blank"><?= h($message['name']) ?><?= glyph('arrowupright') ?></a>
                <?php else: ?><strong><?= h($message['name']) ?></strong><?php endif ?>
                <time datetime="<?= date(DATE_ATOM, $message['created_at']) ?>"><?= date('Y.m.d H:i', $message['created_at']) ?></time>
            </div>
            <p><?= h($message['message']) ?></p>
            <?php if ($message['reply'] !== ''): ?>
                <aside>
                    <strong><?= glyph('cornerdownright') ?><?= h($config['author']) ?> <small>博主</small></strong>
                    <time datetime="<?= date(DATE_ATOM,$message['replied_at']) ?>"><?= date('Y.m.d H:i', $message['replied_at']) ?></time>
                    <p><?= h($message['reply']) ?></p>
                </aside>
            <?php endif ?>
        </article>
    <?php endforeach ?>
    <?php pageLinks($thread, $article ? Posts::path($article['slug']) : '/guestbook', [], '#discussion') ?>
    <?php endif ?>
</section>
