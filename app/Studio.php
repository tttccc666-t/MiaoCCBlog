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
            'logo' => $this->site->config['logo'] ?: Art::path('avatar'),
        ];
        if ($data['authenticated'] && !$data['mustChange']) {
            $data += [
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
                'posts' => $this->posts->manage(['q' => Http::query('q'), 'state' => Http::query('state'), 'page' => Http::query('page')]),
                'post' => $this->posts->edit((int)Http::query('id')),
                'messages' => $this->discussion->manage(['state' => Http::query('state'), 'page' => Http::query('page')]),
                default => throw new Problem('页面不存在。', 404),
            };
        }
        $data = Http::body($this->site, $endpoint === 'upload');
        $this->auth->verifyCsrf();
        if ($endpoint === 'login') {
            $this->auth->login($data);
            return $this->data();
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
            'save' => $this->posts->save($data),
            'transition' => $this->posts->transition($data),
            'moderate' => $this->discussion->moderate($data),
            'settings' => $this->site->saveSettings($data),
            'links' => $this->site->saveLinks($data['links'] ?? null),
            'upload' => Media::upload($this->db),
            'preview' => ['html' => Markdown::html(Input::text($data['body'] ?? '', 150000, '正文'))],
            'export' => $this->export(),
            default => throw new Problem('页面不存在。', 404),
        };
    }

    private function export(): array
    {
        $posts = $this->db->rows('SELECT * FROM posts ORDER BY id');
        foreach ($posts as &$post) {
            $post['tags'] = $this->posts->tags($post['id']);
        }
        return [
            'exported_at' => date(DATE_ATOM),
            'config' => $this->site->config, 'links' => $this->site->links,
            'posts' => $posts, 'messages' => $this->db->rows('SELECT * FROM messages ORDER BY id'),
        ];
    }
}
