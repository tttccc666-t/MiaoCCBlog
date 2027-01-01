<?php
declare(strict_types=1);

namespace Miao;

/** Home-only queries. Archives, category listings and article feeds retain their own pagination. */
final class HomeFeed
{
    public function __construct(private readonly Database $db) {}

    public function timeline(int $page, int $size, bool $onlyMoments = false): array
    {
        // Sort globally before paginating. The two tables can have identical IDs and timestamps.
        $sql = "SELECT 'moment' AS kind,id,slug,title,cover,published_at,0 AS pinned,
                       '' AS category,'' AS summary,length(body) AS characters,body
                FROM public_entries WHERE kind='moment'";
        $count = "SELECT count(*) FROM public_entries WHERE kind='moment'";
        if (!$onlyMoments) {
            $sql .= " UNION ALL SELECT 'post',id,slug,title,cover,published_at,pinned,
                       category,summary,length(body),'' FROM published_posts";
            $count = "SELECT ($count) + (SELECT count(*) FROM published_posts)";
        }
        $total = (int)$this->db->value($count);
        $offset = ($page-1)*$size;
        $items = $this->db->rows("$sql ORDER BY pinned DESC,published_at DESC,kind DESC,id DESC LIMIT $size OFFSET $offset");
        return ['items'=>$items,'total'=>$total,'page'=>$page,'pages'=>(int)ceil($total/$size)];
    }

    public function highlights(array $config): array
    {
        $pages = $config['homePages'] ? $this->db->rows("SELECT kind,slug,title,cover,substr(body,1,2048) AS body,cards
            FROM public_entries WHERE kind='page' ORDER BY position,id LIMIT 4") : [];
        foreach ($pages as $index=>&$page) {
            $page['cards'] = $index===0 ? array_slice(json_decode($page['cards'],true,32,JSON_THROW_ON_ERROR),0,3) : [];
            $page['excerpt'] = $page['cards'] ? '' : Markdown::excerpt($page['body']);
            unset($page['body']);
        }
        unset($page);
        $series = $config['homeSeries'] ? $this->db->rows('SELECT slug,title,cover,total,status FROM public_series
            ORDER BY pinned DESC,published_at DESC,id DESC LIMIT 3') : [];
        $files = $config['homeFiles'] ? $this->db->rows('SELECT url,title,note FROM file_links WHERE listed=1
            ORDER BY pinned DESC,updated_at DESC,id DESC LIMIT 3') : [];
        return array_filter(compact('pages','series','files'));
    }
}
