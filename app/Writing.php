<?php
declare(strict_types=1);

namespace Miao;

/** Saved revisions and private editing sessions are deliberately separate from published_posts. */
final class Writing
{
    private const FIELDS = ['title','body','category','tags','summary','slug','cover','comments_enabled','pinned','published_at'];

    public function __construct(private readonly Database $db) {}

    public function remember(array $old): void
    {
        $this->db->run('INSERT INTO post_versions(post_id,revision,title,saved_at,snapshot) VALUES(?,?,?,?,?)',
            [$old['id'], $old['revision'], $old['title'], $old['updated_at'], Input::json($old)]);
        $this->db->run('DELETE FROM post_versions WHERE post_id=? AND revision NOT IN
            (SELECT revision FROM post_versions WHERE post_id=? ORDER BY revision DESC LIMIT 30)', [$old['id'],$old['id']]);
    }

    public function versions(int $post): array
    {
        return $this->db->rows('SELECT revision,title,saved_at FROM post_versions WHERE post_id=? ORDER BY revision DESC', [$post]);
    }

    public function snapshot(int $post, int $revision): array
    {
        $encoded = $this->db->value('SELECT snapshot FROM post_versions WHERE post_id=? AND revision=?', [$post,$revision]);
        if (!$encoded) {
            throw new Problem('这个版本已不存在。', 404);
        }
        return json_decode($encoded, true, 32, JSON_THROW_ON_ERROR);
    }

    private function token(mixed $value): string
    {
        if (!is_string($value) || !preg_match('/^[a-f0-9]{32}$/D', $value)) {
            throw new Problem('无效的写作会话。');
        }
        return $value;
    }

    public function autosave(array $data): array
    {
        $token = $this->token($data['token'] ?? '');
        $id = (int)($data['id'] ?? 0) ?: null;
        $snapshot = array_intersect_key($data, array_flip([...self::FIELDS, 'revision']));
        if (isset($data['seriesChange'])) {
            $snapshot['seriesChange'] = Series::change($data['seriesChange']);
        }
        foreach (['title'=>150,'body'=>150000,'summary'=>300,'category'=>32,'slug'=>100] as $field => $max) {
            Input::text($snapshot[$field] ?? '', $max, '暂存内容');
        }
        Media::validate($this->db, $snapshot['cover'] ?? '');
        if (!is_array($snapshot['tags'] ?? []) || count($snapshot['tags'] ?? []) > 60) {
            throw new Problem('暂存内容的标签过多。');
        }
        foreach ($snapshot['tags'] ?? [] as $tag) {
            Input::text($tag, 450, '暂存标签');
        }
        $encoded = Input::json($snapshot);
        $time = time();
        $this->db->write(function () use ($id,$snapshot,$encoded,$token,$time) {
            if ($id && !$this->db->value('SELECT 1 FROM posts WHERE id=? AND deleted_at IS NULL', [$id])) {
                throw new Problem('文章已移除，暂存失败。', 409);
            }
            $stored = $this->db->run('INSERT INTO work_copies(token,post_id,title,saved_at,snapshot) VALUES(?,?,?,?,?)
                ON CONFLICT(token) DO UPDATE SET title=excluded.title,saved_at=excluded.saved_at,snapshot=excluded.snapshot
                WHERE work_copies.post_id IS excluded.post_id', [$token,$id,$snapshot['title'] ?? '',$time,$encoded]);
            if (!$stored->rowCount()) {
                throw new Problem('暂存窗口与文章不匹配，请重新打开编辑器。',409);
            }
            $this->db->run('DELETE FROM work_copies WHERE token NOT IN
                (SELECT token FROM work_copies ORDER BY saved_at DESC,rowid DESC LIMIT 50)');
        });
        return ['saved_at'=>$time];
    }

    public function copies(?int $post = null): array
    {
        $where = $post === null ? '' : 'AND w.post_id IS ?';
        return $this->db->rows("SELECT w.token,w.post_id,w.title,w.saved_at
            FROM work_copies w LEFT JOIN posts p ON p.id=w.post_id WHERE p.deleted_at IS NULL $where
            ORDER BY w.saved_at DESC,w.rowid DESC", $post === null ? [] : [$post ?: null]);
    }

    public function recover(string $token): array
    {
        $item = $this->db->row('SELECT * FROM work_copies WHERE token=?', [$this->token($token)]);
        if (!$item) {
            throw new Problem('暂存内容已经清除。', 404);
        }
        return ['post_id'=>$item['post_id'], 'saved_at'=>$item['saved_at'], 'fingerprint'=>hash('sha256',$item['snapshot']),
            'snapshot'=>json_decode($item['snapshot'], true, 32, JSON_THROW_ON_ERROR)];
    }

    /** Consume a restored copy only when its source window has not written a newer version. */
    public function consume(mixed $source, ?int $post): void
    {
        $token = $this->token($source['token'] ?? '');
        $snapshot = $this->db->value('SELECT snapshot FROM work_copies WHERE token=? AND post_id IS ?',[$token,$post]);
        if ($snapshot && hash('sha256',$snapshot)===($source['fingerprint'] ?? null)) {
            $this->discard($token);
        }
    }

    public function discard(mixed $token): array
    {
        $this->db->run('DELETE FROM work_copies WHERE token=?', [$this->token($token)]);
        return ['ok'=>true];
    }
}
