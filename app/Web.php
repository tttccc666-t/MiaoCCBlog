<?php
declare(strict_types=1);

namespace Miao;

final class Web
{
    private readonly Site $site;
    private readonly Posts $posts;
    private readonly Discussion $discussion;

    public function __construct(private readonly Database $db)
    {
        $this->site = new Site($db);
        $this->posts = new Posts($db);
        $this->discussion = new Discussion($db, $this->site);
    }

    public function run(string $path, string $method): void
    {
        $site = $this->site;
        $config = $site->config;
        if ($path === '/me' || $path === '/me/') {
            Http::headers(true);
            if (in_array($method, ['GET','HEAD'], true)) {
                $destination = (new StudioBookmark($this->db, $site))->destination();
                if ($destination !== null) {
                    header('Location: ' . $destination, true, 303);
                    return;
                }
            }
            // Unknown browsers get the ordinary missing page, never a sign-in hint.
        }
        if (str_starts_with($path, '/studio-')) {
            $auth = new Auth($this->db, $site);
            $entrance = $auth->entrance();
            if ($path === $entrance || str_starts_with($path, $entrance . '/api/')) {
                Http::headers(true);
                $auth->start();
                $studio = new Studio($this->db, $site, $auth, $this->posts, $this->discussion);
                if ($path !== $entrance) {
                    Http::json($studio->api(substr($path, strlen($entrance) + 5), $method));
                }
                if (!in_array($method, ['GET','HEAD'], true)) {
                    throw new Problem('请刷新页面。', 405);
                }
                require dirname(__DIR__) . '/templates/studio.php';
                return;
            }
        }
        if (str_starts_with($path, '/api/')) {
            $this->api($path, $method);
            return;
        }
        if (!in_array($method, ['GET','HEAD'], true)) {
            throw new Problem('请求方法不支持。', 405);
        }
        if ($path === '/licenses.txt') {
            header('Content-Type: text/plain; charset=utf-8');
            $root = dirname(__DIR__);
            foreach (['/LICENSE','/THIRD_PARTY_NOTICES.md','/public/build/.vite/notices.txt'] as $file) {
                if (is_file($root.$file)) {
                    readfile($root.$file);
                    echo "\n\n";
                }
            }
            return;
        }
        if (in_array($path, ['/feed.xml','/rss.xml','/atom.xml','/feed.json','/sitemap.xml','/robots.txt'], true)) {
            $feeds = new Feeds($this->db, $site);
            if ($path === '/robots.txt') {
                header('Content-Type: text/plain; charset=utf-8');
                echo "User-agent: *\nAllow: /\nDisallow: /api/\nSitemap: " . $site->base . "/sitemap.xml\n";
            } elseif ($path === '/sitemap.xml') {
                header('Content-Type: application/xml; charset=utf-8');
                echo $feeds->sitemap();
            } elseif ($path === '/atom.xml') {
                header('Content-Type: application/atom+xml; charset=utf-8');
                echo $feeds->atom();
            } elseif ($path === '/feed.json') {
                header('Content-Type: application/feed+json; charset=utf-8');
                echo $feeds->json();
            } else {
                header('Content-Type: application/rss+xml; charset=utf-8');
                echo $feeds->rss(category:Http::query('category',32),tag:Http::query('tag',28));
            }
            return;
        }
        $posts = $this->posts;
        $columns = new Series($this->db);
        $series = $membership = null;
        if (preg_match('~^/series/([^/]+)(/feed\.xml)?$~D',$path,$match)) {
            $series = $columns->find($match[1]);
            if (!$series && ($alias = $columns->redirect($match[1])) !== null) {
                header('Location: '.Series::path($alias).($match[2] ?? ''),true,302);
                return;
            }
            if (isset($match[2]) && $series) {
                $feed = (new Feeds($this->db,$site))->rss($series['id']);
                header('Content-Type: application/rss+xml; charset=utf-8');
                echo $feed;
                return;
            }
        }
        $page = Input::page($_GET['page'] ?? 1);
        $q = $tag = $category = '';
        $nav = $path;
        $canonical = $site->base . $path;
        $description = $config['description'] ?: $config['tagline'];
        $picture = $config['banner'] ?: Art::path('day');
        $navItems = ['/' => '首页', '/archives' => '归档', '/tags' => '标签', '/guestbook' => '留言', '/about' => '关于'];
        if (!$config['guestbook']) {
            unset($navItems['/guestbook']);
        }
        $entries = new Entries($this->db);
        $hasSeries = $columns->available();
        $files = new FileLinks($this->db);
        $hasFiles = $files->available();
        $more = ($hasSeries ? ['/series'=>'专栏'] : []) + ($hasFiles ? ['/files'=>'文件分享'] : []) + $entries->navigation();
        $title = $navItems[$path] ?? '';
        $entry = null;
        $section = ltrim($path,'/') ?: 'home';
        $home = $path === '/';
        $view = 'listing';
        $article = null;
        $thread = null;
        $filters = [];
        $anchor = '';
        $highlights = [];
        if ($home) {
            $category = Http::query('category', 32);
            $categories = $posts->categories();
            $feed = new HomeFeed($this->db);
            $mixed = $config['homeMoments'] && isset($more['/moments']);
            $type = $category!=='' ? 'posts' : ($mixed ? Http::query('type') : '');
            if (!in_array($type,['posts','moments'],true)) {
                $type = '';
            }
            $title = $category !== '' ? $category : (['posts'=>'文章','moments'=>'说说'][$type] ?? $config['author']);
            $filters = $category!=='' ? ['category'=>$category] : ($type ? ['type'=>$type] : []);
            $anchor = '#posts';
            $list = $mixed && $type!=='posts'
                ? $feed->timeline($page,$config['perPage'],$type==='moments')
                : $posts->listing($page,$config['perPage'],$category,home:true);
            if ($page===1 && !$filters) {
                $highlights = $feed->highlights($config);
            }
        } elseif ($path === '/archives') {
            $view = 'archives';
            $list = $posts->listing($page, 60);
        } elseif ($path === '/series') {
            $view = 'series';
            $section = 'series-index';
            $title = '专栏';
            $list = $columns->listing($page);
        } elseif ($series) {
            $view = $section = 'series';
            $nav = '/series';
            $canonical = $site->base . Series::path($series['slug']);
            $title = $series['title'];
            $description = $series['summary'] ?: $title;
            $picture = $series['cover'] ?: $picture;
            $chapters = $columns->chapters($series['id']);
            if (!$chapters) {
                throw new Problem('专栏不存在。',404);
            }
        } elseif ($path === '/tags') {
            $tag = Http::query('tag', 28);
            $tags = $posts->allTags();
            if ($tag !== '') {
                $filters = ['tag'=>$tag];
                $title = '#' . $tag;
            }
            $list = $posts->listing($page, $config['perPage'], tag: $tag);
        } elseif ($path === '/search') {
            $q = Http::query('q');
            $title = $q === '' ? '搜索' : '搜索 · ' . $q;
            $filters = ($q!=='' ? ['q'=>$q] : []) + Search::filters();
            $view = 'search';
            $list = (new Search($this->db))->listing($q,$page,$config['perPage'],$filters);
            header('X-Robots-Tag: noindex');
        } elseif ($path === '/guestbook' && $config['guestbook']) {
            $view = 'guestbook';
            $thread = $this->discussion->thread(null, $page);
        } elseif ($path === '/about') {
            $view = 'about';
        } elseif ($path === '/preview') {
            Http::headers(true);
            header("Content-Security-Policy: img-src 'self'",false);
            $view = 'preview';
            $title = '限时试读';
            $canonical = '';
        } elseif ($path === '/files' && $hasFiles) {
            $view = 'files';
            $title = '文件分享';
            $list = $files->listing($page);
        } elseif ($path === '/library') {
            $view = 'library';
            $title = '我的书架';
            $canonical = '';
            header('X-Robots-Tag: noindex');
        } elseif ($path === '/subscribe') {
            $view = 'subscribe';
            $title = '订阅博客';
            $categories = $posts->categories();
            $topicTags = array_column($posts->allTags(),'tag');
            if ($hasSeries) {
                $list = $columns->listing($page);
            }
        } elseif ($path === '/moments') {
            $view = 'moments';
            $title = '说说';
            $list = $entries->listing('moment',$page);
        } elseif (preg_match('~^/moments/([1-9][0-9]{0,15})$~D',$path,$m) && ($entry = $entries->find('moment',(int)$m[1]))) {
            $view = 'moments';
            $section = 'moment';
            $nav = '/moments';
            $title = '说说 · ' . date('Y.m.d H:i',$entry['published_at']);
            $picture = $entry['cover'] ?: $picture;
            $description = Markdown::excerpt($entry['body']) ?: $description;
        } elseif (preg_match('~^/page/([^/]+)$~D',$path,$m) && ($entry = $entries->find('page',$m[1]))) {
            $section = $view = 'page';
            $nav = Entries::path($entry);
            $canonical = $site->base . $nav;
            $title = $entry['title'];
            $picture = $entry['cover'] ?: $picture;
            $description = Markdown::excerpt($entry['body']) ?: $description;
        } elseif (preg_match('~^/post/([^/]+)$~D', $path, $matches) && ($article = $posts->find($matches[1]))) {
            $section = $view = 'post';
            $related = $posts->related($article);
            $nav = '/';
            $title = $article['title'];
            $canonical = $site->base . Posts::path($article['slug']);
            $description = $article['summary'] ?: Markdown::excerpt($article['body']);
            $picture = $article['cover'] ?: $picture;
            $tags = $posts->tags($article['id']);
            $membership = $columns->forPost($article['id']);
            if ($membership) {
                $prev = $membership['chapters'][$membership['index']-1] ?? null;
                $next = $membership['chapters'][$membership['index']+1] ?? null;
            } else {
                $prev = $posts->adjacent($article, false);
                $next = $posts->adjacent($article, true);
            }
            if ($config['comments'] && $article['comments_enabled']) {
                $thread = $this->discussion->thread($article['id'], $page);
            }
        } elseif (isset($matches[1]) && ($redirect = $posts->redirect($matches[1])) !== null) {
            header('Location: ' . Posts::path($redirect) . ($page>1 ? '?page=' . $page : ''), true, 302);
            return;
        } else {
            $view = 'missing';
            $title = '页面未找到';
            $canonical = '';
            http_response_code(404);
        }

        if ($page > 1 && isset($list)) {
            $filters['page'] = $page;
        }
        if ($filters) {
            $canonical .= '?' . http_build_query($filters, '', '&', PHP_QUERY_RFC3986);
        }
        $frames = (new Library($this->db))->frames([
            $config['banner'],$config['nightBanner'],$article['cover'] ?? '',$entry['cover'] ?? '',$series['cover'] ?? '',
            ...array_column($list['items'] ?? [],'cover'),
            ...array_column($highlights['pages'] ?? [],'cover'),...array_column($highlights['series'] ?? [],'cover'),
        ]);
        $title = $title . ' · ' . $config['name'];
        require dirname(__DIR__) . '/templates/site.php';
    }

    private function api(string $path, string $method): never
    {
        if ($method === 'GET') {
            if ($path === '/api/search') {
                $q = Http::query('q');
                Http::json((new Search($this->db))->listing($q,1,8,Search::filters()));
            }
            if ($path === '/api/likes') {
                Http::json($this->discussion->likes((int)Http::query('post'), false));
            }
        } elseif ($method === 'POST') {
            $data = Http::body($this->site);
            if ($path === '/api/review') {
                Http::headers(true);
                $this->db->limit('read-review',60,60);
                Http::json((new ReviewLinks($this->db))->read($data));
            }
            if ($path === '/api/view' && $this->site->config['analytics']) {
                Http::json((new Overview($this->db))->view($data,$this->site->config['audience']));
            }
            if ($path === '/api/messages') {
                Http::json($this->discussion->submit($data), 201);
            }
            if ($path === '/api/likes') {
                Http::json($this->discussion->likes((int)($data['post'] ?? 0), true));
            }
        }
        throw new Problem('接口不存在。', 404);
    }
}
