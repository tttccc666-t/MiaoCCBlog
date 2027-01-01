<?php
declare(strict_types=1);

namespace Miao;

use OTPHP\TOTP;
use Psr\Clock\ClockInterface;

/** Only the administrator can enroll. Nothing about enrollment is public before password verification. */
final class SecondFactor implements ClockInterface
{
    public function __construct(private readonly Database $db) {}

    public function now(): \DateTimeImmutable
    {
        return new \DateTimeImmutable();
    }

    public function status(): array
    {
        return [
            'enabledAt'=>$this->db->value('SELECT enabled_at FROM second_factor WHERE admin_id=1') ?: null,
            'remaining'=>$this->db->value('SELECT count(*) FROM backup_codes'),
        ];
    }

    public function begin(string $username): array
    {
        if ($this->status()['enabledAt']) {
            throw new Problem('两步验证已开启。',409);
        }
        $totp = TOTP::generate($this, 20);
        $totp->setIssuer('MiaoCC');
        $totp->setLabel(preg_replace('/[:%\s]+/u', '-', $username));
        $_SESSION['enrollment'] = ['secret'=>$totp->getSecret(),'expires'=>time()+600];
        return ['uri'=>$totp->getProvisioningUri(), 'secret'=>$totp->getSecret()];
    }

    private function key(bool $create): string
    {
        // A leaked SQLite snapshot alone should never disclose the TOTP seed.
        $path = $this->db->dir . '/factor.key';
        if ($create && !is_file($path)) {
            $file = fopen($path, 'xb');
            if (!$file || !chmod($path, 0600) || fwrite($file, random_bytes(SODIUM_CRYPTO_SECRETBOX_KEYBYTES)) !== SODIUM_CRYPTO_SECRETBOX_KEYBYTES) {
                throw new Problem('无法保存两步验证密钥。',500);
            }
            fclose($file);
        }
        $key = is_file($path) ? file_get_contents($path) : false;
        if (!$key || strlen($key)!==SODIUM_CRYPTO_SECRETBOX_KEYBYTES) {
            throw new Problem('无法读取验证密钥，请使用备用码或联系服务器管理员。',503);
        }
        return $key;
    }

    private function verifyStep(string $secret, string $code, int $after = -1): int
    {
        $totp = TOTP::createFromSecret($secret, $this);
        $period = $totp->getPeriod();
        $current = intdiv(time(), $period);
        foreach ([$current,$current-1,$current+1] as $step) {
            if ($step > $after && $totp->verify($code, $step * $period)) {
                return $step;
            }
        }
        throw new Problem('验证码无效或已经使用，请等待下一组验证码。');
    }

    /** Called in the same write transaction that invalidates earlier sessions. */
    public function enable(string $code): array
    {
        $pending = $_SESSION['enrollment'] ?? [];
        if (($pending['expires'] ?? 0) < time() || $this->status()['enabledAt']) {
            throw new Problem('绑定已过期，请重新开始。');
        }
        $step = $this->verifyStep($pending['secret'],$code);
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $encrypted = $nonce . sodium_crypto_secretbox($pending['secret'], $nonce, $this->key(true));
        $this->db->run('INSERT INTO second_factor(admin_id,secret,last_step,enabled_at) VALUES(1,?,?,?)',
            [base64_encode($encrypted),$step,time()]);
        return $this->newCodes();
    }

    public function newCodes(): array
    {
        $this->db->run('DELETE FROM backup_codes');
        $codes = [];
        for ($i=0; $i<8; $i++) {
            $raw = strtoupper(bin2hex(random_bytes(12)));
            $codes[] = implode('-', str_split($raw, 6));
            $this->db->run('INSERT INTO backup_codes(code_hash,admin_id) VALUES(?,1)', [hash('sha256',$raw)]);
        }
        return $codes;
    }

    public function check(string $code): void
    {
        $record = $this->db->row('SELECT secret,last_step FROM second_factor WHERE admin_id=1');
        if (!$record) {
            throw new Problem('两步验证没有开启。');
        }
        $raw = strtoupper(str_replace(['-',' '], '',$code));
        if (preg_match('/^[A-F0-9]{24}$/D',$raw)) {
            if ($this->db->run('DELETE FROM backup_codes WHERE code_hash=?',[hash('sha256',$raw)])->rowCount()) {
                return;
            }
            throw new Problem('备用码无效或已经使用。');
        }
        if (!preg_match('/^[0-9]{6}$/D',$raw)) {
            throw new Problem('请填写六位动态验证码或一组完整的备用码。');
        }
        $cipher = base64_decode($record['secret'], true);
        $secret = sodium_crypto_secretbox_open(substr($cipher,SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),
            substr($cipher,0,SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),$this->key(false));
        if (!$secret) {
            throw new Problem('无法读取验证密钥，请使用备用码或联系服务器管理员。',503);
        }
        $step = $this->verifyStep($secret, $raw, $record['last_step']);
        if (!$this->db->run('UPDATE second_factor SET last_step=? WHERE admin_id=1 AND last_step<? AND secret=?',
            [$step,$step,$record['secret']])->rowCount()) {
            throw new Problem('验证码已使用，请等待下一组验证码。');
        }
    }
}
