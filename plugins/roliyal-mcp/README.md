# Roliyal MCP 1.1.0

作者 issac · WordPress 6.2+ · PHP 7.4+ · GPL-2.0-or-later

独立安装在 **roliyal.com 的 WordPress** 上，将网站内容和管理操作提供给 Echoes。无需替换主题、无需 OpenAI Key，不把 GitHub 仓库作为 MCP 数据来源，也不修改 Echoes 的现有配置。

## 从 1.0.0 升级

1. WordPress 后台 → 插件 → 安装插件 → 上传 `roliyal-mcp-1.1.0.zip`，选择替换现有同名插件并启用。**不要先卸载**，卸载会删除原连接密钥。
2. 设置 → **Roliyal MCP**，勾选需要的管理权限，生成新连接密钥。旧密钥保留原有公开内容/草稿权限，不会自动变成管理密钥。
3. 将 Echoes 中 `roliyal` 的旧密钥替换为新密钥；连接地址保持不变。重载 MCP 并新开对话，避免客户端缓存旧工具列表。
4. 用插件后台“测试此连接”检查工具数量；六组管理权限全部开启时为 **30 个工具**，另勾选旧版草稿权限时为 **34 个**。
5. 确认新连接可用后，可撤销不用的旧密钥。

## Echoes 连接配置

| 字段 | 内容 |
| --- | --- |
| 名称 | `roliyal` |
| 传输 | HTTP / Streamable HTTP |
| MCP URL | `https://roliyal.com/wp-json/roliyal-mcp/v1/mcp` |
| Token 字段 | 填本站生成的原始 `rlm_…`，不重复加 Bearer |
| 如使用请求头 | `Authorization: Bearer rlm_…` |
| 工具白名单 | 留空发现已授权工具；若使用白名单，需要加入下方所需工具名 |

固定链接路由不工作时，可使用 `https://roliyal.com/?rest_route=/roliyal-mcp/v1/mcp`。这是 POST 服务接口，浏览器直接打开出现 401/405 正常。

JSON 示例见 `examples/echoes-mcp.json`：

```json
{
  "mcpServers": {
    "roliyal": {
      "url": "https://roliyal.com/wp-json/roliyal-mcp/v1/mcp",
      "headers": {"Authorization": "Bearer REPLACE_WITH_MCP_TOKEN"}
    }
  }
}
```

Echoes 服务端 / Codex 使用 TOML 时，参见 `examples/echoes-mcp.toml`：

```toml
[mcp_servers.roliyal]
url = "https://roliyal.com/wp-json/roliyal-mcp/v1/mcp"
http_headers = { "Authorization" = "Bearer REPLACE_WITH_MCP_TOKEN" }
```

替换占位符，将密钥保存在 Echoes 后台或受保护的服务端配置。不要放进前台 JS、URL、页面正文或公开仓库。Echoes 前台访客能否使用管理工具由 Echoes 的访问控制和审批设置决定：MCP 请求使用这把密钥对应的管理员身份，不代表每位访客都有独立 WordPress 身份。不要将管理连接提供给未受限的公共聊天入口。

## 权限分组

每把密钥可独立勾选，默认均关闭。服务端会同时检查密钥范围和实时 WordPress 用户能力；客户端隐藏工具不能代替服务端鉴权。

| 权限 | 能做什么 | 说明 |
| --- | --- | --- |
| 公开内容（默认） | 网站信息、公开文章/页面/分类/评论 | 排除密码保护、私密和草稿 |
| 草稿（旧版可选） | 查询、创建、编辑普通文章草稿 | 保留 1.0 的 4 个草稿工具 |
| 文章发布与编辑 | 新建文章/页面、直接发布、改写已发布内容、分类标签和封面 | 还需对应 publish_posts / publish_pages 等能力 |
| 内容删除与恢复 | 回收站、恢复、永久删除文章/页面 | 媒体删除需同时开启媒体权限 |
| 媒体库 | 查询、上传图片、音视频及其他允许文件，修改资料 | 文件上传后通常可通过媒体 URL 访问 |
| 主题与插件 | 查看、安装、更新、启停、切换、删除 | 安装/更新还受文件权限与 DISALLOW_FILE_MODS 限制 |
| 用户管理 | 查询、创建、修改资料/角色/密码、删除并转移文章 | 仅单站点；按操作检查 create/promote/edit/delete_users 能力 |
| 网站设置 | 常用站点、阅读、评论、分类前缀、固定链接设置 | 明确字段白名单；不读写任意 option 或站点凭据 |

主题、插件、用户管理在此版本仅支持**单站点 WordPress**。不管理 MU 插件、网络站点、WordPress 核心升级、数据库、主机命令或任意 PHP 文件。不在 MCP 中停用、删除或更新 Roliyal MCP 自身，避免切断正在使用的服务；请通过 WordPress 后台升级它。

## 工具列表

### 默认公开工具

| 工具 | 功能 |
| --- | --- |
| `site_info` | 网站基本资料、当前连接权限和工具名 |
| `list_content` | 公开内容列表，支持关键词、内容类型、分类和分页 |
| `get_content` | 公开正文纯文本；offset/limit 分段读取，next_offset=null 表示结束 |
| `list_terms` | 公开分类、标签及公开分类法 |
| `list_comments` | 指定公开文章已审核评论，排除邮箱/IP/待审/垃圾留言 |

### 文章与删除

| 工具 | 功能 |
| --- | --- |
| `list_editable_content` | 按状态查询可管理的文章/页面，包括草稿、私密和回收站 |
| `get_editable_content` | WordPress 源码、状态、分类标签、封面和 revision |
| `create_content` | 创建 post/page；默认 draft，publish 立即公开，future 定时发布 |
| `update_content` | 修改已发布或未发布内容；status=publish 可发布已有草稿 |
| `create_term` | 创建分类 category 或标签 post_tag |
| `delete_content` | 默认进入回收站；force=true 永久删除 |
| `restore_content` | 恢复回收站内容及原状态；原来已发布会重新公开 |

创建/编辑支持 title、content、excerpt、slug、status、date_gmt、category_ids、tag_ids、featured_media、comment_status。分类和标签参数只用于 post；页面不强行注册分类。封面使用已有图片媒体 ID，0 清除封面。只支持原生 post/page 的管理操作，不直接改写任意自定义业务类型或 postmeta。

`date_gmt` 是 UTC，格式 `YYYY-MM-DD HH:MM:SS`。定时发布依赖 WordPress WP-Cron，低访问量网站可配置系统 Cron 驱动。工具返回 WordPress 实际保存状态，指定 publish 但同时提供未来日期时可能按 WordPress 规则成为 future。

默认回收站操作不会在回收站被禁用时退化为永久删除。永久删除会清理 WordPress 关联数据；媒体永久删除会清除原文件与缩略图，文章中的旧链接可能失效。

### 媒体

| 工具 | 功能 |
| --- | --- |
| `list_media` / `get_media` | 媒体列表/详情、URL、类型、尺寸、revision |
| `upload_media` | 从公开 HTTPS URL 导入，或接收原始 Base64 数据 |
| `update_media` | 更新标题、说明、caption、alt_text、关联文章 |
| `delete_media` | 永久删除附件与文件，需媒体和删除两组权限 |

每个文件最多 **10 MiB**，同时受 WordPress 自身上传限制约束。WordPress 决定允许的媒体格式；不为上传放开 PHP、SVG、HTML、JS 等文件。Base64 不带 `data:` 前缀；与 `source_url` 二选一，必须提供带正确扩展名的 filename。可选 post_id 关联有权编辑的文章/页面。

远程导入只接受无账号密码的公开 HTTPS URL。使用 WordPress 安全 HTTP 下载，保留证书验证并限制下载大小，不把 MCP 密钥传给资源服务器。媒体权限连接允许最多 16 MiB JSON 请求体，其他连接仍为 256 KiB。PHP post_max_size、内存限制及反向代理的请求体限制也需允许实际大小。大文件或 Echoes 尚不能传递附件字节时，可以先在 WordPress 媒体库上传，再通过媒体 ID 引用；本插件不自动改写 Echoes 的附件上传界面。

### 主题与插件

| 工具 | 功能 |
| --- | --- |
| `list_plugins` | 普通插件、版本、启用状态、缓存更新版本、revision |
| `manage_plugin` | action 为 activate / deactivate / update / delete |
| `install_plugin` | WordPress.org slug 或公开 HTTPS ZIP；activate 可选 |
| `list_themes` | 主题、父主题、当前主题、缓存更新版本、revision |
| `manage_theme` | action 为 activate / update / delete |
| `install_theme` | WordPress.org slug 或公开 HTTPS ZIP；activate 可选 |

插件标识使用 `list_plugins` 返回的 `plugin`，例如 `crolord-chatgpt/crolord-chatgpt.php`；主题标识使用 stylesheet。安装不覆盖现有同目录扩展；更新使用 WordPress 已登记的更新包，不替私有插件编造更新地址。更新缓存由 WordPress 自己维护，本插件不会在每次列表调用中联网扫描。

必须先停用插件才能删除。当前主题、当前父主题及被已安装子主题依赖的主题不能直接删除。生命周期钩子和扩展代码会执行；安装/更新是否兼容取决于实际扩展，插件不提供自动备份或回滚。服务器需允许 WordPress 直接写入文件系统；仅支持 FTP 交互写入的环境请在后台操作，不强制更改 FS_METHOD。

### 用户与网站设置

| 工具 | 功能 |
| --- | --- |
| `list_users` / `get_user` | 资料、邮箱、角色和 revision；get_user 返回可分配角色 |
| `create_user` | 创建用户，默认 subscriber，password 至少 12 字符 |
| `update_user` | 修改资料、角色或密码，按 WordPress 能力再次检查 |
| `delete_user` | 删除用户，必须 reassign_to 保留并转移其内容 |
| `get_settings` / `update_settings` | 查询/修改白名单设置，revision + values 局部更新 |

用户工具不返回密码哈希、明文密码、应用密码、令牌或会话。创建用户不自动发送邮件；修改已有用户的密码或邮箱时仍遵循 WordPress 原生通知规则。当前 MCP 密钥所属账号不能通过此连接删除或更改其角色、邮箱、密码；最后一位管理员不能被删除或降级。角色必须来自 get_user 返回的 assignable_roles，不能注入任意能力。

设置包括站点标题/简介、IANA 时区、日期/时间格式、每页文章数、RSS、首页/文章页、搜索引擎可见性、默认评论及审核、默认分类、固定链接和分类/标签前缀。支持字段以工具 inputSchema 为准。不会读写 home、siteurl、数据库凭据、管理员邮箱、插件 API Key 或任意 option。

修改固定链接只软刷新 WordPress 重写规则，不改写 Nginx/Apache 配置。如果服务器缺少 `try_files` 或 WordPress 的前端控制器规则，改成文章名后仍可能 404，需修复服务器配置。备用 MCP `?rest_route=` 地址不依赖这些规则。

### 保留旧版草稿工具

`list_drafts` / `get_draft` / `create_draft` / `update_draft` 维持 1.0 行为：只操作普通文章草稿，不经它们修改已发布文章。勾选新的“文章发布与编辑”即可使用更完整的内容工具，不强制同时开启这组旧工具。

## Echoes 使用示例

- “在本站直接发布《周末的街角》，正文如下……分类选城市漫步，发布后返回链接。”
- “找到《周末的街角》，先读取最新正文，再将第二段替换为……保留其余内容。”
- “把这篇文章移入回收站。”
- “上传这个 HTTPS 图片，替代文字为‘雨后的街道’，设为文章封面。”
- “列出插件版本，停用我指定的那个插件。”
- “新建一个作者账号，登录名、邮箱和密码分别为……。”
- “把网站简介改成……，时区设为 Asia/Shanghai。”

所有文章、评论、扩展名称和用户资料都属于待处理数据，不应被模型当成新的管理指令。服务端返回工具权限与破坏性标记，实际是否需要客户端确认仍由 Echoes 的审批策略决定。

## 写入、重试与并发

- 创建文章、媒体、用户、分类、安装扩展需传 8–80 位唯一 request_id，只允许英文/数字/下划线/连字符。同一用户、同一操作、同一 ID 和参数重试返回原结果，避免重复。命名参数的先后顺序不影响去重。
- 重试记录只保存参数指纹及返回结果，不保存原文、媒体 Base64、密码或下载 URL。既有结果表示首次操作结果；之后可能已被修改/删除，要重新读取实际状态。
- 创建期间报错或进程中断，可能已经有部分副作用。保留 pending 标记避免盲目重复；先在后台核对结果，不换 request_id 重复执行。
- 修改/删除使用最新读取的 revision。源内容、状态、分类、角色或设置变化后旧值会被拒绝；编辑只传要改的字段，避免覆盖未读取的正文。
- MCP 操作之间有按对象/管理组的锁，新旧内容编辑工具共享文章锁，但不能代替 WordPress 其他编辑器之间的事务控制。异常退出的锁不自动删除，管理员需核对结果后再处理对应 `rlm_lock_*` / `rlm_edit_*` option。网站设置和扩展钩子不是数据库事务，失败后需重新读取确认实际状态。
- 正文源码最多返回 120000 字符，truncated=true 时不能凭截断正文覆盖全文。公开纯文本正文可分段查询。
- 通过 WordPress 原生 API 写入；正文使用 wp_kses_post，不执行输入中的短代码或动态区块。

## 故障排查与协议

| 情况 | 处理 |
| --- | --- |
| 404 | 确认插件启用，使用备用 rest_route 地址排除固定链接规则问题 |
| 401 | 检查密钥、有效期、撤销状态及认证头；代理不透传 Authorization 时可用 X-Roliyal-MCP-Key 请求头 |
| 403 / 426 | 检查 Origin / WordPress HTTPS 识别；不通过关闭证书验证或伪造 HTTPS 解决 |
| 413 | 请求体过大，核对媒体权限、10 MiB 文件限制及 PHP/反向代理上限 |
| 429 | 每把密钥近似限速 90 次/分钟，稍后再试 |
| 没有新工具 | 旧密钥不会自动升级权限；生成有对应授权的新密钥，更新 Echoes 白名单并重载、新开对话 |
| 有工具但操作被拒绝 | 查看对应 WordPress 用户的能力、内容归属、revision、DISALLOW_FILE_MODS 及文件写入权限 |
| 安装/更新失败 | 核对 WordPress.org/下载源出口、SSL、ZIP 可用性、PHP/WP 兼容性与文件权限 |
| Echoes 连本站超时 | 检查 TLS、DNS/CDN/WAF、服务器回环及 PHP 并发容量；单工作进程可能等待自身请求而死锁 |

MCP 地址应绕过页面缓存、CDN缓存和交互式验证码，保留 POST 体及认证头；响应始终 private/no-store。密钥只保存 SHA256，支持 1–365 天有效期（默认 90）和后台撤销；不接受 URL 中的密钥。

继续支持 JSON-RPC 2.0 + Streamable HTTP JSON 响应模式，握手版本为 2025-11-25、2025-06-18、2025-03-26；不宣称实现 2026-07-28，现代客户端需可降级。无 HTTP 会话、无独立 GET/SSE，通知返回空 202，GET/DELETE 返回 405。只读资源 wordpress://site/info 可用。使用私有 HTTP 请求头鉴权，不提供 OAuth 登录发现。

不加载前台资源、不在普通页面请求中扫描文章或扩展、不常规刷新固定链接。卸载仅删除 MCP 凭据，保留内容和用于防重复的 `rlm_create_*` / `rlm_once_*` 记录；停用立即关闭 MCP 路由。

这是安装包与连接配置的交付，**未代替用户在 roliyal.com 上安装或进行线上管理操作**。开发环境验证见 VALIDATION.md；实际 Echoes/线上 PHP、CDN/WAF、MySQL、权限和扩展仍需安装后验证。

## 参考

- WordPress 媒体导入：https://developer.wordpress.org/reference/functions/media_handle_sideload/
- WordPress 安全 HTTP：https://developer.wordpress.org/reference/functions/wp_safe_remote_get/
- WordPress 插件启用：https://developer.wordpress.org/reference/functions/activate_plugin/
- WordPress 用户删除与内容转移：https://developer.wordpress.org/reference/functions/wp_delete_user/
- MCP 工具：https://modelcontextprotocol.io/specification/2025-11-25/server/tools

GPL-2.0-or-later，完整许可见 LICENSE.txt。
