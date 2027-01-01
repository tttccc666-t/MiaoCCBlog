<?php
declare(strict_types=1);

namespace Miao;

final class Studio
{
    public function __construct(
        private readonly Database $db,
        private readonly Site $site,
        private readonly Auth $auth,
        private readonly Posts $posts,
        private readonly Discussion $discussion,
    ) {}

    public function data(): array
    {
        $data = $this->auth->state() + [
            'siteName' => $this->site->config['name'],
            'bookmark' => (new StudioBookmark($this->db, $this->site))->expiry(),
            'logo' => $this->site->config['logo'] ?: Art::path('avatar'),
        ];
        if ($data['authenticated'] && !$data['mustChange']) {
            $data += [
                'epub' => Epub::supported(),
                'security' => (new SecondFactor($this->db))->status(),
                'config' => $this->site->config, 'links' => $this->site->links, 'icons' => Site::ICONS,
                'art' => ['logo' => Art::path('avatar'), 'banner' => Art::path('day'), 'nightBanner' => Art::path('night')],
                'categories' => $this->db->run('SELECT DISTINCT category FROM posts WHERE deleted_at IS NULL ORDER BY category')
                    ->fetchAll(\PDO::FETCH_COLUMN),
                'pending' => $this->db->value("SELECT count(*) FROM messages WHERE status='pending'"),
            ];
        }
        return $data;
    }

    public function api(string $endpoint, string $method): mixed
    {
        if ($method === 'GET') {
            if ($endpoint === 'state') {
                return $this->data();
            }
            $this->auth->authorize();
            return match ($endpoint) {
                'gemini' => (new GeminiConfig($this->db))->status(),
                'reviews' => ['items'=>(new ReviewLinks($this->db))->active(),'now'=>time()],
                'series' => (new Series($this->db))->manage(),
                'files' => (new FileLinks($this->db))->listing(Input::page(Http::query('page')),true,Http::query('q',128)),
                'series-options' => (new Series($this->db))->options(),
                'series-edit' => (new Series($this->db))->edit((int)Http::query('id')),
                'series-posts' => (new Series($this->db))->candidates(Http::query('q'),Input::page(Http::query('page')),(int)Http::query('id')),
                'overview' => (new Overview($this->db))->data((int)(Http::query('range', 2) ?: 14)),
                'traffic' => (new Traffic($this->db))->report((int)(Http::query('range',2) ?: 14),Http::query('from',10),Http::query('to',10)),
                'traffic-active' => (new Traffic($this->db))->active(time()),
                'lookup' => $this->lookup(Http::query('q')),
                'entries' => (new Entries($this->db))->listing(Http::query('kind'), Input::page(Http::query('page')),
                    true, Http::query('state')==='trash', Http::query('state'), Http::query('q',128)),
                'entry' => (new Entries($this->db))->edit((int)Http::query('id')),
                'entry-copies' => (new EntryWriting($this->db))->copies(Http::query('kind'), isset($_GET['id']) ? (int)Http::query('id') : null),
                'entry-versions' => (new EntryWriting($this->db))->versions((int)Http::query('id')),
                'entry-snapshot' => (new EntryWriting($this->db))->snapshot((int)Http::query('id'),(int)Http::query('revision')),
                'images' => (new Library($this->db))->listing(Input::page(Http::query('page')), Http::query('q',140)),
                'image-usage' => (new Library($this->db))->usage(Http::query('path')),
                'versions' => (new Writing($this->db))->versions((int)Http::query('id')),
                'snapshot' => (new Writing($this->db))->snapshot((int)Http::query('id'),(int)Http::query('revision')),
                'copies' => (new Writing($this->db))->copies(isset($_GET['id']) ? (int)Http::query('id') : null),
                'recover' => (new Writing($this->db))->recover(Http::query('token')),
                'posts' => $this->posts->manage(['q' => Http::query('q'), 'state' => Http::query('state'), 'page' => Http::query('page')]),
                'post' => $this->posts->edit((int)Http::query('id')),
                'messages' => $this->discussion->manage(['state' => Http::query('state'), 'page' => Http::query('page')]),
                default => throw new Problem('页面不存在。', 404),
            };
        }
        $data = Http::body($this->site, $endpoint === 'upload');
        $this->auth->verifyCsrf();
        if ($endpoint === 'login') {
            $result = $this->auth->login($data);
            return empty($result['needsCode']) ? $this->data() : $result;
        }
        if ($endpoint === 'logout') {
            return $this->auth->logout();
        }
        if ($endpoint === 'account') {
            $this->auth->change($data);
            return $this->data();
        }
        $this->auth->authorize();
        return match ($endpoint) {
            'gemini-save' => (new GeminiConfig($this->db))->save($data),
            'diagnostics' => (new Doctor())->report(true),
            'geo-update' => (new GeoDatabase($this->db))->update(),
            'traffic-clear' => (new Audience($this->db))->clear($data),
            'review-create' => (new ReviewLinks($this->db))->create($data),
            'review-revoke' => (new ReviewLinks($this->db))->revoke($data),
            'publication-check' => (new PublicationCheck($this->db,$this->site))->inspect($data),
            'entry-check' => (new PublicationCheck($this->db,$this->site))->inspectEntry($data),
            'series-epub' => (new Epub($this->db,$this->site))->download($data),
            'series-save' => (new Series($this->db))->save($data),
            'file-save' => (new FileLinks($this->db))->save($data),
            'file-remove' => (new FileLinks($this->db))->remove($data),
            'series-transition' => (new Series($this->db))->transition($data),
            'gemini-models', 'gemini-test', 'gemini-write' => (new Gemini($this->db))->handle($endpoint,$data),
            'bookmark' => ['bookmark'=>$this->auth->bookmark(($data['enabled'] ?? false) === true)],
            'security' => $this->auth->security($data),
            'autosave' => (new Writing($this->db))->autosave($data),
            'discard' => (new Writing($this->db))->discard($data['token'] ?? ''),
            'entry-save' => (new Entries($this->db))->save($data),
            'entry-transition' => (new Entries($this->db))->transition($data),
            'entry-autosave' => (new EntryWriting($this->db))->autosave($data),
            'entry-recover' => (new EntryWriting($this->db))->recover($data['token'] ?? ''),
            'entry-discard' => (new EntryWriting($this->db))->discard($data),
            'image-edit' => (new Library($this->db))->describe($data),
            'image-delete' => (new Library($this->db))->remove((int)($data['id'] ?? 0)),
            'save' => $this->posts->save($data),
            'batch' => $this->posts->batch($data),
            'transition' => $this->posts->transition($data),
            'moderate' => $this->discussion->moderate($data),
            'settings', 'links' => $this->site->update($endpoint,$data),
            'upload' => Media::upload($this->db),
            'preview' => $this->preview($data),
            'export' => $this->export(),
            default => throw new Problem('页面不存在。', 404),
        };
    }

    private function preview(array $data): array
    {
        $result = ['html'=>Markdown::html(Input::text($data['body'] ?? '',150000,'正文',trim:false))];
        if (!empty($data['cover'])) {
            $path = Media::validate($this->db, $data['cover']);
            $result['frame'] = (new Library($this->db))->frames([$path])[$path] ?? null;
        }
        return $result;
    }

    /** The command palette may include private drafts. Never reuse public search here. */
    private function lookup(string $q): array
    {
        $term = trim($q);
        $items = $this->db->rows("SELECT * FROM (
            SELECT id,'post' AS kind,title,status,published_at,updated_at
            FROM posts p WHERE deleted_at IS NULL AND (?1='' OR instr(lower(title),lower(?1))
                OR instr(lower(category),lower(?1)) OR instr(lower(slug),lower(?1))
                OR EXISTS(SELECT 1 FROM post_tags t WHERE t.post_id=p.id AND instr(lower(t.tag),lower(?1))))
            UNION ALL
            SELECT id,kind,CASE WHEN title='' THEN substr(body,1,60) ELSE title END,
                CASE WHEN published_at IS NULL THEN 'draft' ELSE 'published' END,published_at,updated_at
            FROM entries WHERE deleted_at IS NULL AND (?1='' OR instr(lower(title),lower(?1))
                OR instr(lower(slug),lower(?1)) OR instr(lower(body),lower(?1)))
            UNION ALL
            SELECT id,'series',title,status,NULL,updated_at FROM series WHERE deleted_at IS NULL AND
                (?1='' OR instr(lower(title),lower(?1)) OR instr(lower(slug),lower(?1)))
        ) ORDER BY updated_at DESC,id DESC LIMIT 8", [$term]);
        return ['items'=>$items];
    }

    private function export(): array
    {
        $posts = $this->db->rows('SELECT * FROM posts ORDER BY id');
        foreach ($posts as &$post) {
            $post['tags'] = $this->posts->tags($post['id']);
        }
        $entries = $this->db->rows('SELECT * FROM entries ORDER BY id');
        foreach ($entries as &$entry) {
            $entry['cards'] = json_decode($entry['cards'],true,32,JSON_THROW_ON_ERROR);
        }
        return [
            'exported_at' => date(DATE_ATOM),
            'config' => $this->site->config, 'links' => $this->site->links,
            'entries' => $entries, 'images' => $this->db->rows('SELECT * FROM image_info ORDER BY id'),
            'aliases' => $this->db->rows('SELECT * FROM post_aliases ORDER BY post_id'),
            'series' => $this->db->rows('SELECT * FROM series ORDER BY id'),
            'file_links' => $this->db->rows('SELECT * FROM file_links ORDER BY id'),
            'series_posts' => $this->db->rows('SELECT * FROM series_posts ORDER BY series_id,position'),
            'series_aliases' => $this->db->rows('SELECT * FROM series_aliases ORDER BY series_id,slug'),
            'posts' => $posts, 'messages' => $this->db->rows('SELECT * FROM messages ORDER BY id'),
        ];
    }
}
