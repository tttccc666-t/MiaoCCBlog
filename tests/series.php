<?php
declare(strict_types=1);

use Miao\{Database,Feeds,Input,Library,Overview,Posts,Problem,Search,Series,Site,Writing};

require dirname(__DIR__).'/vendor/autoload.php';
umask(0077);
date_default_timezone_set('Asia/Shanghai');
$count = 0;
function expect(bool $ok, string $message): void
{
    global $count;
    if (!$ok) {
        throw new RuntimeException($message);
    }
    $count++;
}
function fails(callable $work, int $status = 422): void
{
    try {
        $work();
    } catch (Problem $error) {
        expect($error->status===$status,'Unexpected status '.$error->status);
        return;
    }
    throw new RuntimeException('Expected error '.$status);
}

$dir = sys_get_temp_dir().'/miaocc-series-'.bin2hex(random_bytes(12));
try {
    $db = new Database($dir,true);
    $db->run('INSERT INTO site VALUES(1,?,?,?,?)',['https://example.org',Input::json(Site::DEFAULTS),'[]',time()]);
    $series = new Series($db);
    $posts = new Posts($db);
    $feed = new Feeds($db,new Site($db));
    $search = new Search($db);
    $views = new Overview($db);
    expect(!$series->available() && !$series->listing(1)['total'],'Empty navigation');
    $draft = $posts->save(['title'=>'私人章节','slug'=>'secret','body'=>'私密正文']);
    $future = $posts->save(['title'=>'尚未发布','slug'=>'future','body'=>'定时正文','status'=>'published','published_at'=>time()+600]);
    $one = $posts->save(['title'=>'第一课','slug'=>'first','status'=>'published','body'=>'abc','tags'=>['PHP']]);
    $two = $posts->save(['title'=>'第二课','slug'=>'second','status'=>'published','body'=>'def']);
    $outside = $posts->save(['title'=>'未收录的文章','slug'=>'other','status'=>'published','body'=>'ghi']);
    $input = ['title'=>'编程 & 插画 <2027>','slug'=>'图集','status'=>'ongoing','summary'=>'小型项目','posts'=>[$draft['id'],$future['id']]];
    $work = $series->save($input);
    $id = $work['id'];
    expect(!$series->find($input['slug']) && !$series->available(),'No public chapters means no public series');
    expect(!$search->listing('插画',1,10)['total'] && !str_contains($feed->sitemap(),'/series'),'Absent from search and sitemap');
    expect($series->manage()[0]['visible']===0 && $series->options()[0]['title']===$input['title'],'Owner sees pending series');
    fails(fn()=>$feed->rss($id),404);
    fails(fn()=>$views->view(['section'=>'series','target'=>$id]),404);
    foreach (['/bad','bad?','<span>','..','-abc',str_repeat('a',81)] as $slug) {
        fails(fn()=>$series->save(['slug'=>$slug]+$input));
    }
    fails(fn()=>$series->save(['posts'=>[1,1]]+['slug'=>'test']+$input));
    fails(fn()=>$series->save(['status'=>'live']+['slug'=>'test']+$input));
    fails(fn()=>$series->save(['posts'=>['1']]+['slug'=>'test']+$input));
    fails(fn()=>$series->save(['posts'=>[901]]+['slug'=>'test']+$input),409);
    fails(fn()=>$series->save(['posts'=>range(1,Series::LIMIT+1)]+['slug'=>'test']+$input));
    fails(fn()=>$series->save(['posts'=>[]]+$input),409);
    expect($series->candidates('php',1,$id)['items'][0]['id']===$one['id'],'Search candidates by tag');
    $ids = [$two['id'],$draft['id'],$one['id'],$future['id']];
    $payload = ['id'=>$id,'revision'=>$work['revision'],'posts'=>$ids]+$input;
    $active = $series->save($payload);
    fails(fn()=>$series->save($payload),409);
    expect(array_column($active['items'],'id')===$ids,'Ordered owner directory includes drafts and future posts');
    expect($series->available() && $series->find('图集')['total']===2,'Visible count');
    expect(array_column($series->chapters($id),'id')===[$two['id'],$one['id']],'Visible chapters use custom order');
    expect($series->forPost($one['id'])['index']===1 && !$series->forPost($draft['id']),'No public membership of a draft');
    expect($series->forPost($outside['id'])===null,'Unrelated post has no series');
    expect(!isset($series->chapters($id)[0]['position']),'No gap in public numbering');
    expect($series->candidates('',1,0)['total']===1 && $series->candidates('',1,$id)['total']===5,'No accidental cross-series capture');
    $hit = $search->listing('小型项目',1,4)['items'][0];
    expect($hit['url']===Series::path('图集') && $hit['kind']==='series','Search by summary');
    $xml = $feed->rss($id);
    $dom = new DOMDocument();
    expect($dom->loadXML($xml) && $dom->getElementsByTagName('item')->length===2,'Valid filtered RSS');
    expect(str_contains($xml,'编程 &amp; 插画 &lt;2027&gt;') && !str_contains($xml,'/post/other'),'Escaped title, only members');
    expect(str_contains($feed->sitemap(),Series::path('图集')),'Sitemap includes public series');
    foreach (['/post/future','/post/secret','私人章节','尚未发布'] as $forbidden) {
        expect(!str_contains($xml.$feed->sitemap().Input::json($series->chapters($id)),$forbidden),'Nothing leaks '.$forbidden);
    }
    $views->view(['section'=>'series','target'=>$id]);
    $views->view(['section'=>'series-index']);
    expect(array_sum($views->data(7)['days'])===2,'Series statistics');
    $db->run('UPDATE posts SET published_at=? WHERE id=?',[time()-1,$future['id']]);
    expect($series->find('图集')['total']===3 && str_contains($feed->rss($id),'/post/future'),'Scheduled posts appear automatically');
    $renamed = $series->save(['slug'=>'new-name','revision'=>$active['revision'],'status'=>'complete']+$payload);
    expect($series->redirect('图集')==='new-name' && $series->find('new-name')['status']==='complete','Alias and completion');
    fails(fn()=>$series->save(['posts'=>[]]+$input),409);
    $second = $series->save(['title'=>'第二专栏','posts'=>[],'status'=>'draft']);
    $secondId = $second['id'];
    fails(fn()=>$series->save(['id'=>$secondId,'revision'=>1,'slug'=>'clean']+$input),409);
    $change = ['from'=>$id,'to'=>$secondId];
    $moved = $posts->save(['seriesChange'=>$change]+$one);
    expect($moved['series_id']===$secondId && !$series->forPost($one['id']),'A member moved into a draft series');
    expect($series->find('new-name')['total']===2 && count($series->edit($secondId)['items'])===1,'Both tables updated');
    fails(fn()=>$series->save(['revision'=>$renamed['revision']]+$payload),409);
    fails(fn()=>$posts->save(['title'=>'无效写入','seriesChange'=>$change]+$moved),409);
    expect($posts->edit($one['id'])['title']===$one['title'],'Failed assignment rolls back the article');
    fails(fn()=>$posts->save(['title'=>'无效文章','seriesChange'=>['from'=>0,'to'=>888]]),409);
    expect($posts->manage([])['total']===5,'Failed new article is rolled back');
    $writer = new Writing($db);
    $token = bin2hex(random_bytes(16));
    $writer->autosave(['token'=>$token,'seriesChange'=>$change]);
    expect($writer->recover($token)['snapshot']['seriesChange']===$change,'Pending assignment survives autosave');
    fails(fn()=>$writer->autosave(['token'=>$token,'seriesChange'=>['from'=>[],'to'=>0]]));
    $posts->transition(['action'=>'trash']+$two);
    expect(array_column($series->chapters($id),'id')===[$future['id']],'Trashed chapter disappears');
    $posts->transition(['action'=>'delete','id'=>$two['id'],'revision'=>$two['revision']+1]);
    expect(count($series->edit($id)['items'])===2,'Permanently removed chapter is detached');
    $current = $series->edit($id);
    $series->transition(['action'=>'trash']+$current);
    expect(!$series->find('new-name') && !$series->redirect('图集') && !$series->available(),'Hidden, including old address');
    expect($posts->find('future')!==null && !$series->forPost($future['id']),'Trashing a series leaves members accessible');
    fails(fn()=>$series->transition(['action'=>'restore']+$current),409);
    fails(fn()=>$posts->save(['seriesChange'=>['from'=>0,'to'=>$id]]+$outside),409);
    $series->transition(['action'=>'restore','id'=>$id,'revision'=>$current['revision']+1]);
    expect($series->edit($id)['status']==='draft' && !$series->redirect('图集'),'Restore is private');
    $cover = '/media/'.bin2hex(random_bytes(16)).'.webp';
    imagewebp(imagecreatetruecolor(200,140),$dir.$cover);
    $library = new Library($db);
    $picture = $library->register($cover,'封面',200,140);
    $current = $series->save(['cover'=>$cover,'revision'=>$series->edit($id)['revision'],'posts'=>[$future['id']]]+$payload);
    expect($series->find('图集')['cover']===$cover && $series->redirect('new-name')==='图集','Reuse own alias');
    expect(in_array('专栏或专栏回收站',$library->usage($cover),true),'Cover usage');
    $series->transition(['action'=>'trash']+$current);
    fails(fn()=>$library->remove($picture['id']),409);
    $series->transition(['action'=>'purge','id'=>$id,'revision'=>$current['revision']+1]);
    expect(!$library->usage($cover) && $posts->edit($future['id'])['series_id']===0,'Delete leaves posts and releases cover');
    $column = $posts->manage(['q'=>'第二专栏']);
    expect($column['total']===1 && $column['items'][0]['series_title']==='第二专栏','Find posts by series');
    $batch = ['action'=>'series','series_id'=>$secondId,'items'=>[$outside,$posts->edit($future['id'])]];
    $bad = $batch;
    $bad['items'][1]['series_id'] = 888;
    fails(fn()=>$posts->batch($bad),409);
    expect($posts->edit($outside['id'])['series_id']===0,'Conflicting batch is rolled back');
    $posts->batch($batch);
    expect(array_column($series->edit($secondId)['items'],'id')===[$one['id'],$outside['id'],$future['id']],'Batch appends in order');
    $posts->batch(['action'=>'series','series_id'=>0,'items'=>$posts->manage(['q'=>'第二专栏'])['items']]);
    expect(!$series->edit($secondId)['items'],'Batch detach without deleting posts');
    expect(!$db->rows('PRAGMA foreign_key_check') && $db->value('PRAGMA integrity_check')==='ok','Database integrity');
    echo "$count series checks passed\n";
} finally {
    if (is_dir($dir)) {
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($files as $file) {
            $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }
        rmdir($dir);
    }
}
