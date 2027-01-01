<?php
declare(strict_types=1);

namespace Miao;

/**
 * A revocable, device-local shortcut to a private address.
 * Never used to authenticate a visitor or issue a session.
 */
final class StudioBookmark
{
    private const LIFETIME = 90 * 86400;
    private readonly string $name;
    private readonly bool $secure;

    public function __construct(private readonly Database $db, Site $site)
    {
        $this->secure = str_starts_with($site->base, 'https://');
        $this->name = ($this->secure ? '__Host-' : '') . 'miao-desk';
    }

    private function digest(): ?string
    {
        $value = $_COOKIE[$this->name] ?? null;
        return is_string($value) && preg_match('/^[a-f0-9]{48}$/D', $value) ? hash('sha256', $value) : null;
    }

    public function destination(): ?string
    {
        $digest = $this->digest();
        if (!$digest) {
            return null;
        }
        $path = $this->db->value('SELECT a.entrance FROM studio_bookmarks b JOIN admin a
            ON a.id=1 AND a.version=b.version WHERE b.digest=? AND b.expires_at>?', [$digest, time()]);
        return $path === false ? null : $path;
    }

    /** Null means a browser without a saved preference, zero means explicitly disabled. */
    public function expiry(): ?int
    {
        if (($_COOKIE[$this->name] ?? null) === 'off') {
            return 0;
        }
        $digest = $this->digest();
        if (!$digest) {
            return null;
        }
        return (int)$this->db->value('SELECT b.expires_at FROM studio_bookmarks b JOIN admin a
            ON a.id=1 AND a.version=b.version WHERE b.digest=? AND b.expires_at>?', [$digest, time()]);
    }

    public function save(bool $enabled, int $version): int
    {
        $token = $enabled ? bin2hex(random_bytes(24)) : 'off';
        $expires = time() + self::LIFETIME;
        $this->db->write(function () use ($version, $token, $expires, $enabled) {
            if ($this->db->value('SELECT version FROM admin WHERE id=1') !== $version) {
                throw new Problem('账户已更新，请重新登录。', 409);
            }
            $this->db->run('DELETE FROM studio_bookmarks WHERE digest=? OR expires_at<=? OR version<>?',
                [$this->digest(), time(), $version]);
            if ($enabled) {
                $this->db->run('INSERT INTO studio_bookmarks VALUES(?,?,?)', [hash('sha256', $token), $version, $expires]);
                $this->db->run('DELETE FROM studio_bookmarks WHERE rowid IN
                    (SELECT rowid FROM studio_bookmarks ORDER BY expires_at DESC,rowid DESC LIMIT -1 OFFSET 30)');
            }
        });
        setcookie($this->name, $token, [
            'expires'=>$expires, 'path'=>'/', 'secure'=>$this->secure,
            'httponly'=>true, 'samesite'=>'Strict',
        ]);
        $_COOKIE[$this->name] = $token;
        return $enabled ? $expires : 0;
    }
}
