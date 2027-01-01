<?php
declare(strict_types=1);

namespace Miao;

use XMLWriter;

final class Feeds
{
    public function __construct(private readonly Database $db, private readonly Site $site) {}

    private function document(): XMLWriter
    {
        $xml = new XMLWriter();
        $xml->openMemory();
        $xml->setIndent(true);
        $xml->startDocument('1.0', 'UTF-8');
        return $xml;
    }

    public function rss(?int $seriesId = null): string
    {
        $series = null;
        if ($seriesId !== null) {
            $series = $this->db->row('SELECT * FROM public_series WHERE id=?',[$seriesId])
                ?? throw new Problem('专栏不存在。',404);
        }
        $base = $this->site->base;
        $path = $series ? Series::path($series['slug']) : '';
        $xml = $this->document();
        $xml->startElement('rss');
        $xml->writeAttribute('version', '2.0');
        $xml->writeAttribute('xmlns:atom', 'http://www.w3.org/2005/Atom');
        $xml->startElement('channel');
        $xml->writeElement('title', $this->site->config['name'] . ' · ' . ($series['title'] ?? $this->site->config['author']));
        $xml->writeElement('link', $base . ($path ?: '/'));
        $xml->writeElement('description', ($series['summary'] ?? $this->site->config['description'])
            ?: ($series['title'] ?? $this->site->config['name']));
        $xml->writeElement('language', 'zh-CN');
        $xml->startElement('atom:link');
        $xml->writeAttribute('href', $base . $path . '/feed.xml');
        $xml->writeAttribute('rel','self');
        $xml->writeAttribute('type','application/rss+xml');
        $xml->endElement();
        $posts = $series ? $this->db->rows('SELECT p.* FROM published_posts p
            JOIN series_posts c ON c.post_id=p.id JOIN public_series s ON s.id=c.series_id
            WHERE s.id=? ORDER BY p.published_at DESC,p.id DESC LIMIT 30',[$seriesId]) : $this->recent();
        foreach ($posts as $post) {
            $url = $this->site->base . Posts::path($post['slug']);
            $xml->startElement('item');
            $xml->writeElement('title', $post['title']);
            $xml->writeElement('link', $url);
            $xml->startElement('guid');
            $xml->writeAttribute('isPermaLink','false');
            $xml->text($this->site->base . '/?post=' . $post['id']);
            $xml->endElement();
            $xml->writeElement('pubDate', date(DATE_RSS, $post['published_at']));
            $xml->writeElement('category', $post['category']);
            $xml->writeElement('description', $post['summary'] ?: Markdown::excerpt($post['body']));
            $xml->endElement();
        }
        $xml->endDocument();
        return $xml->outputMemory();
    }

    private function recent(): array
    {
        return $this->db->rows('SELECT * FROM published_posts ORDER BY published_at DESC,id DESC LIMIT 30');
    }

    public function atom(): string
    {
        $xml = $this->document();
        $xml->startElement('feed');
        $xml->writeAttribute('xmlns','http://www.w3.org/2005/Atom');
        $xml->writeElement('id',$this->site->base . '/');
        $xml->writeElement('title',$this->site->config['name'] . ' · ' . $this->site->config['author']);
        $xml->startElement('author');
        $xml->writeElement('name',$this->site->config['author']);
        $xml->endElement();
        $link = static function (string $rel, string $url) use ($xml) {
            $xml->startElement('link');
            $xml->writeAttribute('rel',$rel);
            $xml->writeAttribute('href',$url);
            $xml->endElement();
        };
        $link('self',$this->site->base . '/atom.xml');
        $link('alternate',$this->site->base . '/');
        $recent = $this->recent();
        $updated = $this->site->updated;
        foreach ($recent as $post) {
            $updated = max($updated,$post['updated_at'],$post['published_at']);
        }
        $xml->writeElement('updated',date(DATE_ATOM,$updated));
        foreach ($recent as $post) {
            $xml->startElement('entry');
            $xml->writeElement('id',$this->site->base . '/?post=' . $post['id']);
            $xml->writeElement('title',$post['title']);
            $link('alternate',$this->site->base . Posts::path($post['slug']));
            $xml->writeElement('published',date(DATE_ATOM,$post['published_at']));
            $xml->writeElement('updated',date(DATE_ATOM,max($post['updated_at'],$post['published_at'])));
            $xml->writeElement('summary',$post['summary'] ?: Markdown::excerpt($post['body']));
            $xml->endElement();
        }
        $xml->endDocument();
        return $xml->outputMemory();
    }

    public function json(): string
    {
        $posts = new Posts($this->db);
        $items = [];
        foreach ($this->recent() as $post) {
            $item = [
                'id'=>$this->site->base . '/?post=' . $post['id'],
                'url'=>$this->site->base . Posts::path($post['slug']),
                'title'=>$post['title'],
                'content_text'=>$post['summary'] ?: Markdown::excerpt($post['body']) ?: $post['title'],
                'date_published'=>date(DATE_ATOM,$post['published_at']),
                'date_modified'=>date(DATE_ATOM,max($post['updated_at'],$post['published_at'])),
                'tags'=>$posts->tags($post['id']),
            ];
            if ($post['cover']) {
                $item['image'] = $this->site->base . $post['cover'];
            }
            $items[] = $item;
        }
        return Input::json([
            'version'=>'https://jsonfeed.org/version/1.1',
            'title'=>$this->site->config['name'] . ' · ' . $this->site->config['author'],
            'home_page_url'=>$this->site->base . '/', 'feed_url'=>$this->site->base . '/feed.json',
            'description'=>$this->site->config['description'], 'language'=>'zh-CN',
            'authors'=>[['name'=>$this->site->config['author'],'url'=>$this->site->base . '/about']],
            'items'=>$items,
        ]);
    }

    public function sitemap(): string
    {
        $xml = $this->document();
        $xml->startElement('urlset');
        $xml->writeAttribute('xmlns','http://www.sitemaps.org/schemas/sitemap/0.9');
        $entry = function (string $path, ?int $time = null) use ($xml) {
            $xml->startElement('url');
            $xml->writeElement('loc', $this->site->base . $path);
            if ($time) {
                $xml->writeElement('lastmod', date(DATE_ATOM, $time));
            }
            $xml->endElement();
        };
        foreach (['/','/archives','/tags','/about','/subscribe'] as $path) {
            $entry($path);
        }
        if ($this->site->config['guestbook']) {
            $entry('/guestbook');
        }
        if ($this->db->value("SELECT 1 FROM public_entries WHERE kind='moment' LIMIT 1")) {
            $entry('/moments');
        }
        if ((new Series($this->db))->available()) {
            $entry('/series');
            foreach ($this->db->run('SELECT slug,modified_at FROM public_series ORDER BY id DESC') as $item) {
                $entry(Series::path($item['slug']),$item['modified_at']);
            }
        }
        foreach ($this->db->run('SELECT id,kind,slug,updated_at FROM public_entries ORDER BY id DESC') as $item) {
            $entry(Entries::path($item), $item['updated_at']);
        }
        foreach ($this->db->run('SELECT slug,updated_at,published_at FROM published_posts ORDER BY id DESC') as $post) {
            $entry(Posts::path($post['slug']), max($post['updated_at'],$post['published_at']));
        }
        $xml->endDocument();
        return $xml->outputMemory();
    }
}
