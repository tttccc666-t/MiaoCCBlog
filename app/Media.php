<?php
declare(strict_types=1);

namespace Miao;

final class Media
{

    public static function validate(Database $db, mixed $path): string
    {
        if (is_string($path) && ($path === ''
            || (preg_match('~^/media/[a-f0-9]{32}\.webp$~D', $path) && is_file($db->dir . $path)))) {
            return $path;
        }
        throw new Problem('图片不存在，请重新上传。');
    }

    public static function upload(Database $db): array
    {
        $file = $_FILES['image'] ?? null;
        if (!is_array($file) || !is_string($file['tmp_name'] ?? null) || ($file['error'] ?? null) !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])
            || $file['size'] > 8 * 1024 * 1024) {
            throw new Problem('请选择不超过 8 MB 的图片。');
        }
        $info = @getimagesize($file['tmp_name']);
        if (!$info || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)
            || $info[0] < 1 || $info[1] < 1 || $info[0] * $info[1] > 15000000
            || max($info[0],$info[1]) > 10000) {
            throw new Problem('仅接受 1500 万像素以内的 JPG、PNG 和 WebP 图片。');
        }
        $source = @imagecreatefromstring(file_get_contents($file['tmp_name']));
        if (!$source) {
            throw new Problem('图片无法解码，请更换文件。');
        }
        $ratio = min(1, 2400 / max($info[0], $info[1]));
        $w = max(1, (int)round($info[0] * $ratio));
        $h = max(1, (int)round($info[1] * $ratio));
        $resized = imagecreatetruecolor($w, $h);
        imagealphablending($resized, false);
        imagesavealpha($resized, true);
        imagecopyresampled($resized, $source, 0, 0, 0, 0, $w, $h, $info[0], $info[1]);
        $path = '/media/' . bin2hex(random_bytes(16)) . '.webp';
        if (!imagewebp($resized, $db->dir . $path, 87) || !filesize($db->dir . $path)) {
            throw new Problem('图片保存失败。', 500);
        }
        return ['url' => $path] + (new Library($db))->register($path, $file['name'] ?? '图片', $w, $h);
    }

    public static function serve(Database $db, string $path): never
    {
        $file = $db->dir . $path;
        if (!preg_match('~^/media/[a-f0-9]{32}\.webp$~D', $path) || !is_file($file)) {
            http_response_code(404);
            exit;
        }
        header('Content-Type: image/webp');
        header('Content-Length: ' . filesize($file));
        header('Cache-Control: public, max-age=31536000, immutable');
        readfile($file);
        exit;
    }
}
