<?php
declare(strict_types=1);

namespace Miao;

use RuntimeException;

/** Read the bundled manifest without booting Composer or loading any site data. */
final class Distribution
{
    private const MANIFEST = __DIR__.'/../RELEASE.json';

    public static function metadata(): ?array
    {
        if (!file_exists(self::MANIFEST) && !is_link(self::MANIFEST)) {
            return null;
        }
        if (is_link(self::MANIFEST) || !is_file(self::MANIFEST) || filesize(self::MANIFEST)>4194304) {
            throw new RuntimeException('版本清单异常，请核对部署包。');
        }
        $data = json_decode(file_get_contents(self::MANIFEST),true,8,JSON_THROW_ON_ERROR);
        if (!is_array($data) || ($data['format'] ?? 0)!==1
            || !is_string($data['commit'] ?? null) || !preg_match('/^[a-f0-9]{40}$/D',$data['commit'])
            || !is_string($data['version'] ?? null) || !preg_match('/^v[0-9]{8}-[a-f0-9]{8}$/D',$data['version'])
            || !str_ends_with($data['version'],'-'.substr($data['commit'],0,8))
            || !is_array($data['files'] ?? null)) {
            throw new RuntimeException('版本清单格式不正确。');
        }
        return $data;
    }

    public static function version(): string
    {
        $meta = self::metadata();
        return $meta ? 'MiaoCCBlog '.$meta['version'].' · '.$meta['commit'] : 'MiaoCCBlog · 没有版本清单（源码安装或早期版本）';
    }

    public static function verify(): int
    {
        $root = dirname(__DIR__);
        $list = self::metadata()['files'] ?? [];
        foreach (['bin/blog','LICENSE','public/index.php','vendor/autoload.php',
                  'public/build/.vite/manifest.json','public/build/.vite/notices.txt'] as $file) {
            if (!isset($list[$file])) {
                throw new RuntimeException('未找到完整版本清单。请使用含 RELEASE.json 的免构建部署包。');
            }
        }
        $issues = [];
        foreach ($list as $name=>$expected) {
            if (!is_string($name) || !is_string($expected) || !preg_match('/^[a-f0-9]{64}$/D',$expected)
                || !preg_match('~^(?:(?:app|bin|database|deploy|docs|public|resources|templates|tests|vendor)/[^\\\\]+'
                    .'|\\.gitignore|\\.editorconfig|LICENSE|README\\.md|INSTALL\\.md|THIRD_PARTY_NOTICES\\.md'
                    .'|composer\\.(?:json|lock)|package(?:-lock)?\\.json|tsconfig\\.json|vite\\.config\\.js)$~D',$name)
                || preg_match('~(?:^|/)\\.{0,2}(?:/|$)|[\\x00-\\x1f\\x7f]~',$name)) {
                throw new RuntimeException('版本清单包含异常记录。');
            }
            $file = $root.DIRECTORY_SEPARATOR.str_replace('/',DIRECTORY_SEPARATOR,$name);
            if (is_link($file) || realpath($file)!==$file || !is_file($file)
                || !is_readable($file) || hash_file('sha256',$file)!==$expected) {
                $issues[] = $name;
            }
        }
        if ($issues) {
            throw new RuntimeException('有 '.count($issues).' 个文件缺失或已变更，包括 '
                .implode('、',array_slice($issues,0,8)).'。请核对下载包和本地改动。');
        }
        return count($list);
    }
}
