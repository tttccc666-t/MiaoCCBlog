<?php
declare(strict_types=1);

use Miao\{Audience,Database,Entries,GeoDatabase,Input,Overview,Posts,Problem,Series,Site,Traffic};

require dirname(__DIR__).'/vendor/autoload.php';
date_default_timezone_set('Asia/Shanghai');
umask(0077);
$checks = 0;
function trafficCheck(bool $condition, string $description): void
{
    global $checks;
    if (!$condition) {
        throw new RuntimeException($description);
    }
    $checks++;
}
function trafficReject(callable $call, int $status=422): void
{
    try {
        $call();
    } catch (Problem $e) {
        trafficCheck($e->status===$status,'Unexpected rejection '.$e->getMessage());
        return;
    }
    throw new RuntimeException('Expected rejection');
}

$root = sys_get_temp_dir().'/miaocc-traffic-'.bin2hex(random_bytes(10));
try {
    $db = new Database($root,true);
    $db->run('INSERT INTO site VALUES(1,?,?,?,?)',['https://example.org','{}','[]',time()]);
    $overview = new Overview($db);
    $site = new Site($db);
    $traffic = new Traffic($db);
    $addresses = new Audience($db);
    $geo = new GeoDatabase($db);
    $now = time();
    $today = date('Y-m-d',$now);
    $yesterday = date('Y-m-d',$now-86400);
    $first = date('Y-m-d',$now-89*86400);
    $count = fn()=>(int)$db->value('SELECT sum(views) FROM daily_views');
    trafficCheck(!$site->config['analytics'] && !$site->config['audience'],'Legacy installations are opt-in');
    $site->update('settings',['analytics'=>true,'audience'=>true]);
    $settings = (new Site($db))->config;
    trafficCheck($settings['analytics'] && $settings['audience'],'Settings persist');
    $site->update('settings',['analytics'=>false]);
    trafficCheck((new Site($db))->config['audience'],'Master toggle retains last preference');
    foreach ([1,7,14,30,90] as $range) {
        $empty = $traffic->report($range);
        trafficCheck(count($empty['days'])===$range && !$empty['ips'] && $empty['to']===$today,'Empty interval');
    }
    foreach ([0,4,91] as $size) {
        trafficReject(fn()=>$traffic->report($size));
    }
    foreach ([['',$today],['2026-02-30',$today],[$today,$yesterday],[$first,date('Y-m-d',$now+86400)],
              [date('Y-m-d',$now-90*86400),$today]] as [$a,$b]) {
        trafficReject(fn()=>$traffic->report(14,$a,$b));
    }
    trafficCheck($traffic->report(14,$first,$today)['range']===90,'Inclusive 90 day custom interval');
    trafficCheck(!$geo->status()['present'] && !$geo->status()['version'],'Optional library');
    trafficCheck($geo->lookup('bad')===['ZZ',''] && $geo->lookup('10.0.0.1')===['XX',''],'Invalid and private IPs');
    $dbfile=$root.'/dbip-city-lite.mmdb';
    file_put_contents($dbfile,'not a valid database');
    trafficCheck($geo->lookup('8.8.8.8')===['ZZ',''] && $geo->status()['present'] && !$geo->status()['version'],'Corrupt database degrades to unknown');
    trafficCheck(GeoDatabase::region(['country'=>['iso_code'=>'CN'],'subdivisions'=>[['names'=>['en'=>'Inner Mongolia Autonomous Region']]],'city'=>['name'=>'private']])===['CN','内蒙古'],'Province only');
    trafficCheck(GeoDatabase::region(['country'=>['iso_code'=>'JP'],'subdivisions'=>[['names'=>['en'=>'Tokyo','zh-CN'=>'东京']]]])===['JP','东京'],'Prefer Chinese');
    trafficCheck(GeoDatabase::region(['country'=>['iso_code'=>'US'],'subdivisions'=>[['names'=>['en'=>"Bad\nName"]]]])===['US',''],'Invalid record ignored');
    trafficCheck(GeoDatabase::region(['country'=>['iso_code'=>'123']])===['ZZ',''],'Validate country code');
    $digest = str_repeat('a',40);
    $html = "<dt>SHA1SUM</dt>\n<dd class=\"small\">$digest</dd>\n</dl><div>\n<a href='https://download.db-ip.com/free/dbip-city-lite-2026-09.mmdb.gz'>";
    trafficCheck(GeoDatabase::release($html)===['version'=>'2026-09','sha1'=>$digest],'Use the compressed MMDB link and its matching digest');
    foreach (['','https://db-ip.com',str_replace('.mmdb.','.csv.',$html),str_replace('download.db-ip.com','example.org',$html),
              str_replace('2026-09','2026-00',$html),str_replace($digest,'',$html)] as $bad) {
        trafficReject(fn()=>GeoDatabase::release($bad),502);
    }
    trafficCheck(file_get_contents($dbfile)==='not a valid database','Invalid release does not modify active file');
    unlink($dbfile);

    $_SERVER['REMOTE_ADDR']='203.0.113.148';
    $event=['section'=>'home','channel'=>'search'];
    $overview->view($event);
    trafficCheck($count()===1 && !is_file($root.'/visits.key') && !$traffic->report(1)['ips'],'Basic mode does not distinguish IPs');
    foreach (['HTTP_DNT','HTTP_SEC_GPC'] as $header) {
        $_SERVER[$header]='1';
        $overview->view($event,true);
        unset($_SERVER[$header]);
        trafficCheck($count()===1 && !is_file($root.'/visits.key'),'Server enforces '.$header);
    }
    trafficReject(fn()=>$overview->view(['section'=>'preview'],true),404);
    trafficReject(fn()=>$overview->view(['section'=>'moment','target'=>999],true),404);
    unset($_SERVER['REMOTE_ADDR']);
    $addresses->record($now,'unknown');
    trafficCheck(!is_file($root.'/visits.key'),'Do not invent a user when REMOTE_ADDR is unavailable');
    $_SERVER['REMOTE_ADDR']='203.0.113.148';
    $_SERVER['HTTP_USER_AGENT']='Mozilla/5.0 (iPhone; CPU iPhone OS 16) Mobile Safari/657 SomeUniqueAgent';
    $_SERVER['HTTP_X_FORWARDED_FOR']='203.0.113.199';
    $_SERVER['HTTP_REFERER']='https://example.com/?token=SecretRef';
    $overview->view($event+['ip'=>'192.168.88.48','country'=>'JP'],true);
    $key = $root.'/visits.key';
    trafficCheck(is_file($key) && filesize($key)===32 && (fileperms($key)&0777)===0600,'Installation-specific private key');
    $token=$db->value('SELECT token FROM daily_addresses');
    trafficCheck(strlen($token)===32 && $token===substr(hash_hmac('sha256',inet_pton('203.0.113.148'),file_get_contents($key)),0,32),'Server address with a keyed digest');
    $_SERVER['REMOTE_ADDR']='::ffff:203.0.113.148';
    $_SERVER['HTTP_X_FORWARDED_FOR']='192.0.2.3';
    $overview->view(['section'=>'tags','channel'=>'https://other.example/?SecretQuery'],true);
    $addresses->record($now-86400,'internal');
    $db->run("UPDATE daily_addresses SET country='CN',region='上海' WHERE day=?",[$today]);
    $db->run("UPDATE daily_addresses SET country='CN',region='北京' WHERE day=?",[$yesterday]);
    $_SERVER['REMOTE_ADDR']='2001:db8:0:0:0:0:0:1';
    $_SERVER['HTTP_USER_AGENT']='Mozilla/5.0 (Windows NT 10.0) Chrome/129.0 Edg/116.0';
    $overview->view(['section'=>'search','channel'=>['host'=>'sensitive']],true);
    $_SERVER['REMOTE_ADDR']='2001:db8::1';
    $overview->view(['section'=>'about','channel'=>'tech'],true);
    $_SERVER['REMOTE_ADDR']='127.0.0.1';
    $_SERVER['HTTP_USER_AGENT']='Mozilla/5.0 (Linux; Android 12; T) Chrome/125.0 Mobile Safari/536 MicroMessenger/7.0';
    $overview->view(['section'=>'archives','channel'=>'social'],true);
    $report=$traffic->report(7);
    trafficCheck($count()===6 && array_sum($report['days'])===6 && $report['samples'][$today]===5,'Separate basic and extended counts');
    trafficCheck($report['dailyIps'][$today]===3 && $report['dailyIps'][$yesterday]===1,'Normalize v4-mapped and expanded v6 addresses');
    trafficCheck($report['ips']===3 && $report['active']===3 && $report['singles']===1 && $report['returning']===1,'Exact window totals');
    trafficCheck(in_array(['country'=>'CN','region'=>'上海','ips'=>1,'views'=>3,
        'hits'=>[0,0,1,0,0,0,0],'days'=>[0,1,0,0,0,0,0]],$report['areas'],true),'Most recent region is used once');
    trafficCheck(!array_filter($report['areas'],fn($row)=>array_sum($row['hits'])!==$row['ips'] || array_sum($row['days'])!==$row['ips']),
        'Each visitor lands in one bucket per measure');
    trafficCheck(array_sum(array_column($report['areas'],'ips'))===$report['ips'],'Regions reconcile with distinct counts');
    trafficCheck($traffic->report(1,$yesterday,$yesterday)['areas'][0]['region']==='北京','Historical custom range isolated');
    trafficCheck($overview->data(7)['ips']===$report['ips'],'Overview and detailed report agree');
    $breakdowns=$report['breakdowns'];
    foreach (['device','os','protocol','channel','browser'] as $dimension) {
        trafficCheck(array_sum(array_column($breakdowns[$dimension],'views'))===6,'Complete '.$dimension.' totals');
    }
    trafficCheck(in_array('wechat',array_column($breakdowns['browser'],'key'),true) && in_array('edge',array_column($breakdowns['browser'],'key'),true),'Browser priority');
    trafficCheck(array_column($breakdowns['protocol'],'views','key')===['v4'=>4,'v6'=>2],'IPv4 vs IPv6');
    trafficCheck(count($report['hours'])===7 && count($report['hours'][0])===24 && array_sum(array_map('array_sum',$report['hours']))===6,'Weekday matrix');
    $raw = Input::json($report);
    foreach (['203.0.113.148','192.168.88.48','2001:db8','SecretRef','SecretQuery','SomeUniqueAgent',$token,'sensitive'] as $private) {
        trafficCheck(!str_contains($raw,$private),'No sensitive report fields');
    }
    trafficCheck(!str_contains(Input::json($db->rows('SELECT * FROM daily_breakdowns')),'SecretQuery'),'Untrusted source restricted to allowlist');
    $db->run('UPDATE daily_addresses SET last_seen=?',[$now-300]);
    trafficCheck($traffic->active($now)['active']===0,'Five minute expiry');
    $db->run('UPDATE daily_addresses SET last_seen=? WHERE token=?',[$now-12,$token]);
    trafficCheck($traffic->active($now)['active']===1,'Deduplicate over midnight');
    $old=date('Y-m-d',$now-90*86400);
    foreach ([$old,$first] as $stamp) {
        $db->run("INSERT INTO daily_addresses(day,token,country,region,last_seen) VALUES(?,'expired','ZZ','',1)",[$stamp]);
        $db->run("INSERT INTO daily_breakdowns(day,dimension,bucket) VALUES(?,'hour','08')",[$stamp]);
    }
    $report=$traffic->report(90);
    trafficCheck($report['earliest']===$first && $db->value('SELECT min(day) FROM daily_breakdowns')===$first,'Rolling 90-day retention');

    $posts=new Posts($db);
    $post=$posts->save(['title'=>'公开文章','slug'=>'travel','status'=>'published','body'=>'旅行']);
    $entries=new Entries($db);
    $page=$entries->save(['kind'=>'page','title'=>'项目','slug'=>'projects','publish'=>true,'body'=>'内容']);
    $moment=$entries->save(['kind'=>'moment','body'=>'**足迹**','publish'=>true]);
    $series=(new Series($db))->save(['title'=>'专栏','slug'=>'story','posts'=>[$post['id']],'status'=>'ongoing']);
    foreach (['post'=>$post,'page'=>$page,'moment'=>$moment,'series'=>$series] as $section=>$item) {
        $overview->view(['section'=>$section,'target'=>$item['id']],true);
    }
    $rank = array_column($traffic->report(7)['pages'],'path','section');
    trafficCheck($rank['home']==='/' && $rank['page']==='/page/projects' && $rank['moment']==='/moments/'.$moment['id']
        && $rank['post']==='/post/travel' && $rank['series']==='/series/story','Public page drill-down');
    $entries->transition(['action'=>'trash']+$page);
    trafficCheck(!in_array('page',array_column($traffic->report(7)['pages'],'section'),true),'Removed pages are not linked');
    trafficReject(fn()=>$addresses->clear([]));
    $addresses->clear(['confirm'=>'clear-audience']);
    $cleared=$traffic->report(7);
    trafficCheck($count()===10 && !$cleared['ips'] && !$cleared['areas'] && !$cleared['breakdowns'] && !$cleared['active'],'Clear just extended data');
    $db->write(function () use ($db,$now) {
        foreach ([1,2,3,5,6,10,11,20,21,50,51,90] as $days) {
            for ($day=0;$day<$days;$day++) {
                $db->run("INSERT INTO daily_addresses(day,token,country,region,views,last_seen) VALUES(?,?,'CN','上海',1,?)",
                    [date('Y-m-d',$now-86400*$day),'sample-'.$days,$now-86400*$day]);
            }
        }
    });
    $history=$traffic->report(90);
    trafficCheck($history['bands']===[1,2,3,6,11,21,51] && $history['areas'][0]['hits']===[1,1,2,2,2,2,2],'Frequency group boundaries');
    trafficCheck($history['areas'][0]['days']===$history['areas'][0]['hits'] && $history['returning']===11,'Visiting day boundaries');
    $recent=$traffic->report(1);
    trafficCheck($recent['areas'][0]['days']===[12,0,0,0,0,0,0] && $recent['singles']===12 && !$recent['returning'],'Short interval recomputes frequency');
    $addresses->clear(['confirm'=>'clear-audience']);
    file_put_contents($key,'short');
    $overview->view($event,true);
    trafficCheck($count()===11 && !$traffic->report(7)['ips'] && file_get_contents($key)==='short','Invalid key never replaced, basic counts continue');
    $site->update('settings',['guestbook'=>false]);
    trafficReject(fn()=>$overview->view(['section'=>'guestbook'],true),404);
    echo $checks." visitor analytics checks passed\n";
} finally {
    unset($db,$site,$traffic,$overview,$addresses,$geo,$entries,$posts,$count);
    foreach (glob($root.'/*') as $file) {
        is_dir($file) ? rmdir($file) : unlink($file);
    }
    rmdir($root);
}
