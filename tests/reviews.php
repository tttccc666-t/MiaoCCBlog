<?php
declare(strict_types=1);

use Miao\{Auth,Backup,Database,Discussion,Feeds,Input,Markdown,Posts,Problem,ReviewLinks,Search,Site,Studio};

require dirname(__DIR__).'/vendor/autoload.php';

umask(0077);
$dir = sys_get_temp_dir().'/miao-reviews-'.bin2hex(random_bytes(12));
$checks = 0;
function verifyReview(bool $ok,string $what): void
{
    global $checks;
    ++$checks;
    if (!$ok) {
        throw new RuntimeException($what);
    }
}
function reviewReject(callable $action,int $code): void
{
    try {
        $action();
    } catch (Problem $e) {
        verifyReview($e->status===$code,'Expected '.$code.', got '.$e->status);
        return;
    }
    throw new RuntimeException('Expected a rejected trial request');
}
function requestKey(array $grant): array
{
    return ['key'=>explode('#',$grant['path'])[1]];
}
function createGrant(ReviewLinks $links,array $post,int $hours=24,int $previous=0): array
{
    return $links->create(['post'=>$post['id'],'revision'=>$post['revision'],'hours'=>$hours,'previous'=>$previous]);
}
try {
    $db = new Database($dir,true);
    $db->run('INSERT INTO site VALUES (1,?,?,?,?)',['https://example.org',Input::json(Site::DEFAULTS),'[]',time()]);
    $db->run('INSERT INTO admin(id,username,password,entrance) VALUES(1,?,?,?)',['demo','unused','demo']);
    $site = new Site($db);
    $posts = new Posts($db);
    $links = new ReviewLinks($db);
    $feeds = new Feeds($db,$site);
    $studio = new Studio($db,$site,new Auth($db,$site),$posts,new Discussion($db,$site));
    reviewReject(fn()=>$studio->api('reviews','GET'),401);
    $body = "## 仅发给编辑\n\n![tracking](https://example.org/image.png)\n\n![leak](//example.org/collect)\n\n"
        ."![logo](/media/".str_repeat('b',32).".webp)\n\n<script>shouldBeEscaped()</script>\n\n私密正文";
    $draft = $posts->save(['title'=>'试读标题','body'=>$body,'slug'=>'review-source','summary'=>'仅供后台','status'=>'draft']);
    $empty = $posts->save(['title'=>'未完成']);
    $scheduled = $posts->save(['title'=>'定时稿件','body'=>'定时正文','status'=>'published','published_at'=>time()+1800]);
    $public = $posts->save(['title'=>'公开文章','body'=>'公开正文','status'=>'published']);
    reviewReject(fn()=>createGrant($links,$empty),422);
    reviewReject(fn()=>createGrant($links,$public),409);
    reviewReject(fn()=>createGrant($links,$draft,720),422);
    reviewReject(fn()=>$links->create([]),422);
    reviewReject(fn()=>$links->create(['post'=>1,'revision'=>'1','hours'=>1]),422);
    reviewReject(fn()=>$links->read(['key'=>[]]),404);
    reviewReject(fn()=>$links->read(['key'=>str_repeat('b',64)]),404);
    reviewReject(fn()=>$links->read([]),404);
    $first = createGrant($links,$draft,1);
    $key = requestKey($first);
    verifyReview(strlen($key['key'])===64 && str_starts_with($first['path'],'/preview#'),'Key in URL fragment only');
    verifyReview(abs($first['expires_at']-time()-3600)<4,'One-hour validity');
    verifyReview($db->value('SELECT digest FROM post_reviews')===hash('sha256',$key['key']),'Only digest is stored');
    $list = Input::json($links->active());
    verifyReview(!str_contains($list,$key['key']) && !str_contains($list,'digest') && !str_contains($list,'私密正文'),'Listing does not return secrets');
    $article = $links->read($key);
    verifyReview($article['title']===$draft['title'] && str_contains($article['html'],'私密正文'),'Correct content');
    verifyReview(!str_contains($article['html'],'<script>') && !str_contains($article['html'],'example.org'),'Untrusted images and raw HTML stay out');
    verifyReview(substr_count($article['html'],'<img ' )===1 && str_contains($article['html'],'/media/'),'Local media stays available');
    verifyReview(str_contains(Markdown::html($body),'https://example.org/image.png'),'Regular rendering unaffected');
    verifyReview(!isset($article['slug']) && !isset($article['id']) && !str_contains(Input::json($article),'仅供后台'),'No other settings');
    verifyReview(!$posts->find('review-source') && !(new Search($db))->listing('试读标题',1,5)['total'],'Still private');
    verifyReview(!str_contains($feeds->rss().$feeds->sitemap().$feeds->json(),'review-source'),'No feed or sitemap exposure');
    reviewReject(fn()=>createGrant($links,$draft),409);
    $next = createGrant($links,$draft,168,$first['id']);
    reviewReject(fn()=>$links->read($key),404);
    reviewReject(fn()=>createGrant($links,$draft,24,$first['id']),409);
    $links->revoke(['id'=>$first['id'],'post'=>$draft['id']]);
    verifyReview($links->read(requestKey($next))['title']===$draft['title'],'A stale tab cannot revoke the replacement');
    $links->revoke(['id'=>$next['id'],'post'=>$draft['id']]);
    reviewReject(fn()=>$links->read(requestKey($next)),404);
    $grant = createGrant($links,$draft);
    $db->run('UPDATE post_reviews SET expires_at=?',[time()]);
    reviewReject(fn()=>$links->read(requestKey($grant)),404);
    verifyReview(count($links->active())===0,'Expired review is not listed');
    $grant = createGrant($links,$draft);
    $db->run('UPDATE admin SET version=version+1');
    reviewReject(fn()=>$links->read(requestKey($grant)),404);
    $grant = createGrant($links,$draft);
    $changed = $posts->save(['body'=>'资料已修改']+$draft);
    reviewReject(fn()=>$links->read(requestKey($grant)),404);
    reviewReject(fn()=>createGrant($links,$draft),409);
    $grant = createGrant($links,$changed);
    $posts->transition(['action'=>'trash']+$changed);
    reviewReject(fn()=>$links->read(requestKey($grant)),404);
    $posts->transition(['action'=>'restore','revision'=>$changed['revision']+1]+$changed);
    reviewReject(fn()=>$links->read(requestKey($grant)),404);
    $scheduledGrant = createGrant($links,$scheduled,24);
    verifyReview($scheduledGrant['expires_at']===$scheduled['published_at'],'Expires no later than scheduled publication');
    $db->run('UPDATE posts SET published_at=? WHERE id=?',[time()-5,$scheduled['id']]);
    reviewReject(fn()=>$links->read(requestKey($scheduledGrant)),404);
    $current = $posts->edit($changed['id']);
    $grant = createGrant($links,$current);
    $copy = $dir.'/snapshot';
    Backup::create($db,$copy);
    $snapshot = new PDO('sqlite:'.$copy.'/blog.sqlite');
    verifyReview($snapshot->query('SELECT count(*) FROM post_reviews')->fetchColumn()===0,'Snapshots cannot revive links');
    verifyReview(count($links->active())===1,'Backup leaves live links intact');
    $posts->save(['status'=>'published']+$current);
    reviewReject(fn()=>$links->read(requestKey($grant)),404);
    verifyReview(!count($links->active()),'Published article cannot be accessed as a trial');
    echo $checks." review checks passed\n";
} finally {
    unset($db,$snapshot,$links,$posts,$studio,$site,$feeds);
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir,FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($files as $file) {
        if ($file->isDir() && !$file->isLink()) {
            rmdir($file->getPathname());
        } else {
            unlink($file->getPathname());
        }
    }
    rmdir($dir);
}
