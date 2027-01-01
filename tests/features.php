<?php
declare(strict_types=1);

use Miao\{Auth,Backup,Database,Discussion,Entries,Feeds,Input,Library,Overview,Posts,Problem,Search,SecondFactor,Site,Studio,Writing};
use OTPHP\TOTP;

require dirname(__DIR__) . '/vendor/autoload.php';

date_default_timezone_set('Asia/Shanghai');
umask(0077);

$checks = 0;
function check(bool $condition, string $label): void
{
    global $checks;
    if (!$condition) {
        throw new RuntimeException($label);
    }
    $checks++;
}

function rejects(callable $work, int $expected = 422): void
{
    try {
        $work();
    } catch (Problem $error) {
        check($error->status === $expected, "Expected HTTP $expected, received {$error->status}");
        return;
    }
    throw new RuntimeException("Expected HTTP $expected");
}

// A throwaway installation. Never read the caller's MIAO_STORAGE or administrator credentials.
$dir = sys_get_temp_dir() . '/miaocc-features-' . bin2hex(random_bytes(12));
if (!mkdir($dir,0700)) {
    throw new RuntimeException('Cannot create isolated test database');
}
try {
    $db = new Database($dir,true);
    $db->run('INSERT INTO site VALUES(1,?,?,?,?)',[
        'https://example.org', Input::json(['name'=>'原站']),Input::json(Site::DEFAULT_LINKS),time()
    ]);
    $password = bin2hex(random_bytes(18));
    $db->run("INSERT INTO admin(id,username,entrance,password,must_change) VALUES(1,'owner','/local-test',?,0)",[Auth::password($password)]);
    $site = new Site($db);
    check(!$site->config['analytics'] && $site->config['name']==='原站', 'Old sites default to disabled analytics');
    rejects(fn()=>$site->saveSettings(['noticeLink'=>'javascript:alert(1)']));
    rejects(fn()=>$site->saveSettings(['noticeUntil'=>-1]));
    $site->saveSettings(['notice'=>'公告','noticeLink'=>'https://example.org/','accent'=>'violet']);
    $site = new Site($db);
    check($site->config['accent']==='violet' && $site->config['name']==='原站','Additive site settings');
    $original = $site->config;
    $site->update('settings',[...$original,'original'=>$original,'tagline'=>'甲']);
    $merged=$site->update('settings',[...$original,'original'=>$original,'notice'=>'乙']);
    check($merged['tagline']==='甲' && $merged['notice']==='乙','Independent setting updates merge');
    rejects(fn()=>$site->update('settings',[...$original,'original'=>$original,'tagline'=>'丙']),409);
    $site->update('links',['links'=>array_reverse($site->links),'original'=>$site->links]);
    rejects(fn()=>$site->update('links',['links'=>[],'original'=>$site->links]),409);
    check((new Site($db))->links===array_reverse($site->links),'Link ordering cannot be replaced by a stale tab');
    $library = new Library($db);
    $file = '/media/' . bin2hex(random_bytes(16)) . '.webp';
    imagewebp(imagecreatetruecolor(12,10),$dir.$file);
    $library->indexExisting();
    $library->indexExisting();
    $image = $library->listing(1,'')['items'][0];
    check($image['width']===12 && $image['height']===10 && $library->listing(1,'')['total']===1,'Idempotent image indexing');
    $library->describe([...$image,'name'=>'插画','alt'=>'海边']);
    check($library->listing(1,'海')['total']===1 && $library->listing(1,'missing')['total']===0,'Image search by alt');
    check($library->frames([$file])[$file]['position']==='50% 50%','Landscape default crop');
    $library->describe([...$image,'name'=>'插画','alt'=>'海边','x'=>21,'y'=>7]);
    check($library->frames([$file])[$file]===['position'=>'21% 7%','alt'=>'海边'],'Stored cover position and alt');
    $site->saveLinks([['name'=>'home','url'=>'https://example.org','icon'=>$file]]);
    rejects(fn()=>$library->remove($image['id']),409);
    $site->saveLinks(Site::DEFAULT_LINKS);

    $posts = new Posts($db);
    $writer = new Writing($db);
    $a = $posts->save(['title'=>'A','slug'=>'第一篇','body'=>'初始正文','tags'=>['PHP'],'status'=>'published','category'=>'技术']);
    $b = $posts->save(['title'=>'B','slug'=>'second','body'=>'其他正文','tags'=>['php'],'status'=>'published']);
    $private = $posts->save(['title'=>'草稿','body'=>'秘密','category'=>'技术']);
    $scheduled = $posts->save(['title'=>'未来','body'=>'隐藏','category'=>'技术','published_at'=>time()+3600,'status'=>'published']);
    check(array_column($posts->related($a),'slug')===['second'],'Related posts are public only, excluding self');
    $tokenA = bin2hex(random_bytes(16));
    $tokenB = bin2hex(random_bytes(16));
    $writer->autosave([...$a,'token'=>$tokenA,'body'=>'窗口一','cover'=>$file]);
    $writer->autosave([...$a,'token'=>$tokenB,'body'=>'窗口二']);
    check($posts->find('第一篇')['body']==='初始正文' && count($writer->copies($a['id']))===2,'Private, per-window copies');
    check($writer->recover($tokenB)['snapshot']['body']==='窗口二','Recover private copy');
    rejects(fn()=>$writer->recover('bad'));
    rejects(fn()=>$library->remove($image['id']),409);
    $a2 = $posts->save([...$a,'body'=>'第二版','copyToken'=>$tokenA,'slug'=>'0','cover'=>$file]);
    check($posts->redirect('第一篇')==='0','Unicode old address and numeric slug');
    rejects(fn()=>$posts->save([...$b,'slug'=>'第一篇']),409);
    rejects(fn()=>$posts->save([...$a,'copyToken'=>$tokenB]),409);
    check(array_column($writer->copies($a['id']),'token')===[$tokenB],'Only discard the saved editor copy');
    check($writer->snapshot($a['id'],1)['tags']===['PHP'],'History includes tags');
    rejects(fn()=>$writer->autosave([...$b,'token'=>$tokenB,'body'=>'不同文章']),409);
    $source=['token'=>$tokenB,'fingerprint'=>$writer->recover($tokenB)['fingerprint']];
    $writer->autosave([...$a2,'token'=>$tokenB,'body'=>'仍在写作']);
    $writer->consume($source,$a['id']);
    check($writer->recover($tokenB)['snapshot']['body']==='仍在写作','Never consume a superseded snapshot');
    $writer->consume(['token'=>$tokenB,'fingerprint'=>$writer->recover($tokenB)['fingerprint']],$a2['id']);
    rejects(fn()=>$writer->recover($tokenB),404);
    $a3 = $posts->save([...$a2,'cover'=>'','slug'=>'第一篇']);
    check($posts->redirect('0')==='第一篇' && $posts->redirect('第一篇')===null,'Reclaim previous slug without a redirect loop');
    check($library->usage($file)===['历史版本'],'Version-only image is retained');
    rejects(fn()=>$library->remove($image['id']),409);
    for ($i=0;$i<32;$i++) {
        $a3=$posts->save([...$a3,'title'=>'A '.$i]);
    }
    check(count($writer->versions($a['id']))===30,'Bounded revision history');
    rejects(fn()=>$writer->snapshot($a['id'],1),404);
    $posts->transition([...$a3,'action'=>'draft']);
    check($posts->redirect('0')===null,'No old link redirect to a withdrawn post');
    for ($i=0;$i<52;$i++) {
        $writer->autosave(['token'=>bin2hex(random_bytes(16)),'title'=>'私有暂存 '.$i,'body'=>'未完成']);
    }
    check(count($writer->copies(0))===50 && $writer->copies(0)[0]['title']==='私有暂存 51','Bounded autosave history');

    $entries = new Entries($db);
    $feeds = new Feeds($db,$site);
    $page = $entries->save(['title'=>'友情链接','slug'=>'友链','kind'=>'page','body'=>'草稿']);
    check(!$entries->navigation() && !$entries->find('page','友链'), 'Draft pages are private');
    rejects(fn()=>$entries->save(['kind'=>'page','title'=>'a','slug'=>'../bad']));
    rejects(fn()=>$entries->save(['kind'=>'moment','publish'=>true]));
    rejects(fn()=>$entries->save([...$page,'cards'=>[['title'=>'bad','url'=>'data:text/html,x']]]));
    $page2 = $entries->save([...$page,'publish'=>true,'cards'=>[['title'=>'主页','url'=>'https://example.org','image'=>$file]]]);
    $moment = $entries->save(['kind'=>'moment','body'=>'说说内容','publish'=>true]);
    $entries->save(['kind'=>'moment','body'=>'未公开的话']);
    $search = new Search($db);
    check($search->listing('主页',1,8)['items'][0]['url']===Entries::path($page2),'Card names searchable');
    check($search->listing('说说内容',1,8)['items'][0]['url']===Entries::path($moment),'Search public moments');
    check($search->listing('php',1,8)['items'][0]['url']==='/post/second','Search public article tags');
    foreach (['未公开的话','秘密','未完成','隐藏','初始正文','%'] as $hidden) {
        check($search->listing($hidden,1,8)['total']===0,'Draft, scheduled and private text never searchable');
    }
    check($search->listing('',1,2)['pages']===2 && count($search->listing('',2,2)['items'])===1,'Mixed search pagination');
    check($entries->navigation()===['/moments'=>'说说',Entries::path($page2)=>'友情链接'],'Only published pages in navigation');
    check($entries->listing('moment',1)['total']===1 && $entries->listing('moment',1,true)['total']===2,'Public vs admin moment listing');
    check(str_contains($feeds->sitemap(),Entries::path($page2)) && str_contains($feeds->sitemap(),Entries::path($moment)),'Pages and moments in sitemap');
    rejects(fn()=>$entries->save($page),409);
    rejects(fn()=>$library->remove($image['id']),409);
    $entries->transition([...$page2,'action'=>'trash']);
    check(!$entries->find('page','友链') && !str_contains($feeds->sitemap(),Entries::path($page2)),'Withdraw trashed pages');
    rejects(fn()=>$library->remove($image['id']),409);
    $trashed = $entries->listing('page',1,true,true)['items'][0];
    $entries->transition([...$trashed,'action'=>'restore']);
    $restored = $entries->edit($page2['id']);
    check($restored['published_at']===null && $restored['cards'][0]['image']===$file,'Restore cards as a private draft');
    $entries->transition([...$restored,'action'=>'trash']);
    $entries->transition([...$entries->listing('page',1,true,true)['items'][0],'action'=>'delete']);
    $snap = Backup::create($db,$dir.'/snapshot');
    check($snap['count']===2 && Backup::check($dir.'/snapshot')===$snap,'Consistent snapshot with uploaded image');
    $failed=false;
    try {
        Backup::create($db,$dir.'/snapshot');
    } catch (RuntimeException) {
        $failed=true;
    }
    check($failed,'Cannot overwrite a backup');
    unlink($dir.'/snapshot'.$file);
    $failed=false;
    try {
        Backup::check($dir.'/snapshot');
    } catch (RuntimeException) {
        $failed=true;
    }
    check($failed,'Missing snapshot image detected');
    $library->remove($image['id']);
    check(!file_exists($dir.$file) && !$library->listing(1,'')['total'],'Delete unused file and its record');
    $atom = new DOMDocument();
    check($atom->loadXML($feeds->atom(),LIBXML_NONET) && $atom->getElementsByTagName('entry')->length===1,'Atom publishes only public posts');
    $json = json_decode($feeds->json(),true,32,JSON_THROW_ON_ERROR);
    check(count($json['items'])===1 && $json['items'][0]['url']==='https://example.org/post/second','JSON Feed honors post visibility');
    $stats = new Overview($db);
    rejects(fn()=>$stats->view(['section'=>'invalid']),404);
    rejects(fn()=>$stats->view(['section'=>'post','target'=>$private['id']]),404);
    $stats->view(['section'=>'moment','target'=>$moment['id']]);
    $stats->view(['section'=>'post','target'=>$b['id']]);
    $stats->view(['section'=>'post','target'=>$b['id']]);
    $overview=$stats->data();
    check(count($overview['days'])===14 && array_sum($overview['days'])===3 && $overview['popular'][0]['views']===2,'Aggregate only published page views');
    check($overview['scheduled']===1 && $overview['published']===1,'Dashboard distinguishes drafts and schedules');

    $auth = new Auth($db,$site);
    $auth->start();
    $studio = new Studio($db,$site,$auth,$posts,new Discussion($db,$site));
    foreach (['overview','entries','entry','images','image-usage','versions','snapshot','copies','recover'] as $endpoint) {
        rejects(fn()=>$studio->api($endpoint,'GET'),401);
    }
    $login = ['username'=>'owner','password'=>$password];
    $state=$auth->login($login);
    check($state['authenticated'],'Password login before enrollment');
    rejects(fn()=>$auth->security(['action'=>'begin','current'=>'wrong']));
    $start=$auth->security(['action'=>'begin','current'=>$password]);
    $factor = new SecondFactor($db);
    $totp = TOTP::createFromSecret($start['secret'],$factor);
    check(str_starts_with($start['uri'],'otpauth://totp/'),'Local TOTP enrollment');
    rejects(fn()=>$auth->security(['action'=>'enable','code'=>'invalid']));
    $first=$totp->now();
    $enabled = $auth->security(['action'=>'enable','code'=>$first]);
    check(count($enabled['codes'])===8 && $enabled['csrf']!==$state['csrf'],'Confirmation returns recovery codes and rotates session');
    check($db->value('SELECT secret FROM second_factor')!==$start['secret'] && file_exists($dir.'/factor.key'),'Encrypted factor seed, separate private key');
    check(!str_contains(Input::json($studio->data()),$start['secret']),'No TOTP secrets in studio state');
    $mfa = Backup::create($db,$dir.'/enabled');
    check($mfa['needs_factor_key'] && !is_file($dir.'/enabled/factor.key') && !is_dir($dir.'/enabled/sessions'),'No sessions or factor key in backups');
    $auth->logout();
    check(!empty($auth->login($login)['needsCode']) && !$auth->state()['authenticated'],'Password alone cannot authenticate with 2FA');
    rejects(fn()=>$auth->login($login+['code'=>$first]));
    $later=$totp->at(time()+30);
    check($auth->login($login+['code'=>$later])['authenticated'],'TOTP supports one time step of drift');
    $auth->logout();
    check($auth->login($login+['code'=>strtolower($enabled['codes'][0])])['authenticated'],'Backup code login');
    $auth->logout();
    rejects(fn()=>$auth->login($login+['code'=>$enabled['codes'][0]]));
    $auth->login($login+['code'=>$enabled['codes'][1]]);
    check($factor->status()['remaining']===6,'Used recovery codes consumed');
    $changed = $auth->security(['action'=>'codes','current'=>$password,'code'=>$enabled['codes'][2]]);
    rejects(fn()=>$factor->check($enabled['codes'][3]));
    $disabled = $auth->security(['action'=>'disable','current'=>$password,'code'=>$changed['codes'][0]]);
    check(!$disabled['security']['enabledAt'] && $disabled['security']['remaining']===0,'Reset removes factor and all recovery codes');
    $oldVersion = $_SESSION['version'];
    $auth->security(['action'=>'revoke','current'=>$password]);
    check($_SESSION['version']>$oldVersion,'Old login sessions revoked');
    $auth->logout();
    session_destroy();
    new Database($dir,true);
    check($db->value('PRAGMA integrity_check')==='ok' && !$db->rows('PRAGMA foreign_key_check'),'Migration remains safe to repeat');
    echo "$checks feature checks passed\n";
} finally {
    if (session_status()===PHP_SESSION_ACTIVE) {
        session_destroy();
    }
    foreach (['/snapshot/art','/snapshot/media','/snapshot','/enabled/art','/enabled/media','/enabled','/media','/sessions',''] as $sub) {
        if (!is_dir($dir.$sub)) {
            continue;
        }
        foreach (glob($dir . $sub . '/*') as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
        rmdir($dir.$sub);
    }
}
