<?php
declare(strict_types=1);

use Miao\{Backup, Database, Input, Site};

require dirname(__DIR__).'/vendor/autoload.php';

umask(0077);
$base = sys_get_temp_dir().'/miao-restore-'.bin2hex(random_bytes(10));
if (!mkdir($base,0700)) {
    throw new RuntimeException('Cannot create temporary directory');
}
$checks = 0;
function testRestore(bool $ok): void
{
    global $checks;
    ++$checks;
    if (!$ok) {
        throw new RuntimeException("Failed restore check $checks");
    }
}
function expectRestoreError(callable $action): void
{
    try {
        $action();
    } catch (RuntimeException) {
        testRestore(true);
        return;
    }
    throw new RuntimeException('Restore should have failed');
}

try {
    $site = $base.'/source';
    $snapshot = $base.'/snapshot';
    $target = $base.'/restored';
    $db = new Database($site,true);
    $db->run('INSERT INTO site VALUES(1,?,?,?,?)',['https://example.org',Input::json(Site::DEFAULTS),'[]',time()]);
    $db->run('INSERT INTO admin(id,username,password,entrance) VALUES (1,?,?,?)',['test','dummy','dummy']);
    $image = '/media/'.str_repeat('a',32).'.webp';
    mkdir($site.'/art');
    file_put_contents($site.$image,'upload');
    file_put_contents($site.'/art/123.webp','art');
    file_put_contents($site.'/sessions/old','expired');
    file_put_contents($site.'/factor.key','private');
    file_put_contents($site.'/visits.key',random_bytes(32));
    file_put_contents($site.'/dbip-city-lite.mmdb','optional data');
    $db->run("INSERT INTO daily_addresses(day,token,country,region,last_seen) VALUES(?,?,'ZZ','',?)",
        [date('Y-m-d'),bin2hex(random_bytes(16)),time()]);
    $original = Backup::create($db,$snapshot);
    testRestore($original['count']===3);
    testRestore($original['uses_visits_key'] && !file_exists($snapshot.'/visits.key') && !file_exists($snapshot.'/dbip-city-lite.mmdb'));
    $db->run('UPDATE site SET base_url=?',['https://new.example.org']);
    file_put_contents($snapshot.'/gemini.key','private');
    file_put_contents($snapshot.'/blog.sqlite.bak','extra');
    $manifest = file_get_contents($snapshot.'/manifest.json');
    $database = hash_file('sha256',$snapshot.'/blog.sqlite');
    $result = Backup::restore($snapshot,$target);
    testRestore($result===$original && $result===Backup::check($snapshot));
    testRestore($database===hash_file('sha256',$target.'/blog.sqlite'));
    testRestore(file_get_contents($target.$image)==='upload');
    testRestore(file_get_contents($target.'/art/123.webp')==='art');
    testRestore(scandir($target)===['.','..','art','blog.sqlite','media','sessions']);
    testRestore(scandir($target.'/sessions')===['.','..']);
    testRestore((fileperms($target)&0777)===0700 && (fileperms($target.'/blog.sqlite')&0777)===0600);
    $restored = new Database($target);
    testRestore($restored->value('SELECT count(*) FROM daily_addresses')===1);
    testRestore((new Site($restored))->base==='https://example.org');
    testRestore((new Site($db))->base==='https://new.example.org');
    expectRestoreError(fn()=>Backup::restore($snapshot,$site));
    expectRestoreError(fn()=>Backup::restore($snapshot,$target));
    expectRestoreError(fn()=>Backup::restore($snapshot,$snapshot.'/nested'));
    expectRestoreError(fn()=>Backup::restore($snapshot,dirname(__DIR__).'/public/unsafe-recovery'));
    expectRestoreError(fn()=>Backup::restore($snapshot,''));
    expectRestoreError(fn()=>Backup::restore($snapshot,$base.'/unknown/new-dir'));
    symlink($base.'/unused',$base.'/link');
    expectRestoreError(fn()=>Backup::restore($snapshot,$base.'/link'));
    testRestore(!file_exists($base.'/unused'));
    $invalid = $base.'/invalid';
    $bad = json_decode($manifest,true);
    $bad['files']['../source/factor.key'] = hash('sha256','private');
    file_put_contents($snapshot.'/manifest.json',Input::json($bad));
    expectRestoreError(fn()=>Backup::restore($snapshot,$invalid));
    file_put_contents($snapshot.'/manifest.json',$manifest);
    unlink($snapshot.$image);
    symlink($site.$image,$snapshot.$image);
    expectRestoreError(fn()=>Backup::restore($snapshot,$invalid));
    unlink($snapshot.$image);
    file_put_contents($snapshot.$image,'wrong');
    expectRestoreError(fn()=>Backup::restore($snapshot,$invalid));
    testRestore(!file_exists($invalid) && !file_exists($snapshot.'/nested'));
    testRestore($database===hash_file('sha256',$snapshot.'/blog.sqlite') && file_get_contents($site.$image)==='upload');
    echo $checks." restore checks passed\n";
} finally {
    unset($db,$restored);
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base,FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($files as $file) {
        if ($file->isDir() && !$file->isLink()) {
            rmdir($file->getPathname());
        } else {
            unlink($file->getPathname());
        }
    }
    rmdir($base);
}
