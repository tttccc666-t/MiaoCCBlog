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

    public function rss(): string
    {
        $xml = $this->document();
        $xml->startElement('rss');
        $xml->writeAttribute('version', '2.0');
        $xml->writeAttribute('xmlns:atom', 'http://www.w3.org/2005/Atom');
        $xml->startElement('channel');
        $xml->writeElement('title', $this->site->config['name'] . ' · ' . $this->site->config['author']);
        $xml->writeElement('link', $this->site->base . '/');
        $xml->writeElement('description', $this->site->config['description'] ?: $this->site->config['name']);
        $xml->writeElement('language', 'zh-CN');
        $xml->startElement('atom:link');
        $xml->writeAttribute('href', $this->site->base . '/feed.xml');
        $xml->writeAttribute('rel','self');
        $xml->writeAttribute('type','application/rss+xml');
        $xml->endElement();
        foreach ($this->db->run('SELECT * FROM published_posts ORDER BY published_at DESC,id DESC LIMIT 30') as $post) {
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
        foreach (['/','/archives','/tags','/about'] as $path) {
            $entry($path);
        }
        if ($this->site->config['guestbook']) {
            $entry('/guestbook');
        }
        foreach ($this->db->run('SELECT slug,updated_at,published_at FROM published_posts ORDER BY id DESC') as $post) {
            $entry(Posts::path($post['slug']), max($post['updated_at'],$post['published_at']));
        }
        $xml->endDocument();
        return $xml->outputMemory();
    }
}
