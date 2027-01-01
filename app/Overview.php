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
        if (!in_array($section,['home','archives','tags','search','guestbook','about','post','moments','moment','page','subscribe','series','series-index','files'],true)
            || ($section==='files' && !(new FileLinks($this->db))->available())) {
            throw new Problem('页面不存在。',404);
        }
        $this->db->limit('page-view',90,300);
        if (in_array($section,['post','moment','page','series'],true)) {
            $target = (int)($data['target'] ?? 0);
            $exists = match ($section) {
                'post'=>$this->db->value('SELECT 1 FROM published_posts WHERE id=?',[$target]),
                'series'=>$this->db->value('SELECT 1 FROM public_series WHERE id=?',[$target]),
                default=>$this->db->value('SELECT 1 FROM public_entries WHERE id=? AND kind=?',[$target,$section]),
            };
            if (!$exists) {
                throw new Problem('页面不存在。',404);
            }
        }
        $this->db->run('INSERT INTO daily_views(day,section,target) VALUES(?,?,?)
            ON CONFLICT(day,section,target) DO UPDATE SET views=views+1', [date('Y-m-d'),$section,$target]);
        return ['ok'=>true];
    }

    /** Return real calendar days, including days without events, in the site's time zone. */
    public function data(int $range = 14): array
    {
        if (!in_array($range, [7,14,30,90], true)) {
            throw new Problem('请选择 7、14、30 或 90 天。');
        }
        $now = time();
        $days = [];
        for ($i=$range-1; $i>=0; $i--) {
            $days[date('Y-m-d', $now - $i*86400)] = 0;
        }
        $first = array_key_first($days);
        $last = array_key_last($days);
        $previousStart = date('Y-m-d', $now - ($range*2-1)*86400);
        $detail = [];
        foreach ($this->db->rows('SELECT day,section,sum(views) AS views FROM daily_views
            WHERE day BETWEEN ? AND ? GROUP BY day,section', [$first,$last]) as $item) {
            if (isset($days[$item['day']])) {
                $days[$item['day']] += $item['views'];
                $detail[$item['day']][$item['section']] = $item['views'];
            }
        }
        return [
            'range'=>$range, 'days'=>$days, 'detail'=>$detail,
            'previous'=>(int)$this->db->value('SELECT sum(views) FROM daily_views WHERE day>=? AND day<?', [$previousStart, $first]),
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
            'recentEntries'=>$this->db->rows("SELECT id,kind,CASE WHEN kind='moment' THEN substr(body,1,90) ELSE title END AS title,
                updated_at,published_at,CASE WHEN published_at IS NULL THEN 'draft' ELSE 'published' END AS status
                FROM entries WHERE deleted_at IS NULL ORDER BY updated_at DESC,id DESC LIMIT 5"),
            'upcoming'=>$this->db->rows("SELECT id,'post' AS kind,title,published_at FROM posts
                WHERE status='published' AND deleted_at IS NULL AND published_at>?1
                UNION ALL SELECT id,kind,CASE WHEN kind='moment' THEN substr(body,1,90) ELSE title END,published_at
                FROM entries WHERE deleted_at IS NULL AND published_at>?1 ORDER BY published_at,id LIMIT 6",[$now]),
            'copies'=>(new Writing($this->db))->copies(),
            'entryCopies'=>$this->db->rows("SELECT c.kind,c.entry_id,c.title,c.token,c.saved_at FROM entry_copies c
                LEFT JOIN entries e ON c.entry_id=e.id WHERE e.deleted_at IS NULL ORDER BY c.saved_at DESC,c.rowid DESC"),
            'popular'=>$this->db->rows("SELECT p.slug,p.title,sum(v.views) AS views FROM daily_views v
                JOIN published_posts p ON p.id=v.target WHERE v.section='post' AND v.day BETWEEN ? AND ?
                GROUP BY v.target ORDER BY views DESC,p.id DESC LIMIT 5", [$first, $last]),
        ];
    }
}
