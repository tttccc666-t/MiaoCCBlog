<?php
declare(strict_types=1);

namespace Miao;

/** The blog stores the author's links only. FileTrans owns all files and permissions. */
final class FileLinks
{
    public function __construct(private readonly Database $db) {}

    public static function url(string $url): ?string
    {
        if (!preg_match('~^https://filetrans\.(?:dev|fsgmc\.dev)/s/[A-Za-z0-9_-]{32}/?$~D', $url)) {
            return null;
        }
        return rtrim($url, '/');
    }

    public function available(): bool
    {
        return (bool)$this->db->value('SELECT 1 FROM file_links WHERE listed=1 LIMIT 1');
    }

    public function listing(int $page, bool $manage = false, string $term = ''): array
    {
        $where = $manage ? '1' : 'listed=1';
        $values = [];
        if ($manage && trim($term) !== '') {
            $where .= ' AND (instr(lower(title),lower(?1)) OR instr(lower(note),lower(?1)) OR instr(url,?1))';
            $values[] = trim($term);
        }
        $columns = $manage ? '*' : 'url,title,note,pinned';
        $total = $this->db->value("SELECT count(*) FROM file_links WHERE $where", $values);
        $offset = ($page - 1) * 12;
        $items = $this->db->rows("SELECT $columns FROM file_links WHERE $where
            ORDER BY pinned DESC,updated_at DESC,id DESC LIMIT 12 OFFSET $offset", $values);
        $list = compact('items','page','total') + ['pages'=>(int)ceil($total/12)];
        return $manage ? $list + ['available'=>$this->available()] : $list;
    }

    public function save(array $data): array
    {
        $url = self::url(Input::text($data['url'] ?? '', 128, '分享链接', true));
        if (!$url) {
            throw new Problem('请填写完整的 FileTrans 分享链接，不要附带访问码。');
        }
        $title = Input::text($data['title'] ?? '', 80, '显示标题');
        $note = Input::text($data['note'] ?? '', 240, '说明');
        $listed = (int)(($data['listed'] ?? null) === true);
        $pinned = (int)(($data['pinned'] ?? null) === true);
        $id = (int)($data['id'] ?? 0);
        return $this->db->write(function () use ($data,$id,$url,$title,$note,$listed,$pinned) {
            // Both FileTrans hostnames address the same account and token space.
            if ($this->db->value('SELECT 1 FROM file_links WHERE substr(url,-32)=? AND id<>?', [substr($url,-32),$id])) {
                throw new Problem('链接已保存，请从文件分享列表中选择。', 409);
            }
            $now = time();
            $fields = [$url,$title,$note,$listed,$pinned,$now];
            if ($id) {
                if (!$this->db->run('UPDATE file_links SET url=?,title=?,note=?,listed=?,pinned=?,updated_at=?,
                    revision=revision+1 WHERE id=? AND revision=?', [...$fields,$id,(int)($data['revision'] ?? 0)])->rowCount()) {
                    throw new Problem('链接已变动，请刷新后再试。', 409);
                }
            } else {
                $this->db->run('INSERT INTO file_links(url,title,note,listed,pinned,updated_at,created_at)
                    VALUES(?,?,?,?,?,?,?)', [...$fields,$now]);
                $id = (int)$this->db->pdo->lastInsertId();
            }
            return $this->db->row('SELECT * FROM file_links WHERE id=?', [$id]);
        });
    }

    public function remove(array $data): array
    {
        if (!$this->db->run('DELETE FROM file_links WHERE id=? AND revision=?', [
            (int)($data['id'] ?? 0), (int)($data['revision'] ?? 0),
        ])->rowCount()) {
            throw new Problem('链接已变动，请刷新后再试。', 409);
        }
        return ['ok'=>true];
    }
}
