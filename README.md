# 喵.cc · MiaoCCBlog

[Fsun_God 的个人博客](https://xn--i2r.cc/)。PHP 和 SQLite 负责服务端渲染、管理接口和数据存储，Vue 3 与 TypeScript 负责搜索、阅读互动和管理中心。样式、图标和字体通过 Vite 在本地打包。

[下载免构建部署包](https://github.com/tttccc666-t/MiaoCCBlog/releases/latest/download/MiaoCCBlog-dist.zip) · [SHA-256](https://github.com/tttccc666-t/MiaoCCBlog/releases/latest/download/MiaoCCBlog-dist.zip.sha256) · [安装与升级](INSTALL.md) · [写作与管理](#写作与管理) · [阅读博客](#阅读博客) · [MIT 许可](LICENSE)

新站没有示例文章。自建时用 `--blank` 初始化，从空白身份开始。站点内置波形图、唱片图案和交互音效，无需下载插画或配置 AI 密钥。第一篇文章发布后，首页自动切换到文章列表。

![自建版初始首页，使用本地波形图和唱片图案](docs/home.png)

## 写作与管理

### 进入后台

- 首次或换设备时打开初始化给出的原入口。忘记地址可在服务器的项目目录执行 `php bin/blog url`。请勿分享输出或将它提交到 Git。
- 在个人浏览器登录时勾选「在此浏览器记住入口」。如果升级前已经登录，在「站点总览」点「记住入口」，或到「账户安全 → 快捷入口」开启。公用设备请取消勾选。
- 此后可直接打开 `/me`、点击博客右上角的写作图标、在手机菜单选「管理中心」，或按 `Alt + M`。长按站点头像约 0.75 秒再松手也可进入。退出登录后仍需重新验证身份。
- 空白首页可点「写第一篇文章」。在单篇文章、专栏、说说或独立页面上，右上角的笔形按钮会直接打开当前内容的编辑器，手机菜单和搜索框下方也有相应操作。登录过期时，验证后继续打开目标编辑器。
- 在已登录的设备上打开「账户安全 → 手机扫码」，用自己手机的相机扫码打开登录页。二维码完全在本机生成，含原入口，请勿分享。二维码窗口 60 秒后或切换标签页时关闭，原入口本身仍然有效。
- 记住入口有效期为 90 天。HTTPS 下使用 Secure、HttpOnly、SameSite=Strict 的随机 Cookie，服务端只保留其摘要。浏览器本地仅用到期时间判断是否显示图标。没有有效 Cookie 时，`/me` 返回 404。清除站点数据后需要使用原入口。
- 「账户安全」可关闭当前浏览器的入口、复制原入口和快捷地址。「退出其他设备」一并撤销其他浏览器的快捷入口。需要让旧地址本身失效时，在服务器上执行 `php bin/blog rotate-entry` 并妥善保管新地址。

### 站点总览

- 从四项统计直接进入文章和评论列表。在「最近编辑」继续写作，或从「自动暂存」恢复未完成的内容。快捷操作支持写说说、新建页面、上传图片和审核留言。
- 在后台按 `Ctrl/Cmd + K` 搜索文章、专栏、草稿、说说和独立页面，也可用方向键与回车直接执行操作。后台可收起侧栏，明暗主题独立于前台保存。
- 点「站点状态 → 版本与自检」查看 PHP 网页运行环境、依赖、数据目录权限、SQLite 完整性和数据库结构。免构建版还会核对部署清单中的每个文件，并提供对应发布页、最新版和升级指南。自检只在点击时运行，不会自动联网或改动站点。可下载文本报告，含程序和 PHP 版本，请谨慎分享。

### Gemini 写作协作

协作是可选的后台功能，默认没有密钥。已有站点更新后先执行 `php bin/blog migrate`，并确认 PHP-FPM 已启用 cURL，可以通过 HTTPS 访问 `generativelanguage.googleapis.com`。

1. 登录管理中心，在侧栏打开「Gemini 设置」。也可以在文章编辑器内点「Gemini」直接配置，不用离开未保存的草稿。
2. 到 [Google AI Studio](https://aistudio.google.com/api-keys) 创建密钥，粘贴到「API 密钥」。默认使用 [Gemini 3.1 Flash-Lite](https://ai.google.dev/gemini-api/docs/models/gemini-3.1-flash-lite)，可点「获取模型」选择其他候选模型，或手填支持文本生成的模型 ID。
3. 点「测试连接」，确认模型能返回文字后点「保存设置」。测试仅发送固定短句。新建的密钥若立即收到 401，可按 [Google 的说明](https://ai.google.dev/gemini-api/docs/api-key) 等约一分钟再试。保存后密钥框会清空，留空保留现有密钥。这里还可以设置写作偏好、暂停协作或移除密钥。撤销 Google 侧的密钥需在 AI Studio 操作。

**在文章里使用**

- 选中 Markdown 原文，点「Gemini」或按 `Alt + G`。选段优先，未选择时可发全文，纯讨论可以选「不附正文」。标题只有在你主动写入要求时才会附上。发送前点击「查看发送内容」核对正文、偏好、追问内容与本轮要求，按 `Ctrl/Cmd + Enter` 发送。
- 可润色、校对、精简、扩写、翻译、续写、自由对话或生成分享文案。还可以先拟大纲再起草，或先审稿再按建议润色。每一步都能先修改要求再发送。最多附带最近四轮对话，可取消勾选。切换任务或范围会清空原对话。
- 改写后点击对照中的高亮片段即可逐处取舍，也可直接编辑结果。对常见的代码、链接、数字变化，浏览器会提示第一处差异，仍需亲自核对。支持停止生成、切换版本、复制、插入、追加、替换和撤销最近一次填入。未完整收到回复时不会把残稿当成结果。
- 「发布建议」可分别选用候选标题、摘要、分类、标签和文章地址。已有标签会保留，已有地址默认不改。填入后仍在编辑器内，沿用原有暂存和手动保存流程。Gemini 无权直接发布、审核、修改设置或读取其他草稿。
- 专栏简介、说说、独立页面、个人介绍、签名、描述和公告也支持协作。拟留言回复时可以先删去隐私信息，不附昵称和网址字段。生成图片替代文字时只发送所选图片重新编码的 JPEG 缩略图，最长边不超过 1024 像素。

**用量和隐私**

仅在你主动操作时，本站 PHP 服务才会向 [Gemini API](https://ai.google.dev/api/generate-content) 发起请求。访客页面没有协作入口。对话在当前窗口内存中保留，关闭协作后清空。服务端只记录按日汇总的次数、完成数和返回的 token 用量。默认每天最多 50 次，可设为 1 到 1000 次，北京时间零点重置。发起生成或测试后，即便失败或中止也占一次，获取模型列表不计入。本站上限只限制请求次数，实际额度及费用请查看 [AI Studio 用量](https://aistudio.google.com/usage) 和项目账单。

正文、图片、偏好和附带上下文会交给 Google 处理。请先阅读 [Gemini API 数据使用条款](https://ai.google.dev/gemini-api/terms)，不要提交密码、私密内容或未经允许的他人信息。请在 HTTPS 管理页面填写密钥，勿写入仓库、文章或前端环境变量。

### 文章

- 在「文章管理」点「写文章」。正文支持 Markdown、代码高亮、表格、任务列表、脚注、图片粘贴与拖放。可以导入 UTF-8 的 Markdown 或文本文件，也可将当前正文导出为 `.md`。导入会覆盖当前正文，导出保留图片链接。
- 宽度达到 960 像素时可用「分栏」同时查看 Markdown 和渲染效果，左右滚动进度联动。选「预览 → 手机」可按 390 像素宽度检查标题、封面和正文排版，预览无需公开链接。工具栏的展开按钮可进入专注写作，`Esc` 退出。选中文本后按 `Ctrl/Cmd + B` 或 `Ctrl/Cmd + I` 可加粗或倾斜。
- 正文中按 `Ctrl/Cmd + F` 查找与替换。支持区分大小写、逐项替换、全部替换和撤销最近一次替换，替换内容按字面写入。
- 选中文字后点工具栏「插入站内链接」或按 `Alt + L`。搜索已公开的文章、专栏、说说或页面，按方向键和回车插入 Markdown 链接。未选文字时使用目标标题。
- 编辑器底部「发布前检查」核对标题、地址、正文、标签和封面，提示标题跳级、未闭合代码块、无效站内链接及图片说明缺失等问题。点击提示可回到对应输入框或正文行。检查只读取本站数据，最多核对前 250 个链接与图片，显示前 60 条建议，不会访问外部网址、调用 AI 或发布文章。
- 文章列表可按标题、地址、分类、标签和专栏名搜索。勾选本页最多 15 篇文章可批量修改分类、调整专栏、开关评论、撤回或移入回收站。恢复后保持草稿。若有文章在别处被修改，整批取消，请刷新后重试。
- 工具栏可插入行内代码，也能把当前行或所选多行转换为「任务清单」。对已有清单再次点此按钮可标记完成，再点一次可取消完成。预览与公开正文中的清单为只读。
- 文章编辑器停笔约 2 秒后将未完成内容暂存到服务器，连续输入时每 15 秒尝试暂存。服务端保留最近 50 份窗口暂存。断网时请导出或复制未保存正文。暂存不会更新公开内容。
- 手动保存会检查版本冲突，每篇文章保留最近 30 个历史版本。点编辑器底部「暂存与历史」可预览、对照并载入内容。载入后需手动保存，恢复历史版本会保留当前地址、专栏和发布时间。其他窗口仍在修改的暂存会保留。
- 按 `Ctrl/Cmd + S` 按当前状态保存。**已发布文章会更新公开正文。** 选择未来的北京时间并点「定时发布」后，到时自动公开，无需定时任务。只存草稿会保留未来时间，草稿不会自动公开。
- 文章支持摘要、封面、分类、标签、置顶、自定义地址和单篇评论开关。地址留空时自动生成，更改后旧地址可跳转到当前公开文章。撤回、删除或尚未到发布时间的文章不会通过旧地址公开。

### 分享草稿给人试读

1. 保存有正文的草稿或定时文章，在编辑器顶部点「分享试读」（手机上是打开的书本图标）。选 1 小时、24 小时或 7 天，点「生成试读链接」。定时文章最晚在正式发布时结束试读。
2. 将链接或本机生成的二维码私下交给试读人。任何持有完整链接的人都能只读当前版本。关闭窗口后无法再复制原链接，重新生成会作废上一条。试读人刷新页面后需从原链接重新打开。
3. 在「文章管理 → 试读链接」查看到期时间或撤销。重新保存、公开、删除文章或修改管理员密码后，旧链接不能再打开正文。已打开、保存或转发的内容无法收回。

试读正文不进入公开搜索、订阅、阅读统计或站点地图，站外图片会被隐藏。站内图片本身仍可凭图片网址访问。访问码在链接的 `#` 后，页面读取后立即清除，用请求体交给本站验证。数据库只保存摘要。请勿记录请求正文，勿把试读链接交给公开短链服务。

### 专栏与电子书

1. 在「专栏管理 → 新建专栏」填写名称，按需设置简介、封面、地址和置顶。也可以在文章编辑器的「所属专栏」旁直接创建专栏草稿，保存文章后加入目录。
2. 点「添加文章」，按勾选顺序加入已有文章。用上移、下移按钮或桌面端拖动手柄调整顺序，点「保存专栏」或按 `Ctrl/Cmd + S`。每篇文章可归入一个专栏，每个专栏最多 500 篇。已保存专栏中的「写新章节」会预选当前专栏。
3. 选择「连载中」或「已完结」。至少有一篇已公开文章后，专栏才会出现在「更多 → 专栏」、归档、搜索、订阅和站点地图中。草稿和定时未到的章节不占公开序号。调整专栏状态不会改变单篇文章的发布状态。
4. 专栏改名换地址后，旧目录和旧订阅链接仍可跳转。移到回收站会隐藏目录并保留文章归属，恢复后专栏为草稿。永久删除专栏会解除归属，保留所有文章。

已启用 PHP zip 扩展时，管理员可在已保存的公开专栏中点「导出 EPUB」。电子书只包含导出时公开的篇目，按目录顺序排版。可选包含本站图片库中的插图，自动转为 JPEG，外部图片以文字说明代替。正文合计最多 6 MB，最多 80 张不同插图，未压缩内容合计不超过 24 MB。临时文件在导出结束后清理。分享前请核对内容与图片授权。

### 说说、独立页面和图片

- 「说说管理」用于短动态，可写 Markdown、插入图片并附配图。在「独立页面」可以添加普通页面、友链或项目页，设置导航顺序，添加链接卡片并调整排列。只有已发布的内容会出现在「更多」及手机导航中。这两类内容使用手动保存。
- 文章、说说和独立页面均有回收站。恢复后是草稿，需要重新发布。永久删除文章也会清除关联的评论、点赞、历史版本、暂存和旧地址。
- 「图片库」支持一次选择最多 30 张图片，逐张上传。每张不超过 8 MB、1500 万像素。JPG、PNG、WebP 会重编码成 WebP，长边最多 2400 像素。可以设置名称、替代文字和封面取景位置，预览横幅显示效果。取景仅调整页面上的显示位置。
- 发布封面、链接图标、页面卡片与站点横幅等均可复用图片库。删除前会检查文章、专栏、回收站、暂存、历史版本、说说、独立页面和站点设置中的文件引用。站外引用和浏览器缓存无法检查。即使图片只用于草稿，持有图片网址的人也能访问。

### 站点设置

- 在「站点设置」修改站名、作者、首页签名、描述、关于页、页脚、分页、头像、日夜横幅和强调色。首页公告可填写详情链接和截止时间，留空内容即可关闭。读者关闭公告后，公告更新时会再次出现。多个窗口同时编辑时，不同字段的更改会合并。若同一设置或链接列表发生冲突，请先保留当前输入再刷新页面核对。
- 在「个人链接」选图标、填写网址并调整顺序。喵.cc 的预设包含哔哩哔哩、GitHub 和爱发电，使用 `--blank` 初始化时为空。首页直接展示前三个链接，其余放在「更多个人链接」中。关于页列出全部链接。
- 在「评论与留言」审核、回复或隐藏内容。只有通过审核的内容对访客可见。站点设置可分别关闭文章评论和留言板。
- 访问统计默认关闭。开启后，可见页面持续 2 秒时计一次浏览，忽略启用 DNT 或 GPC 的浏览器。后台可切换近 7、14、30、90 天的趋势和热门文章，与上一个等长区间对比。鼠标、触屏或方向键可逐日查看，支持按页面类型导出 CSV。统计表只保存日期、页面类型、内容编号和次数，不区分访客。接口限流另用短期散列值。服务器访问日志由部署环境独立管理。

### 登录保护

「账户安全」可修改用户名和密码、退出其他设备，或自愿开启两步验证。在绑定界面输入当前密码，使用支持 [TOTP](https://www.rfc-editor.org/rfc/rfc6238) 的验证器扫描本机生成的二维码，再输入动态码确认。实现采用 [OTPHP](https://github.com/Spomky-Labs/otphp)。绑定有效期为 10 分钟，同一时间步的动态码不能重复使用。

请将 8 组一次性备用码妥善保存，离开页面后无法再次查看。更新备用码时，旧备用码立即失效。更换验证器时先用当前密码和动态码或备用码关闭两步验证，再绑定新设备。参考 [OWASP 两步验证建议](https://cheatsheetseries.owasp.org/cheatsheets/Multifactor_Authentication_Cheat_Sheet.html)。

## 阅读博客

- 首页的六个按键可单独试听界面音效。默认静音，普通浏览时不加载音频。点喇叭开启交互提示音，点调节图标设置音量或减少动效。前后台共用此偏好，并遵循系统减少动态效果设置。没有封面的文章会显示由音效波形生成的图案。
- 在文章正文中选中不超过 600 字的一段话，可添加笔记并保存到「我的书架 → 摘录」。在书架上筛选、编辑、删除或导出 Markdown，点击来源尝试定位原文。原文修改后可能无法重新定位。摘录与笔记只在当前浏览器保存，清除站点数据前请先导出。
- 选中原文或打开已保存的摘录，点「生成摘录图片」。可选晴空、夜海、樱雨配色和原文二维码。点图放大，保存为宽 1080 像素的 PNG。图片在本机生成，仅附原文和出处，不附笔记、摘录编号或阅读位置。
- 按 `/` 或 `Ctrl/Cmd + K` 搜索，切换文章、专栏、说说和页面，用上下键和回车跳转，按 `Esc` 关闭。点「查看全部结果与筛选」可按类型和发布时间组合筛选，按相关程度、最新或最早发布排序。条件保留在网址和翻页链接中。
- 文章页有至少三个一至三级标题时自动显示目录。宽屏右侧目录随阅读同步高亮当前章节。标题旁的 `#` 可复制该节链接。
- 「排版」可调整字号和行距、专注阅读、打印或另存 PDF。点击文章图片可查看大图，方向键切换。文末可以点赞、复制链接或生成阅读二维码。
- 点「收藏」可保存到[我的书架](https://xn--i2r.cc/library)。收藏、最近 60 篇文章的进度、排版和主题偏好只在当前浏览器保存。书架支持续读、筛选、清空和暂停阅读记录。
- 在「我的书架 → 迁移书架」选择要保存的收藏、阅读进度、摘录与笔记，导出为明文 JSON。到另一台设备打开同一站点，点「选择备份」，核对数量后确认合并。文件仅在本机处理，请妥善保管。仅接受本站同一来源（协议、域名和端口相同）的备份，文件最大 16 MB。
- 重复文章按最近时间合并，阅读记录仍保留最近 60 篇。相同摘录的笔记不同时，默认保留本机笔记，可手动切换。备份不含登录信息、浏览偏好和管理入口，也不会改变暂停记录的设置。
- 阅读专栏时，目录根据本机最近阅读记录显示进度。打开一篇文章可展开专栏目录，按章节顺序前后翻篇。超过 10 篇时，专栏页支持按标题或序号查找以及隐藏已读章节。每个公开专栏都有 `/series/{地址}/feed.xml`，按发布时间提供最近 30 篇摘要。
- [订阅页面](https://xn--i2r.cc/subscribe)提供最近 30 篇公开文章的摘要，支持 [RSS](https://xn--i2r.cc/feed.xml)、[Atom](https://xn--i2r.cc/atom.xml) 和 [JSON Feed](https://xn--i2r.cc/feed.json)。[站点地图](https://xn--i2r.cc/sitemap.xml)也包含公开专栏、已发布的说说与独立页面。
- 有公开文章的分类和标签可分别订阅 RSS。在订阅页「按主题订阅」选择后点「复制」，或在对应列表页打开 RSS。主题地址为 `/feed.xml?category=分类名` 或 `/feed.xml?tag=标签名`，名称需进行 URL 编码。

## 下载与发布

[最新 Release](https://github.com/tttccc666-t/MiaoCCBlog/releases/latest) 的 `MiaoCCBlog-dist.zip` 已包含生产依赖、字体、音效和编译后的前端文件。服务器只需要 PHP 和相关扩展。下载同一版本的 ZIP 和校验文件，按 [免构建安装说明](INSTALL.md) 核对、解压和初始化。首发版 `v1.0.0` 保留原文件名，后续版本提供固定的最新下载地址。

[发布流程](https://github.com/tttccc666-t/MiaoCCBlog/blob/main/.github/workflows/release.yml) 在 `main` 有推送时运行。它从提交快照在临时目录安装锁定的依赖并打包，随后在 PHP 8.1、8.4 上解压成品做语法、安装和回归测试，并用 Chrome 检查前后台交互。通过后发布同一份 ZIP 和 SHA-256，并下载比对。版本标记由提交日期（UTC）与提交号前八位组成。同一提交重复运行会核对已有附件，流程不会替换已发布的包。若已有更新的提交进入主分支，过期的运行会跳过发布。

PR 仅构建和测试。维护者可在 Actions 中选择 **Build, test and release → Run workflow** 对 `main` 手动重试。仅发布任务获得仓库写权限，使用 GitHub 运行时令牌，无需个人令牌或服务器凭据。发布不会修改任何已经部署的网站。

在干净的 Git 工作区运行 `python3 bin/package.py` 可自行构建 `dist/`，再用 `python3 tests/distribution.py dist` 检查包内容。需要 Python 3.9+ 和下节的构建环境。打包源为当前 HEAD，只收录指定源码路径和这次构建产生的 `vendor/`、`public/build/`。输入目录不包含本机的 `storage/`、密钥、上传文件或旧构建产物。

## 本地运行

使用 PHP 8.1 及以上的 8.x 版本、Composer 2、Node.js 20.19 或 22.12 及以上兼容版本。PHP 需要 PDO SQLite（含 JSON 函数）、DOM、XMLWriter、mbstring、Sodium 和支持 WebP 的 GD。缓存主题图和使用 Gemini 需要 cURL，导出专栏电子书需要 zip 和 GD 的 JPEG 支持，输入中文域名建议安装 intl。

```sh
composer install
npm ci
npm run build
php bin/blog doctor
php bin/blog init http://127.0.0.1:8080 --blank
php -S 127.0.0.1:8080 -t public public/index.php
```

`--blank` 使用「我的博客」和「博主」作为占位名称，初始用户名为 `admin`，不带个人链接。省略该选项会使用喵.cc 的预设身份和链接。两种方式都没有示例文章、专栏或评论，也不会自动请求第三方插画。可在后台上传自有头像与横幅。

首次初始化会在终端输出随机管理入口、用户名和临时密码。请单独保存，登录后先改密。未记住入口的访客看不到管理按钮。前端开发时可在另一终端运行 `npm run dev`，保存后刷新页面。

## 部署

1. 在独立的应用目录安装依赖并构建。示例假设站点目录是 `/srv/miaocc`，PHP 进程以已创建的 `miaocc` 系统用户运行。

   ```sh
   composer install --no-dev --prefer-dist --optimize-autoloader
   npm ci
   npm run build
   install -d -m 0700 -o miaocc -g miaocc storage
   runuser -u miaocc -- php bin/blog init https://blog.example.org --blank
   runuser -u miaocc -- php bin/blog doctor
   ```

2. 将示例域名替换为实际 HTTPS 域名，中文域名使用 ASCII 形式。初始化地址也用于校验表单的来源。已有站点先备份并保留 `storage`，再更新依赖并执行 `php bin/blog migrate`。迁移会补齐表、视图和索引并登记已有图片。上线时请带上 `public/build/.vite/` 内的清单和许可文件，切勿只复制 `assets/`。
3. Nginx 仅公开 `public/`。参照 [Nginx 配置](deploy/nginx.conf.example) 设置证书、域名、PHP-FPM 套接字及日志路径。PHP 进程需要读取应用代码和 `vendor/`，仅需写入 `storage/` 及自身临时目录。上传单张 JPG、PNG 或 WebP 最大 8 MB，建议将 `post_max_size` 设为至少 9 MB。
4. 使用反向代理时，让 HTTPS 请求通过加密连接回源。使用 Cloudflare 的站点可以按主机名设置[配置规则](https://developers.cloudflare.com/rules/configuration-rules/settings/)，开启 [Full (strict)](https://developers.cloudflare.com/ssl/origin-configuration/ssl-modes/full-strict/)。只信任[官方列出的代理地址](https://www.cloudflare.com/ips/)提供的真实 IP 请求头，避免把所有访客计入同一个限流桶。
5. 动态 HTML、接口和管理页面应遵守源站的缓存策略。只对带版本哈希的静态资源启用长缓存。请勿将入口、会话或密码发送给第三方分析服务。

### 受限网络中的可选配置

PHP-FPM 能直接访问 Google 时，无需额外服务。若站点使用 systemd 的 `PrivateNetwork=yes` 和 `RestrictAddressFamilies=AF_UNIX`，可以保留隔离，通过 [systemd-socket-proxyd](https://www.freedesktop.org/software/systemd/man/latest/systemd-socket-proxyd.html) 将本地套接字转发至固定的 `generativelanguage.googleapis.com:443`。PHP 使用 [cURL 的 Unix 套接字](https://curl.se/libcurl/c/CURLOPT_UNIX_SOCKET_PATH.html) 建立 TLS 连接，仍校验 Google 的主机名和证书。转发服务不需要密钥，不监听公网端口。

示例假设 PHP 用户为 `miaocc`。先核对服务文件内的可执行文件路径、系统用户和组名。套接字只供该用户访问，示例允许两条并行连接。

```sh
install -m 0644 deploy/miaocc-gemini.{socket,service} /etc/systemd/system/
systemctl daemon-reload
systemctl enable --now miaocc-gemini.socket
```

在本站独立的 PHP-FPM 池中添加 `env[MIAO_GEMINI_SOCKET] = /run/miaocc-gemini.sock`，验证配置后平滑重载。可用以下命令测试到 Google 公开接口的 TLS 连接，全程不需要密钥。

```sh
runuser -u miaocc -- curl --fail --silent --show-error --output /dev/null \
  --unix-socket /run/miaocc-gemini.sock \
  'https://generativelanguage.googleapis.com/$discovery/rest?version=v1beta'
```

长文流式调用最多等待 105 秒，连续 35 秒未返回可见文字会中止。普通生成和测试最多等待 38 秒。建议将该池的 `request_terminate_timeout` 设为 `120s`，网关读取超时至少 50 秒，并允许 `X-Accel-Buffering: no` 逐段传输。为访客和自动暂存预留 PHP 工作进程。本站独立池使用动态模式，最多 4 个进程，保留 1 到 2 个空闲进程。

## 运维与备份

生产环境的 CLI 命令应与 PHP-FPM 使用相同用户和相同的 `MIAO_STORAGE`。未指定时，数据目录为项目根目录下的 `storage/`。

| 操作 | 命令 |
| --- | --- |
| 检查环境、构建与数据库 | `php bin/blog doctor` |
| 查看部署包版本与来源提交 | `php bin/blog version` |
| 按包内清单核对已分发文件 | `php bin/blog verify` |
| 找回管理入口 | `php bin/blog url` |
| 重设临时密码并注销已登录设备 | `php bin/blog reset` |
| 更换隐藏入口并注销已登录设备 | `php bin/blog rotate-entry` |
| 应急关闭两步验证并注销已登录设备 | `php bin/blog disable-2fa` |
| 创建带文件清单的快照 | `php bin/blog snapshot /private/backup/snapshot-01` |
| 校验已有快照 | `php bin/blog check-backup /private/backup/snapshot-01` |
| 恢复到全新私有目录 | `php bin/blog restore /private/backup/snapshot-01 /private/restore-01` |
| 更新数据库表和索引 | `php bin/blog migrate` |
| 确认插画授权后手动缓存（可选） | `php bin/blog cache-art` |
| 制作一致的 SQLite 快照 | `php bin/blog backup /private/backup/blog.sqlite` |

`doctor` 在未安装站点时只提示下一步，不创建数据库。已有站点会额外检查目录权限、SQLite 完整性、外键、数据库结构和初始化状态。异常时退出码为 1。它检查当前 CLI 环境，PHP-FPM 的版本、扩展和运行用户也需单独核对。数据目录必须位于 `public/` 之外。

备份的父目录需提前创建并授予 PHP 用户写权限，目标必须是新路径。`snapshot` 在项目之外或受保护的 `storage/` 中创建私有目录，内含 `blog.sqlite`、`media/`、`art/` 和 `manifest.json`。快照包含密码哈希、管理入口和未公开内容，需限制访问。`check-backup` 会校验清单里的文件摘要、数据库完整性、外键和图片库引用。建议将校验通过的备份另存到安全位置。

**启用两步验证时，另行安全备份 `storage/factor.key`。** 该文件用于解密验证密钥。会话、临时试读授权和这个文件都不在快照内。`reset` 只重设密码，仍需完成两步验证。丢失设备和所有备用码时，服务器管理员可使用 `disable-2fa` 应急恢复并重新绑定。

**启用 Gemini 后，另行安全备份 `storage/gemini.key`。** API 密钥经 Sodium 加密后保存在数据库中，解密文件只在首次保存密钥时生成，权限为 0600。快照包含密文和协作偏好，不包含解密文件。将解密文件和数据库分开保管。恢复时可将对应文件放回同一数据目录并确保 PHP 用户可读，或在后台重新填写 API 密钥。管理中心的内容 JSON 不含 Gemini 配置、凭据和用量。

仅恢复自己保管的可信快照。先暂停写入并保留旧目录。`restore` 会校验快照，仅复制清单中的数据库、图片和插画，在新目录复核后才放入数据库。目标必须不存在，且要在 `public/` 和源快照之外。旧会话、密钥和目录内的额外文件不会被复制。请按需要单独恢复密钥。恢复会保留快照当时的账号状态、备用码和已记住的入口，如需撤销旧设备权限，请在新目录执行 `rotate-entry` 并妥善保存新地址。以下命令只准备副本，完成后再按部署配置切换 `MIAO_STORAGE` 并重载服务。

```sh
php bin/blog check-backup /private/backup/snapshot-01
php bin/blog restore /private/backup/snapshot-01 /private/restore-01
MIAO_STORAGE=/private/restore-01 php bin/blog migrate
MIAO_STORAGE=/private/restore-01 php bin/blog doctor
```

管理中心「账户安全」还可下载内容 JSON，包含站点配置、个人链接、所有文章、说说、独立页面、图片信息、文章旧地址和留言。完整恢复使用服务器快照。请勿公开分享导出文件。

## 检查

```sh
php tests/smoke.php
php tests/features.php
php tests/gemini.php
php tests/series.php
php tests/epub.php
php tests/restore.php
php tests/reviews.php
php tests/checks.php
php tests/discovery.php
npm run check
npm run build
npm run test:browser
composer audit
npm audit
```

PHP 测试会在系统临时目录中创建独立数据库，覆盖发布状态、试读授权与失效、发布前检查、定时可见性、冲突保护、组合搜索、互动、暂存版本、媒体引用、主题订阅、站点地图、两步验证与备份恢复。测试结束自动清理。

浏览器测试需要先构建前端并在本机安装 Chromium。可指定 `PHP_BINARY` 和 `CHROMIUM_PATH`，默认分别为 `php` 和 `/usr/bin/chromium`。测试在本地回环地址启动一个全新站点，检查入口隔离、后台写作和发布、查找替换、手机预览、目录定位、专栏排序与续读、EPUB 下载、书架跨浏览器迁移、存储空间不足时的回滚、摘录与静音加载，结束后清除临时数据。

Gemini 测试使用临时随机密钥与模拟响应，无需 Google 账号，不会消耗模型额度。覆盖后台权限、凭据存储与恢复、并发额度、请求范围、流式响应、异常中断、选段修改、版本切换、细节核对和发布建议。

## 开源许可

MiaoCCBlog 采用 [MIT License](LICENSE)。欢迎自建、修改、再分发和商用。分发软件副本或其中的重要部分时，请保留版权声明和许可文本。仓库中的 `private: true` 仅用于避免把应用误发到 npm。

MIT 许可涵盖本项目的原创代码和配套文档。站点文章、读者留言、上传文件和仓库外的主题插画不在授权范围内。第三方依赖、字体、图标和角色形象各有自己的许可或使用条款，详见[第三方资源说明](THIRD_PARTY_NOTICES.md)。站点「关于 → 开源项目」中的 `/licenses.txt` 列出许可证、资源署名和构建时收集的前端依赖许可。自建时请使用自己有权使用的图片。

## 设计、音效与插画

管理中心参考 [Chris 的 de-ai-ui](https://github.com/tinydesign-wq/chris-skills)，使用单一主色、清晰分组和本地 Inter 字体。六段界面音效通过 Sound 生成并剪辑，位于 `resources/audio/`。替换音频后同步更新 `cues.json`，运行 `npm run waves` 用 FFmpeg 重新生成静态波形并构建前端。日常构建和线上显示不需要 FFmpeg。

喵.cc 选用 [MIKUPARA](https://www.mikupara.com/) 收录的猫耳初音插画。默认作品列表位于 [app/Art.php](app/Art.php)，仓库不含插画原图。自建站默认使用本地矢量图。如已确认相关作品的使用授权，可执行 `php bin/blog cache-art` 手动缓存。页面底部的像素爱心可打开[插画署名页](https://xn--i2r.cc/about#credits)。

| 用途 | 画师 | Pixiv 原作 |
| --- | --- | --- |
| 日间横幅 | 奏音 | [にゃん](https://www.pixiv.net/artworks/116754015) |
| 夜间横幅 | 空豆ぴくと | [ネオン](https://www.pixiv.net/artworks/102066162) |
| 空白页面 | Meloha | [みくにゃん](https://www.pixiv.net/artworks/127521407) |
| 头像 | りょくちゃゆ | [野良猫が来た！](https://www.pixiv.net/artworks/146010626) |

这是非官方、非商业个人博客。插画版权归各自画师所有，其他用途请另行确认许可。初音ミク © Crypton Future Media, INC. [piapro.net](https://piapro.net/)。界面使用 [Lucide](https://lucide.dev/)、[Simple Icons](https://simpleicons.org/) 和 Fontsource 提供的 Orbitron、Space Grotesk。
