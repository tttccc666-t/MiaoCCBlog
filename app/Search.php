<?php
declare(strict_types=1);

namespace Miao;

/** Shared results and ranking for the quick finder and the paginated search page. */
final class Search
{
    public const KINDS = ['post'=>'文章','series'=>'专栏','moment'=>'说说','page'=>'独立页面'];
    public const PERIODS = ['7'=>'近 7 天','30'=>'近 30 天','365'=>'近一年'];
    public const ORDERS = ['newest'=>'最新发布','oldest'=>'最早发布'];

    public function __construct(private readonly Database $db) {}

    public static function filters(): array
    {
        $filters = [];
        foreach (['kind'=>self::KINDS,'period'=>self::PERIODS,'order'=>self::ORDERS] as $key=>$allowed) {
            $value = Http::query($key,16);
            if (isset($allowed[$value])) {
                $filters[$key] = $value;
            }
        }
        return $filters;
    }

    public function listing(string $term, int $page, int $size,array $filters=[]): array
    {
        $size = max(1,min(30,$size));
        $page = Input::page($page);
        $offset = ($page-1)*$size;
        // Public views enforce visibility even for scheduled and recycled content.
        $where = <<<'SQL'
            FROM (
                SELECT id,'post' AS kind,slug,title,summary,body,category,published_at,
                    CASE WHEN :term='' OR instr(lower(title),lower(:term)) THEN 3
                        WHEN instr(lower(category),lower(:term)) OR EXISTS
                            (SELECT 1 FROM post_tags t WHERE t.post_id=p.id AND instr(lower(t.tag),lower(:term))) THEN 2
                        WHEN instr(lower(summary),lower(:term)) OR instr(lower(body),lower(:term)) THEN 1 ELSE 0 END AS score
                    FROM published_posts p
                UNION ALL
                SELECT id,kind,slug,title,'',body,CASE WHEN kind='page' THEN '独立页面' ELSE '说说' END,published_at,
                    CASE WHEN :term='' OR instr(lower(title),lower(:term)) THEN 3
                        WHEN kind='page' AND EXISTS (SELECT 1 FROM json_each(cards) AS card
                            WHERE instr(lower(json_extract(card.value,'$.title')),lower(:term))
                               OR instr(lower(json_extract(card.value,'$.description')),lower(:term))) THEN 2
                        WHEN instr(lower(body),lower(:term)) THEN 1 ELSE 0 END AS score
                    FROM public_entries
                UNION ALL
                SELECT id,'series',slug,title,summary,summary,'专栏',published_at,
                    CASE WHEN :term='' OR instr(lower(title),lower(:term)) THEN 3
                        WHEN instr(lower(summary),lower(:term)) THEN 1 ELSE 0 END AS score
                    FROM public_series
            ) WHERE score>0
            SQL;
        $params = ['term'=>$term];
        if (isset(self::KINDS[$filters['kind'] ?? ''])) {
            $where .= ' AND kind=:kind';
            $params['kind'] = $filters['kind'];
        }
        if (isset(self::PERIODS[$filters['period'] ?? ''])) {
            $where .= ' AND published_at>=CAST(:since AS INTEGER)';
            $params['since'] = time()-86400*(int)$filters['period'];
        }
        $order = match ($filters['order'] ?? '') {
            'oldest'=>'published_at,kind,id',
            'newest'=>'published_at DESC,kind,id DESC',
            default=>'score DESC,published_at DESC,kind,id DESC',
        };
        $total = $this->db->value("SELECT count(*) $where",$params);
        $items = $this->db->rows("SELECT id,kind,slug,title,category,published_at,
            CASE WHEN summary<>'' AND (:term='' OR instr(lower(summary),lower(:term))) THEN summary END AS summary,
            substr(body,max(1,instr(lower(body),lower(:term))-32),200) AS snippet
            $where ORDER BY $order LIMIT $size OFFSET $offset",$params);
        foreach ($items as &$item) {
            $item['url'] = match ($item['kind']) {
                'post'=>Posts::path($item['slug']),
                'series'=>Series::path($item['slug']),
                default=>Entries::path($item),
            };
            // Keep author-written summaries literal. Parse only the short, bounded body excerpt.
            $plain = $item['summary']!==null ? preg_replace('/\s+/u',' ',$item['summary'])
                : Markdown::excerpt(preg_replace('/!\[([^\]]*)\]\([^)]*\)/u','$1',$item['snippet']));
            unset($item['summary'],$item['snippet']);
            $item['excerpt'] = mb_strimwidth(trim($plain),0,195,'…');
            if ($item['kind']==='moment') {
                $item['title'] = mb_strimwidth($item['excerpt'],0,72,'…') ?: '图片说说';
                $item['excerpt'] = '';
            }
        }
        return ['items'=>$items,'page'=>$page,'pages'=>(int)ceil($total/$size),'total'=>$total];
    }
}
