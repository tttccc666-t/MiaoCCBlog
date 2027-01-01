<?php
declare(strict_types=1);

namespace Miao;

final class Http
{
    public static function headers(bool $private = false): void
    {
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: DENY');
        header('Referrer-Policy: ' . ($private ? 'no-referrer' : 'strict-origin-when-cross-origin'));
        header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
        header("Content-Security-Policy: default-src 'self'; base-uri 'none'; frame-ancestors 'none'; object-src 'none'; form-action 'self'; script-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' https: data:; font-src 'self'; connect-src 'self' https://filetrans.dev/api/share/preview https://filetrans.fsgmc.dev/api/share/preview");
        if ($private) {
            header('X-Robots-Tag: noindex, nofollow, noarchive');
        }
        header('Cache-Control: ' . ($private ? 'private, no-store, no-transform' : 'no-cache, must-revalidate, no-transform'));
    }

    public static function body(Site $site, bool $upload = false): array
    {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            throw new Problem('请求方式无效。', 405);
        }
        if (($_SERVER['HTTP_X_MIAO_REQUEST'] ?? '') !== '1'
            || (isset($_SERVER['HTTP_ORIGIN']) && $_SERVER['HTTP_ORIGIN'] !== $site->base)
            || !in_array($_SERVER['HTTP_SEC_FETCH_SITE'] ?? 'same-origin', ['same-origin','none'], true)) {
            throw new Problem('请从本站页面提交。', 403);
        }
        if ($upload) {
            return [];
        }
        if (strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '')[0])) !== 'application/json') {
            throw new Problem('请使用 JSON 格式。', 415);
        }
        $raw = file_get_contents('php://input', false, null, 0, 1048577);
        if (strlen($raw) > 1048576) {
            throw new Problem('提交内容过长。', 413);
        }
        $data = json_decode($raw, true, 32);
        if (!is_array($data)) {
            throw new Problem('无法读取请求内容。', 400);
        }
        return $data;
    }

    public static function json(mixed $data, int $status = 200): never
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: private, no-store, no-transform');
        echo Input::json($data);
        exit;
    }

    public static function query(string $key, int $max = 80): string
    {
        $value = $_GET[$key] ?? '';
        if (!is_string($value) || mb_strlen($value) > $max || !mb_check_encoding($value, 'UTF-8') || str_contains($value, "\0")) {
            throw new Problem('参数无效。', 400);
        }
        return trim($value);
    }
}
