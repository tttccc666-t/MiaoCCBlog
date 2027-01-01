<?php
declare(strict_types=1);

namespace Miao;

final class Entries
{
    public function __construct(private readonly Database $db) {}

    public static function path(array $entry): string
    {
        return $entry['kind'] === 'moment' ? '/moments/' . $entry['id'] : '/page/' . rawurlencode($entry['slug']);
    }

    public function navigation(): array
    {
        $links = [];
        if ($this->db->value("SELECT 1 FROM public_entries WHERE kind='moment' LIMIT 1")) {
            $links['/moments'] = '说说';
        }
        foreach ($this->db->rows("SELECT kind,slug,title FROM public_entries WHERE kind='page' ORDER BY position, id") as $page) {
            $links[self::path($page)] = $page['title'];
        }
        return $links;
    }

    public function find(string $kind, string|int $key): ?array
    {
        $by = $kind === 'page' ? 'slug' : 'id';
        $row = $this->db->row("SELECT * FROM public_entries WHERE kind=? AND $by=?", [$kind,$key]);
        return $row ? self::decode($row) : null;
    }

    private static function decode(array $row): array
    {
        $row['cards'] = json_decode($row['cards'],true,32,JSON_THROW_ON_ERROR);
        return $row;
    }

    public function edit(int $id): array
    {
        $item = $this->db->row('SELECT * FROM entries WHERE id=? AND deleted_at IS NULL', [$id]);
        return $item ? self::decode($item) : throw new Problem('内容不存在。',404);
    }

    public function listing(string $kind, int $page, bool $manage = false, bool $trash = false): array
    {
        if (!in_array($kind, ['moment','page'], true)) {
            throw new Problem('内容类型不正确。');
        }
        $where = $manage ? ('FROM entries WHERE deleted_at IS ' . ($trash ? 'NOT ' : '') . 'NULL AND kind=?')
            : 'FROM public_entries WHERE kind=?';
        $order = $kind === 'page' ? 'position, id' : ($manage ? 'updated_at DESC,id DESC' : 'published_at DESC,id DESC');
        $total = $this->db->value("SELECT count(*) $where", [$kind]);
        $offset = ($page-1)*12;
        $fields = $manage ? 'id,kind,title,slug,substr(body,1,90) AS excerpt,updated_at,published_at,deleted_at,position,revision' : '*';
        $items = $this->db->rows("SELECT $fields $where ORDER BY $order LIMIT 12 OFFSET $offset", [$kind]);
        return ['items'=>$manage ? $items : array_map(self::decode(...), $items),
            'page'=>$page,'total'=>$total,'pages'=>(int)ceil($total/12)];
    }

    private function cards(mixed $input): array
    {
        if (!is_array($input) || !array_is_list($input) || count($input)>80) {
            throw new Problem('每个页面最多添加 80 张链接卡片。');
        }
        $items = [];
        foreach ($input as $card) {
            $items[] = [
                'title'=>Input::text($card['title'] ?? '', 60, '卡片名称',true),
                'description'=>Input::text($card['description'] ?? '', 150, '卡片描述'),
                'url'=>Input::url($card['url'] ?? ''),
                'image'=>Media::validate($this->db, $card['image'] ?? ''),
            ];
        }
        return $items;
    }

    public function save(array $data): array
    {
        $id = (int)($data['id'] ?? 0);
        $kind = $data['kind'] ?? '';
        if (!in_array($kind, ['moment','page'], true)) {
            throw new Problem('内容类型不正确。');
        }
        $isPage = $kind === 'page';
        $title = $isPage ? Input::text($data['title'] ?? '',40,'标题',true) : '';
        $body = Input::text($data['body'] ?? '', $isPage ? 100000 : 5000, '正文');
        $cards = $isPage ? $this->cards($data['cards'] ?? []) : [];
        $slug = $isPage ? Input::text($data['slug'] ?? '',80,'页面地址',true) : '';
        if ($isPage && !preg_match('/^[\p{L}\p{N}][\p{L}\p{N}_-]*$/uD', $slug)) {
            throw new Problem('页面地址须以文字或数字开头，可使用短横线和下划线。');
        }
        $cover = Media::validate($this->db, $data['cover'] ?? '');
        $position = min(999,max(0,(int)($data['position'] ?? 0)));
        $live = !empty($data['publish']);
        if ($live && $body === '' && !$cards && $cover === '') {
            throw new Problem('发布前请写点内容，或添加图片和链接。');
        }
        return $this->db->write(function () use ($data,$id,$kind,$title,$body,$cards,$slug,$cover,$position,$live) {
            $old = $id ? $this->edit($id) : null;
            if ($old && ($old['revision']!==($data['revision'] ?? null) || $old['kind']!==$kind)) {
                throw new Problem('内容已被其他窗口修改，请刷新后再试。',409);
            }
            if ($kind==='page' && $this->db->value("SELECT id FROM entries WHERE kind='page' AND slug=? AND id<>?", [$slug,$id])) {
                throw new Problem('此地址已被使用，请检查现有页面和回收站。',409);
            }
            $now = time();
            $values = [$title,$kind==='page' ? $slug : ($old['slug'] ?? bin2hex(random_bytes(8))),$body,Input::json($cards),$cover,
                $position,$live ? ($old['published_at'] ?? $now) : null,$now];
            if ($old) {
                $this->db->run('UPDATE entries SET title=?,slug=?,body=?,cards=?,cover=?,position=?,published_at=?,
                    updated_at=?,revision=revision+1 WHERE id=?', [...$values,$id]);
            } else {
                $this->db->run('INSERT INTO entries(title,slug,body,cards,cover,position,published_at,updated_at,
                    kind,created_at) VALUES(?,?,?,?,?,?,?,?,?,?)', [...$values,$kind,$now]);
                $id = (int)$this->db->pdo->lastInsertId();
            }
            return $this->edit($id);
        });
    }

    public function transition(array $data): array
    {
        $sql = match ($data['action'] ?? '') {
            'trash'=>'UPDATE entries SET deleted_at='.time().',revision=revision+1 WHERE deleted_at IS NULL',
            'restore'=>'UPDATE entries SET deleted_at=NULL,published_at=NULL,revision=revision+1 WHERE deleted_at IS NOT NULL',
            'delete'=>'DELETE FROM entries WHERE deleted_at IS NOT NULL',
            default=>throw new Problem('操作无效。'),
        };
        if (!$this->db->run($sql.' AND id=? AND revision=?', [(int)($data['id']??0),(int)($data['revision']??0)])->rowCount()) {
            throw new Problem('内容状态发生变化，请刷新后再试。',409);
        }
        return ['ok'=>true];
    }
}
