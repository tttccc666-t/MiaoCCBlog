<?php
declare(strict_types=1);

namespace Miao;

use PDO;
use Throwable;

/** CLI-only diagnostics. Do not print credentials, environment values, or database contents. */
final class Doctor
{
    private int $failures = 0;

    private function check(bool $ready,string $what,string $fix): void
    {
        if ($ready) {
            echo "[通过] $what\n";
        } else {
            $this->failures++;
            echo "[异常] $what · $fix\n";
        }
    }

    public function run(): bool
    {
        $root = dirname(__DIR__);
        $this->check(PHP_VERSION_ID>=80100 && PHP_VERSION_ID<90000,'PHP '.PHP_VERSION,'请使用 PHP 8.1 及以上的 8.x 版本');
        $required = ['pdo_sqlite','dom','xmlwriter','mbstring','sodium','gd'];
        $missing = array_filter($required,static fn($name)=>!extension_loaded($name));
        $this->check(!$missing,'PHP 必需扩展','请安装 '.implode('、',$missing));
        $webp = function_exists('imagewebp') && function_exists('imagecreatefromwebp');
        $this->check($webp,'GD 读写 WebP','请启用 GD 的 WebP 支持');
        foreach (['curl'=>'Gemini 与可选插画缓存','zip'=>'专栏电子书','intl'=>'中文域名转换'] as $ext=>$feature) {
            if (!extension_loaded($ext)) {
                echo "[可选] $feature · 可安装 $ext 扩展\n";
            }
        }
        $this->check(is_readable($root.'/vendor/autoload.php') && is_readable($root.'/vendor/league/commonmark/src/MarkdownConverter.php')
            && is_dir($root.'/vendor/spomky-labs/otphp'),'Composer 依赖','请执行 composer install');
        $this->check($this->assets($root.'/public/build'),'前端入口、资源和许可文件','请执行 npm ci 和 npm run build');
        $dir = Database::directory();
        $file = $dir.'/blog.sqlite';
        if (is_dir($dir)) {
            $this->check(Database::outsidePublic($dir),'数据目录位置','请将 MIAO_STORAGE 设在 public 之外');
        }
        if (!is_file($file)) {
            $this->check(is_writable(is_dir($dir)?$dir:dirname($dir)),'数据目录可创建或可写','请检查 PHP 用户对数据目录的权限');
            echo "[提示] 未找到数据库。新站使用 php bin/blog init <URL> --blank，已有站点请先核对 MIAO_STORAGE。\n";
        } else {
            $this->check(is_writable($dir)&&is_writable($file)&&is_writable($dir.'/media')&&is_writable($dir.'/sessions'),
                '数据库、图片和会话目录可写','请检查当前用户、数据目录与文件权限');
        }
        if (extension_loaded('pdo_sqlite')) {
            try {
                $sqlite = new PDO('sqlite::memory:');
                $this->check($sqlite->query("SELECT json_valid('[]')")->fetchColumn()===1,'SQLite JSON 支持','请启用 SQLite JSON');
                if (is_file($file) && Database::outsidePublic($dir)) {
                    $this->database($file,$root);
                }
            } catch (Throwable) {
                $this->check(false,'SQLite 读取','请检查 SQLite JSON 支持、数据库文件和访问权限');
            }
        }
        echo $this->failures ? "自检发现 {$this->failures} 项异常。\n" : "自检通过。请确保 PHP-FPM 也使用相同的扩展与访问权限。\n";
        return !$this->failures;
    }

    private function database(string $file,string $root): void
    {
        $db = new PDO('sqlite:'.$file,null,null,[PDO::SQLITE_ATTR_OPEN_FLAGS=>PDO::SQLITE_OPEN_READONLY]);
        $db->exec('PRAGMA busy_timeout=3000; PRAGMA query_only=ON');
        $valid = $db->query('PRAGMA quick_check(1)')->fetchColumn()==='ok'
            && $db->query('PRAGMA foreign_key_check')->fetch()===false;
        $this->check($valid,'SQLite 完整性与外键','请检查备份和数据库');
        preg_match_all('/CREATE (?:UNIQUE )?(?:TABLE|VIEW|INDEX) IF NOT EXISTS (\w+)/i',
            file_get_contents($root.'/database/schema.sql'),$objects);
        $found = $db->query('SELECT name FROM sqlite_master')->fetchAll(PDO::FETCH_COLUMN);
        $this->check(!array_diff($objects[1],$found),'数据库结构','请先备份，再执行 php bin/blog migrate');
        if (in_array('site',$found,true) && in_array('admin',$found,true)) {
            $this->check((bool)$db->query('SELECT 1 FROM site JOIN admin ON site.id=admin.id WHERE site.id=1')->fetchColumn(),
                '站点已初始化','请核对数据库，空站需执行 php bin/blog init');
        }
    }

    private function assets(string $dir): bool
    {
        $path = $dir.'/.vite/manifest.json';
        if (!is_readable($path)) {
            return false;
        }
        $assets = json_decode(file_get_contents($path),true);
        $files = ['icons.svg','.vite/notices.txt'];
        if (!isset($assets['resources/site.ts'],$assets['resources/studio.ts'],$assets['resources/theme.ts'])) {
            return false;
        }
        foreach ($assets as $asset) {
            if (!is_string($asset['file'] ?? null) || !is_array($asset['css'] ?? []) || !is_array($asset['assets'] ?? [])) {
                return false;
            }
            $files = [...$files,$asset['file'],...($asset['css'] ?? []),...($asset['assets'] ?? [])];
        }
        foreach ($files as $file) {
            if (!is_string($file) || str_contains($file,'..') || !is_readable($dir.'/'.$file) || !filesize($dir.'/'.$file)) {
                return false;
            }
        }
        return true;
    }
}
