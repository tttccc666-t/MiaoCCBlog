<?php
declare(strict_types=1);

use Miao\{Database,Entries,Input,Posts,Problem,PublicationCheck,Series,Site};

require dirname(__DIR__).'/vendor/autoload.php';

umask(0077);
$dir = sys_get_temp_dir().'/miao-check-'.bin2hex(random_bytes(12));
$checks = 0;
function expectCheck(bool $ok,string $name): void
{
    global $checks;
    ++$checks;
    if (!$ok) {
        throw new RuntimeException($name);
    }
}
try {
    $db = new Database($dir,true);
    $db->run('INSERT INTO site VALUES(1,?,?,?,?)',['https://example.org',Input::json(['guestbook'=>false]+Site::DEFAULTS),'[]',time()]);
    $posts = new Posts($db);
    $entries = new Entries($db);
    $series = new Series($db);
    $post = $posts->save(['title'=>'已公开文字','body'=>'正文','slug'=>'old','status'=>'published']);
    $post = $posts->save(['slug'=>'新址']+$post);
    $pending = $posts->save(['title'=>'草稿','body'=>'待改内容','slug'=>'draft']);
    $posts->save(['title'=>'未到时间','body'=>'将来','slug'=>'future','status'=>'published','published_at'=>time()+8000]);
    $entries->save(['kind'=>'page','title'=>'项目','slug'=>'projects','body'=>'描述','publish'=>true]);
    $private = $entries->save(['kind'=>'page','title'=>'草稿页','slug'=>'private','body'=>'文字']);
    $moment = $entries->save(['kind'=>'moment','body'=>'随手写','publish'=>true]);
    $column = $series->save(['title'=>'专栏','slug'=>'column','posts'=>[$post['id']],'status'=>'ongoing']);
    $service = new PublicationCheck($db,new Site($db));
    $inspect = fn($body,$data=[])=>$service->inspect($data+['body'=>$body,'title'=>'文章标题']);
    $single = fn($body)=>$inspect($body)['issues'][0]['message'] ?? '';
    $stable = $db->value('SELECT total_changes()');
    $blank = $service->inspect([]);
    expectCheck(array_column($blank['issues'],'field')===['title','body'],'Empty article');
    expectCheck(!$service->inspect($post)['total'],'Current title and slug are valid');
    $dup = $inspect('内容',['title'=>$post['title'],'slug'=>'OLD','tags'=>array_fill(0,16,'x')]);
    expectCheck(array_column($dup['issues'],'field')===['title','slug','tags'],'Duplicate title, alias and tags');
    expectCheck($inspect('正文',['title'=>'0','slug'=>'-非法'])['issues'][0]['field']==='slug','Title zero, invalid slug');
    expectCheck($inspect('正文',['cover'=>'/media/missing.webp'])['issues'][0]['field']==='cover','Invalid cover');
    $ok = $inspect("## 海风\n\n[标题](#content-海风)\n\n[正文](https://example.org/post/".rawurlencode('新址')."?q=1)\n\n"
        ."[页面](/page/projects)\n[专栏](/series/column)\n[单独订阅](/series/column/feed.xml)\n"
        ."[动态](/moments/".$moment['id'].")\n[站外](https://third-party.invalid/path)\n\n### 补充\n\n"
        ."![文字](https://third-party.invalid/test.jpg)\n\n~~~md\n![示例](/media/no.webp)\n[不存在](/post/wrong)\n~~~");
    expectCheck($ok['total']===0 && $ok['links']===7 && $ok['images']===1 && $ok['headings']===2,'Parsed links skip code blocks');
    expectCheck($ok['minutes']>=1 && $ok['characters']>0,'Statistics');
    expectCheck(str_contains($single('[旧](/post/old)'),'旧地址'),'Alias reminder');
    foreach (['/post/future','/post/draft','/post/gone','/page/private','/moments/99999','/series/nope'] as $url) {
        expectCheck(str_contains($single('[文章]('.$url.')'),'暂未公开'),'Visibility of '.$url);
    }
    expectCheck(str_contains($single('[留言](/guestbook)'),'已关闭'),'Guestbook disabled');
    expectCheck(str_contains($single("[入口](/preview#no)"),'试读地址'),'Private preview warning');
    expectCheck(str_contains($single('[账户](/me)'),'管理入口'),'Private alias warning');
    expectCheck(str_contains($single("![](/media/gone.webp)"),'文字说明'),'Alt text');
    expectCheck(str_contains($single("![示意](/media/gone.webp)"),'图片不存在'),'Removed image');
    expectCheck(str_contains($single("![示意](http://example.org/image.jpg)"),'HTTPS'),'Plain HTTP image');
    expectCheck(str_contains($single("[说明](https://)"),'尚未填完'),'Placeholder link');
    expectCheck(str_contains($single("[标题](#missing)"),'锚点'),'Anchor warning');
    expectCheck(str_contains($single("### 缺一级"),'H3'),'Heading skip');
    expectCheck(str_contains($single("# 重复标题"),'二级标题'),'Top-level heading');
    expectCheck(str_contains($single("~~~js\ntext"),'结束标记'),'Unclosed code');
    expectCheck(!$inspect("~~~\n# hi\n~~~~\n")['total'],'Longer end fence is valid');
    $multi = $inspect("\r\n\r\n## 标题\r\n\r\n第一行\r\n第二行 [链接](/post/draft)");
    expectCheck($multi['issues'][0]['line']===6,'Line after leading whitespace and soft break');
    $many = $inspect(str_repeat("[无效](/post/404)\n\n",280));
    expectCheck($many['links']===280 && count($many['issues'])===60 && $many['total']===251,'Bounded work and results');
    expectCheck($db->value('SELECT total_changes()')===$stable,'Checking does not write');
    try {
        $service->inspect(['body'=>['invalid']]);
        expectCheck(false,'Broken body input should be rejected');
    } catch (Problem $e) {
        expectCheck($e->status===422,'Body type validation');
    }
    echo $checks." publication checks passed\n";
} finally {
    unset($db,$entries,$posts,$series,$service,$inspect,$single);
    foreach (glob($dir.'/blog.sqlite*') as $file) {
        unlink($file);
    }
    rmdir($dir.'/media');
    rmdir($dir.'/sessions');
    rmdir($dir);
}
