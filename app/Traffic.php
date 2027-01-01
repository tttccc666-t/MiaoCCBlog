<?php
declare(strict_types=1);

namespace Miao;

/** All report endpoints are administrator-only. Only aggregate rows leave this class. */
final class Traffic
{
    // Inclusive lower endpoints for both page counts and distinct visiting days.
    private const BANDS = [1,2,3,6,11,21,51];

    public function __construct(private readonly Database $db) {}

    public function period(int $last, int $range): array
    {
        $days = $detail = $dailyIps = $samples = [];
        for ($i=$range-1; $i>=0; $i--) {
            $day = date('Y-m-d',$last-$i*86400);
            $days[$day] = 0;
        }
        $from = array_key_first($days);
        $to = array_key_last($days);
        $previous = date('Y-m-d',$last-($range*2-1)*86400);
        foreach ($this->db->rows('SELECT day,section,sum(views) AS views FROM daily_views
            WHERE day BETWEEN ? AND ? GROUP BY day,section',[$from,$to]) as $item) {
            if (isset($days[$item['day']])) {
                $days[$item['day']] += $item['views'];
                $detail[$item['day']][$item['section']] = $item['views'];
            }
        }
        foreach ($this->db->rows('SELECT day,count(*) AS ips,sum(views) AS views FROM daily_addresses
            WHERE day BETWEEN ? AND ? GROUP BY day',[$from,$to]) as $item) {
            $dailyIps[$item['day']] = $item['ips'];
            $samples[$item['day']] = $item['views'];
        }
        $ips = (int)$this->db->value('SELECT count(DISTINCT token) FROM daily_addresses WHERE day BETWEEN ? AND ?',[$from,$to]);
        return compact('range','from','to','days','detail','dailyIps','samples','ips')+[
            'previous'=>(int)$this->db->value('SELECT sum(views) FROM daily_views WHERE day>=? AND day<?',[$previous,$from]),
        ];
    }

    public function active(int $now): array
    {
        // The same IP may have two rows if this five-minute window crosses midnight.
        return ['now'=>$now,'active'=>(int)$this->db->value('SELECT count(DISTINCT token) FROM daily_addresses
            WHERE last_seen>? AND last_seen<=?',[$now-300,$now])];
    }

    /** Aggregate using only currently public titles. Never surface a draft in the ranking. */
    private function pages(string $from, string $to): array
    {
        $pages = $this->db->rows("WITH visits AS (
            SELECT section,target,sum(views) AS views FROM daily_views WHERE day BETWEEN ? AND ? GROUP BY section,target
        ) SELECT v.section,v.target,v.views,p.slug AS post_slug,s.slug AS series_slug,e.slug AS entry_slug,
            coalesce(p.title,s.title,e.title,'') AS title,substr(e.body,1,256) AS excerpt
            FROM visits v
            LEFT JOIN published_posts p ON v.section='post' AND v.target=p.id
            LEFT JOIN public_series s ON v.section='series' AND v.target=s.id
            LEFT JOIN public_entries e ON v.section=e.kind AND v.target=e.id
            WHERE v.target=0 OR p.id IS NOT NULL OR s.id IS NOT NULL OR e.id IS NOT NULL
            ORDER BY v.views DESC,v.section,v.target DESC LIMIT 50",[$from,$to]);
        $result = [];
        foreach ($pages as $page) {
            $kind = $page['section'];
            if (($kind==='files' && !(new FileLinks($this->db))->available()) ||
                ($kind==='guestbook' && !(new Site($this->db))->config['guestbook'])) {
                continue;
            }
            $path = match ($kind) {
                'home'=>'/',
                'series-index'=>'/series',
                'post'=>Posts::path($page['post_slug']),
                'series'=>Series::path($page['series_slug']),
                'moment','page'=>Entries::path(['kind'=>$kind,'id'=>$page['target'],'slug'=>$page['entry_slug']]),
                default=>'/'.$kind,
            };
            $title = $kind==='moment' ? (Markdown::excerpt($page['excerpt']) ?: '图片说说') : $page['title'];
            $result[] = ['title'=>mb_strimwidth($title,0,100,'…'),'path'=>$path,'section'=>$kind,'views'=>$page['views']];
        }
        return $result;
    }

    /** Count each address once in its latest known area. All buckets are computed
     * in one pass, without fetching a list of individual visitors into PHP. */
    private function areas(string $from, string $to): array
    {
        $columns = [];
        foreach (['hits','days'] as $field) {
            foreach (self::BANDS as $i=>$min) {
                $next = self::BANDS[$i+1] ?? null;
                $upper = $next ? " AND v.$field<$next" : '';
                $columns[] = "sum(v.$field>=$min$upper) AS $field$i";
            }
        }
        $areas = $this->db->rows("WITH visitors AS (
            SELECT token,max(day) AS last,sum(views) AS hits,count(*) AS days
            FROM daily_addresses WHERE day BETWEEN ? AND ? GROUP BY token
        ) SELECT a.country,a.region,count(*) AS ips,sum(v.hits) AS views,".implode(',',$columns)."
            FROM visitors v JOIN daily_addresses a ON a.day=v.last AND a.token=v.token
            GROUP BY a.country,a.region ORDER BY ips DESC,views DESC,a.country,a.region",[$from,$to]);
        foreach ($areas as &$area) {
            foreach (['hits','days'] as $field) {
                foreach (self::BANDS as $i=>$_) {
                    $area[$field][] = $area[$field.$i];
                    unset($area[$field.$i]);
                }
            }
        }
        return $areas;
    }

    public function report(int $range, string $from = '', string $to = ''): array
    {
        $now = time();
        $min = Audience::firstDay($now);
        $today = date('Y-m-d',$now);
        if ($from!=='' || $to!=='') {
            foreach ([$from,$to] as $day) {
                $date = \DateTimeImmutable::createFromFormat('!Y-m-d',$day);
                if (!$date || $date->format('Y-m-d')!==$day || $day<$min || $day>$today || $to<$from) {
                    throw new Problem('请选择最近 90 天内有效的起止日期。');
                }
            }
            $end = strtotime($to);
            $range = 1+(int)(($end-strtotime($from))/86400);
        } else {
            if (!in_array($range,[1,7,14,30,90],true)) {
                throw new Problem('请选择今天或最近 7、14、30、90 天。');
            }
            $end = $now;
        }
        (new Audience($this->db))->prune($now);
        $this->db->pdo->beginTransaction();
        try {
            $period = $this->period($end,$range);
            $from = $period['from'];
            $to = $period['to'];
            $bands = self::BANDS;
            $areas = $this->areas($from,$to);
            $singles = $returning = 0;
            foreach ($areas as $area) {
                $singles += $area['hits'][0];
                $returning += $area['ips']-$area['days'][0];
            }
            $breakdowns = [];
            foreach ($this->db->rows("SELECT dimension,bucket,sum(views) AS views FROM daily_breakdowns
                WHERE day BETWEEN ? AND ? AND dimension<>'hour' GROUP BY dimension,bucket ORDER BY views DESC,bucket",[$from,$to]) as $row) {
                $breakdowns[$row['dimension']][] = ['key'=>$row['bucket'],'views'=>$row['views']];
            }
            $hours = array_fill(0,7,array_fill(0,24,0));
            foreach ($this->db->rows("SELECT strftime('%w',day) AS week,bucket,sum(views) AS views FROM daily_breakdowns
                WHERE day BETWEEN ? AND ? AND dimension='hour' GROUP BY week,bucket",[$from,$to]) as $item) {
                $hours[((int)$item['week']+6)%7][(int)$item['bucket']] = $item['views'];
            }
            $result = $period + $this->active($now) + compact('areas','bands','breakdowns','hours','singles','returning','min','today') + [
                'pages'=>$this->pages($from,$to),
                'earliest'=>$this->db->value('SELECT min(day) FROM daily_addresses'),
                'geo'=>(new GeoDatabase($this->db))->status(),
            ];
            $this->db->pdo->commit();
            return $result;
        } catch (\Throwable $e) {
            $this->db->pdo->rollBack();
            throw $e;
        }
    }
}
