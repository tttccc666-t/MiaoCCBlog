<?php
declare(strict_types=1);

use Miao\{Auth,Backup,Database,Discussion,GeminiConfig,GeminiPrompt,GeminiReply,Input,Library,Posts,Problem,Site,Studio};

require dirname(__DIR__) . '/vendor/autoload.php';
umask(0077);
date_default_timezone_set('Asia/Shanghai');
$checks = 0;
function expect(bool $passed,string $name): void
{
    global $checks;
    if (!$passed) {
        throw new RuntimeException($name);
    }
    $checks++;
}
function failure(callable $work, int $expected = 422): void
{
    try {
        $work();
    } catch (Problem $e) {
        expect($e->status===$expected,'Expected HTTP '.$expected.' got '.$e->status);
        return;
    }
    throw new RuntimeException('Expected rejection '.$expected);
}
$dir = sys_get_temp_dir().'/miaocc-gemini-'.bin2hex(random_bytes(12));
try {
    $db = new Database($dir,true);
    $db->run("INSERT INTO site VALUES(1,'https://example.org','{}','[]',?)",[time()]);
    $db->run("INSERT INTO admin(id,username,password,entrance,must_change) VALUES(1,'local','unused','/test',0)");
    $site = new Site($db);
    $studio = new Studio($db,$site,new Auth($db,$site),new Posts($db),new Discussion($db,$site));
    $_SESSION = ['csrf'=>'test'];
    expect(!isset($studio->data()['gemini']),'No Gemini state on sign-in page');
    failure(fn()=>$studio->api('gemini','GET'),401);
    $_SESSION['version'] = 1;
    $config = new GeminiConfig($db);
    $initial = $studio->api('gemini','GET');
    expect(!$initial['configured'] && $initial['usage']['calls']===0 && !file_exists($dir.'/gemini.key'),'Disabled by default');
    $key = 'test-'.bin2hex(random_bytes(24));
    $input = ['revision'=>0,'model'=>'models/gemini-example','dailyLimit'=>2,'voice'=>'少用术语','paused'=>false,'key'=>$key];
    failure(fn()=>$config->connection($input),409);
    expect($config->connection($input,true)['key']===$key && !$config->status()['configured'],'A pre-save probe must not persist');
    foreach (['../bad','https://example.org','gemini-x:y',"gemini-x\r\nheader: evil",'gemini-x?key=x','gemini-a/b'] as $invalid) {
        failure(fn()=>$config->save(['model'=>$invalid]+$input));
    }
    foreach (['abc',"test-aaaaaaaaa\r\nother: TEST",[],str_repeat('x',513)] as $invalid) {
        failure(fn()=>$config->save(['key'=>$invalid]+$input));
    }
    failure(fn()=>$config->save(['dailyLimit'=>0]+$input));
    failure(fn()=>$config->save(['voice'=>str_repeat('a',1201)]+$input));
    $first = $config->save($input);
    expect($first['configured'] && $first['model']==='gemini-example' && $first['revision']===1,'First setup');
    expect(!str_contains(Input::json($first),$key) && !isset($first['credential']),'No secret returned');
    expect((fileperms($dir.'/gemini.key') & 0777)===0600,'Private key permission');
    expect(!str_contains($db->value('SELECT credential FROM gemini_config'),$key),'Encrypted at rest');
    expect(!str_contains(Input::json($studio->data()),$key),'No credentials in boot payload');
    $snapshot = Backup::create($db,$dir.'/protected');
    expect($snapshot['needs_gemini_key'] && !is_file($dir.'/protected/gemini.key'),'Separate master key');
    expect(!str_contains(file_get_contents($dir.'/protected/blog.sqlite'),$key),'No plaintext credential in snapshots');
    $other = new GeminiConfig(new Database($dir.'/protected'));
    expect($other->status()['problem']!=='','Missing key is recoverable');
    failure(fn()=>$other->connection(['revision'=>1]),503);
    $other->save(['revision'=>1]+$input);
    expect($other->status()['problem']==='','Replacement after snapshot restore');
    failure(fn()=>$config->save($input),409);
    failure(fn()=>$config->save(['remove'=>true]+$input),409);
    $config->save(['paused'=>true,'revision'=>1,'key'=>'']+$input);
    failure(fn()=>$config->connection(['revision'=>2]),409);
    $config->save(['revision'=>2,'key'=>'']+$input);
    $connection = $config->connection(['revision'=>3,'model'=>'gemini-other','key'=>'other-test']);
    expect($connection['key']===$key && $connection['model']==='gemini-example','Saved settings only for drafts');
    failure(fn()=>$config->reserve(2),409);
    $day = $config->reserve(3);
    $config->complete($day,57);
    $config->reserve(3);
    failure(fn()=>$config->reserve(3),429);
    expect($config->usage()===['calls'=>2,'completed'=>1,'tokens'=>57],'Budget and successful usage');
    $newKey = bin2hex(random_bytes(28));
    $config->save(['revision'=>3,'key'=>$newKey]+$input);
    expect($config->connection(['revision'=>4])['key']===$newKey,'Key replacement');
    $config->save(['remove'=>true,'revision'=>4]);
    expect(!$config->status()['configured'] && $db->value('SELECT credential FROM gemini_config')==='','Key removal');
    failure(fn()=>$config->connection(['revision'=>5]),409);
    $writer = new GeminiPrompt($db);
    $ctx = ['scope'=>'selection','kind'=>'post','source'=>'原稿 🐾','prompt'=>'改为口语','language'=>'日语'];
    foreach (['polish','proof','shorten','expand','continue','draft','outline','translate','review','publish','share','chat'] as $task) {
        $body = $writer->build(['task'=>$task]+$ctx,'少用术语');
        $text = $body['contents'][0]['parts'][0]['text'];
        expect(str_contains($text,'原稿') && str_contains($body['systemInstruction']['parts'][0]['text'],'少用术语')
            && $body['store']===false && !isset($body['tools']) && count($body['contents'])===1,'Bounded context for '.$task);
        expect(isset($body['generationConfig']['responseFormat'])===($task==='publish'),'Structured output only for publishing');
    }
    $summary = $writer->build(['kind'=>'series','task'=>'polish']+$ctx,'');
    expect(str_contains($summary['systemInstruction']['parts'][0]['text'],'专栏简介（300 字以内）')
        && str_contains($summary['contents'][0]['parts'][0]['text'],'原稿'),'Series summary can be polished without additional content');
    failure(fn()=>$writer->build(['task'=>'publish','kind'=>'series']+$ctx,''));
    $none = $writer->build(['scope'=>'none','task'=>'chat','history'=>[['prompt'=>'早先','answer'=>'上文回复']]]+$ctx,'');
    expect(!str_contains(Input::json($none),'原稿') && str_contains(Input::json($none),'上文回复'),'Explicit history without document');
    expect(!str_contains(Input::json(GeminiPrompt::test()),'原稿'),'Probe has no draft');
    failure(fn()=>$writer->build(['task'=>'delete']+$ctx,''));
    failure(fn()=>$writer->build(['task'=>'publish','kind'=>'moment']+$ctx,''));
    failure(fn()=>$writer->build(['task'=>'polish','scope'=>'none']+$ctx,''));
    failure(fn()=>$writer->build(['task'=>'draft','source'=>str_repeat('a',150001)]+$ctx,''));
    failure(fn()=>$writer->build(['task'=>'chat','history'=>array_fill(0,5,['answer'=>'xx'])]+$ctx,''));
    $path = '/media/'.bin2hex(random_bytes(16)).'.webp';
    imagewebp(imagecreatetruecolor(1200,300),$dir.$path);
    $row = (new Library($db))->register($path,'private-file.webp',1200,300);
    $image = ['task'=>'alt','kind'=>'alt','scope'=>'none','image'=>$row['id']];
    $alt = $writer->build($image,'');
    $data = $alt['contents'][0]['parts'][1]['inlineData'];
    $size = getimagesizefromstring(base64_decode($data['data']));
    expect($size[0]===1024 && $size[1]===256 && $data['mimeType']==='image/jpeg','Thumbnail size and format');
    expect(!str_contains(Input::json($alt),$path) && !str_contains(Input::json($alt),'private-file'),'No image path or filename');
    failure(fn()=>$writer->build(['image'=>'https://example.org']+$image,''));
    failure(fn()=>$writer->build(['image'=>-1]+$image,''));
    $meta = ['titles'=>['标题一','标题二','标题三'],'summary'=>'摘要','tags'=>['随笔','随笔'],'category'=>'生活','slug'=>'new-post'];
    $validated = GeminiPrompt::metadata(Input::json($meta+['status'=>'published','id'=>5]));
    expect(!isset($validated['status']) && !isset($validated['id']) && count($validated['tags'])===1,'Only selectable suggestions');
    foreach (['{}','not json',Input::json(['slug'=>'../']+$meta),Input::json(['tags'=>[str_repeat('字',29)]]+$meta)] as $json) {
        failure(fn()=>GeminiPrompt::metadata($json),502);
    }
    $chunks = [];
    $reply = new GeminiReply(function(string $delta) use (&$chunks) {$chunks[]=$delta;});
    $first = ['candidates'=>[['content'=>['parts'=>[['thought'=>true,'text'=>'private'],['text'=>'你好']]]]]];
    $last = ['candidates'=>[['finishReason'=>'STOP','content'=>['parts'=>[['text'=>' 🐾'],['text'=>'!']]]]],'usageMetadata'=>['totalTokenCount'=>123]];
    $wire = ": ping\r\n\r\ndata: ".Input::json($first)."\r\n\r\ndata: ".Input::json($last);
    foreach (str_split($wire) as $byte) {
        $reply->feed($byte);
    }
    expect($reply->result()===['text'=>'你好 🐾!','tokens'=>123] && $chunks===['你好',' 🐾','!'],'Chunked Unicode, private thoughts and token count');
    $partial = new GeminiReply();
    $partial->accept($first);
    failure(fn()=>$partial->result(),502);
    failure(fn()=>$partial->feed("data: invalid\n\n"),502);
    failure(fn()=>$partial->accept(['candidates'=>[['finishReason'=>'MAX_TOKENS']]]));
    failure(fn()=>$partial->accept(['promptFeedback'=>['blockReason'=>'SAFETY']]));
    failure(fn()=>$partial->accept(['candidates'=>[['finishReason'=>'SAFETY']]]));
    failure(fn()=>GeminiReply::json('{"error":{"code":429}}'),429);
    foreach ([400,401,403,404,408,429,500,502,503,504,302] as $code) {
        $error = GeminiReply::failure($code,$key);
        expect(!str_contains($error->getMessage(),$key) && !in_array($error->status,[401,403],true),'Sanitized upstream error '.$code);
    }
    echo "$checks Gemini checks passed\n";
} finally {
    if (is_dir($dir)) {
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($files as $file) {
            $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }
        rmdir($dir);
    }
}
