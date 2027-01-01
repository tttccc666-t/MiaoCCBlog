<?php
declare(strict_types=1);

use Miao\{Auth,Database,Discussion,Feeds,Input,Markdown,Media,Posts,Problem,Site};

require dirname(__DIR__) . '/vendor/autoload.php';

date_default_timezone_set('Asia/Shanghai');
umask(0077);
$checks = 0;
function check(bool $condition, string $message): void
{
    global $checks;
    if (!$condition) {
        throw new RuntimeException($message);
    }
    ++$checks;
}

function rejects(callable $operation, int $status = 422): void
{
    try {
        $operation();
    } catch (Problem $e) {
        check($e->status === $status, "Expected HTTP $status, got {$e->status}");
        return;
    }
    throw new RuntimeException("Expected HTTP $status");
}

function parseXml(string $source): DOMDocument
{
    $document = new DOMDocument();
    check($document->loadXML($source, LIBXML_NONET), 'Malformed feed');
    return $document;
}

// This directory is always new and overrides any production MIAO_STORAGE value.
$dir = sys_get_temp_dir() . '/miaocc-test-' . bin2hex(random_bytes(12));
if (!mkdir($dir, 0700)) {
    throw new RuntimeException('Cannot create a temporary database');
}
try {
    $db = new Database($dir, true);
    $db->run('INSERT INTO site VALUES(1,?,?,?,?)', [
        'https://example.org', Input::json(Site::DEFAULTS), Input::json(Site::DEFAULT_LINKS), time(),
    ]);
    $site = new Site($db);
    $posts = new Posts($db);
    $messages = new Discussion($db, $site);
    $feeds = new Feeds($db, $site);

    check(!$posts->listing(1, 9)['total'], 'Blog must start empty');
    check(count($site->links) === 3 && $site->config['author'] === 'Fsun_God', 'Profile defaults');
    check(parseXml($feeds->rss())->getElementsByTagName('item')->length === 0, 'Empty RSS feed');
    rejects(fn() => Auth::password('short'));
    rejects(fn() => Input::url('javascript:alert(1)'));
    rejects(fn() => Input::url('https://user:pass@example.org/'));
    rejects(fn() => Input::text("A\x01", 50, '文本'));
    rejects(fn() => Media::validate($db, '/media/not-found.webp'));
    rejects(fn() => $site->saveLinks([['name'=>'test', 'url'=>'https://example.org', 'icon'=>'bad']]));
    check(Input::url('mailto:test@example.org', true) === 'mailto:test@example.org', 'Email link');
    if (function_exists('idn_to_ascii')) {
        check(Input::url('https://喵.cc/喵') === 'https://xn--i2r.cc/%E5%96%B5', 'IDN and Unicode path');
    }
    $site->saveLinks([...$site->links, ['name'=>'test','url'=>'https://example.org/','icon'=>'globe']]);
    check(count((new Site($db))->links) === 4, 'Saving personal links');
    $rendered = Markdown::html("## T\n\n**bold**\n\n<script>bad()</script>\n\n[link](javascript:bad)");
    check(str_contains($rendered, '<strong>bold</strong>') && !str_contains($rendered, '<script>') &&
        !str_contains($rendered, 'href="javascript:'), 'Safe Markdown output');

    $tasks = "- [ ] 选择封面\n- [x] 预览正文\n\n- 文本";
    $checklist = Markdown::html($tasks);
    check(substr_count($checklist, 'class="task-item"') === 2 && substr_count($checklist, 'aria-label="任务完成状态"') === 2,
        'Label only task items, including loose lists');
    check($checklist === Markdown::article($tasks)['html'] && substr_count($checklist, 'disabled=') === 2 &&
        substr_count($checklist, 'checked=') === 1, 'Preview matches article with read-only checklist states');

    $content = Markdown::article("## 初音\n\n### 初音\n\n## **Hello** [link](https://example.org)\n\ntext[^1]\n\n[^1]: 注释");
    $outline = $content['outline'];
    check(count($outline) === 3 && $outline[0]['id'] !== $outline[1]['id'], 'Unique section anchors');
    check($outline[2]['text'] === 'Hello link' && str_contains($content['html'], 'id="'.$outline[2]['id'].'"'), 'Heading labels match the body');
    check(str_contains($content['html'], 'footnote-ref'), 'Article footnote');
    $draft = $posts->save(['title'=>'草稿', 'body'=>'private', 'category'=>'未公开', 'tags'=>['未公开']]);
    $date = time() + 86400;
    $draft = $posts->save([...$draft, 'published_at'=>$date]);
    check($draft['published_at'] === $date && $posts->manage(['state'=>'scheduled'])['total'] === 0, 'A date on a draft must not schedule it');
    $future = $posts->save(['title'=>'定时', 'body'=>'scheduled', 'status'=>'published', 'published_at'=>time()+3600]);
    check(!$posts->find($draft['slug']) && !$posts->find($future['slug']), 'Draft and future article visibility');
    check(!$posts->categories() && !$posts->allTags() && !$posts->listing(1, 9, q:'private')['total'], 'No metadata leaks');
    check(!str_contains($feeds->sitemap(), '/post/') && !str_contains($feeds->rss(), '<item>'), 'No SQL view bypass');
    rejects(fn() => $messages->submit(['post'=>$draft['id'], 'name'=>'x', 'message'=>'x']), 403);
    rejects(fn() => $messages->likes($future['id'], true), 404);
    rejects(fn() => $posts->save(['title'=>'bad', 'slug'=>'../not-a-slug']));
    rejects(fn() => $posts->save(['title'=>'bad', 'status'=>'published', 'body'=>'   ']));
    $article = $posts->save([
        'slug'=>'喵-1', 'title'=>'PHP & Vue', 'body'=>'测试内容', 'category'=>'技术',
        'status'=>'published', 'published_at'=>time()-100, 'tags'=>['PHP','php','示例'], 'pinned'=>true,
    ]);
    $next = $posts->save(['title'=>'更新的文章', 'body'=>'b', 'status'=>'published']);
    check($posts->listing(1, 1, home:true)['items'][0]['id'] === $article['id'], 'Pinned first page');
    check($posts->listing(2, 1, home:true)['items'][0]['id'] === $next['id'], 'Unpinned page continuation');
    check($posts->listing(1, 2)['items'][0]['id'] === $next['id'], 'Archive order');
    check($posts->adjacent($article, true)['slug'] === $next['slug'], 'Next article');
    check($posts->adjacent($next, false)['slug'] === $article['slug'], 'Previous article');
    check(count($posts->tags($article['id'])) === 2, 'Case insensitive tag deduplication');
    check($posts->listing(1, 10, tag:'php')['total'] === 1, 'Tag filter');
    check($posts->listing(1, 10, category:'技术')['total'] === 1, 'Category filter');
    check($posts->listing(1, 10, q:'vue')['total'] === 1, 'Search title');
    check($posts->listing(1, 10, q:'测试内容')['total'] === 1, 'Search body');
    check($posts->listing(1, 10, q:'示例')['total'] === 1, 'Search tags');
    check($posts->listing(1, 10, q:'%')['total'] === 0, 'Literal search');
    check(parseXml($feeds->rss())->getElementsByTagName('item')->length === 2, 'Published posts in RSS');
    check(parseXml($feeds->sitemap())->getElementsByTagName('url')->length === 8, 'Sitemap count including subscriptions');
    check(str_contains($feeds->sitemap(), '/post/%E5%96%B5-1'), 'Sitemap URL encoding');
    rejects(fn() => $posts->save(['slug'=>'喵-1','title'=>'duplicate']), 409);
    $revision = $posts->save([...$article, 'summary'=>'saved']);
    rejects(fn() => $posts->save($article), 409);
    check($posts->edit($article['id'])['summary'] === 'saved', 'Conflicting save rolled back');

    $_COOKIE['miaoreader'] = bin2hex(random_bytes(20));
    check($messages->likes($article['id'], true)['liked'], 'Like');
    check($messages->likes($article['id'], false)['count'] === 1, 'Read like count');
    check(!$messages->likes($article['id'], true)['liked'], 'Unlike');
    $form = ['name'=>'访客', 'message'=>'留言内容'];
    $messages->submit($form);
    check(!$messages->thread(null, 1)['total'], 'Pending guest message');
    rejects(fn() => $messages->submit($form), 429);
    $messages->moderate(['id'=>1, 'action'=>'reply', 'reply'=>'你好']);
    check(!$messages->thread(null, 1)['total'], 'Reply must not approve a message');
    $messages->moderate(['id'=>1, 'action'=>'approved']);
    check($messages->thread(null, 1)['items'][0]['reply'] === '你好', 'Public guestbook reply');
    $db->clearLimit('message-burst');
    $messages->submit(['post'=>$article['id'], ...$form]);
    $messages->moderate(['id'=>2, 'action'=>'approved']);
    check($messages->thread($article['id'],1)['total'] === 1 && $messages->thread(null,1)['total'] === 1, 'Separate comment threads');
    $messages->moderate(['id'=>2, 'action'=>'hidden']);
    check(!$messages->thread($article['id'],1)['total'], 'Hide a comment');
    $posts->transition([...$revision, 'action'=>'trash']);
    check(!$posts->find('喵-1'), 'Trash hides article');
    $row = $posts->manage(['state'=>'trash'])['items'][0];
    $posts->transition([...$row, 'action'=>'restore']);
    check($posts->edit($row['id'])['status'] === 'draft', 'Restore as draft');
    $posts->transition([...$posts->edit($row['id']), 'action'=>'trash']);
    $posts->transition([...$posts->manage(['state'=>'trash'])['items'][0], 'action'=>'delete']);
    check((int)$db->value('SELECT COUNT(*) FROM messages') === 1 && !$posts->tags($row['id']), 'Deletion cascades only article data');
    $site->saveSettings([...$site->config, 'guestbook'=>false, 'comments'=>false]);
    $closed = new Site($db);
    rejects(fn() => (new Discussion($db, $closed))->submit($form), 403);
    check(!str_contains((new Feeds($db, $closed))->sitemap(), '/guestbook'), 'Disabled guestbook removed from sitemap');
    check($db->value('PRAGMA integrity_check') === 'ok', 'SQLite integrity');
    echo "$checks checks passed\n";
} finally {
    unset($db, $site, $closed, $posts, $messages, $feeds);
    foreach (glob($dir . '/blog.sqlite*') as $file) {
        unlink($file);
    }
    foreach (['/media','/sessions',''] as $part) {
        if (is_dir($dir . $part)) {
            rmdir($dir . $part);
        }
    }
}
