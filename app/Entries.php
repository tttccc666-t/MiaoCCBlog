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

    public function listing(string $kind, int $page, bool $manage = false, bool $trash = false, string $filter = '', string $search = ''): array
    {
        if (!in_array($kind, ['moment','page'], true)) {
            throw new Problem('内容类型不正确。');
        }
        $where = $manage ? ('FROM entries WHERE deleted_at IS ' . ($trash ? 'NOT ' : '') . 'NULL AND kind=?')
            : 'FROM public_entries WHERE kind=?';
        $params = [$kind];
        if ($manage) {
            $now = time();
            $where .= match ($filter) {
                'draft' => ' AND published_at IS NULL',
                'published' => " AND published_at <= $now",
                'scheduled' => " AND published_at > $now",
                default => '',
            };
            if (trim($search) !== '') {
                $where .= ' AND (instr(lower(title),lower(?2)) OR instr(lower(slug),lower(?2)) OR instr(lower(body),lower(?2)))';
                $params[] = trim($search);
            }
        }
        $order = $kind === 'page' ? 'position, id' : ($manage ? 'updated_at DESC,id DESC' : 'published_at DESC,id DESC');
        if ($manage && $filter==='scheduled') {
            $order = 'published_at, id';
        }
        $total = $this->db->value("SELECT count(*) $where", $params);
        $offset = ($page-1)*12;
        $fields = $manage ? 'id,kind,title,slug,substr(body,1,90) AS excerpt,updated_at,published_at,deleted_at,position,revision' : '*';
        $items = $this->db->rows("SELECT $fields $where ORDER BY $order LIMIT 12 OFFSET $offset", $params);
        return ['items'=>$manage ? $items : array_map(self::decode(...), $items),
            'page'=>$page,'total'=>$total,'pages'=>(int)ceil($total/12)];
    }

    private function cards(mixed $input, bool $partial): array
    {
        if (!is_array($input) || !array_is_list($input) || count($input)>80) {
            throw new Problem('每个页面最多添加 80 张链接卡片。');
        }
        $items = [];
        foreach ($input as $card) {
            if (!is_array($card)) {
                throw new Problem('卡片格式不正确。');
            }
            $items[] = [
                'title'=>Input::text($card['title'] ?? '', 60, '卡片名称',!$partial),
                'description'=>Input::text($card['description'] ?? '', 150, '卡片描述'),
                'url'=>$partial ? Input::text($card['url'] ?? '',1000,'网址') : Input::url($card['url'] ?? ''),
                'image'=>Media::validate($this->db, $card['image'] ?? ''),
            ];
        }
        return $items;
    }

    /** Incomplete fields may be kept privately. Every manual save revalidates the full document. */
    public function fields(array $data, bool $partial = false): array
    {
        $kind = $data['kind'] ?? '';
        if (!in_array($kind, ['moment','page'], true)) {
            throw new Problem('内容类型不正确。');
        }
        $isPage = $kind === 'page';
        $title = $isPage ? Input::text($data['title'] ?? '',40,'标题',!$partial) : '';
        $limit = $isPage ? 100000 : 5000;
        // Leading spaces can be a Markdown code block. Keep the author's exact source.
        $body = Input::text($data['body'] ?? '',$limit,'正文',trim:false);
        $cards = $isPage ? $this->cards($data['cards'] ?? [],$partial) : [];
        $slug = $isPage ? Input::text($data['slug'] ?? '',80,'页面地址',!$partial) : '';
        if ($isPage && !$partial && !preg_match('/^[\p{L}\p{N}][\p{L}\p{N}_-]*$/uD', $slug)) {
            throw new Problem('页面地址须以文字或数字开头，可使用短横线和下划线。');
        }
        $cover = Media::validate($this->db, $data['cover'] ?? '');
        $position = min(999,max(0,(int)($data['position'] ?? 0)));
        return compact('kind','title','slug','body','cards','cover','position');
    }

    public function save(array $data): array
    {
        $id = (int)($data['id'] ?? 0);
        ['kind'=>$kind,'title'=>$title,'slug'=>$slug,'body'=>$body,'cards'=>$cards,'cover'=>$cover,'position'=>$position] = $this->fields($data);
        $live = !empty($data['publish']);
        if ($live && trim($body) === '' && !$cards && $cover === '') {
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
            $when = $old['published_at'] ?? $now;
            if ($live && isset($data['schedule'])) {
                if (!is_int($data['schedule']) || $data['schedule'] <= $now || $data['schedule'] > 253402271999) {
                    throw new Problem('请选择未来的发布时间（北京时间）。');
                }
                if (isset($old['published_at']) && $old['published_at'] <= $now) {
                    throw new Problem('内容已经公开。如需重新定时，请先转为草稿。',409);
                }
                $when = $data['schedule'];
            } elseif ($live && ($data['publishNow'] ?? false) === true && $when > $now) {
                $when = $now;
            }
            $writer = new EntryWriting($this->db);
            $original = $old['id'] ?? null;
            $values = [$title,$kind==='page' ? $slug : ($old['slug'] ?? bin2hex(random_bytes(8))),$body,Input::json($cards),$cover,
                $position,$live ? $when : null,$now];
            if ($old) {
                $writer->remember($old);
                $this->db->run('UPDATE entries SET title=?,slug=?,body=?,cards=?,cover=?,position=?,published_at=?,
                    updated_at=?,revision=revision+1 WHERE id=?', [...$values,$id]);
            } else {
                $this->db->run('INSERT INTO entries(title,slug,body,cards,cover,position,published_at,updated_at,
                    kind,created_at) VALUES(?,?,?,?,?,?,?,?,?,?)', [...$values,$kind,$now]);
                $id = (int)$this->db->pdo->lastInsertId();
            }
            $writer->finish($data,$kind,$original);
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
