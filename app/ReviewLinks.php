<?php
declare(strict_types=1);

namespace Miao;

/** Short-lived, read-only access to exactly one saved, unpublished revision. */
final class ReviewLinks
{
    public function __construct(private readonly Database $db) {}

    public function active(): array
    {
        return $this->db->rows('SELECT r.id,r.post_id,r.revision,r.expires_at,p.title
            FROM active_reviews r JOIN posts p ON p.id=r.post_id ORDER BY r.expires_at,r.id');
    }

    private static function number(array $data,string $field): int
    {
        if (!is_int($data[$field] ?? null) || $data[$field]<1) {
            throw new Problem('请核对文章和链接版本。');
        }
        return $data[$field];
    }

    public function create(array $data): array
    {
        $post = self::number($data,'post');
        $revision = self::number($data,'revision');
        $previous = $data['previous'] ?? 0;
        $hours = $data['hours'] ?? null;
        if (!in_array($hours,[1,24,168],true)) {
            throw new Problem('请选择试读时长。');
        }
        return $this->db->write(function () use ($post,$revision,$hours,$previous) {
            $row = $this->db->row('SELECT p.status,p.published_at,p.revision,p.title,length(p.body) AS chars,
                a.version FROM posts p JOIN admin a ON a.id=1 WHERE p.id=? AND p.deleted_at IS NULL',[$post]);
            if (!$row || $row['revision']!==$revision) {
                throw new Problem('原稿已变化，请重新打开文章再创建链接。',409);
            }
            $now = time();
            $expiry = $now+$hours*3600;
            if ($row['status']==='published') {
                $expiry = min($expiry,(int)$row['published_at']);
                if ($expiry<=$now) {
                    throw new Problem('文章已经发布，请使用公开网址。',409);
                }
            }
            if (!$row['chars']) {
                throw new Problem('请先保存正文，再分享试读。');
            }
            $current = (int)$this->db->value('SELECT id FROM active_reviews WHERE post_id=?',[$post]);
            if ($current!==$previous) {
                throw new Problem('试读链接已变化，请重新打开窗口核对。',409);
            }
            $this->db->run('DELETE FROM post_reviews WHERE id NOT IN (SELECT id FROM active_reviews) OR post_id=?',[$post]);
            if ($this->db->value('SELECT count(*) FROM post_reviews')>=100) {
                throw new Problem('生效中的试读链接已达 100 条，请先撤销旧链接。');
            }
            $secret = bin2hex(random_bytes(32));
            $this->db->run('INSERT INTO post_reviews(post_id,revision,admin_version,digest,expires_at)
                VALUES(?,?,?,?,?)',[$post,$revision,$row['version'],hash('sha256',$secret),$expiry]);
            return ['id'=>(int)$this->db->pdo->lastInsertId(),'post_id'=>$post,'revision'=>$revision,
                'expires_at'=>$expiry,'title'=>$row['title'],'path'=>'/preview#'.$secret,'now'=>$now];
        });
    }

    public function revoke(array $data): array
    {
        // An old tab may revoke its own link, but never one created by a newer tab.
        $this->db->run('DELETE FROM post_reviews WHERE id=? AND post_id=?',
            [self::number($data,'id'),self::number($data,'post')]);
        return ['ok'=>true];
    }

    public function read(array $data): array
    {
        $secret = $data['key'] ?? '';
        $missing = new Problem('试读链接无效或已过期。',404);
        if (!is_string($secret) || !preg_match('/^[a-f0-9]{64}$/D',$secret)) {
            throw $missing;
        }
        $row = $this->db->row('SELECT p.title,p.body,p.cover,r.expires_at FROM active_reviews r
            JOIN posts p ON p.id=r.post_id WHERE r.digest=?',[hash('sha256',$secret)]);
        if (!$row) {
            throw $missing;
        }
        $frame = (new Library($this->db))->frames([$row['cover']]);
        return [
            'title'=>$row['title'], 'html'=>Markdown::review($row['body']),
            'cover'=>$row['cover'], 'alt'=>$frame[$row['cover']]['alt'] ?? '',
            'position'=>$frame[$row['cover']]['position'] ?? 'center',
            'minutes'=>max(1,(int)ceil(mb_strlen($row['body'])/450)), 'expires_at'=>$row['expires_at'],
            'now'=>time(),
        ];
    }
}
