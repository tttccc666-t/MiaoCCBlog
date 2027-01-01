<?php
declare(strict_types=1);

namespace Miao;

final class Site
{
    public const DEFAULTS = [
        'name' => '喵.cc',
        'author' => 'Fsun_God',
        'tagline' => '写点代码，听点音乐，记录生活的碎片。',
        'description' => '喵.cc 是 Fsun_God 的个人博客，记录代码、音乐和生活。',
        'about' => "你好，我是 **Fsun_God**。欢迎来到喵.cc！\n\n这里是我的个人博客，写点代码，听点音乐，也记录生活的碎片。\n\n欢迎通过下面的链接找到我。",
        'footer' => '',
        'comments' => true,
        'guestbook' => true,
        'perPage' => 9,
        'homeMoments' => true,
        'homePages' => true,
        'homeSeries' => true,
        'homeFiles' => true,
        'analytics' => false,
        'audience' => false,
        'notice' => '',
        'noticeLink' => '',
        'noticeUntil' => null,
        'accent' => 'mint',
        'logo' => '',
        'banner' => '',
        'nightBanner' => '',
    ];

    public const DEFAULT_LINKS = [
        ['icon' => 'bilibili', 'name' => 'bilibili', 'url' => 'https://space.bilibili.com/3546658117781564'],
        ['icon' => 'github', 'name' => 'GitHub', 'url' => 'https://github.com/tttccc666-t'],
        ['icon' => 'afdian', 'name' => '爱发电', 'url' => 'https://afdian.com/a/Fsg258'],
    ];

    public const ICONS = [
        'bilibili' => '哔哩哔哩', 'github' => 'GitHub', 'afdian' => '爱发电', 'globe' => '网站',
        'mail' => '邮箱', 'sinaweibo' => '微博', 'zhihu' => '知乎', 'telegram' => 'Telegram',
        'x' => 'X', 'youtube' => 'YouTube', 'discord' => 'Discord', 'mastodon' => 'Mastodon',
        'instagram' => 'Instagram', 'tiktok' => 'TikTok', 'rss' => 'RSS',
    ];

    public readonly array $config;
    public readonly array $links;
    public readonly string $base;
    public readonly int $updated;

    public function __construct(private readonly Database $db)
    {
        $site = $db->row('SELECT * FROM site WHERE id=1');
        if (!$site) {
            throw new \RuntimeException('未初始化站点');
        }
        $this->config = json_decode($site['config'], true, 32, JSON_THROW_ON_ERROR) + self::DEFAULTS;
        $this->links = json_decode($site['links'], true, 32, JSON_THROW_ON_ERROR);
        $this->base = $site['base_url'];
        $this->updated = $site['updated_at'];
    }

    /** Keep changes to different settings, but never silently replace another editor's work. */
    public function update(string $section, array $data): array
    {
        return $this->db->write(function () use ($section,$data) {
            $latest = new self($this->db);
            $original = $data['original'] ?? null;
            if ($section === 'links') {
                if (is_array($original) && $original !== $latest->links) {
                    throw new Problem('另一窗口已更新链接列表。请先复制本次改动，再刷新页面核对。',409);
                }
                return $latest->saveLinks($data['links'] ?? null);
            }
            if ($section !== 'settings') {
                throw new Problem('未知设置。');
            }
            if (is_array($original)) {
                foreach ($latest->config as $key=>$current) {
                    if (!array_key_exists($key,$original) || !array_key_exists($key,$data)) {
                        $data[$key] = $current;
                    } elseif ($original[$key] !== $current) {
                        if ($data[$key] !== $original[$key] && $data[$key] !== $current) {
                            throw new Problem('另一窗口修改了同一项设置。请先复制本次改动，再刷新页面核对。',409);
                        }
                        $data[$key] = $current;
                    }
                }
            }
            return $latest->saveSettings($data);
        });
    }

    public function saveSettings(array $data): array
    {
        $data += $this->config;
        $config = [];
        foreach ([
            'name' => [24, '站点名称'], 'author' => [32, '显示名称'], 'tagline' => [80, '首页签名'],
            'notice' => [180, '首页公告'],
            'description' => [200, '站点描述'], 'about' => [20000, '关于页'], 'footer' => [120, '页脚'],
        ] as $name => [$max, $label]) {
            $config[$name] = Input::text($data[$name] ?? '', $max, $label, in_array($name, ['name','author'], true));
        }
        foreach (['comments','guestbook','homeMoments','homePages','homeSeries','homeFiles'] as $key) {
            $config[$key] = (bool)($data[$key] ?? true);
        }
        $config['analytics'] = $data['analytics'] === true;
        $config['audience'] = $data['audience'] === true;
        $config['noticeLink'] = $data['noticeLink'] === '' ? '' : Input::url($data['noticeLink']);
        $expiry = $data['noticeUntil'];
        if ($expiry !== null && (!is_int($expiry) || $expiry < 1 || $expiry > 253402271999)) {
            throw new Problem('公告截止时间无效。');
        }
        $config['noticeUntil'] = $expiry;
        $config['accent'] = in_array($data['accent'],['mint','sakura','violet'],true) ? $data['accent'] : 'mint';
        $config['perPage'] = min(30, max(1, (int)($data['perPage'] ?? 9)));
        foreach (['logo','banner','nightBanner'] as $key) {
            $config[$key] = Media::validate($this->db, $data[$key] ?? '');
        }
        $this->db->run('UPDATE site SET config=?,updated_at=? WHERE id=1', [Input::json($config),time()]);
        return $config;
    }

    public function saveLinks(mixed $items): array
    {
        if (!is_array($items) || !array_is_list($items) || count($items) > 32) {
            throw new Problem('最多可以设置 32 个个人链接。');
        }
        $links = [];
        foreach ($items as $link) {
            $icon = Input::text($link['icon'] ?? 'globe', 100, '图标', true);
            if (!isset(self::ICONS[$icon])) {
                $icon = Media::validate($this->db, $icon);
            }
            $links[] = [
                'icon' => $icon,
                'name' => Input::text($link['name'] ?? '', 32, '链接名称', true),
                'url' => Input::url($link['url'] ?? '', true),
            ];
        }
        $this->db->run('UPDATE site SET links=?,updated_at=? WHERE id=1', [Input::json($links), time()]);
        return $links;
    }
}
