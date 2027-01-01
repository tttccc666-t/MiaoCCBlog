<?php
declare(strict_types=1);

namespace Miao;

/** Version history belongs to the saved entry. Working copies belong to individual editor windows. */
final class EntryWriting
{
    public function __construct(private readonly Database $db) {}

    private static function label(array $entry): string
    {
        return $entry['title'] !== '' ? $entry['title'] : mb_strimwidth(trim(preg_replace('/\s+/u',' ',$entry['body'])),0,90,'…');
    }

    public function remember(array $entry): void
    {
        $this->db->run('INSERT INTO entry_versions(entry_id,revision,title,saved_at,snapshot) VALUES(?,?,?,?,?)',
            [$entry['id'],$entry['revision'],self::label($entry),$entry['updated_at'],Input::json($entry)]);
        $this->db->run('DELETE FROM entry_versions WHERE entry_id=? AND revision NOT IN
            (SELECT revision FROM entry_versions WHERE entry_id=? ORDER BY revision DESC LIMIT 30)',[$entry['id'],$entry['id']]);
    }

    public function versions(int $id): array
    {
        return $this->db->rows('SELECT v.revision,v.title,v.saved_at FROM entry_versions v JOIN entries e ON e.id=v.entry_id
            WHERE e.id=? AND e.deleted_at IS NULL ORDER BY v.revision DESC',[$id]);
    }

    public function snapshot(int $id, int $revision): array
    {
        $snapshot = $this->db->value('SELECT v.snapshot FROM entry_versions v JOIN entries e ON e.id=v.entry_id
            WHERE e.id=? AND v.revision=? AND e.deleted_at IS NULL',[$id,$revision]);
        if (!$snapshot) {
            throw new Problem('这个版本已不存在。',404);
        }
        return json_decode($snapshot,true,32,JSON_THROW_ON_ERROR);
    }

    private static function token(mixed $token): string
    {
        if (!is_string($token) || !preg_match('/^[a-f0-9]{32}$/D',$token)) {
            throw new Problem('无效的编辑会话。');
        }
        return $token;
    }

    public function autosave(array $data): array
    {
        $token = self::token($data['token'] ?? '');
        $id = (int)($data['id'] ?? 0) ?: null;
        $entry = (new Entries($this->db))->fields($data,true);
        $entry['revision'] = $id ? (int)($data['revision'] ?? 0) : null;
        $now = time();
        $this->db->write(function () use ($id,$token,$entry,$now) {
            $kind = $entry['kind'];
            // A stale revision can still be recovered and compared. It can never overwrite an entry here.
            if ($id && !$this->db->value('SELECT 1 FROM entries WHERE id=? AND kind=? AND deleted_at IS NULL',[$id,$kind])) {
                throw new Problem('原内容不存在或已被移除，无法暂存。',409);
            }
            $row = $this->db->run('INSERT INTO entry_copies(token,kind,entry_id,title,saved_at,snapshot) VALUES(?,?,?,?,?,?)
                ON CONFLICT(token) DO UPDATE SET title=excluded.title,saved_at=excluded.saved_at,snapshot=excluded.snapshot
                WHERE entry_copies.kind=excluded.kind AND entry_copies.entry_id IS excluded.entry_id',
                [$token,$kind,$id,self::label($entry),$now,Input::json($entry)]);
            if (!$row->rowCount()) {
                throw new Problem('暂存与当前编辑窗口不匹配。',409);
            }
            $this->db->run('DELETE FROM entry_copies WHERE kind=? AND token NOT IN
                (SELECT token FROM entry_copies WHERE kind=? ORDER BY saved_at DESC,rowid DESC LIMIT 50)',[$kind,$kind]);
        });
        return ['saved_at'=>$now];
    }

    public function copies(string $kind, ?int $id = null): array
    {
        if (!in_array($kind,['page','moment'],true)) {
            throw new Problem('内容类型不正确。');
        }
        $where = $id===null ? '' : ' AND c.entry_id IS ?';
        return $this->db->rows("SELECT c.token,c.entry_id,c.title,c.saved_at FROM entry_copies c LEFT JOIN entries e ON c.entry_id=e.id
            WHERE c.kind=? AND e.deleted_at IS NULL $where ORDER BY c.saved_at DESC,c.rowid DESC", $id===null ? [$kind] : [$kind,$id ?: null]);
    }

    public function recover(mixed $token): array
    {
        $item = $this->db->row('SELECT c.entry_id,c.snapshot FROM entry_copies c LEFT JOIN entries e ON c.entry_id=e.id
            WHERE c.token=? AND e.deleted_at IS NULL',[self::token($token)]);
        if (!$item) {
            throw new Problem('这份暂存已移除，或原内容在回收站中。',404);
        }
        return ['entry_id'=>$item['entry_id'],'snapshot'=>json_decode($item['snapshot'],true,32,JSON_THROW_ON_ERROR),
            'fingerprint'=>hash('sha256',$item['snapshot'])];
    }

    // The owning window can clear its own copy after undo. In the recovery dialog
    // deletion is conditional on the exact version the author has just reviewed.
    public function discard(array $data): array
    {
        $token = self::token($data['token'] ?? '');
        $this->db->write(function () use ($token,$data) {
            if (isset($data['fingerprint']) && $this->recover($token)['fingerprint']!==$data['fingerprint']) {
                throw new Problem('另一窗口刚刚更新了这份暂存，请重新预览。',409);
            }
            $this->db->run('DELETE FROM entry_copies WHERE token=?',[$token]);
        });
        return ['ok'=>true];
    }

    /** Called inside the manual save transaction, with the ID before the save (null for new entries). */
    public function finish(array $data, string $kind, ?int $id): void
    {
        $where = ' WHERE token=? AND kind=? AND entry_id IS ?';
        if (isset($data['copyToken'])) {
            $this->db->run('DELETE FROM entry_copies'.$where,[self::token($data['copyToken']),$kind,$id]);
        }
        if (isset($data['restoredCopy'])) {
            $source = $data['restoredCopy'];
            $params = [self::token($source['token'] ?? ''),$kind,$id];
            $snapshot = $this->db->value('SELECT snapshot FROM entry_copies'.$where,$params);
            if ($snapshot && hash('sha256',$snapshot)===($source['fingerprint'] ?? null)) {
                $this->db->run('DELETE FROM entry_copies'.$where,$params);
            }
        }
    }
}
