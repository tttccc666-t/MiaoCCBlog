<?php
declare(strict_types=1);

namespace Miao;

final class Input
{
    public static function text(mixed $value, int $max, string $label, bool $required = false, bool $trim = true): string
    {
        if (!is_string($value) || !mb_check_encoding($value, 'UTF-8') || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $value)) {
            throw new Problem("{$label}的格式不正确。");
        }
        $value = str_replace(["\r\n", "\r"], "\n", $value);
        if ($trim) {
            $value = trim($value);
        }
        if ($required && trim($value) === '') {
            throw new Problem("请填写{$label}。");
        }
        if (mb_strlen($value) > $max) {
            throw new Problem("{$label}不能超过 {$max} 个字符。");
        }
        return $value;
    }

    public static function url(mixed $url, bool $allowMail = false): string
    {
        $url = self::text($url, 1000, '网址', true);
        if ($allowMail && str_starts_with($url, 'mailto:') && filter_var(substr($url, 7), FILTER_VALIDATE_EMAIL)) {
            return $url;
        }
        if (!preg_match('~^(https?://)([^/?#]+)(.*)$~iD', $url, $parts)
            || preg_match('/\s/u', $url) || str_contains($url, '\\') || str_contains($parts[2], '@')) {
            throw new Problem('请填写完整的 http 或 https 网址。');
        }
        $authority = $parts[2];
        if (preg_match('/[^\x00-\x7F]/', $authority) && function_exists('idn_to_ascii')) {
            $host = parse_url($url, PHP_URL_HOST);
            $ascii = $host ? idn_to_ascii($host, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46) : false;
            if ($ascii === false) {
                throw new Problem('域名格式不正确。');
            }
            $authority = $ascii . substr($authority, strlen($host));
        }
        $tail = preg_replace_callback('/[^\x00-\x7F]+/u', static fn($m) => rawurlencode($m[0]), $parts[3]);
        $url = $parts[1] . $authority . $tail;
        if (!filter_var($url, FILTER_VALIDATE_URL) || parse_url($url, PHP_URL_USER) !== null || strlen($url) > 1000) {
            throw new Problem('请填写完整的 http 或 https 网址。');
        }
        return $url;
    }

    public static function page(mixed $number): int
    {
        return max(1, min(1000000, is_scalar($number) ? (int)$number : 1));
    }

    public static function json(mixed $value): string
    {
        return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP);
    }
}
