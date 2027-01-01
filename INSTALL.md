# MiaoCCBlog 免构建安装

从 [GitHub Releases](https://github.com/tttccc666-t/MiaoCCBlog/releases/latest) 获取 `MiaoCCBlog-dist.zip` 和 `MiaoCCBlog-dist.zip.sha256`。包内已有 PHP 生产依赖和前端文件，可直接部署。GitHub 自动生成的 Source code 另需 Composer 和 Node.js 构建，详见 [README](README.md)。

## 校验文件

在下载目录先核对校验值，再解压到新目录。请保留隐藏目录 `public/build/.vite/`。

```sh
sha256sum -c MiaoCCBlog-dist.zip.sha256
unzip MiaoCCBlog-dist.zip
```

进入解压得到的项目目录，执行 `php bin/blog version` 查看版本，执行 `php bin/blog verify` 检查包内文件。请在首次修改任何文件之前运行。校验清单用于发现丢失或变动的文件，不能证明文件的发布者身份。

## 新建博客

要求 PHP 8.1 及以上的 8.x 版本，含 PDO SQLite 和 SQLite JSON 函数、DOM、XMLWriter、mbstring、Sodium、支持 WebP 的 GD。导出电子书还需 zip 和 GD 的 JPEG 支持。Gemini 需要 cURL。中文域名建议安装 intl。

以下 Linux 示例假定 PHP-FPM 使用已创建的专用用户 `miaocc`。请用实际的用户和 HTTPS 域名替换示例值。

```sh
install -d -m 0700 -o miaocc -g miaocc storage
runuser -u miaocc -- php bin/blog doctor
runuser -u miaocc -- php bin/blog init https://blog.example.org --blank
runuser -u miaocc -- php bin/blog doctor
```

妥善保存终端显示的登录入口和临时密码。首次登录后更换密码，在站点设置中填写个人资料。Nginx 仅公开 `public/` 目录，参考 [配置示例](deploy/nginx.conf.example) 设置证书、PHP-FPM 套接字、域名和文件路径。应用仅需写入数据目录和自身临时目录。

只在本机试用时，另开一个新目录，以普通用户执行以下命令，随后访问 [本机博客](http://127.0.0.1:8080/)。请勿用 PHP 内置服务器对外提供服务。

```sh
php bin/blog init http://127.0.0.1:8080 --blank
php -S 127.0.0.1:8080 -t public public/index.php
```

## 可选的访问分析

在「站点设置 → 访问统计」分别开启页面浏览量和独立 IP 统计。扩展统计默认关闭。启用前请核对「关于 → 阅读与隐私」的说明。如有 CDN 或反向代理，请在服务器端配置可信代理和真实连接地址。

进入「访问分析 → 统计设置与属地库」，或以 PHP 用户执行 `php bin/blog update-geo`，下载可选的 [DB-IP City Lite](https://db-ip.com/db/download/ip-to-city-lite)。需要 cURL 和 zlib。查询只在本地执行。使用时请保留提供方署名。详见[访问分析](README.md#访问分析)。

## 升级已有网站

1. 暂停写入。使用原 PHP 用户在旧目录执行 `php bin/blog snapshot /private/backup/site-01`，先准备好私有父目录。按提示单独保管两步验证和 Gemini 的密钥。如需恢复后延续独立 IP 去重，另存 `storage/visits.key`。保留旧版程序与数据。
2. 解压到新目录并校验。保持原数据目录和权限。若使用 `MIAO_STORAGE`，请在 CLI 和 PHP-FPM 都设置相同的绝对路径。勿对已有网站再次执行 `init`。
3. 在新目录以 PHP 用户执行 `php bin/blog migrate` 和 `php bin/blog doctor`，核对结果再切换网站根目录至新版 `public/`，平滑重载 PHP-FPM。
4. 检查首页、登录、图片与订阅。在「站点总览 → 站点状态 → 版本与自检」核对部署包和网页实际使用的 PHP 环境。
5. 需要回退时，用 `php bin/blog restore /private/backup/site-01 /private/recovery/site-01` 将可信快照还原到不存在的新目录，按提示单独恢复密钥，切换回匹配的程序与数据。详见 [运维与备份](README.md#运维与备份)。

部署包不包含线上数据或第三方插画。详见 [代码许可](LICENSE)、[第三方声明](THIRD_PARTY_NOTICES.md) 和 [前端许可](public/build/.vite/notices.txt)。
