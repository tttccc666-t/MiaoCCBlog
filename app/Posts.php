<?php
declare(strict_types=1);

namespace Miao;

final class Posts
{
    private const CARD = 'id,slug,title,category,cover,summary,pinned,published_at,updated_at,length(body) AS characters';
    private const ORDER = 'published_at DESC, id DESC';

    public function __construct(private readonly Database $db) {}

    public static function path(string $slug): string
    {
        return '/post/' . rawurlencode($slug);
    }

    public function tags(int $id): array
    {
        return $this->db->run('SELECT tag FROM post_tags WHERE post_id=? ORDER BY rowid', [$id])->fetchAll(\PDO::FETCH_COLUMN);
    }

    public function categories(): array
    {
        return $this->db->run('SELECT category FROM published_posts GROUP BY category ORDER BY count(*) DESC,category')
            ->fetchAll(\PDO::FETCH_COLUMN);
    }

    public function allTags(): array
    {
        return $this->db->rows('SELECT t.tag,count(*) AS count FROM post_tags t JOIN published_posts p
            ON p.id=t.post_id GROUP BY t.tag ORDER BY count DESC,t.tag');
    }

    public function find(string $slug): ?array
    {
        return $this->db->row('SELECT * FROM published_posts WHERE slug=?', [$slug]);
    }

    public function redirect(string $slug): ?string
    {
        $alias = $this->db->value('SELECT p.slug FROM post_aliases a JOIN published_posts p ON p.id=a.post_id WHERE a.slug=?',
            [$slug]);
        return $alias === false ? null : $alias;
    }

    public function related(array $post): array
    {
        return $this->db->rows("SELECT p.slug,p.title,p.category,p.published_at FROM published_posts p
            LEFT JOIN post_tags t ON t.post_id=p.id AND t.tag IN (SELECT tag FROM post_tags WHERE post_id=?)
            WHERE p.id<>? AND (p.category=? OR t.tag IS NOT NULL)
            GROUP BY p.id ORDER BY count(t.tag) DESC, p.published_at DESC,p.id DESC LIMIT 3",
            [$post['id'],$post['id'],$post['category']]);
    }

    public function adjacent(array $post, bool $newer): ?array
    {
        $cmp = $newer ? '>' : '<';
        $order = $newer ? 'ASC' : 'DESC';
        return $this->db->row("SELECT slug,title FROM published_posts WHERE (published_at,id) $cmp (?,?)
            ORDER BY published_at $order,id $order LIMIT 1", [$post['published_at'], $post['id']]);
    }

    public function listing(int $page, int $size, string $category = '', string $tag = '', string $q = '', bool $home = false): array
    {
        $where = ' FROM published_posts p WHERE 1=1';
        $params = [];
        if ($category !== '') {
            $where .= ' AND category=?';
            $params[] = $category;
        }
        if ($tag !== '') {
            $where .= ' AND EXISTS (SELECT 1 FROM post_tags t WHERE t.post_id=p.id AND t.tag=?)';
            $params[] = $tag;
        }
        if ($q !== '') {
            $where .= ' AND (instr(lower(title),lower(?)) OR instr(lower(summary),lower(?)) OR instr(lower(body),lower(?))
                OR instr(lower(category),lower(?)) OR EXISTS (SELECT 1 FROM post_tags t WHERE t.post_id=p.id AND instr(lower(t.tag),lower(?))))';
            array_push($params, $q, $q, $q, $q, $q);
        }
        $total = (int)$this->db->value('SELECT count(*)' . $where, $params);
        $offset = ($page - 1) * $size;
        $order = $home ? 'pinned DESC,' . self::ORDER : self::ORDER;
        $rows = $this->db->rows('SELECT ' . self::CARD . $where . " ORDER BY $order LIMIT $size OFFSET $offset", $params);
        return ['items' => $rows, 'total' => $total, 'pages' => (int)ceil($total / $size), 'page' => $page];
    }

    public function manage(array $filters): array
    {
        $page = Input::page($filters['page'] ?? 1);
        $search = Input::text($filters['q'] ?? '', 80, '关键词');
        $current = time();
        $states = [
            'all' => 'deleted_at IS NULL',
            'draft' => "deleted_at IS NULL AND status='draft'",
            'published' => "deleted_at IS NULL AND status='published' AND published_at <= $current",
            'scheduled' => "deleted_at IS NULL AND status='published' AND published_at > $current",
            'trash' => 'deleted_at IS NOT NULL',
        ];
        $counts = [];
        foreach ($states as $state => $where) {
            $counts[$state] = $this->db->value("SELECT COUNT(*) FROM posts WHERE $where");
        }
        $where = $states[$filters['state'] ?? 'all'] ?? $states['all'];
        $params = [];
        if ($search !== '') {
            $where .= ' AND (instr(lower(title),lower(?1)) OR instr(lower(category),lower(?1))
                OR instr(lower(slug),lower(?1)) OR EXISTS(SELECT 1 FROM post_tags t
                    WHERE t.post_id=p.id AND instr(lower(t.tag),lower(?1))) OR EXISTS (
                    SELECT 1 FROM series_posts c JOIN series s ON s.id=c.series_id
                    WHERE c.post_id=p.id AND s.deleted_at IS NULL AND instr(lower(s.title),lower(?1))))';
            $params = [$search];
        }
        $total = $this->db->value("SELECT count(*) FROM posts p WHERE $where", $params);
        $offset = ($page-1) * 15;
        $items = $this->db->rows("SELECT id,slug,title,category,cover,updated_at,deleted_at,status,pinned,
            published_at,revision,(SELECT COUNT(*) FROM likes WHERE post_id=p.id) AS likes,
            (SELECT COUNT(*) FROM messages WHERE post_id=p.id) AS comments,
            coalesce((SELECT series_id FROM series_posts WHERE post_id=p.id),0) AS series_id,
            (SELECT s.title FROM series_posts c JOIN series s ON s.id=c.series_id
                WHERE c.post_id=p.id AND s.deleted_at IS NULL) AS series_title
            FROM posts p WHERE $where ORDER BY updated_at DESC,id DESC LIMIT 15 OFFSET $offset", $params);
        return compact('items', 'counts', 'page', 'total');
    }

    public function edit(int $id): array
    {
        $post = $this->db->row('SELECT * FROM posts WHERE id=? AND deleted_at IS NULL', [$id]);
        if (!$post) {
            throw new Problem('文章不存在或已在回收站。', 404);
        }
        $post['tags'] = $this->tags($id);
        $post['series_id'] = (int)$this->db->value('SELECT series_id FROM series_posts WHERE post_id=?',[$id]);
        $post['pinned'] = (bool)$post['pinned'];
        $post['comments_enabled'] = (bool)$post['comments_enabled'];
        return $post;
    }

    public function save(array $data): array
    {
        $id = (int)($data['id'] ?? 0);
        $published = ($data['status'] ?? '') === 'published';
        $status = $published ? 'published' : 'draft';
        $title = Input::text($data['title'] ?? '', 150, '标题', true);
        $body = Input::text($data['body'] ?? '', 150000, '正文', $published);
        $category = Input::text($data['category'] ?? '', 32, '分类') ?: '未分类';
        $summary = Input::text($data['summary'] ?? '', 300, '摘要');
        $cover = Media::validate($this->db, $data['cover'] ?? '');
        $slug = Input::text($data['slug'] ?? '', 100, '文章地址');
        if ($slug !== '' && !preg_match('/^[\p{L}\p{N}][\p{L}\p{N}_-]*$/uD', $slug)) {
            throw new Problem('文章地址须以文字或数字开头，可使用短横线和下划线。');
        }
        $tags = $data['tags'] ?? [];
        if (!is_array($tags) || count($tags) > 15) {
            throw new Problem('每篇文章最多使用 15 个标签。');
        }
        $tags = array_map(fn($v) => Input::text($v, 28, '标签', true), $tags);
        $publishAt = $data['published_at'] ?? null;
        if ($publishAt !== null && (!is_int($publishAt) || $publishAt < 1 || $publishAt > 253402271999)) {
            throw new Problem('发布时间不正确。');
        }

        return $this->db->write(function () use ($data, $id, $slug, $status, $title, $body, $category, $summary, $cover, $tags, $publishAt) {
            $now = time();
            $old = $id ? $this->edit($id) : null;
            if ($old && $old['revision'] !== ($data['revision'] ?? null)) {
                throw new Problem('文章已被另一窗口更新，请先复制当前内容再刷新。', 409);
            }
            $slug = $slug !== '' ? $slug : ($old['slug'] ?? bin2hex(random_bytes(6)));
            if ($this->db->value('SELECT id FROM posts WHERE slug=? AND id<>?', [$slug, $id])
                || $this->db->value('SELECT post_id FROM post_aliases WHERE slug=? AND post_id<>?', [$slug,$id])) {
                throw new Problem('这个文章地址已被使用，请换一个。', 409);
            }
            $writing = new Writing($this->db);
            if ($old) {
                $writing->remember($old);
                if (strcasecmp($old['slug'], $slug) !== 0) {
                    $this->db->run('DELETE FROM post_aliases WHERE post_id=? AND slug=?', [$id,$slug]);
                    $this->db->run('INSERT INTO post_aliases(slug,post_id) VALUES(?,?)', [$old['slug'],$id]);
                }
            }
            if (isset($data['copyToken'])) {
                $writing->discard($data['copyToken']);
            }
            if (isset($data['restoredCopy'])) {
                $writing->consume($data['restoredCopy'],$id ?: null);
            }
            $values = [
                $slug, $title, $body, $summary, $cover, $category, (int)!empty($data['pinned']),
                (int)(bool)($data['comments_enabled'] ?? true), $status, $now,
                // A planned date can be kept on an unpublished draft without scheduling it.
                $status === 'published' ? ($publishAt ?? $now) : ($publishAt > $now ? $publishAt : null),
            ];
            if ($old) {
                $this->db->run('UPDATE posts SET slug=?,title=?,body=?,summary=?,cover=?,category=?,pinned=?,
                    comments_enabled=?,status=?,updated_at=?,published_at=?,revision=revision+1 WHERE id=?', [...$values, $id]);
                $this->db->run('DELETE FROM post_tags WHERE post_id=?', [$id]);
            } else {
                $this->db->run('INSERT INTO posts(slug,title,body,summary,cover,category,pinned,comments_enabled,status,
                    updated_at,published_at,created_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?)', [...$values, $now]);
                $id = (int)$this->db->pdo->lastInsertId();
            }
            foreach ($tags as $tag) {
                $this->db->run('INSERT OR IGNORE INTO post_tags(post_id,tag) VALUES(?,?)', [$id, $tag]);
            }
            if (isset($data['seriesChange'])) {
                (new Series($this->db))->assign($id,$data['seriesChange']);
            }
            return $this->edit($id);
        });
    }

    /** A selection is from a single management page. A stale item rolls back the entire set. */
    public function batch(array $data): array
    {
        $items = $data['items'] ?? [];
        $action = $data['action'] ?? '';
        if (!is_array($items) || !array_is_list($items) || !$items || count($items)>15) {
            throw new Problem('请选择本页的 1 至 15 篇文章。');
        }
        if (!in_array($action, ['trash','restore','draft','category','series','comments-on','comments-off'], true)) {
            throw new Problem('无法执行此批量操作。');
        }
        $category = $action==='category' ? Input::text($data['category'] ?? '',32,'分类',true) : null;
        $selection = [];
        $changes = [];
        foreach ($items as $item) {
            $id = $item['id'] ?? null;
            $revision = $item['revision'] ?? null;
            if (!is_int($id) || $id<1 || !is_int($revision) || $revision<1 || isset($selection[$id])) {
                throw new Problem('选择无效，请刷新文章列表后重试。');
            }
            $selection[$id] = $revision;
            if ($action==='series') {
                $changes[$id] = Series::change(['from'=>$item['series_id'] ?? null,'to'=>$data['series_id'] ?? null]);
            }
        }
        return $this->db->write(function () use ($selection, $action, $category, $changes) {
            $writing = new Writing($this->db);
            foreach ($selection as $id=>$revision) {
                if (in_array($action, ['trash','restore','draft'], true)) {
                    $this->transition(compact('id','revision','action'));
                    continue;
                }
                $old = $this->edit($id);
                if ($old['revision'] !== $revision) {
                    throw new Problem('选中的文章已被更新，本次操作已取消。请刷新列表。',409);
                }
                if ($action==='series') {
                    (new Series($this->db))->assign($id,$changes[$id]);
                    continue;
                }
                $writing->remember($old);
                $this->db->run('UPDATE posts SET category=?,comments_enabled=?,updated_at=?,revision=revision+1 WHERE id=?',
                    [$category ?? $old['category'], (int)($category!==null ? $old['comments_enabled'] : $action==='comments-on'), time(), $id]);
            }
            return ['count'=>count($selection)];
        });
    }

    public function transition(array $data): array
    {
        $id = (int)($data['id'] ?? 0);
        $revision = (int)($data['revision'] ?? 0);
        $now = time();
        $query = match ($data['action'] ?? null) {
            'trash' => "UPDATE posts SET deleted_at=$now, revision=revision+1 WHERE deleted_at IS NULL",
            'restore' => "UPDATE posts SET deleted_at=NULL, status='draft', published_at=NULL, revision=revision+1 WHERE deleted_at IS NOT NULL",
            'delete' => 'DELETE FROM posts WHERE deleted_at IS NOT NULL',
            'draft' => "UPDATE posts SET status='draft',published_at=NULL,revision=revision+1 WHERE deleted_at IS NULL",
            'pin' => 'UPDATE posts SET pinned=1-pinned,revision=revision+1 WHERE deleted_at IS NULL',
            default => throw new Problem('无法执行此操作。'),
        };
        if (!$this->db->run("$query AND id=? AND revision=?", [$id,$revision])->rowCount()) {
            throw new Problem('文章状态已变化，请刷新后再试。', 409);
        }
        return ['ok' => true];
    }
}
