<?php
declare(strict_types=1);

namespace Miao;

final class Library
{
    public function __construct(private readonly Database $db) {}

    public function register(string $path, string $name, int $w, int $h): array
    {
        $file = $this->db->dir . Media::validate($this->db, $path);
        $name = preg_replace('~[[:cntrl:]]~u', '', basename(str_replace('\\','/',$name))) ?: '图片';
        $this->db->run('INSERT OR IGNORE INTO images(path,name,width,height,bytes,created_at) VALUES(?,?,?,?,?,?)',
            [$path,mb_substr($name,0,140),$w,$h,filesize($file),filemtime($file)]);
        return $this->db->row('SELECT * FROM image_info WHERE path=?', [$path]);
    }

    /** Index earlier installations without moving or replacing any image files. */
    public function indexExisting(): void
    {
        $known = array_flip($this->db->run('SELECT path FROM images')->fetchAll(\PDO::FETCH_COLUMN));
        foreach (glob($this->db->dir . '/media/*.webp') as $file) {
            $path = '/media/' . basename($file);
            if (isset($known[$path]) || is_link($file) || !preg_match('~^/media/[a-f0-9]{32}\.webp$~D', $path)) {
                continue;
            }
            $size = @getimagesize($file);
            if ($size && $size[2] === IMAGETYPE_WEBP) {
                $this->register($path, basename($file), $size[0], $size[1]);
            }
        }
    }

    public function listing(int $page, string $q): array
    {
        $offset = ($page - 1) * 18;
        $sql = " FROM image_info WHERE instr(lower(name||' '||alt),lower(?))";
        $items = $this->db->rows("SELECT * $sql ORDER BY created_at DESC,id DESC LIMIT 18 OFFSET $offset", [$q]);
        return ['items'=>$items,'page'=>$page,'total'=>$this->db->value("SELECT count(*) $sql", [$q]),
            'bytes'=>(int)$this->db->value('SELECT sum(bytes) FROM images')];
    }

    public function describe(array $input): array
    {
        $id = (int)($input['id'] ?? 0);
        $name = Input::text($input['name'] ?? '', 140, '文件名', true);
        $alt = Input::text($input['alt'] ?? '', 200, '替代文字');
        return $this->db->write(function () use ($id,$name,$alt,$input) {
            if (!$this->db->run('UPDATE images SET name=?,alt=? WHERE id=?', [$name,$alt,$id])->rowCount()) {
                throw new Problem('图片不存在。',404);
            }
            if (isset($input['x'],$input['y'])) {
                $x = min(100,max(0,(int)$input['x']));
                $y = min(100,max(0,(int)$input['y']));
                $this->db->run('INSERT INTO image_focus(image_id,x,y) VALUES(?,?,?)
                    ON CONFLICT(image_id) DO UPDATE SET x=excluded.x,y=excluded.y',[$id,$x,$y]);
            }
            return $this->db->row('SELECT * FROM image_info WHERE id=?', [$id]);
        });
    }

    public function frames(array $paths): array
    {
        $images = array_values(array_unique(array_filter($paths)));
        if (!$images) {
            return [];
        }
        $slots = implode(',',array_fill(0,count($images),'?'));
        $frames = [];
        foreach ($this->db->rows("SELECT path,x,y,alt FROM image_info WHERE path IN ($slots)",$images) as $row) {
            $frames[$row['path']] = ['position'=>(int)$row['x'] . '% ' . (int)$row['y'] . '%','alt'=>$row['alt']];
        }
        return $frames;
    }

    public function usage(string $path): array
    {
        // Check the unique file name, including escaped URLs in JSON, history and unlisted content.
        $used = [];
        $key = basename(Media::validate($this->db, $path));
        foreach ([
            '文章或回收站'=>"SELECT 1 FROM posts WHERE instr(body||cover,?) LIMIT 1",
            '站点设置或个人链接'=>"SELECT 1 FROM site WHERE instr(config||links,?) LIMIT 1",
            '历史版本'=>"SELECT 1 FROM post_versions WHERE instr(snapshot,?) LIMIT 1",
            '自动暂存'=>"SELECT 1 FROM work_copies WHERE instr(snapshot,?) LIMIT 1",
            '动态或独立页面'=>"SELECT 1 FROM entries WHERE instr(body||cover||cards,?) LIMIT 1",
            '说说或页面历史版本'=>"SELECT 1 FROM entry_versions WHERE instr(snapshot,?) LIMIT 1",
            '说说或页面暂存'=>"SELECT 1 FROM entry_copies WHERE instr(snapshot,?) LIMIT 1",
            '专栏或专栏回收站'=>"SELECT 1 FROM series WHERE instr(cover,?) LIMIT 1",
        ] as $name=>$sql) {
            if ($this->db->value($sql, [$key])) {
                $used[] = $name;
            }
        }
        return $used;
    }

    public function remove(int $id): array
    {
        $this->db->write(function () use ($id) {
            $path = $this->db->value('SELECT path FROM images WHERE id=?', [$id]);
            if (!$path) {
                throw new Problem('图片不存在。',404);
            }
            $usage = $this->usage($path);
            if ($usage) {
                throw new Problem('仍在使用此图片，无法删除。引用位置为' . implode('、', $usage) . '。',409);
            }
            $this->db->run('DELETE FROM images WHERE id=?', [$id]);
            if (!unlink($this->db->dir . $path)) {
                throw new Problem('删除文件失败。',500);
            }
        });
        return ['ok'=>true];
    }
}
