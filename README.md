# CROLord · Roliyal WordPress

Roliyal 的 WordPress 主题与七个自研插件。同步日期为 2026-12-02。

| 组件 | 版本 | 源码 |
| --- | --- | --- |
| Crolord 主题 | 2.4.228 | [themes/crolord](themes/crolord/) |
| Comment Tools | 1.9.16 | [plugins/crolord-comment-tools](plugins/crolord-comment-tools/) |
| Echoes | 1.22.49 | [plugins/crolord-chatgpt](plugins/crolord-chatgpt/) |
| Keepsakes | 1.3.5 | [plugins/crolord-keepsakes](plugins/crolord-keepsakes/) |
| Map | 1.6.25 | [plugins/crolord-map](plugins/crolord-map/) |
| Publisher | 1.34.7（仓库分发版） | [plugins/crolord-publisher](plugins/crolord-publisher/) |
| Roliyal MCP | 1.2.2 | [plugins/roliyal-mcp](plugins/roliyal-mcp/) |
| SEO | 1.2.12 | [plugins/crolord-seo](plugins/crolord-seo/) |

## 安装

主题要求 WordPress 6.2 或更新版本。PHP 版本要求见各组件入口文件。可将源码放入 `wp-content/themes/crolord` 和 `wp-content/plugins/` 下的对应目录，或上传本地构建的安装包。更新现有站点时保留数据库、媒体和插件设置。

在仓库根目录运行 `python3 tools/build-packages.py`，会按固定文件顺序和时间戳在 `dist/` 生成安装 ZIP。参阅[打包说明](packages/)和[组件版本记录](release.json)。

## 分发范围

- Comment Tools 1.9.16 基于线上 1.9.15，新增服务端反机器人和垃圾评论检查。头像保留用户手动选择。自动模式优先使用 Gravatar，未匹配时给同一评论者分配固定的随机头像。
- Echoes 1.22.49 包含 WordPress 界面和新版 Python 运行服务。已移除技术实践写作入口、后台设置和专用生成流程，历史 Boughs 文章仍可正常阅读和编辑。
- Publisher 1.34.7 以源码形式分发。朋友圈模块可连接另行部署的微信执行节点，节点内部源码和抖音传输实现属于生产环境。公开版的抖音连接和自动发表处于停用状态。详见 [Publisher 文档](plugins/crolord-publisher/README.md)。
- Momo 和第三方 WP Super Cache 由各站点独立管理。WP Super Cache 可从 WordPress 官方插件目录获取。
- 主题包含已授权的 Wayfarer 笔刷轨迹图。其他部分主题图片沿用仓库中已公开的版本。
- 站点数据库、媒体库、私有运行文件、账号配置、密钥、会话、个人联系方式、Apple 专有字体文件和授权尚未确认的电影素材均留在各自管理环境。组件及第三方资源的授权见对应目录中的 `LICENSE` 和 `NOTICE` 文件。
