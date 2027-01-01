<?php
declare(strict_types=1);

use Miao\{Art,Database,Http,Media,Problem,Web};

ini_set('display_errors', '0');
ini_set('log_errors', '1');
date_default_timezone_set('Asia/Shanghai');
umask(0077);

$path = rawurldecode(explode('?', $_SERVER['REQUEST_URI'] ?? '/')[0]);
if (PHP_SAPI === 'cli-server' && preg_match('~^/build/(?:assets/)?[a-zA-Z0-9_.-]+\.(?:js|css|woff2|svg|png)$~D', $path)
    && is_file(__DIR__ . $path)) {
    return false;
}

require dirname(__DIR__) . '/vendor/autoload.php';
require dirname(__DIR__) . '/templates/helpers.php';

Http::headers();
ob_start();
try {
    $db = new Database();
    if (str_starts_with($path, '/media/')) {
        Media::serve($db, $path);
    }
    if ($path === '/favicon.ico' || str_starts_with($path, '/art/')) {
        Art::serve($db, $path === '/favicon.ico' ? Art::path('avatar') : $path);
    }
    (new Web($db))->run($path, $_SERVER['REQUEST_METHOD'] ?? 'GET');
    ob_end_flush();
} catch (Throwable $error) {
    ob_end_clean();
    if ($error instanceof Problem) {
        $code = $error->status;
        $message = $error->getMessage();
    } else {
        error_log('[miaocc] ' . $error->getMessage() . ' ' . $error->getFile() . ':' . $error->getLine());
        $code = 500;
        $message = '服务暂时不可用，请稍后重试。';
    }
    if (str_contains($path, '/api/')) {
        Http::json(['error' => $message], $code);
    }
    http_response_code($code);
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><html lang="zh-CN"><meta name="viewport" content="width=device-width,initial-scale=1"><title>请求未完成</title><p>'
        . h($message) . '</p><a href="/">返回首页</a></html>';
}
