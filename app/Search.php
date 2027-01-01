<?php
declare(strict_types=1);

namespace Miao;

/** Shared results and ranking for the quick finder and the paginated search page. */
final class Search
{
    public function __construct(private readonly Database $db) {}

    public function listing(string $term, int $page, int $size): array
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
        $total = $this->db->value("SELECT count(*) $where",$params);
        $items = $this->db->rows("SELECT id,kind,slug,title,category,published_at,
            CASE WHEN summary<>'' AND (:term='' OR instr(lower(summary),lower(:term))) THEN summary
                ELSE substr(body,max(1,instr(lower(body),lower(:term))-32),200) END AS excerpt
            $where ORDER BY score DESC,published_at DESC,kind,id DESC LIMIT $size OFFSET $offset",$params);
        foreach ($items as &$item) {
            $item['url'] = match ($item['kind']) {
                'post'=>Posts::path($item['slug']),
                'series'=>Series::path($item['slug']),
                default=>Entries::path($item),
            };
            $plain = preg_replace('/\s+/u',' ',preg_replace('/!\[([^\]]*)\]\([^)]*\)/u','$1',$item['excerpt']));
            $item['excerpt'] = mb_strimwidth(trim($plain),0,195,'…');
            if ($item['kind']==='moment') {
                $item['title'] = mb_strimwidth($item['excerpt'],0,72,'…') ?: '图片说说';
                $item['excerpt'] = '';
            }
        }
        return ['items'=>$items,'page'=>$page,'pages'=>(int)ceil($total/$size),'total'=>$total];
    }
}
