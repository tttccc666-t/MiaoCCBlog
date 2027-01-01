<?php
declare(strict_types=1);

namespace Miao;

/** A post can have one place in a reading order, independent of tags and publication date. */
final class Series
{
    public const LIMIT = 500;

    public function __construct(private readonly Database $db) {}

    public static function path(string $slug): string
    {
        return '/series/' . rawurlencode($slug);
    }

    public function available(): bool
    {
        return (bool)$this->db->value("SELECT 1 FROM series s JOIN series_posts c ON c.series_id=s.id
            JOIN published_posts p ON p.id=c.post_id WHERE s.status<>'draft' AND s.deleted_at IS NULL LIMIT 1");
    }

    public function listing(int $page): array
    {
        $total = $this->db->value('SELECT count(*) FROM public_series');
        $offset = ($page-1)*12;
        $items = $this->db->rows("SELECT * FROM public_series
            ORDER BY pinned DESC,published_at DESC,id DESC LIMIT 12 OFFSET $offset");
        return ['items'=>$items,'total'=>$total,'page'=>$page,'pages'=>(int)ceil($total/12)];
    }

    public function find(string $slug): ?array
    {
        return $this->db->row('SELECT * FROM public_series WHERE slug=?',[$slug]);
    }

    public function redirect(string $slug): ?string
    {
        $result = $this->db->value('SELECT s.slug FROM series_aliases a
            JOIN public_series s ON s.id=a.series_id WHERE a.slug=?',[$slug]);
        return $result === false ? null : $result;
    }

    /** Do not expose private positions, missing chapter numbers, or unpublished titles. */
    public function chapters(int $id): array
    {
        return $this->db->rows("SELECT p.id,p.slug,p.title,p.published_at,length(p.body) AS characters
            FROM series_posts c JOIN published_posts p ON p.id=c.post_id JOIN series s ON s.id=c.series_id
            WHERE s.id=? AND s.status<>'draft' AND s.deleted_at IS NULL ORDER BY c.position",[$id]);
    }

    public function forPost(int $post): ?array
    {
        $series = $this->db->row("SELECT s.id,s.slug,s.title FROM series s JOIN series_posts c ON c.series_id=s.id
            WHERE c.post_id=? AND s.deleted_at IS NULL AND s.status<>'draft'",[$post]);
        if (!$series) {
            return null;
        }
        $items = $this->chapters($series['id']);
        $index = array_search($post,array_column($items,'id'),true);
        return $index === false ? null : $series + ['chapters'=>$items,'index'=>$index];
    }

    /** Management queries below include unpublished items. */
    public function options(): array
    {
        return $this->db->rows('SELECT id,title,status FROM series WHERE deleted_at IS NULL ORDER BY title,id');
    }

    public function manage(): array
    {
        return $this->db->rows("SELECT s.*,count(c.post_id) AS total,count(p.id) AS visible
            FROM series s LEFT JOIN series_posts c ON c.series_id=s.id LEFT JOIN published_posts p ON p.id=c.post_id
            GROUP BY s.id ORDER BY s.pinned DESC,s.updated_at DESC,s.id DESC");
    }

    public function edit(int $id): array
    {
        $row = $this->db->row('SELECT * FROM series WHERE id=? AND deleted_at IS NULL',[$id]);
        if (!$row) {
            throw new Problem('专栏不存在或已在回收站。',404);
        }
        $row['items'] = $this->db->rows('SELECT p.id,p.slug,p.title,p.status,p.published_at,p.deleted_at
            FROM series_posts c JOIN posts p ON p.id=c.post_id WHERE c.series_id=? ORDER BY c.position',[$id]);
        return $row;
    }

    public function candidates(string $query, int $page, int $series): array
    {
        $filter = "FROM posts p LEFT JOIN series_posts c ON c.post_id=p.id
            WHERE p.deleted_at IS NULL AND (c.series_id IS NULL OR c.series_id=?2)
            AND (?1='' OR instr(lower(p.title),lower(?1)) OR instr(lower(p.slug),lower(?1))
                OR instr(lower(p.category),lower(?1)) OR EXISTS
                (SELECT 1 FROM post_tags t WHERE t.post_id=p.id AND instr(lower(t.tag),lower(?1))))";
        $params = [$query,$series];
        $total = $this->db->value("SELECT count(*) $filter",$params);
        $offset = ($page-1)*12;
        $items = $this->db->rows("SELECT p.id,p.slug,p.title,p.status,p.published_at,p.deleted_at
            $filter ORDER BY c.series_id IS NOT NULL,p.updated_at DESC,p.id DESC LIMIT 12 OFFSET $offset",$params);
        return ['items'=>$items,'page'=>$page,'pages'=>(int)ceil($total/12),'total'=>$total];
    }

    private function checkRevision(int $id, mixed $revision): array
    {
        $row = $this->db->row('SELECT * FROM series WHERE id=?',[$id]);
        if (!$row || $revision !== $row['revision']) {
            throw new Problem('专栏或目录已在别处更新，请刷新后再试。',409);
        }
        return $row;
    }

    private function validateOrder(array $ids, int $series): void
    {
        if (!array_is_list($ids) || count($ids)>self::LIMIT) {
            throw new Problem('每个专栏最多收录 '.self::LIMIT.' 篇文章。');
        }
        if (!$ids) {
            return;
        }
        foreach ($ids as $id) {
            if (!is_int($id) || $id<1) {
                throw new Problem('目录中含有无效的文章。');
            }
        }
        if (count(array_unique($ids))!==count($ids)) {
            throw new Problem('同一篇文章只能收录一次。');
        }
        $marks = implode(',',array_fill(0,count($ids),'?'));
        // Keep a recycled chapter in its original series, but do not offer it to new series.
        $n = $this->db->value("SELECT count(*) FROM posts p LEFT JOIN series_posts c ON c.post_id=p.id
            WHERE p.id IN ($marks) AND (c.series_id=? OR (c.series_id IS NULL AND p.deleted_at IS NULL))",
            [...$ids,$series]);
        if ($n !== count($ids)) {
            throw new Problem('有文章已被删除或已加入其他专栏，请重新核对目录。',409);
        }
    }

    public function save(array $data): array
    {
        $id = $data['id'] ?? 0;
        $ids = $data['posts'] ?? null;
        $status = $data['status'] ?? '';
        if (!is_int($id) || $id<0 || !is_array($ids) || !in_array($status,['draft','ongoing','complete'],true)) {
            throw new Problem('请检查专栏、目录和发布状态。');
        }
        $title = Input::text($data['title'] ?? '',80,'专栏名称',true);
        $summary = Input::text($data['summary'] ?? '',300,'专栏简介');
        $slug = Input::text($data['slug'] ?? '',80,'专栏地址');
        if ($slug !== '' && !preg_match('/^[\p{L}\p{N}][\p{L}\p{N}_-]*$/uD',$slug)) {
            throw new Problem('专栏地址请用文字或数字开头，可以使用短横线和下划线。');
        }
        return $this->db->write(function () use ($data,$id,$ids,$status,$title,$summary,$slug) {
            $old = $id ? $this->checkRevision($id,$data['revision'] ?? null) : null;
            if (!empty($old['deleted_at'])) {
                throw new Problem('专栏已在回收站。',409);
            }
            $cover = Media::validate($this->db,$data['cover'] ?? '');
            $slug = $slug !== '' ? $slug : ($old['slug'] ?? bin2hex(random_bytes(5)));
            if ($this->db->value('SELECT 1 FROM series WHERE slug=? AND id<>?',[$slug,$id])
                || $this->db->value('SELECT 1 FROM series_aliases WHERE slug=? AND series_id<>?',[$slug,$id])) {
                throw new Problem('这个专栏地址已被使用。',409);
            }
            $this->validateOrder($ids,$id);
            $values = [$title,$slug,$summary,$cover,$status,(int)!empty($data['pinned']),time()];
            if ($old) {
                if (strcasecmp($old['slug'],$slug) !== 0) {
                    $this->db->run('DELETE FROM series_aliases WHERE series_id=? AND slug=?',[$id,$slug]);
                    $this->db->run('INSERT INTO series_aliases(slug,series_id) VALUES(?,?)',[$old['slug'],$id]);
                }
                $this->db->run('UPDATE series SET title=?,slug=?,summary=?,cover=?,status=?,pinned=?,
                    updated_at=?,revision=revision+1 WHERE id=?',[...$values,$id]);
                $this->db->run('DELETE FROM series_posts WHERE series_id=?',[$id]);
            } else {
                $this->db->run('INSERT INTO series(title,slug,summary,cover,status,pinned,updated_at)
                    VALUES(?,?,?,?,?,?,?)',$values);
                $id = (int)$this->db->pdo->lastInsertId();
            }
            foreach ($ids as $i=>$post) {
                $this->db->run('INSERT INTO series_posts(post_id,series_id,position) VALUES(?,?,?)',[$post,$id,$i+1]);
            }
            return $this->edit($id);
        });
    }

    public static function change(mixed $change): array
    {
        if (!is_array($change) || !is_int($change['from'] ?? null) || !is_int($change['to'] ?? null)
            || $change['from']<0 || $change['to']<0) {
            throw new Problem('请选择有效的专栏。');
        }
        return ['from'=>$change['from'],'to'=>$change['to']];
    }

    /** Called inside Posts::save. Only explicit membership edits may move a post. */
    public function assign(int $post, mixed $change): void
    {
        ['from'=>$from,'to'=>$to] = self::change($change);
        if ((int)$this->db->value('SELECT series_id FROM series_posts WHERE post_id=?',[$post]) !== $from) {
            throw new Problem('这篇文章所属的专栏已变化，请刷新后再试。',409);
        }
        if ($from===$to) {
            return;
        }
        if ($to && !$this->db->value('SELECT 1 FROM series WHERE id=? AND deleted_at IS NULL',[$to])) {
            throw new Problem('所选专栏已被移除，请重新选择。',409);
        }
        if ($to && $this->db->value('SELECT count(*) FROM series_posts WHERE series_id=?',[$to])>=self::LIMIT) {
            throw new Problem('所选专栏已达到收录上限。');
        }
        $this->db->run('DELETE FROM series_posts WHERE post_id=?',[$post]);
        if ($to) {
            $this->db->run('INSERT INTO series_posts(post_id,series_id,position)
                SELECT ?,?,coalesce(max(position),0)+1 FROM series_posts WHERE series_id=?',[$post,$to,$to]);
        }
        $this->db->run('UPDATE series SET revision=revision+1,updated_at=? WHERE id IN (?,?)',[time(),$from,$to]);
    }

    public function transition(array $data): array
    {
        $id = (int)($data['id'] ?? 0);
        $action = $data['action'] ?? '';
        $this->db->write(function () use ($id,$action,$data) {
            $row = $this->checkRevision($id,$data['revision'] ?? null);
            if ($action==='purge' && $row['deleted_at']) {
                $this->db->run('DELETE FROM series WHERE id=?',[$id]);
                return;
            }
            if (($action==='trash' && !$row['deleted_at']) || ($action==='restore' && $row['deleted_at'])) {
                $this->db->run("UPDATE series SET status='draft',deleted_at=?,updated_at=?,revision=revision+1 WHERE id=?",
                    [$action==='trash'?time():null,time(),$id]);
                return;
            }
            throw new Problem('当前专栏不能执行这个操作。',409);
        });
        return ['ok'=>true];
    }
}
