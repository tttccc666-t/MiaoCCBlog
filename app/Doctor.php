<?php
declare(strict_types=1);

namespace Miao;

use PDO;
use Throwable;

/** Local diagnostics shared by the CLI and authenticated dashboard. No secrets or filesystem paths. */
final class Doctor
{
    private array $items = [];

    private function add(string $state, string $label, string $hint = ''): void
    {
        $this->items[] = compact('state','label','hint');
    }

    private function check(bool $ready,string $what,string $fix): void
    {
        $this->add($ready ? 'ok' : 'error',$what,$ready ? '' : $fix);
    }

    public function run(): bool
    {
        $report = $this->report();
        $names = ['ok'=>'通过','error'=>'异常','optional'=>'可选','info'=>'提示'];
        foreach ($report['items'] as $item) {
            echo '['.$names[$item['state']].'] '.$item['label'].($item['hint']!==''?' · '.$item['hint']:'')."\n";
        }
        $failed = $report['failed'];
        echo $failed ? "自检发现 {$failed} 项异常。\n" : "自检通过。请确保 PHP-FPM 也使用相同的扩展与访问权限。\n";
        return $failed===0;
    }

    public function report(bool $verifyRelease = false): array
    {
        $this->items = [];
        $version = $commit = null;
        if ($verifyRelease) {
            try {
                $meta = Distribution::metadata();
                if ($meta) {
                    $version = $meta['version'];
                    $commit = $meta['commit'];
                    $count = Distribution::verify();
                    $this->add('ok',"部署清单中的 {$count} 个文件均匹配");
                } else {
                    $this->add('info','没有版本清单','源码安装或早期版本，跳过逐文件校验');
                }
            } catch (Throwable) {
                $this->add('error','部署包校验未通过','在项目目录执行 php bin/blog verify 核对文件和本地改动');
            }
        }
        $root = dirname(__DIR__);
        $this->check(PHP_VERSION_ID>=80100 && PHP_VERSION_ID<90000,'PHP '.PHP_VERSION,'请使用 PHP 8.1 及以上的 8.x 版本');
        $required = ['pdo_sqlite','dom','xmlwriter','mbstring','sodium','gd'];
        $missing = array_filter($required,static fn($name)=>!extension_loaded($name));
        $this->check(!$missing,'PHP 必需扩展','请安装 '.implode('、',$missing));
        $webp = function_exists('imagewebp') && function_exists('imagecreatefromwebp');
        $this->check($webp,'GD 读写 WebP','请启用 GD 的 WebP 支持');
        foreach (['curl'=>'Gemini 与可选插画缓存','zip'=>'专栏电子书','intl'=>'中文域名转换'] as $ext=>$feature) {
            if (!extension_loaded($ext)) {
                $this->add('optional',$feature,"可安装 $ext 扩展");
            }
        }
        if (extension_loaded('zip') && !function_exists('imagejpeg')) {
            $this->add('optional','电子书插图','可启用 GD 的 JPEG 支持');
        }
        $this->check(is_readable($root.'/vendor/autoload.php') && is_readable($root.'/vendor/league/commonmark/src/MarkdownConverter.php')
            && is_readable($root.'/vendor/maxmind-db/reader/src/MaxMind/Db/Reader.php')
            && is_dir($root.'/vendor/spomky-labs/otphp'),'Composer 依赖','请执行 composer install');
        $this->check($this->assets($root.'/public/build'),'前端入口、资源和许可文件','请核对部署包内的 public/build，或执行 npm ci 和 npm run build');
        $dir = Database::directory();
        $file = $dir.'/blog.sqlite';
        if (is_dir($dir)) {
            $this->check(Database::outsidePublic($dir),'数据目录位置','请将 MIAO_STORAGE 设在 public 之外');
        }
        if (!is_file($file)) {
            $this->check(is_writable(is_dir($dir)?$dir:dirname($dir)),'数据目录可创建或可写','请检查 PHP 用户对数据目录的权限');
            $this->add('info','未找到数据库。新站使用 php bin/blog init <URL> --blank，已有站点请先核对 MIAO_STORAGE。');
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
        $failed = count(array_filter($this->items,static fn($item)=>$item['state']==='error'));
        return compact('version','commit','failed') + ['items'=>$this->items,'checked_at'=>time()];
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
            $config = json_decode((string)$db->query('SELECT config FROM site WHERE id=1')->fetchColumn(),true);
            if (!empty($config['analytics']) && !empty($config['audience'])) {
                $key = dirname($file).'/visits.key';
                if (is_file($key) || is_link($key)) {
                    $this->check(!is_link($key) && is_readable($key) && filesize($key)===32,
                        '访问去重密钥','请核对访问统计密钥与读取权限，避免更换原有密钥');
                } elseif (in_array('daily_addresses',$found,true) && $db->query('SELECT 1 FROM daily_addresses LIMIT 1')->fetchColumn()) {
                    $this->add('optional','未找到原访问去重密钥','如需延续跨日去重，请恢复 visits.key');
                }
                $geo = GeoDatabase::inspect(dirname($file));
                if ($geo['version']) {
                    $this->add('ok','本地属地库 DB-IP City Lite '.$geo['version']);
                } else {
                    $this->add('optional','本地属地库不可用','可在访问分析中手动更新，独立 IP 仍会统计');
                }
            }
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
