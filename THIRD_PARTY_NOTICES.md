# 资源与署名

MiaoCCBlog 的原创代码和配套文档采用 [MIT 许可](LICENSE)。随程序提供的 12 种交互提示音（含变化版本共 15 段）由 Sound 生成的素材剪辑、混音而成。内置图形中的波形由这些音效计算得到。本项目有权许可的部分同样按 MIT 分发。

## 博客内容与图片

- 喵.cc 的文章、留言、上传图片和其他站点数据都保存在本地数据目录，未随源代码发布。
- 主题插画来自 [MIKUPARA](https://www.mikupara.com/) 收录的作品，版权归各自画师所有。仓库仅含作品编号、来源和署名。见 [README 中的原作链接](README.md#设计音效与插画)。下载或使用前需自行确认相应授权。
- 初音ミク © Crypton Future Media, INC. 角色相关使用条件见 [Piapro](https://piapro.net/)。本项目与角色权利方及各图标代表的品牌均无隶属关系。

## 可选的本地属地数据

[IP Geolocation by DB-IP](https://db-ip.com)。[IP to City Lite](https://db-ip.com/db/download/ip-to-city-lite) 采用 [CC BY 4.0](https://creativecommons.org/licenses/by/4.0/) 许可。管理员可另行下载月度数据库，仓库和部署包不包含这份数据。博客仅提取国家或地区及一级行政区，部分名称转为中文，并按访问区间汇总。

## 代码依赖与字体

第三方组件保留各自的许可。重新分发安装目录、构建产物或单独取用资源时，请一并保留相应许可要求的声明。

| 组件 | 所用许可或来源 |
| --- | --- |
| Vue、qrcode.vue | MIT |
| maxmind-db/reader | Apache-2.0，见 `vendor/maxmind-db/reader/LICENSE` |
| Lucide Vue | ISC，部分源自 Feather 的图标另附 MIT 声明 |
| Simple Icons | CC0-1.0，品牌标识另见各自的使用规范 |
| highlight.js、diff | BSD-3-Clause |
| Inter、Orbitron、Space Grotesk | SIL Open Font License 1.1，由 Fontsource 提供 |
| league/commonmark、league/config | BSD-3-Clause |
| spomky-labs/otphp | MIT |

首次构建时，Vite 会将直接依赖的许可文本写入 `public/build/.vite/notices.txt`，由 `/licenses.txt` 随站点提供。自建版的内置波形和唱片图案随代码分发，不依赖站外插画。

完整依赖版本见 [package-lock.json](package-lock.json) 和 [composer.lock](composer.lock)。安装依赖后，各组件原始许可位于 `node_modules/` 和 `vendor/` 下相应的包目录，可用 `composer licenses` 查看 PHP 依赖许可。
