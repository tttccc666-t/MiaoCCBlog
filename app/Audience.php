<?php
declare(strict_types=1);

namespace Miao;

/** Optional audience sampling. Only REMOTE_ADDR from the web server is trusted.
 * No page identifier, URL, raw address or user agent is stored with the token. */
final class Audience
{
    public const DAYS = 90;

    public function __construct(private readonly Database $db) {}

    private function key(): ?string
    {
        $file = $this->db->dir.'/visits.key';
        if (is_link($file)) {
            return null;
        }
        $key = @file_get_contents($file);
        if (is_string($key) && strlen($key)===32) {
            return $key;
        }
        // Serialize first use. Never replace an existing key that cannot be read.
        $stream = @fopen($file,'c+b');
        if (!$stream) {
            return null;
        }
        try {
            if (!flock($stream,LOCK_EX) || !@chmod($file,0600)) {
                return null;
            }
            $key = fread($stream,33);
            if ($key==='') {
                $key = random_bytes(32);
                if (fwrite($stream,$key)!==32 || !fflush($stream)) {
                    return null;
                }
            }
            return is_string($key) && strlen($key)===32 ? $key : null;
        } finally {
            fclose($stream);
        }
    }

    private static function classify(string $ua): array
    {
        $ua = strtolower(substr($ua,0,1024));
        $browser = match (true) {
            str_contains($ua,'micromessenger/')=>'wechat',
            str_contains($ua,'qqbrowser/')=>'qq',
            str_contains($ua,'ucbrowser/')=>'uc',
            str_contains($ua,'samsungbrowser/')=>'samsung',
            str_contains($ua,'edg/') || str_contains($ua,'edgios/') || str_contains($ua,'edga/') || str_contains($ua,'edge/')=>'edge',
            str_contains($ua,'opr/') || str_contains($ua,'opera/')=>'opera',
            str_contains($ua,'firefox/') || str_contains($ua,'fxios/')=>'firefox',
            str_contains($ua,'; wv)')=>'webview',
            str_contains($ua,'chrome/') || str_contains($ua,'crios/')=>'chrome',
            str_contains($ua,'safari/')=>'safari',
            default=>'other',
        };
        $os = match (true) {
            str_contains($ua,'harmonyos')=>'harmony',
            str_contains($ua,'android')=>'android',
            (bool)preg_match('/iphone|ipad|ipod|macintosh.*mobile/',$ua)=>'ios',
            str_contains($ua,'windows')=>'windows',
            str_contains($ua,'mac os')=>'mac',
            str_contains($ua,'cros ')=>'chromeos',
            str_contains($ua,'linux')=>'linux',
            default=>'other',
        };
        $device = match (true) {
            (bool)preg_match('/ipad|tablet|kindle|macintosh.*mobile/',$ua) || ($os==='android' && !str_contains($ua,'mobile'))=>'tablet',
            (bool)preg_match('/mobile|iphone|ipod|phone/',$ua) || $os==='harmony'=>'phone',
            in_array($os,['windows','mac','linux','chromeos'],true)=>'desktop',
            default=>'other',
        };
        return compact('browser','os','device');
    }

    public static function firstDay(int $now): string
    {
        return date('Y-m-d',$now-(self::DAYS-1)*86400);
    }

    public function prune(int $now): void
    {
        $start = self::firstDay($now);
        foreach (['daily_addresses','daily_breakdowns'] as $table) {
            if ($this->db->value("SELECT 1 FROM $table WHERE day<? LIMIT 1",[$start])) {
                $this->db->run("DELETE FROM $table WHERE day<?",[$start]);
            }
        }
    }

    public function record(int $now, mixed $channel): void
    {
        $ip = $_SERVER['REMOTE_ADDR'] ?? '';
        if (!is_string($ip) || !filter_var($ip,FILTER_VALIDATE_IP)) {
            return;
        }
        $bytes = inet_pton($ip);
        if (strlen($bytes)===16 && str_starts_with($bytes,str_repeat("\0",10)."\xff\xff")) {
            $bytes = substr($bytes,12);
        }
        $key = $this->key();
        if (!$key) {
            return;
        }
        $token = substr(hash_hmac('sha256',$bytes,$key),0,32);
        $day = date('Y-m-d',$now);
        [$country,$region] = (new GeoDatabase($this->db))->lookup(inet_ntop($bytes));
        $dimensions = self::classify($_SERVER['HTTP_USER_AGENT'] ?? '') + [
            'protocol'=>strlen($bytes)===4 ? 'v4' : 'v6',
            'channel'=>in_array($channel,['direct','internal','search','social','tech','external'],true) ? $channel : 'other',
            'hour'=>date('H',$now),
        ];
        $this->db->write(function () use ($token,$day,$country,$region,$now,$dimensions) {
            $this->prune($now);
            $this->db->run("INSERT INTO daily_addresses(day,token,country,region,last_seen) VALUES(?,?,?,?,?)
                ON CONFLICT(day,token) DO UPDATE SET views=views+1,last_seen=MAX(last_seen,excluded.last_seen),
                    country=CASE WHEN excluded.country='ZZ' THEN country ELSE excluded.country END,
                    region=CASE WHEN excluded.country='ZZ' THEN region ELSE excluded.region END",
                [$day,$token,$country,$region,$now]);
            $sql = $this->db->pdo->prepare('INSERT INTO daily_breakdowns(day,dimension,bucket) VALUES(?,?,?)
                ON CONFLICT(day,dimension,bucket) DO UPDATE SET views=views+1');
            foreach ($dimensions as $dimension=>$bucket) {
                $sql->execute([$day,$dimension,$bucket]);
            }
        });
    }

    /** Lifetime PV totals are deliberately not affected by clearing extended data. */
    public function clear(array $data): array
    {
        if (($data['confirm'] ?? '')!=='clear-audience') {
            throw new Problem('请先确认清空扩展统计。');
        }
        return $this->db->write(function () {
            $this->db->run('DELETE FROM daily_addresses');
            $this->db->run('DELETE FROM daily_breakdowns');
            return ['ok'=>true];
        });
    }
}
