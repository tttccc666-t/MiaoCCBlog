<?php
declare(strict_types=1);

use Miao\{Database,Entries,EntryWriting,Feeds,FileLinks,HomeFeed,Library,Markdown,Overview,Posts,Problem,PublicationCheck,Search,Series,Site};

require dirname(__DIR__).'/vendor/autoload.php';

umask(0077);
$checks = 0;
function expectEntry(bool $ok, string $name): void
{
    global $checks;
    if (!$ok) {
        throw new RuntimeException($name);
    }
    $checks++;
}
function rejectsEntry(callable $work, int $status = 422): void
{
    try {
        $work();
    } catch (Problem $problem) {
        expectEntry($problem->status===$status,"Expected HTTP $status, got ".$problem->status);
        return;
    }
    throw new RuntimeException("Expected HTTP $status");
}

$dir = sys_get_temp_dir().'/miaocc-entries-'.bin2hex(random_bytes(12));
try {
    $db = new Database($dir,true);
    $db->run('INSERT INTO site VALUES(1,?,?,?,?)',['https://example.org','{}','[]',time()]);
    $store = new Entries($db);
    $writer = new EntryWriting($db);
    $library = new Library($db);
    $home = new HomeFeed($db);
    $site = new Site($db);
    $feeds = new Feeds($db,$site);
    $search = new Search($db);
    $config = $site->config;
    $inspection = new PublicationCheck($db,$site);
    expectEntry(array_column($inspection->inspectEntry(['kind'=>'moment'])['issues'],'field')===['body'],'No page fields required for moments');
    expectEntry(array_column($inspection->inspectEntry(['kind'=>'page'])['issues'],'field')===['title','slug','body'],'Empty page checks');
    rejectsEntry(fn()=>$inspection->inspectEntry(['kind'=>'post']));
    expectEntry($config['homeMoments'] && $config['homePages'] && $config['homeSeries'] && $config['homeFiles'],'Upgrade defaults');
    expectEntry(!$home->highlights($config) && !$home->timeline(1,9)['items'],'Empty site stays empty');
    $path = '/media/'.bin2hex(random_bytes(16)).'.webp';
    imagewebp(imagecreatetruecolor(5,5),$dir.$path);
    $library->indexExisting();
    $photo = $library->listing(1,'')['items'][0];
    $token = bin2hex(random_bytes(16));
    $other = bin2hex(random_bytes(16));
    $source = ['kind'=>'page','title'=>'','body'=>"  还在写  \n",'token'=>$token,
        'cover'=>$path,'position'=>3,'cards'=>[['url'=>'https://examp','image'=>$path]]];
    $writer->autosave($source);
    expectEntry((new Overview($db))->data()['entryCopies'][0]['token']===$token,'Overview recovery link');
    $copy = $writer->recover($token);
    expectEntry($copy['entry_id']===null && $copy['snapshot']['body']===$source['body'],'Untitled work keeps whitespace');
    expectEntry($copy['snapshot']['position']===3 && $copy['snapshot']['cards'][0]['image']===$path,'Card and placement recovery');
    expectEntry(!$writer->copies('moment') && count($writer->copies('page',0))===1,'Per-type copies');
    expectEntry(!$home->highlights($config) && !$store->listing('page',1,true)['total'],'Working copies are not entries');
    expectEntry($library->usage($path)===['说说或页面暂存'],'Private media is protected');
    rejectsEntry(fn()=>$library->remove($photo['id']),409);
    rejectsEntry(fn()=>$store->save($copy['snapshot']));
    rejectsEntry(fn()=>$writer->autosave(['kind'=>'other']+$source));
    rejectsEntry(fn()=>$writer->autosave(['kind'=>'moment']+$source),409);
    rejectsEntry(fn()=>$writer->autosave(['token'=>'bad']+$source));
    rejectsEntry(fn()=>$writer->autosave(['body'=>str_repeat('字',100001)]+$source));
    rejectsEntry(fn()=>$writer->autosave(['kind'=>'moment','body'=>str_repeat(' ',5001)]+$source));
    rejectsEntry(fn()=>$writer->autosave(['cards'=>array_fill(0,81,[])]+$source));
    rejectsEntry(fn()=>$writer->autosave(['cards'=>['bad']]+$source));
    rejectsEntry(fn()=>$writer->autosave(['cover'=>'https://example.org/image.png']+$source));
    $writer->autosave(['body'=>'其他窗口最新的内容']+$source);
    $restored = ['token'=>$token,'fingerprint'=>$copy['fingerprint']];
    rejectsEntry(fn()=>$writer->discard($restored),409);
    $writer->autosave(['token'=>$other]+$source);
    $valid = ['title'=>'作品','slug'=>'works','body'=>'公开简介','cards'=>[['title'=>'入口','url'=>'https://example.org/','image'=>$path]]]+$source;
    $page = $store->save(['publish'=>true,'copyToken'=>$other,'restoredCopy'=>$restored]+$valid);
    expectEntry(!$inspection->inspectEntry($page)['total'],'Valid links and cover');
    expectEntry($inspection->inspectEntry($valid)['issues'][0]['field']==='slug','Duplicate address in publication check');
    $demoCard = ['title'=>'示例','url'=>'https://example.org/'];
    $issues = $inspection->inspectEntry(['cards'=>[$demoCard,$demoCard,[],['title'=>'错误','url'=>'missing']],
        'body'=>"## 检查\n\n[无效](/page/no-page)"]+$page)['issues'];
    expectEntry(array_column($issues,'field')===['card','card','card','body'] && array_column($issues,'line')===[2,3,4,3],
        'Checks identify card numbers and invalid Markdown lines');
    expectEntry(count($writer->copies('page',0))===1 && $writer->recover($token)['snapshot']['body']==='其他窗口最新的内容','Save retains newer copy in another session');
    rejectsEntry(fn()=>$writer->recover($other),404);
    $writer->discard(['token'=>$token,'fingerprint'=>$writer->recover($token)['fingerprint']]);
    expectEntry(empty($writer->copies('page')),'Reviewed copy discarded');
    $revision = $page['revision'];
    $writer->autosave(['body'=>'私密编辑','token'=>$other]+$page);
    expectEntry($store->find('page','works')['body']==='公开简介' && !$search->listing('私密编辑',1,8)['total'],'Editing a public page is private');
    rejectsEntry(fn()=>$writer->autosave(['id'=>99999,'token'=>$token]+$source),409);
    rejectsEntry(fn()=>$writer->autosave(['token'=>$other]+$source),409);
    $recover = ['token'=>$other,'fingerprint'=>$writer->recover($other)['fingerprint']];
    $page2 = $store->save(['body'=>'第二版','cover'=>'','cards'=>[],'publish'=>true,'restoredCopy'=>$recover]+$page);
    expectEntry(!$writer->copies('page',$page['id']),'Saving the exact copy consumes it');
    expectEntry($writer->snapshot($page['id'],$revision)['cards'][0]['image']===$path && $page2['published_at']===$page['published_at'],'History keeps old cards and publication clock');
    expectEntry($library->usage($path)===['说说或页面历史版本'],'Historical media is protected');
    rejectsEntry(fn()=>$library->remove($photo['id']),409);
    $writer->autosave(['body'=>'过期窗口的修改','token'=>$token]+$page);
    rejectsEntry(fn()=>$store->save(['copyToken'=>$token]+$page),409);
    expectEntry(count($writer->versions($page['id']))===1 && $writer->recover($token)['snapshot']['revision']===$revision,'Revision conflict preserves both versions');
    rejectsEntry(fn()=>$store->save(['copyToken'=>'invalid']+$page2));
    expectEntry($store->edit($page['id'])===$page2 && count($writer->versions($page['id']))===1,'Invalid copy rolls back save and history');
    $store->transition(['action'=>'trash']+$page2);
    expectEntry(!$writer->copies('page') && !$writer->versions($page['id']) && !$home->highlights($config),'Trash hides history and highlights');
    rejectsEntry(fn()=>$writer->snapshot($page['id'],$revision),404);
    rejectsEntry(fn()=>$writer->recover($token),404);
    $store->transition(['action'=>'restore','revision'=>$page2['revision']+1]+$page2);
    $draft = $store->edit($page['id']);
    expectEntry(!$draft['published_at'] && count($writer->copies('page'))===1 && count($writer->versions($page['id']))===1,'Restoring a draft retains recovery data');
    $store->transition(['action'=>'trash']+$draft);
    $store->transition(['action'=>'delete','revision'=>$draft['revision']+1]+$draft);
    expectEntry(!$db->value('SELECT count(*) FROM entry_copies') && !$db->value('SELECT count(*) FROM entry_versions'),'Hard delete cascades');
    expectEntry(!$library->usage($path),'History no longer retains unused media');
    $library->remove($photo['id']);

    $now = time();
    $message = ['kind'=>'moment','body'=>'待发布的说说','publish'=>true];
    rejectsEntry(fn()=>$store->save(['schedule'=>$now-1]+$message));
    rejectsEntry(fn()=>$store->save(['schedule'=>'2030-01-01']+$message));
    $later = $store->save(['schedule'=>$now+7200]+$message);
    $laterPage = $store->save(['schedule'=>$now+3600,'kind'=>'page','title'=>'定时页面','slug'=>'future']+$message);
    $overview=(new Overview($db))->data();
    expectEntry(array_column($overview['upcoming'],'kind')===['page','moment'] && count($overview['recentEntries'])===2,'Dashboard tracks scheduled entries');
    expectEntry(!$store->navigation() && !$store->find('moment',$later['id']) && !$home->highlights($config),'Future content hidden');
    expectEntry(!$home->timeline(1,10)['total'] && !$search->listing('待发布的说说',1,9)['total'] &&
        !str_contains($feeds->sitemap(),'/page/future'),'Search, home and sitemap respect clock');
    expectEntry($store->listing('page',1,true,false,'scheduled','FUTURE')['total']===1,'Search scheduled page URL');
    expectEntry($store->listing('moment',1,true,false,'scheduled','待发布')['total']===1,'Search scheduled body');
    expectEntry(!$store->listing('moment',1,true,false,'published')['total'],'Scheduled is not published');
    $later = $store->save(['schedule'=>$now+10800,'publish'=>true]+$later);
    expectEntry($later['published_at']===$now+10800,'Reschedule');
    $nowLive = $store->save(['publish'=>true,'publishNow'=>true]+$later);
    expectEntry($store->find('moment',$later['id'])['body']===$message['body'],'Publish early');
    rejectsEntry(fn()=>$store->save(['publish'=>true,'schedule'=>$now+600]+$nowLive),409);
    $draft = $store->save(['publish'=>false]+$laterPage);
    expectEntry(!$draft['published_at'] && $store->listing('page',1,true,false,'draft')['total']===1,'Cancel schedule');
    $scheduled = $store->save(['publish'=>true,'schedule'=>$now+3600]+$draft);
    $db->run('UPDATE entries SET published_at=? WHERE id=?',[$now-1,$draft['id']]);
    expectEntry($store->find('page','future') && $home->highlights($config)['pages'][0]['title']==='定时页面','Publication becomes visible without a worker');

    $posts = new Posts($db);
    $series = new Series($db);
    $public = ['status'=>'published','body'=>'正文','title'=>'文章','published_at'=>$now-500];
    $pinned = $posts->save(['pinned'=>true]+$public);
    $second = $posts->save(['title'=>'第二篇']+$public);
    $future = $posts->save(['title'=>'私密文章','published_at'=>$now+86400]+$public);
    $store->save(['kind'=>'moment','body'=>'草稿说说']);
    $store->save(['kind'=>'moment','body'=>'更晚的说说','publish'=>true]);
    $mixed = $home->timeline(1,9);
    expectEntry($mixed['total']===4 && array_column($mixed['items'],'kind')===['post','moment','moment','post'],'Pinning then chronological mixed timeline');
    expectEntry($mixed['items'][0]['id']===$pinned['id'] && !$mixed['items'][0]['body'],'Posts use summaries only');
    $first = $home->timeline(1,2);
    expectEntry($first['pages']===2 && [...$first['items'],...$home->timeline(2,2)['items']]===$mixed['items'],'Stable pagination across mixed item types');
    expectEntry($home->timeline(1,12,true)['total']===2 && $posts->listing(1,12,home:true)['total']===2,'Independent moment and post filters');
    $series->save(['title'=>'专栏','slug'=>'column','posts'=>[$pinned['id'],$future['id']],'status'=>'ongoing']);
    $series->save(['title'=>'私密专栏','slug'=>'private','posts'=>[$second['id']],'status'=>'draft']);
    $files = new FileLinks($db);
    $files->save(['url'=>'https://filetrans.dev/s/'.str_repeat('a',32),'title'=>'私密分享']);
    $files->save(['url'=>'https://filetrans.dev/s/'.str_repeat('b',32),'title'=>'公开分享','listed'=>true]);
    $spot = $home->highlights($config);
    expectEntry(count($spot['series'])===1 && $spot['series'][0]['total']===1 && count($spot['files'])===1 &&
        $spot['files'][0]['title']==='公开分享','Highlights contain only visible series, chapters and listed shares');
    $off = $site->update('settings',['homeMoments'=>false,'homePages'=>false,'homeSeries'=>false,'homeFiles'=>false]);
    expectEntry(!$off['homeMoments'] && !$home->highlights($off) && $store->navigation(),'Turning off panels does not unpublish their sources');
    $rendered = Markdown::moment("## 小标题\n\n正文[^1]\n\n[^1]: 注释",42);
    expectEntry(str_contains($rendered,'id="moment-42-content-') && str_contains($rendered,'href="#moment-42-fn:'),'Scoped anchors in repeated moments');
    for ($n=0;$n<35;$n++) {
        $nowLive=$store->save(['body'=>'说说版本 '.$n,'publish'=>true]+$nowLive);
    }
    expectEntry(count($writer->versions($nowLive['id']))===30,'Bounded history');
    rejectsEntry(fn()=>$writer->snapshot($nowLive['id'],1),404);
    for ($n=1;$n<=52;$n++) {
        $writer->autosave(['kind'=>'moment','token'=>bin2hex(random_bytes(16)),'body'=>'暂存 '.$n]);
    }
    $writer->autosave(['kind'=>'page','body'=>'不受影响','token'=>$token]);
    expectEntry(count($writer->copies('moment'))===50 && count($writer->copies('page'))===1,'Independent bounded recovery lists');
    $indented="    echo true;\n  \n";
    $precise=$store->save(['kind'=>'moment','body'=>$indented]);
    expectEntry($precise['body']===$indented && str_contains(Markdown::html($precise['body']),'<pre>'),'Preserve Markdown indentation and trailing whitespace on save');
    rejectsEntry(fn()=>$store->save(['kind'=>'moment','body'=>"  \t\n",'publish'=>true]));
    echo $checks." entry editor and home feed checks passed\n";
} finally {
    unset($db,$store,$site,$posts,$home,$writer,$library,$search,$series,$files,$feeds);
    foreach (array_merge(glob($dir.'/media/*'),glob($dir.'/blog.sqlite*')) as $file) {
        unlink($file);
    }
    rmdir($dir.'/media');
    rmdir($dir.'/sessions');
    rmdir($dir);
}
