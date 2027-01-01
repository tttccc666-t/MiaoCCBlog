<?php
declare(strict_types=1);

namespace Miao;

final class Discussion
{
    public function __construct(private readonly Database $db, private readonly Site $site) {}

    public function thread(?int $postId, int $page): array
    {
        $params = $postId === null ? [] : [$postId];
        $where = "status='approved' AND " . ($postId === null ? 'post_id IS NULL' : 'post_id=?');
        $total = $this->db->value("SELECT count(*) FROM messages WHERE $where", $params);
        $offset = ($page - 1) * 20;
        $items = $this->db->rows("SELECT id,name,url,message,created_at,reply,replied_at FROM messages
            WHERE $where ORDER BY id DESC LIMIT 20 OFFSET $offset", $params);
        return ['items'=>$items, 'total'=>$total, 'pages'=>(int)ceil($total / 20), 'page'=>$page];
    }

    public function submit(array $data): array
    {
        $post = $data['post'] ?? null;
        if ($post === null) {
            $open = $this->site->config['guestbook'];
        } else {
            $open = $this->site->config['comments'] && is_int($post)
                && $this->db->value('SELECT comments_enabled FROM published_posts WHERE id=?', [$post]);
        }
        if (!$open) {
            throw new Problem('此处暂不接受新留言。', 403);
        }
        if (!empty($data['company'])) {
            return ['ok' => true];
        }
        $name = Input::text($data['name'] ?? '', 28, '昵称', true);
        $message = Input::text($data['message'] ?? '', 2000, '内容', true);
        $url = empty($data['url']) ? '' : Input::url($data['url']);
        $this->db->limit('message', 5, 600);
        $this->db->limit('message-burst', 1, 12);
        $this->db->run('INSERT INTO messages (post_id,name,url,message,created_at) VALUES(?,?,?,?,?)',
            [$post, $name, $url, $message, time()]);
        return ['ok' => true];
    }

    public function manage(array $filters): array
    {
        $page = Input::page($filters['page'] ?? 1);
        $where = '1=1';
        $params = [];
        if (in_array($filters['state'] ?? '', ['pending','approved','hidden'], true)) {
            $where = 'm.status=?';
            $params[] = $filters['state'];
        }
        $total = $this->db->value("SELECT count(*) FROM messages m WHERE $where", $params);
        $offset = ($page - 1) * 15;
        $items = $this->db->rows("SELECT m.*,p.title,p.slug FROM messages m LEFT JOIN posts p ON p.id=m.post_id
            WHERE $where ORDER BY m.id DESC LIMIT 15 OFFSET $offset", $params);
        $pending = $this->db->value("SELECT count(*) FROM messages WHERE status='pending'");
        return compact('items', 'total', 'page', 'pending');
    }

    public function moderate(array $input): array
    {
        $id = (int)($input['id'] ?? 0);
        $action = $input['action'] ?? '';
        if ($action === 'delete') {
            $stmt = $this->db->run('DELETE FROM messages WHERE id=?', [$id]);
        } elseif ($action === 'reply') {
            $text = Input::text($input['reply'] ?? '', 3000, '回复');
            $stmt = $this->db->run('UPDATE messages SET reply=?,replied_at=? WHERE id=?', [$text, $text === '' ? null : time(), $id]);
        } elseif (in_array($action, ['approved', 'hidden', 'pending'], true)) {
            $stmt = $this->db->run('UPDATE messages SET status=? WHERE id=?', [$action, $id]);
        } else {
            throw new Problem('无效操作。');
        }
        if (!$stmt->rowCount()) {
            throw new Problem('留言已被移除。', 404);
        }
        return ['ok' => true];
    }

    public function likes(int $post, bool $toggle): array
    {
        if (!$this->db->value('SELECT id FROM published_posts WHERE id=?', [$post])) {
            throw new Problem('未找到文章。', 404);
        }
        $visitor = $_COOKIE['miaoreader'] ?? '';
        if (!is_string($visitor) || !preg_match('/^[a-f0-9]{40}$/D', $visitor)) {
            $visitor = bin2hex(random_bytes(20));
            if ($toggle) {
                setcookie('miaoreader', $visitor, [
                    'expires'=>time() + 31536000, 'path'=>'/', 'secure'=>str_starts_with($this->site->base,'https:'),
                    'httponly'=>true, 'samesite'=>'Lax',
                ]);
            }
        }
        $key = hash('sha256', $visitor);
        if ($toggle) {
            $this->db->limit('like', 30, 60);
            $this->db->write(function () use ($post, $key) {
                if (!$this->db->run('DELETE FROM likes WHERE post_id=? AND visitor=?', [$post,$key])->rowCount()) {
                    $this->db->run('INSERT INTO likes(post_id,visitor) VALUES(?,?)', [$post,$key]);
                }
            });
        }
        return [
            'count' => $this->db->value('SELECT count(*) FROM likes WHERE post_id=?', [$post]),
            'liked' => (bool)$this->db->value('SELECT 1 FROM likes WHERE post_id=? AND visitor=?', [$post,$key]),
        ];
    }
}
