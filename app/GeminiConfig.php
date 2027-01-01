<?php
declare(strict_types=1);

namespace Miao;

/** Private to the management API. Never merge this record into site settings or content exports. */
final class GeminiConfig
{
    public const DEFAULT_MODEL = 'gemini-3.1-flash-lite';
    private const EMPTY = [
        'revision'=>0, 'model'=>self::DEFAULT_MODEL, 'voice'=>'',
        'daily_limit'=>50, 'paused'=>0, 'credential'=>'',
    ];

    public function __construct(private readonly Database $db) {}

    private function read(): array
    {
        return $this->db->row('SELECT * FROM gemini_config WHERE id=1') ?? self::EMPTY;
    }

    private function encryptionKey(bool $create): string
    {
        $file = $this->db->dir . '/gemini.key';
        if ($create && !is_file($file)) {
            // Writers serialize via BEGIN IMMEDIATE. Never overwrite an existing key.
            $handle = @fopen($file, 'xb');
            if (!$handle) {
                throw new Problem('无法创建密钥文件，请检查站点数据目录权限。', 503);
            }
            try {
                if (!chmod($file, 0600) ||
                    fwrite($handle, random_bytes(SODIUM_CRYPTO_SECRETBOX_KEYBYTES)) !== SODIUM_CRYPTO_SECRETBOX_KEYBYTES) {
                    throw new Problem('无法写入密钥文件，请检查磁盘空间和目录权限。', 503);
                }
            } finally {
                fclose($handle);
            }
        }
        $key = !is_link($file) && is_file($file) ? @file_get_contents($file) : false;
        if ($key === false || strlen($key) !== SODIUM_CRYPTO_SECRETBOX_KEYBYTES) {
            throw new Problem('本机缺少有效的解密文件，请恢复 gemini.key 或重新配置密钥。', 503);
        }
        return $key;
    }

    private function seal(string $value): string
    {
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        return base64_encode($nonce . sodium_crypto_secretbox($value, $nonce, $this->encryptionKey(true)));
    }

    private function unlock(string $credential): string
    {
        if ($credential === '') {
            throw new Problem('请先在「Gemini 设置」填写 API 密钥。', 409);
        }
        $data = base64_decode($credential, true);
        $size = SODIUM_CRYPTO_SECRETBOX_NONCEBYTES;
        if ($data !== false && strlen($data) > $size + SODIUM_CRYPTO_SECRETBOX_MACBYTES) {
            $plain = sodium_crypto_secretbox_open(substr($data,$size), substr($data,0,$size), $this->encryptionKey(false));
            if ($plain !== false) {
                return self::key($plain);
            }
        }
        throw new Problem('已保存的密钥无法解密，请重新填写。', 503);
    }

    public static function model(mixed $value): string
    {
        if (!is_string($value) || !preg_match('~^(?:models/)?(gemini-[a-z0-9][a-z0-9._-]{0,90})$~D', trim($value), $matches)) {
            throw new Problem('请填写以 gemini- 开头的模型 ID。');
        }
        return $matches[1];
    }

    private static function key(mixed $value): string
    {
        if (!is_string($value) || !preg_match('/^[A-Za-z0-9._~-]{16,512}$/D', trim($value))) {
            throw new Problem('密钥格式有误，请从 Google AI Studio 复制完整密钥。');
        }
        return trim($value);
    }

    private static function today(): string
    {
        return gmdate('Y-m-d', time()+28800);
    }

    public function usage(): array
    {
        return $this->db->row('SELECT calls,completed,tokens FROM gemini_usage WHERE day=?',[self::today()])
            ?? ['calls'=>0,'completed'=>0,'tokens'=>0];
    }

    public function status(): array
    {
        $row = $this->read();
        $configured = $row['credential'] !== '';
        $problem = '';
        if ($configured) {
            try {
                $this->unlock($row['credential']);
            } catch (Problem $e) {
                $problem = $e->getMessage();
            }
        }
        return [
            'revision'=>$row['revision'], 'configured'=>$configured, 'problem'=>$problem,
            'model'=>$row['model'], 'voice'=>$row['voice'], 'dailyLimit'=>$row['daily_limit'],
            'paused'=>(bool)$row['paused'], 'usage'=>$this->usage(),
        ];
    }

    private function version(array $data): array
    {
        $row = $this->read();
        if (($data['revision'] ?? null) !== $row['revision']) {
            throw new Problem('Gemini 设置已在别处更新，请重新加载后再试。',409);
        }
        return $row;
    }

    public function save(array $data): array
    {
        $this->db->write(function () use ($data) {
            $row = $this->version($data);
            if (($data['remove'] ?? false) === true) {
                $this->db->run("UPDATE gemini_config SET credential='',revision=revision+1 WHERE id=1");
                return;
            }
            $model = self::model($data['model'] ?? null);
            $voice = Input::text($data['voice'] ?? '',1200,'写作偏好');
            $limit = $data['dailyLimit'] ?? null;
            if (!is_int($limit) || $limit < 1 || $limit > 1000 || !is_bool($data['paused'] ?? null)) {
                throw new Problem('请检查开关和每日调用上限，次数应为 1 到 1000 的整数。');
            }
            $credential = $row['credential'];
            if (($data['key'] ?? '') !== '') {
                $credential = $this->seal(self::key($data['key']));
            }
            if ($credential === '') {
                throw new Problem('请先填写 Google AI Studio 的 API 密钥。');
            }
            $this->db->run('INSERT INTO gemini_config (id,revision,model,voice,daily_limit,paused,credential)
                VALUES(1,?,?,?,?,?,?) ON CONFLICT(id) DO UPDATE SET revision=excluded.revision,model=excluded.model,
                voice=excluded.voice,daily_limit=excluded.daily_limit,paused=excluded.paused,credential=excluded.credential',
                [$row['revision']+1,$model,$voice,$limit,(int)$data['paused'],$credential]);
        });
        return $this->status();
    }

    /** Only tests and model discovery can use a key that has not yet been saved. */
    public function connection(array $data, bool $test = false): array
    {
        $row = $this->version($data);
        if (!$test && $row['paused']) {
            throw new Problem('Gemini 已暂停，请先在设置中恢复协作。',409);
        }
        $key = $test && ($data['key'] ?? '') !== '' ? self::key($data['key']) : $this->unlock($row['credential']);
        return [
            'key'=>$key, 'revision'=>$row['revision'], 'voice'=>$row['voice'],
            'model'=>$test && isset($data['model']) ? self::model($data['model']) : $row['model'],
        ];
    }

    /** Reserve before I/O, so concurrent tabs cannot overspend the local request budget. */
    public function reserve(int $revision): string
    {
        $day = self::today();
        $this->db->write(function () use ($day,$revision) {
            $row = $this->version(['revision'=>$revision]);
            $this->db->run('INSERT INTO gemini_usage(day,calls) VALUES(?,1)
                ON CONFLICT(day) DO UPDATE SET calls=calls+1',[$day]);
            if ((int)$this->db->value('SELECT calls FROM gemini_usage WHERE day=?',[$day]) > $row['daily_limit']) {
                throw new Problem('已达到本站每日调用上限。北京时间零点重置，可在 Gemini 设置中调整。',429);
            }
            $this->db->run('DELETE FROM gemini_usage WHERE day<?',[gmdate('Y-m-d',time()+28800-30*86400)]);
        });
        return $day;
    }

    public function complete(string $day, int $tokens): void
    {
        $this->db->run('UPDATE gemini_usage SET completed=completed+1,tokens=tokens+? WHERE day=?',[$tokens,$day]);
    }
}
