<?php
declare(strict_types=1);

namespace Miao;

final class Overview
{
    public function __construct(private readonly Database $db) {}

    public function view(array $data): array
    {
        $section = $data['section'] ?? '';
        $target = 0;
        if (!in_array($section,['home','archives','tags','search','guestbook','about','post','moments','moment','page','subscribe'],true)) {
            throw new Problem('页面不存在。',404);
        }
        $this->db->limit('page-view',90,300);
        if ($section === 'post' || $section === 'moment' || $section === 'page') {
            $target = (int)($data['target'] ?? 0);
            $exists = $section === 'post' ? $this->db->value('SELECT 1 FROM published_posts WHERE id=?',[$target])
                : $this->db->value('SELECT 1 FROM public_entries WHERE id=? AND kind=?',[$target,$section]);
            if (!$exists) {
                throw new Problem('页面不存在。',404);
            }
        }
        $this->db->run('INSERT INTO daily_views(day,section,target) VALUES(?,?,?)
            ON CONFLICT(day,section,target) DO UPDATE SET views=views+1', [date('Y-m-d'),$section,$target]);
        return ['ok'=>true];
    }

    public function data(): array
    {
        $now = time();
        $days = [];
        for ($i=13; $i>=0; $i--) {
            $days[date('Y-m-d', $now - $i*86400)] = 0;
        }
        $first = array_key_first($days);
        foreach ($this->db->rows('SELECT day,sum(views) AS views FROM daily_views WHERE day>=? GROUP BY day',[$first]) as $item) {
            $days[$item['day']] = $item['views'];
        }
        return [
            'published'=>$this->db->value('SELECT count(*) FROM published_posts'),
            'characters'=>(int)$this->db->value('SELECT sum(length(body)) FROM published_posts'),
            'likes'=>$this->db->value('SELECT count(*) FROM likes l JOIN published_posts p ON p.id=l.post_id'),
            'drafts'=>$this->db->value("SELECT count(*) FROM posts WHERE status='draft' AND deleted_at IS NULL"),
            'scheduled'=>$this->db->value("SELECT count(*) FROM posts WHERE status='published' AND deleted_at IS NULL AND published_at>?",[$now]),
            'messages'=>$this->db->value("SELECT count(*) FROM messages WHERE status='approved'"),
            'pending'=>$this->db->value("SELECT count(*) FROM messages WHERE status='pending'"),
            'images'=>$this->db->value('SELECT count(*) FROM images'),
            'bytes'=>(int)$this->db->value('SELECT sum(bytes) FROM images'),
            'recent'=>$this->db->rows("SELECT id,title,updated_at,published_at,status FROM posts
                WHERE deleted_at IS NULL ORDER BY updated_at DESC,id DESC LIMIT 5"),
            'copies'=>(new Writing($this->db))->copies(),
            'days'=>$days,
            'popular'=>$this->db->rows("SELECT p.slug,p.title,sum(v.views) AS views FROM daily_views v
                JOIN published_posts p ON p.id=v.target WHERE v.section='post' AND v.day>=?
                GROUP BY v.target ORDER BY views DESC,p.id DESC LIMIT 5", [$first]),
        ];
    }
}
