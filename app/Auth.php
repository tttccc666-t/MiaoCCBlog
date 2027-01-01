<?php
declare(strict_types=1);

namespace Miao;

final class Auth
{
    private array $account;

    public function __construct(private readonly Database $db, private readonly Site $site)
    {
        $this->account = $db->row('SELECT * FROM admin WHERE id=1');
    }

    public static function password(string $password): string
    {
        if (mb_strlen($password) < 12 || strlen($password) > 72 || trim($password) === '' || str_contains($password, "\0")) {
            throw new Problem('密码需要至少 12 个字符，最多 72 字节。');
        }
        $algorithm = defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_DEFAULT;
        return password_hash($password, $algorithm);
    }

    public function entrance(): string
    {
        return $this->account['entrance'];
    }

    public function start(): void
    {
        session_name('miaosid');
        session_save_path($this->db->dir . '/sessions');
        session_set_cookie_params([
            'path' => $this->entrance(),
            'secure' => str_starts_with($this->site->base, 'https://'),
            'httponly' => true, 'samesite' => 'Strict',
        ]);
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.gc_maxlifetime', '7200');
        session_cache_limiter('');
        session_start();
        if (isset($_SESSION['version'])) {
            if ($_SESSION['version'] !== $this->account['version']
                || $_SESSION['last'] < time() - 7200 || $_SESSION['start'] < time() - 86400) {
                $_SESSION = [];
                session_regenerate_id(true);
            } else {
                $_SESSION['last'] = time();
            }
        }
        $_SESSION['csrf'] ??= bin2hex(random_bytes(24));
    }

    public function state(): array
    {
        $valid = isset($_SESSION['version']);
        return [
            'csrf' => $_SESSION['csrf'],
            'authenticated' => $valid,
            'username' => $valid ? $this->account['username'] : '',
            'mustChange' => $valid && (bool)$this->account['must_change'],
        ];
    }

    public function verifyCsrf(): void
    {
        if (!hash_equals($_SESSION['csrf'], $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '')) {
            throw new Problem('登录状态已更新，请刷新后重试。', 403);
        }
    }

    public function authorize(bool $passwordChange = false): void
    {
        if (empty($_SESSION['version'])) {
            throw new Problem('登录已过期，请重新登录。', 401);
        }
        if (!$passwordChange && $this->account['must_change']) {
            throw new Problem('首次登录请先设置自己的密码。', 403);
        }
    }

    public function bookmark(bool $enable): int
    {
        $this->authorize();
        return (new StudioBookmark($this->db, $this->site))->save($enable, $this->account['version']);
    }

    private function renew(?bool $remember = null): array
    {
        $remember ??= $_SESSION['remember_entry'] ?? null;
        session_regenerate_id(true);
        $_SESSION = [
            'version' => $this->account['version'], 'start' => time(), 'last' => time(),
            'csrf' => bin2hex(random_bytes(24)),
        ];
        if ($this->account['must_change']) {
            $_SESSION['remember_entry'] = $remember;
        } elseif ($remember !== null) {
            $this->bookmark($remember);
        }
        return $this->state();
    }

    public function login(array $data): array
    {
        $this->db->limit('signin', 8, 600);
        $password = $data['password'] ?? '';
        if (!is_string($password) || strlen($password) > 256
            || !password_verify($password, $this->account['password'])
            || $this->account['username'] !== ($data['username'] ?? '')) {
            throw new Problem('用户名或密码错误。', 401);
        }
        $factor = new SecondFactor($this->db);
        if ($factor->status()['enabledAt']) {
            $code = Input::text($data['code'] ?? '', 50, '验证码');
            if ($code === '') {
                return ['needsCode'=>true];
            }
            $factor->check($code);
        }
        $this->db->clearLimit('signin');
        return $this->renew(is_bool($data['remember'] ?? null) ? $data['remember'] : null);
    }

    private function confirmPassword(mixed $password): void
    {
        if (!is_string($password) || strlen($password)>256 || !password_verify($password,$this->account['password'])) {
            throw new Problem('当前密码不正确。');
        }
    }

    public function security(array $data): array
    {
        $this->authorize();
        $this->db->limit('security', 8, 600);
        $action = $data['action'] ?? '';
        $factor = new SecondFactor($this->db);
        if ($action !== 'enable') {
            $this->confirmPassword($data['current'] ?? null);
        }
        if ($action === 'begin') {
            $enrollment = $factor->begin($this->account['username']);
            $this->db->clearLimit('security');
            return $enrollment;
        }
        $code = Input::text($data['code'] ?? '',50,'验证码');
        $remember = (new StudioBookmark($this->db, $this->site))->expiry();
        $codes = $this->db->write(function () use ($action,$factor,$code) {
            if (!$this->db->run('UPDATE admin SET version=version+1 WHERE id=1 AND version=?',
                [$this->account['version']])->rowCount()) {
                throw new Problem('账户已更新，请重新登录。',409);
            }
            if ($action === 'enable') {
                return $factor->enable($code);
            }
            if ($action === 'disable' || $action === 'codes') {
                $factor->check($code);
                if ($action === 'codes') {
                    return $factor->newCodes();
                }
                $this->db->run('DELETE FROM second_factor');
            } elseif ($action !== 'revoke') {
                throw new Problem('操作无效。');
            }
            return [];
        });
        $this->account = $this->db->row('SELECT * FROM admin WHERE id=1');
        $this->db->clearLimit('security');
        return $this->renew($remember === null ? null : $remember > 0) + [
            'codes'=>$codes, 'security'=>$factor->status(),
            'bookmark'=>(new StudioBookmark($this->db, $this->site))->expiry(),
        ];
    }

    public function change(array $data): array
    {
        $this->authorize(true);
        $this->db->limit('change', 8, 600);
        $current = $data['current'] ?? '';
        $this->confirmPassword($current);
        $username = Input::text($data['username'] ?? '', 40, '用户名', true);
        $password = $data['password'] ?? '';
        if (!is_string($password) || hash_equals($current, $password)) {
            throw new Problem('新密码必须与当前密码不同。');
        }
        $hash = self::password($password);
        $factor = new SecondFactor($this->db);
        if (!$this->account['must_change'] && $factor->status()['enabledAt']) {
            $factor->check(Input::text($data['code'] ?? '',50,'验证码'));
        }
        $remember = (new StudioBookmark($this->db, $this->site))->expiry();
        $changed = $this->db->run('UPDATE admin SET username=?, password=?, must_change=0, version=version+1
            WHERE id=1 AND version=?', [$username, $hash, $this->account['version']]);
        if (!$changed->rowCount()) {
            throw new Problem('账户已更新，请重新登录。', 409);
        }
        $this->account = $this->db->row('SELECT * FROM admin WHERE id=1');
        $this->db->clearLimit('change');
        return $this->renew($_SESSION['remember_entry'] ?? ($remember === null ? null : $remember > 0));
    }

    public function logout(): array
    {
        $_SESSION = [];
        session_regenerate_id(true);
        $_SESSION['csrf'] = bin2hex(random_bytes(24));
        return $this->state();
    }
}
