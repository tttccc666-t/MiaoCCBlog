# FileTrans 适配说明

MiaoCCBlog 不依赖 FileTrans 启动。免构建包中含博客侧的链接管理、Markdown 识别、卡片和窗口选择器。FileTrans 是独立部署的服务。已有博客升级时执行一次 `php bin/blog migrate`，新增 `file_links` 表和索引。不会批量改写旧文章。

## 数据边界

博客只保存分享网址、自填标题和说明、公开与置顶选项、时间及修订号。正文插入的是 Markdown 链接。两个域名共享同一组标识，管理列表按标识去重，访问时保留链接原域名。不要把访问码写进自填文字。需要修改访问控制、配额、上传任务或删除文件时请进入 FileTrans。

公开文件页只列出显式公开的记录。文章中单独成段的链接会自动变成卡片，独立页面的链接卡片也支持此格式。关闭脚本时保留普通链接。私密试读页不加载外站预览。文章摘要、订阅与导出无需联网读取文件内容。像其他链接一样，分享地址可能出现在正文、历史版本、备份和主动发送给写作助手的文本中。

## 窗口选择

1. 管理员主动打开受信任的 FileTrans 首页。URL 片段格式为 `#miaocc=<模式>.<随机值>`，模式为 `pick`、`publish` 或 `collect`，随机值为 16 个随机字节的十六进制编码。接收端读完立即清掉片段。
2. 双方使用 `postMessage` 并指定对方的完整来源。每条消息都要同时检查来源、窗口引用、`channel` 和 `nonce`。频道为 `miaocc.filetrans.v1`。FileTrans 发 `action=ready`，博客回复 `accept`。
3. 用户在 FileTrans 链接详情明确确认后，发送 `action=selected` 和唯一的 `url`。博客再检查地址格式、域名与弹窗来源一致，回复 `received` 后结束监听。任一端可以发送 `cancel`。不会自动发布，也不会强制关闭上传窗口。拦截弹窗或浏览器阻止窗口通信时，可手动粘贴。

## 只读预览

仅对受信任来源开放 `GET /api/share/preview` 和相应的 `OPTIONS` 预检。使用 `X-FileTrans-Link` 请求头传递 32 位标识，字符集为大小写字母、数字、下划线和短横线。请求省略 Cookie 和 Referrer，不允许重定向。不得复用会增加访问计数的访客打开接口，也不应将预览标识写入日志。响应使用 `Cache-Control: private, no-store`，不得允许跨站凭证。

| 状态 | 返回内容 |
| --- | --- |
| `missing`、`expired`、`paused`、`locked` | 只有 `state` |
| `ready`、`empty`、`limited` 的发布链接 | `kind=publish`、标题、说明、过期秒时间戳或空值、已完成文件数、字节数、最多 3 个公开文件的名称与大小 |
| `ready`、`full` 的收集链接 | `kind=collect`、标题、说明、过期时间、单文件上限、扩展名和是否要求称呼 |

字段类型见 [resources/filetrans.ts](../resources/filetrans.ts)。预览不提供上传、下载或解锁权限。预览失败时卡片保留打开原链接与重试操作，最终可用性以 FileTrans 的实时校验为准。

## 自行部署

默认信任 `https://xn--i2r.cc` 与两个正式 FileTrans 来源。仅部署博客到其他域名时，手动粘贴、正文和列表可以照常使用，卡片提供原链接，也不会自动请求这两个站点。若同时运营自己的 FileTrans，需在 FileTrans 端配置预览和回传的博客来源，并在博客端同步设置 `resources/filetrans.ts` 的 `blogOrigin`。若还更换文件域名，同步更新该文件的 `hosts`、`share`、`app/FileLinks.php` 的地址白名单和 `app/Http.php` 的 `connect-src` 精确路径。重新构建两端。不要使用通配来源，或为登录和文件操作接口开放跨站读写。
