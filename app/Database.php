<?php
declare(strict_types=1);

namespace Miao;

use PDO;
use PDOStatement;
use Throwable;

final class Database
{
    public readonly PDO $pdo;
    public readonly string $dir;

    public static function directory(): string
    {
        return getenv('MIAO_STORAGE') ?: dirname(__DIR__) . '/storage';
    }

    public static function outsidePublic(string $dir): bool
    {
        $actual = realpath($dir);
        $public = realpath(dirname(__DIR__).'/public');
        return $actual!==false && $public!==false && !str_starts_with($actual.DIRECTORY_SEPARATOR,$public.DIRECTORY_SEPARATOR);
    }

    public function __construct(?string $directory = null, bool $install = false)
    {
        $this->dir = $directory ?: self::directory();
        $file = $this->dir . '/blog.sqlite';
        if ($install) {
            foreach (['', '/sessions', '/media'] as $sub) {
                if (!is_dir($this->dir . $sub) && !mkdir($this->dir . $sub, 0700, true)) {
                    throw new \RuntimeException('无法创建数据目录');
                }
            }
        } elseif (!is_file($file)) {
            throw new \RuntimeException('请先通过命令行初始化博客');
        }
        if (!self::outsidePublic($this->dir)) {
            throw new \RuntimeException('请将数据目录设置在 public 之外。');
        }
        $this->pdo = new PDO('sqlite:' . $file, null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $this->pdo->exec('PRAGMA busy_timeout=5000; PRAGMA foreign_keys=ON;');
        if ($install) {
            $this->pdo->exec(file_get_contents(dirname(__DIR__) . '/database/schema.sql'));
        }
    }

    public function run(string $sql, array $params = []): PDOStatement
    {
        $statement = $this->pdo->prepare($sql);
        $statement->execute($params);
        return $statement;
    }

    public function row(string $sql, array $params = []): ?array
    {
        return $this->run($sql, $params)->fetch() ?: null;
    }

    public function rows(string $sql, array $params = []): array
    {
        return $this->run($sql, $params)->fetchAll();
    }

    public function value(string $sql, array $params = []): mixed
    {
        return $this->run($sql, $params)->fetchColumn();
    }

    public function write(callable $work): mixed
    {
        $this->pdo->exec('BEGIN IMMEDIATE');
        try {
            $result = $work();
            $this->pdo->exec('COMMIT');
            return $result;
        } catch (Throwable $e) {
            $this->pdo->exec('ROLLBACK');
            throw $e;
        }
    }

    private function bucket(string $action): string
    {
        // Store a short-lived bucket only, never a visitor address on the comment.
        return hash('sha256', $action . ':' . ($_SERVER['REMOTE_ADDR'] ?? 'local'));
    }

    public function clearLimit(string $action): void
    {
        $this->run('DELETE FROM limits WHERE key=?', [$this->bucket($action)]);
    }

    public function limit(string $action, int $max, int $seconds): void
    {
        $key = $this->bucket($action);
        $now = time();
        $this->run('DELETE FROM limits WHERE expires_at <= ?', [$now]);
        $this->run('INSERT INTO limits(key,expires_at,hits) VALUES(?,?,1)
            ON CONFLICT(key) DO UPDATE SET hits=hits+1', [$key, $now + $seconds]);
        if ($this->value('SELECT hits FROM limits WHERE key=?', [$key]) > $max) {
            throw new Problem('操作太频繁，请稍后再试。', 429);
        }
    }
}
