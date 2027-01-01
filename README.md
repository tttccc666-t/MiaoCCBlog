# 喵.cc

[Fsun_God 的个人博客](https://xn--i2r.cc/)。PHP 负责服务端渲染、管理接口和数据存储，Vue 3 与 TypeScript 负责搜索、阅读互动和管理中心。样式、图标和字体通过 Vite 在本地打包。

新站没有示例文章。首页会展示个人简介、链接和空白页插画，第一篇文章发布后自动切换到文章列表。

## 使用博客

- 在「文章管理」点「写文章」。支持 Markdown、代码高亮、表格、脚注、图片粘贴和预览。正文包含至少三个一至三级章节标题时会显示折叠目录。
- 可填写摘要、封面、分类、标签和文章地址。地址留空时自动生成。已发文章更改地址后，请更新分享出去的链接。
- 在编辑器按 `Ctrl/Cmd + S` 可保存当前状态。选择未来的北京时间并点「定时发布」后，到时自动公开，无需定时任务。只保存草稿会保留未来时间，文章仍然私密。回收站中的文章恢复为草稿。
- 在「评论与留言」审核、回复或隐藏内容。只有审核通过的内容对访客可见。在「站点设置」可分别关闭评论和留言板。
- 「站点设置」还可以修改站名、显示名称、签名、站点描述、关于页、页脚、每页篇数、头像与日夜横幅。
- 在「个人链接」选图标、填写网址并调整顺序。默认包含哔哩哔哩、GitHub 和爱发电。首页直接展示前三个链接，其余放在「更多」中。关于页列出全部链接。
- 阅读时按 `/` 或 `Ctrl/Cmd + K` 打开搜索，用上下键和回车跳转，按 `Esc` 关闭。订阅地址为 [RSS](https://xn--i2r.cc/feed.xml)，站点地图为 [sitemap.xml](https://xn--i2r.cc/sitemap.xml)。

## 本地运行

使用 PHP 8.1 及以上的 8.x 版本、Composer 2、Node.js 20.19 或 22.12 及以上兼容版本。PHP 需要 PDO SQLite、DOM、XMLWriter、mbstring 和支持 WebP 的 GD。缓存主题图使用 cURL，输入中文域名建议安装 intl。

```sh
composer install
npm ci
npm run build
php bin/blog init http://127.0.0.1:8080
php bin/blog cache-art
php -S 127.0.0.1:8080 -t public public/index.php
```

首次初始化会在终端输出随机管理入口、用户名和临时密码。请单独保存，登录后先改密。公开页面没有管理入口。前端开发时可在另一终端运行 `npm run dev`，保存后刷新页面。

## 部署

1. 在独立的应用目录安装依赖并构建。示例假设站点目录是 `/srv/miaocc`，PHP 进程以已创建的 `miaocc` 系统用户运行。

   ```sh
   composer install --no-dev --prefer-dist --optimize-autoloader
   npm ci
   npm run build
   install -d -m 0700 -o miaocc -g miaocc storage
   runuser -u miaocc -- php bin/blog init https://blog.example.org
   runuser -u miaocc -- php bin/blog cache-art
   ```

2. 将示例域名替换为实际 HTTPS 域名，中文域名使用 ASCII 形式。初始化地址也用于校验表单的来源。已有站点请保留 `storage`，更新时执行 `php bin/blog migrate`。
3. Nginx 仅公开 `public/`。参照 [Nginx 配置](deploy/nginx.conf.example) 设置证书、域名、PHP-FPM 套接字及日志路径。PHP 进程需要读取应用代码和 `vendor/`，仅需写入 `storage/` 及自身临时目录。上传单张 JPG、PNG 或 WebP 最大 8 MB，建议将 `post_max_size` 设为至少 9 MB。
4. 使用反向代理时，让 HTTPS 请求通过加密连接回源。使用 Cloudflare 的站点可以按主机名设置[配置规则](https://developers.cloudflare.com/rules/configuration-rules/settings/)，开启 [Full (strict)](https://developers.cloudflare.com/ssl/origin-configuration/ssl-modes/full-strict/)。只信任[官方列出的代理地址](https://www.cloudflare.com/ips/)提供的真实 IP 请求头，避免把所有访客计入同一个限流桶。
5. 动态 HTML、接口和管理页面应遵守源站的缓存策略。只对带版本哈希的静态资源启用长缓存。请勿将入口、会话或密码发送给第三方分析服务。

## 运维与备份

生产环境的 CLI 命令应与 PHP-FPM 使用相同用户和相同的 `MIAO_STORAGE`。未指定时，数据目录为项目根目录下的 `storage/`。

| 操作 | 命令 |
| --- | --- |
| 找回管理入口 | `php bin/blog url` |
| 重设临时密码并注销已登录设备 | `php bin/blog reset` |
| 更新数据库表和索引 | `php bin/blog migrate` |
| 刷新插画缓存 | `php bin/blog cache-art` |
| 制作一致的 SQLite 快照 | `php bin/blog backup /private/backup/blog.sqlite` |

备份的父目录需提前创建并授予 PHP 用户写权限，目标文件必须是新文件。将快照和 `storage/media/` 一起保存在非公开目录。快照包含管理账户的密码哈希和入口，需限制访问。图片上传后使用随机公开网址，在草稿中引用的图片也可能被持有网址的人访问。

恢复时先暂停站点写入，保留旧数据目录作为回退。在新的私有目录中放置快照 `blog.sqlite` 和 `media/`，创建空的 `sessions/`，确认所有者和权限后运行 `migrate`、`cache-art`，再切换数据目录。避免混用旧的 WAL 文件。管理中心「账户安全」支持导出内容 JSON，包含未发表文章与留言，完整恢复仍需数据库和图片文件。

## 检查

```sh
php tests/smoke.php
npm run check
npm run build
composer audit
npm audit
```

PHP 测试会在系统临时目录中创建独立数据库，覆盖发布状态、定时可见性、冲突保护、分类、标签、搜索、互动、RSS 和站点地图。测试结束自动清理。

## 插画与图标

主题选用 [MIKUPARA](https://www.mikupara.com/) 收录的猫耳初音插画。默认作品列表位于 [app/Art.php](app/Art.php)，图片文件仅在部署时缓存，仓库不包含插画原图。页面底部的像素爱心可打开[插画署名页](https://xn--i2r.cc/about#credits)。

| 用途 | 画师 | Pixiv 原作 |
| --- | --- | --- |
| 日间横幅 | 奏音 | [にゃん](https://www.pixiv.net/artworks/116754015) |
| 夜间横幅 | 空豆ぴくと | [ネオン](https://www.pixiv.net/artworks/102066162) |
| 空白页面 | Meloha | [みくにゃん](https://www.pixiv.net/artworks/127521407) |
| 头像 | りょくちゃゆ | [野良猫が来た！](https://www.pixiv.net/artworks/146010626) |

这是非官方、非商业个人博客。插画版权归各自画师所有，其他用途请另行确认许可。初音ミク © Crypton Future Media, INC. [piapro.net](https://piapro.net/)。界面使用 [Lucide](https://lucide.dev/)、[Simple Icons](https://simpleicons.org/) 和 Fontsource 提供的 Orbitron、Space Grotesk。
