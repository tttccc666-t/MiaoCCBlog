<?php
declare(strict_types=1);

namespace Miao;

/** Stable selections from MIKUPARA. Keep the original bytes and link to each artist. */
final class Art
{
    public const WORKS = [
        'day' => ['116754015', 'にゃん', '奏音', 'vertical', '日间首页'],
        'night' => ['102066162', 'ネオン', '空豆ぴくと', 'vertical', '夜间首页'],
        'rest' => ['127521407', 'みくにゃん', 'Meloha', 'horizontal', '空白页与首页短说说'],
        'avatar' => ['146010626', '野良猫が来た！', 'りょくちゃゆ', 'vertical', '站点图标'],
    ];

    private static function artwork(string $key): string
    {
        return '/art/' . self::WORKS[$key][0] . '.webp';
    }

    public static function cached(string $key): bool
    {
        return is_file(Database::directory() . self::artwork($key));
    }

    public static function path(string $key): string
    {
        return self::cached($key) ? self::artwork($key) : '/art/signal-' . $key . '.svg';
    }

    public static function source(string $key): string
    {
        [$id,,, $orientation] = self::WORKS[$key];
        $thumb = $key === 'avatar' ? '_thumb' : '';
        return "https://www.mikupara.com/{$orientation}_pics/{$id}_p0{$thumb}.webp";
    }

    public static function link(string $key): string
    {
        return 'https://www.pixiv.net/artworks/' . self::WORKS[$key][0];
    }

    /** Run manually during deployment. The cache is local to the installation, outside Git. */
    public static function cache(Database $db): void
    {
        if (!extension_loaded('curl')) {
            throw new \RuntimeException('缓存主题插画需要 PHP cURL 扩展。');
        }
        if (!is_dir($db->dir . '/art')) {
            mkdir($db->dir . '/art', 0700);
        }
        foreach (self::WORKS as $key => [$id]) {
            $request = curl_init(self::source($key));
            curl_setopt_array($request, [
                CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 6, CURLOPT_TIMEOUT => 20,
                CURLOPT_MAXFILESIZE => 4 * 1024 * 1024, CURLOPT_FAILONERROR => true,
            ]);
            $data = curl_exec($request);
            if (!$data || curl_getinfo($request, CURLINFO_RESPONSE_CODE) !== 200 ||
                (@getimagesizefromstring($data)[2] ?? null) !== IMAGETYPE_WEBP) {
                throw new \RuntimeException("无法缓存作品 #$id");
            }
            $dest = $db->dir . self::artwork($key);
            if (file_put_contents("$dest.part", $data, LOCK_EX) !== strlen($data) || !rename("$dest.part", $dest)) {
                throw new \RuntimeException("无法写入作品 #$id");
            }
            echo self::artwork($key) . ' ' . strlen($data) . " B\n";
        }
    }

    public static function serve(Database $db, string $path): never
    {
        foreach (self::WORKS as $key => $_) {
            $asset = self::artwork($key);
            $fallback = '/art/signal-' . $key . '.svg';
            if ($path !== $asset && $path !== $fallback) {
                continue;
            }
            $file = $db->dir . $asset;
            if ($path === $fallback || !is_file($file)) {
                header('Content-Type: image/svg+xml; charset=utf-8');
                header('Cache-Control: public, max-age=3600');
                require dirname(__DIR__).'/templates/signal.php';
                exit;
            }
            header('Content-Type: image/webp');
            header('X-Robots-Tag: noindex');
            header('Content-Length: ' . filesize($file));
            header('Cache-Control: public, max-age=86400, stale-while-revalidate=604800');
            readfile($file);
            exit;
        }
        http_response_code(404);
        exit;
    }
}
