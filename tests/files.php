<?php
declare(strict_types=1);

use Miao\{Database,Feeds,FileLinks,Input,Markdown,Overview,Problem,Site};

require dirname(__DIR__).'/vendor/autoload.php';
umask(0077);
$count = 0;
function check(bool $ok, string $test): void
{
    global $count;
    if (!$ok) throw new RuntimeException($test);
    ++$count;
}
function rejects(callable $work, int $status=422): void
{
    try {
        $work();
    } catch (Problem $problem) {
        check($problem->status===$status, 'Unexpected rejection');
        return;
    }
    throw new RuntimeException('Expected rejection');
}
$dir = sys_get_temp_dir().'/miaocc-files-'.bin2hex(random_bytes(12));
$url = 'https://filetrans.dev/s/'.str_repeat('W-',16);
$alias = str_replace('filetrans.dev','filetrans.fsgmc.dev',$url);
try {
    $db = new Database($dir,true);
    $db->run('INSERT INTO site VALUES(1,?,?,?,?)',['https://example.org',Input::json(Site::DEFAULTS),'[]',time()]);
    $files = new FileLinks($db);
    $feed = new Feeds($db,new Site($db));
    $overview = new Overview($db);
    check(!$files->available(),'Empty file page');
    rejects(fn()=>$overview->view(['section'=>'files']),404);
    foreach ([$url,$alias] as $value) {
        check(FileLinks::url($value.'/')===$value,'Supported host');
        foreach ([$value,"[文件分享]($value)","<$value/>"] as $line) {
            $html = Markdown::html($line);
            check(substr_count($html,'data-filetrans=')===1 && str_contains($html,'href="'.$value),'Recognized standalone link');
            check(!str_contains(Markdown::review($line),'data-filetrans'),'No previews in private review');
        }
    }
    foreach (["访问 $url","[$url]($url) 正文","`$url`","    $url","> $url","- $url","![图]($url)","[**强调**]($url)"] as $value) {
        check(!str_contains(Markdown::html($value),'data-filetrans'),'Do not replace mixed, formatted, code or nested links');
    }
    foreach ([$url.'0',substr($url,0,-1),$url.'?key=hidden',$url.'#access',$url.'/more',$url." \n访问码：1234",
        str_replace('https:', 'http:', $url),str_replace('dev/', 'dev.evil.invalid/', $url),
        str_replace('dev/', 'dev:443/', $url),str_replace('dev/', 'dev@elsewhere.invalid/', $url),
        str_replace('dev/', 'dev%2f/', $url),str_replace('filetrans.dev','user@filetrans.dev',$url),
        str_replace('/s/','/dashboard/', $url),str_replace('/s/','/s/../s/',$url)] as $bad) {
        check(FileLinks::url($bad)===null,'Invalid link accepted');
        rejects(fn()=>$files->save(['url'=>$bad]));
    }
    $draft = $files->save(['url'=>$url.'/','title'=>'草稿','listed'=>'true','note'=>'测试']);
    check(!$draft['listed'] && $draft['url']===$url,'Only explicit true publishes');
    check(!$files->available() && !$files->listing(1)['total'],'Draft stays hidden');
    check(!str_contains($feed->sitemap(),'/files'),'No empty directory in sitemap');
    check($files->listing(1,true,'测试')['items'][0]===$draft,'Private search');
    rejects(fn()=>$files->save(['url'=>$alias]),409);
    $live = $files->save([...$draft,'url'=>$alias,'listed'=>true]);
    check($live['revision']===2 && $files->available(),'Publish with alias preserved');
    check($files->listing(1)['items']===[['url'=>$alias,'title'=>'草稿','note'=>'测试','pinned'=>0]],'No private record fields in public listing');
    check(str_contains($feed->sitemap(),'/files</loc>') && !str_contains($feed->sitemap(),$alias),'Only directory in sitemap');
    $overview->view(['section'=>'files','target'=>123]);
    check($db->value("SELECT target FROM daily_views WHERE section='files'")===0,'Views are not attached to shares');
    rejects(fn()=>$files->save($draft),409);
    rejects(fn()=>$files->remove($draft),409);
    foreach (range(0,12) as $i) {
        $files->save(['url'=>'https://filetrans.dev/s/'.bin2hex(random_bytes(16)),'title'=>'Test '.$i,
            'pinned'=>$i===0,'listed'=>true]);
    }
    check($files->listing(1)['items'][0]['title']==='Test 0','Pinned first');
    check($files->listing(1)['total']===14 && count($files->listing(2)['items'])===2,'Pagination');
    check($files->listing(1,true,'test 1')['total']===4,'Case insensitive filter');
    $files->remove($live);
    check(!$files->listing(1,true,'草稿')['total'],'Removal');
    check($db->value('PRAGMA integrity_check')==='ok','Integrity');
    echo "$count file sharing checks passed\n";
} finally {
    if (is_dir($dir)) {
        $items = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($items as $item) {
            $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }
        rmdir($dir);
    }
}
