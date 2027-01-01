<?php
declare(strict_types=1);

namespace Miao;

use PDO;
use RuntimeException;

/** CLI-only, disk-to-disk backups. Never include session files or local encryption keys. */
final class Backup
{
    public static function create(Database $db, string $target): array
    {
        $parent = realpath(dirname($target));
        $root = dirname(__DIR__);
        if (!$parent || in_array(basename($target),['','.','..'],true)
            || (str_starts_with($parent . '/', $root . '/') && !str_starts_with($parent . '/', $root . '/storage/'))) {
            throw new RuntimeException('请指定项目目录以外或 storage 下的新备份目录，父目录必须已存在。');
        }
        $path = $parent . '/' . basename($target);
        if (file_exists($path) || is_link($path) || !mkdir($path,0700)) {
            throw new RuntimeException('无法创建备份目录，请勿使用已有路径。');
        }
        // An interrupted copy is never mistaken for a complete snapshot. The manifest is published last.
        $db->run('VACUUM INTO ?',[$path . '/blog.sqlite']);
        // Restoring a snapshot must not revive a trial link that was revoked after backup.
        $copy = new PDO('sqlite:'.$path.'/blog.sqlite');
        if ($copy->query("SELECT 1 FROM sqlite_master WHERE type='table' AND name='post_reviews'")->fetchColumn()) {
            $copy->exec('DELETE FROM post_reviews');
        }
        unset($copy);
        $snapshot = self::open($path);
        $files = ['blog.sqlite'=>hash_file('sha256',$path . '/blog.sqlite')];
        foreach (['media','art'] as $sub) {
            if (!mkdir($path . '/' . $sub,0700)) {
                throw new RuntimeException('无法创建图片目录。');
            }
        }
        foreach (['media/*.webp','art/*.webp'] as $pattern) {
            foreach (glob($db->dir . '/' . $pattern) as $file) {
                $name = basename(dirname($file)) . '/' . basename($file);
                if (!self::valid($name) || is_link($file) || !is_file($file)) {
                    throw new RuntimeException('图片目录有异常文件，请检查后再备份。');
                }
                $digest = hash_file('sha256',$file);
                if (!$digest || !copy($file,$path . '/' . $name)) {
                    throw new RuntimeException('备份图片时发生错误。');
                }
                $files[$name] = $digest;
            }
        }
        $manifest = [
            'version'=>1, 'created_at'=>date(DATE_ATOM), 'files'=>$files,
            'needs_factor_key'=>(bool)$snapshot->query('SELECT count(*) FROM second_factor')->fetchColumn(),
        ];
        $result = self::validate($path,$manifest,$snapshot);
        $json = Input::json($manifest);
        if (file_put_contents($path . '/manifest.part', $json, LOCK_EX)!==strlen($json)
            || !rename($path . '/manifest.part',$path . '/manifest.json')) {
            throw new RuntimeException('无法写入备份清单。');
        }
        return $result;
    }

    public static function check(string $target): array
    {
        [$path,$manifest] = self::readManifest($target);
        return self::validate($path,$manifest);
    }

    private static function readManifest(string $target): array
    {
        $path = $target ? realpath($target) : false;
        if (!$path || !is_file($path . '/manifest.json') || is_link($path . '/manifest.json')) {
            throw new RuntimeException('备份不存在或未完成。');
        }
        $manifest = json_decode(file_get_contents($path . '/manifest.json'),true,16,JSON_THROW_ON_ERROR);
        if (!is_array($manifest) || ($manifest['version'] ?? 0)!==1 || !is_array($manifest['files'] ?? null)
            || !isset($manifest['files']['blog.sqlite'])) {
            throw new RuntimeException('无法识别备份清单。');
        }
        return [$path,$manifest];
    }

    /** Restore only listed data into a new private directory. Publish the database last. */
    public static function restore(string $source, string $destination): array
    {
        [$from,$manifest] = self::readManifest($source);
        $parent = realpath(dirname($destination));
        $name = basename($destination);
        if (!$parent || !is_dir($parent) || in_array($name,['','.','..'],true)
            || !Database::outsidePublic($parent) || str_starts_with($parent.'/',$from.'/')) {
            throw new RuntimeException('请在 public 和备份之外指定新的私有目录，父目录必须已存在。');
        }
        $path = $parent.'/'.$name;
        if (file_exists($path) || is_link($path)) {
            throw new RuntimeException('恢复目录已存在，请指定全新的路径。');
        }
        self::validate($from,$manifest);
        if (!mkdir($path,0700)) {
            throw new RuntimeException('无法创建新的恢复目录。');
        }
        $staging = $path.'/.restoring';
        try {
            foreach ([$staging,$staging.'/media',$staging.'/art',$path.'/sessions'] as $dir) {
                if (!mkdir($dir,0700)) {
                    throw new RuntimeException('无法建立恢复目录。');
                }
            }
            foreach ($manifest['files'] as $file=>$_) {
                if (!copy($from.'/'.$file,$staging.'/'.$file) || !chmod($staging.'/'.$file,0600)) {
                    throw new RuntimeException('复制备份失败，请检查磁盘空间与访问权限。');
                }
            }
            // Recheck the actual copy, including image references, before it can be opened by the site.
            $result = self::validate($staging,$manifest);
            foreach (['media','art','blog.sqlite'] as $file) {
                if (!rename($staging.'/'.$file,$path.'/'.$file)) {
                    throw new RuntimeException('恢复文件失败。');
                }
            }
            rmdir($staging);
            return $result;
        } catch (\Throwable $e) {
            // Only remove files we created and checked. Never recurse through an arbitrary directory.
            foreach ([$staging,$path] as $dir) {
                foreach ($manifest['files'] as $file=>$_) {
                    @unlink($dir.'/'.$file);
                }
                foreach (['media','art','sessions',''] as $sub) {
                    @rmdir($dir.'/'.$sub);
                }
            }
            throw $e;
        }
    }

    private static function valid(string $name): bool
    {
        return (bool)preg_match('~^(?:blog\.sqlite|media/[a-f0-9]{32}\.webp|art/[0-9]+\.webp)$~D',$name);
    }

    private static function open(string $path): PDO
    {
        $pdo = new PDO('sqlite:' . $path . '/blog.sqlite',null,null,[
            PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,
            PDO::SQLITE_ATTR_OPEN_FLAGS=>PDO::SQLITE_OPEN_READONLY,
        ]);
        $pdo->exec('PRAGMA trusted_schema=OFF; PRAGMA query_only=ON');
        return $pdo;
    }

    private static function validate(string $path, array $manifest, ?PDO $snapshot = null): array
    {
        foreach ($manifest['files'] as $name=>$digest) {
            $file = $path . '/' . $name;
            if (!is_string($name) || !self::valid($name) || !is_file($file) || is_link($file)
                || is_link(dirname($file)) || hash_file('sha256',$file)!==$digest) {
                throw new RuntimeException('备份校验失败，有文件缺失或内容发生变化。');
            }
        }
        $snapshot ??= self::open($path);
        if ($snapshot->query('PRAGMA integrity_check')->fetchColumn()!=='ok'
            || $snapshot->query('PRAGMA foreign_key_check')->fetch()
            || !$snapshot->query('SELECT 1 FROM site WHERE id=1')->fetchColumn()
            || !$snapshot->query('SELECT 1 FROM admin WHERE id=1')->fetchColumn()) {
            throw new RuntimeException('数据库完整性检查未通过。');
        }
        foreach ($snapshot->query('SELECT path FROM images') as $image) {
            if (!isset($manifest['files'][ltrim($image['path'],'/')])) {
                throw new RuntimeException('备份中缺少图片库引用的图片。请检查文件后重新制作备份。');
            }
        }
        $hasConfig = $snapshot->query("SELECT 1 FROM sqlite_master WHERE type='table' AND name='gemini_config'")->fetchColumn();
        $hasAddresses = $snapshot->query("SELECT 1 FROM sqlite_master WHERE type='table' AND name='daily_addresses'")->fetchColumn();
        return ['count'=>count($manifest['files']),
            'uses_visits_key'=>$hasAddresses && (bool)$snapshot->query('SELECT 1 FROM daily_addresses LIMIT 1')->fetchColumn(),
            'needs_gemini_key'=>$hasConfig && (bool)$snapshot->query("SELECT 1 FROM gemini_config WHERE credential<>''")->fetchColumn(),
            'needs_factor_key'=>(bool)$snapshot->query('SELECT count(*) FROM second_factor')->fetchColumn()];
    }
}
