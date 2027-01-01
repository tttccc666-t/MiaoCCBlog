<?php
declare(strict_types=1);

use Miao\{Database,Entries,Feeds,Input,Posts,Problem,Search,Series,Site};

require dirname(__DIR__).'/vendor/autoload.php';
umask(0077);
$dir = sys_get_temp_dir().'/miao-discovery-'.bin2hex(random_bytes(12));
$checks = 0;
function expectPublic(bool $ok,string $what): void
{
    global $checks;
    ++$checks;
    if (!$ok) {
        throw new RuntimeException($what);
    }
}
function feedData(string $source): array
{
    $doc = new DOMDocument();
    expectPublic($doc->loadXML($source,LIBXML_NONET),'XML syntax');
    $xpath = new DOMXPath($doc);
    $xpath->registerNamespace('atom','http://www.w3.org/2005/Atom');
    return [
        'self'=>$xpath->evaluate('string(/rss/channel/atom:link/@href)'),
        'title'=>$xpath->evaluate('string(/rss/channel/title)'),
        'link'=>$xpath->evaluate('string(/rss/channel/link)'),
        'items'=>$xpath->evaluate('count(/rss/channel/item)'),
    ];
}

try {
    $base = 'https://example.org';
    $db = new Database($dir,true);
    $db->run('INSERT INTO site VALUES(1,?,?,?,?)',[$base,Input::json(Site::DEFAULTS),'[]',time()]);
    $site = new Site($db);
    $posts = new Posts($db);
    $entries = new Entries($db);
    $feeds = new Feeds($db,$site);
    $search = new Search($db);
    $series = new Series($db);
    $category = '代码 & 插画';
    $tag = 'C++ & 猫';
    $now = time();
    $input = ['category'=>$category,'tags'=>[$tag],'body'=>'星空','status'=>'published'];
    $old = $posts->save(['title'=>'星空 · 旧文章','published_at'=>$now-40*86400]+$input);
    $recent = $posts->save(['title'=>'新文章','category'=>'其他','published_at'=>$now-3]+$input);
    $week = $posts->save(['title'=>'星空 · 上周','tags'=>['其他'],'published_at'=>$now-11*86400]+$input);
    $hidden = $posts->save(['title'=>'私密文章','status'=>'draft']+$input);
    $future = $posts->save(['title'=>'未来文章','published_at'=>$now+8000]+$input);
    $deleted = $posts->save(['title'=>'回收的文章']+$input);
    $posts->transition(['action'=>'trash']+$deleted);
    $page = $entries->save(['kind'=>'page','title'=>'星空 · 独立页面','slug'=>'works','publish'=>true,
        'body'=>"## 观察记录\n\n看见**流星** [手记](/about)"]);
    $entries->save(['kind'=>'moment','body'=>'星空 · 说说','publish'=>true]);
    $entries->save(['kind'=>'moment','body'=>'星空 · 未公开','publish'=>false]);
    $column = $series->save(['title'=>'星空 · 文章集','slug'=>'stars','posts'=>[$old['id'],$future['id']],'status'=>'ongoing']);
    $all = $search->listing('星空',1,30);
    expectPublic($all['total']===6,'Only public matches');
    $match = $search->listing('流星',1,5)['items'][0];
    expectPublic($match['excerpt']==='观察记录 看见流星 手记' && !isset($match['snippet']),'Clean Markdown in search results');
    foreach (['post'=>3,'series'=>1,'page'=>1,'moment'=>1] as $kind=>$n) {
        $result = $search->listing('星空',1,30,['kind'=>$kind]);
        expectPublic($result['total']===$n && array_unique(array_column($result['items'],'kind'))===[$kind],'Type '.$kind);
    }
    $post = ['kind'=>'post'];
    expectPublic($search->listing('星空',1,10,$post)['items'][0]['id']===$week['id'],'Relevance first');
    expectPublic($search->listing('星空',1,10,['order'=>'newest']+$post)['items'][0]['id']===$recent['id'],'Newest');
    expectPublic($search->listing('星空',1,10,['order'=>'oldest']+$post)['items'][0]['id']===$old['id'],'Oldest');
    expectPublic($search->listing('',1,10,['period'=>'7']+$post)['total']===1,'7 days');
    expectPublic($search->listing('',1,10,['period'=>'30']+$post)['total']===2,'30 days');
    expectPublic($search->listing('',1,10,['period'=>'365']+$post)['total']===3,'365 days');
    expectPublic($search->listing('',1,10,['kind'=>'series','period'=>'30'])['total']===0,'Series uses public chapter time');
    expectPublic($search->listing('',2,1,['order'=>'oldest','period'=>'30']+$post)['items'][0]['id']===$recent['id'],'Pagination after filters');
    $_GET = ['kind'=>'unsupported','period'=>'-1','order'=>'newest'];
    expectPublic(Search::filters()===['order'=>'newest'],'Normalize filters');
    $_GET = ['kind'=>'moment','period'=>'7','order'=>'oldest'];
    expectPublic(Search::filters()===$_GET,'Known filters');
    $categoryXml = $feeds->rss(category:$category);
    $tagXml = $feeds->rss(tag:$tag);
    $byCategory = feedData($categoryXml);
    $byTag = feedData($tagXml);
    $normal = feedData($feeds->rss());
    $bySeries = feedData($feeds->rss($column['id']));
    expectPublic($normal['self']===$base.'/feed.xml' && $normal['link']===$base.'/' && $normal['items']===3.0,'Full feed');
    expectPublic($byCategory['self']===$base.'/feed.xml?category='.rawurlencode($category) && $byCategory['items']===2.0,'Category URL and count');
    expectPublic($byCategory['link']===$base.'/?category='.rawurlencode($category) && str_contains($byCategory['title'],$category),'Category link and title');
    expectPublic($byTag['self']===$base.'/feed.xml?tag='.rawurlencode($tag) && $byTag['items']===2.0,'Tag URL and count');
    expectPublic($byTag['link']===$base.'/tags?tag='.rawurlencode($tag) && str_contains($byTag['title'],$tag),'Tag link and title');
    expectPublic($bySeries['self']===$base.'/series/stars/feed.xml' && $bySeries['items']===1.0,'Series compatibility');
    expectPublic(!str_contains($categoryXml,'新文章') && !str_contains($tagXml,'上周'),'No unrelated items');
    foreach (['私密文章','未来文章','回收的文章','未公开'] as $marker) {
        expectPublic(!str_contains($categoryXml.$tagXml.Input::json($all),$marker),'Filtered lists exclude '.$marker);
    }
    expectPublic(feedData($feeds->rss(tag:'没有文章'))['items']===0.0,'Empty topic feed');
    foreach ([[$category,$tag],['',str_repeat('猫',29)],["\x01",'']] as [$cat,$label]) {
        try {
            $feeds->rss(null,$cat,$label);
            expectPublic(false,'Bad feed filter');
        } catch (Problem $e) {
            expectPublic($e->status===422,'Explicit invalid filter');
        }
    }
    for ($i=0;$i<31;$i++) {
        $posts->save(['title'=>'第 '.$i.' 篇']+$input);
    }
    expectPublic(feedData($feeds->rss(tag:$tag))['items']===30.0,'Limit 30');
    expectPublic(!str_contains($feeds->rss(category:$category),'旧文章'),'Only latest entries');
    echo $checks." discovery checks passed\n";
} finally {
    unset($db,$posts,$entries,$feeds,$site,$search,$series);
    foreach (glob($dir.'/blog.sqlite*') as $file) {
        unlink($file);
    }
    rmdir($dir.'/media');
    rmdir($dir.'/sessions');
    rmdir($dir);
}
