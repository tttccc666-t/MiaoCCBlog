<?php
declare(strict_types=1);

use Miao\{Database,Epub,Input,Library,Posts,Problem,Series,Site};

require dirname(__DIR__).'/vendor/autoload.php';
umask(0077);
date_default_timezone_set('Asia/Shanghai');

if (!Epub::supported()) {
    echo "EPUB tests require the optional zip extension\n";
    exit;
}

$count = 0;
function expect(bool $ok, string $message): void
{
    global $count;
    if (!$ok) {
        throw new RuntimeException($message);
    }
    $count++;
}

$dir = sys_get_temp_dir().'/miaocc-epub-'.bin2hex(random_bytes(12));
try {
    $db = new Database($dir,true);
    $config = ['author'=>'Author & Co.','name'=>'Blog <note>']+Site::DEFAULTS;
    $db->run('INSERT INTO site VALUES(1,?,?,?,?)',['https://example.org',Input::json($config),'[]',time()]);
    $posts = new Posts($db);
    $series = new Series($db);
    $cover = '/media/'.bin2hex(random_bytes(16)).'.webp';
    $image = imagecreatetruecolor(320,200);
    imagefill($image,0,0,imagecolorallocate($image,39,190,188));
    imagewebp($image,$dir.$cover);
    (new Library($db))->register($cover,'cover',320,200);
    $text = <<<MD
    ## 章节 & 说明

    [下一课](/post/last) · [站外资料](https://example.net/a?x=1&y=2) · [另一篇](/archives)
    ![本地插图]($cover)
    ![相同插图](https://example.org$cover)
    ![外部插图](https://example.net/not-downloaded.jpg)
    ![无效资源](/storage/secret.png)

    - [x] 核对内容
    - [ ] 加入更多

    | 名称 | 内容 |
    | :--- | ---: |
    | 表格 | **加粗** |

    <script>example</script>

    ~~~php
    echo "hello world";
    ~~~

    测试脚注[^1]和[本页链接](#content-不存在)。

    [^1]: 脚注正文。
    MD;
    $last = $posts->save(['title'=>'最后一课','body'=>'已公开的正文。','slug'=>'last','status'=>'published']);
    $first = $posts->save(['title'=>'一 <二> & 三','body'=>$text,'cover'=>$cover,'slug'=>'中文地址','status'=>'published']);
    $future = $posts->save(['title'=>'future-unreleased','body'=>'future-body','status'=>'published','published_at'=>time()+900]);
    $draft = $posts->save(['title'=>'never-export-me','body'=>'secret-body']);
    $record = $series->save(['title'=>'测试电子书 & 目录','slug'=>'文集','cover'=>$cover,'summary'=>'简介 <3',
        'status'=>'ongoing','posts'=>[$future['id'],$first['id'],$draft['id'],$last['id']]]);
    $book = new Epub($db,new Site($db));
    foreach ([true,false] as $pictures) {
        $book->create($record['id'],$record['revision'],$pictures,static function(string $file) use ($pictures): void {
            $archive = new ZipArchive();
            expect($archive->open($file)===true,'ZIP archive');
            expect($archive->getNameIndex(0)==='mimetype' && $archive->getFromIndex(0)==='application/epub+zip','MIME first');
            expect($archive->statIndex(0)['comp_method']===ZipArchive::CM_STORE,'MIME uncompressed');
            $all = '';
            for ($n=0;$n<$archive->numFiles;$n++) {
                $path = $archive->getNameIndex($n);
                expect(!str_contains($path,'..') && !str_starts_with($path,'/'),'Static filename');
                if (preg_match('/\.(xml|opf|xhtml)$/D',$path)) {
                    $entry = $archive->getFromIndex($n);
                    $document = new DOMDocument();
                    expect($document->loadXML($entry,LIBXML_NONET),'Well-formed '.$path);
                    $all .= $entry;
                }
            }
            foreach (['future-unreleased','future-body','never-export-me','secret-body','not-downloaded','/storage/','<script>','<input','/studio-'] as $word) {
                expect(!str_contains($all,$word),'Absent '.$word);
            }
            expect(str_contains($all,'Author &amp; Co.') && str_contains($all,'一 &lt;二&gt; &amp; 三'),'Escaping');
            expect(str_contains($all,'外部插图') && str_contains($all,'☑') && str_contains($all,'脚注正文'),'Text and alternative labels');
            $chapter = $archive->getFromName('EPUB/chapter-1.xhtml');
            expect(str_contains($chapter,'href="chapter-2.xhtml"') && str_contains($chapter,'href="#ref-'),'Internal links');
            expect(str_contains($chapter,'href="https://example.org/archives"'),'Other links become absolute');
            expect($archive->locateName('EPUB/chapter-3.xhtml')===false,'Only two chapters');
            expect($archive->locateName('EPUB/image-2.jpg')===false,'Image deduplication');
            if ($pictures) {
                expect(getimagesizefromstring($archive->getFromName('EPUB/image-1.jpg'))[2]===IMAGETYPE_JPEG,'JPEG fallback');
                expect(str_contains($all,'properties="cover-image"'),'Cover metadata');
            } else {
                expect(!str_contains($all,'image/jpeg') && !str_contains($all,'<img'),'Text-only edition');
            }
            $archive->close();
        });
        expect(!glob($dir.'/epub-*'),'No residual file');
    }
    try {
        $book->create($record['id'],$record['revision'],false,static fn()=>throw new RuntimeException('cancelled'));
        throw new RuntimeException('Unexpected success');
    } catch (RuntimeException $e) {
        expect($e->getMessage()==='cancelled' && !glob($dir.'/epub-*'),'Cleanup even on error');
    }
    foreach ([[$record['id'],999,409],[999,1,404]] as [$id,$rev,$status]) {
        try {
            $book->create($id,$rev,false,static fn()=>null);
            throw new RuntimeException('Should have failed');
        } catch (Problem $e) {
            expect($e->status===$status,'Missing or obsolete series');
        }
    }
    echo "$count EPUB checks passed\n";
} finally {
    if (is_dir($dir)) {
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($files as $file) {
            $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }
        rmdir($dir);
    }
}
