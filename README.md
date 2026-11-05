# CROLord · Roliyal WordPress

当前主题与七个自研插件。同步日期：2026-11-05。

| 组件 | 版本 | 源码 |
| --- | --- | --- |
| Crolord 主题 | 2.4.97 | [themes/crolord](themes/crolord/) |
| Comment-tools | 1.8.0 | [plugins/crolord-comment-tools](plugins/crolord-comment-tools/) |
| Echoes | 1.18.1 | [plugins/crolord-chatgpt](plugins/crolord-chatgpt/) |
| Keepsakes | 1.3.2 | [plugins/crolord-keepsakes](plugins/crolord-keepsakes/) |
| Map | 1.6.17 | [plugins/crolord-map](plugins/crolord-map/) |
| Publisher | 1.34.3（仓库分发版） | [plugins/crolord-publisher](plugins/crolord-publisher/) |
| Roliyal MCP | 1.2.1 | [plugins/roliyal-mcp](plugins/roliyal-mcp/) |
| SEO | 1.2.3 | [plugins/crolord-seo](plugins/crolord-seo/) |

## 安装

使用 WordPress 6.2 或更新版本。主题及 WordPress 插件沿用各自声明的 PHP 版本要求；生产环境建议使用仍受支持的 PHP。安装目录为 `wp-content/themes/crolord` 与 `wp-content/plugins/` 下的对应插件目录。

也可以生成可供 WordPress 后台上传的安装包：

```sh
python3 tools/build-packages.py
```

默认安装包写入 `dist/`。仓库已提供主题及六个插件的 [7 个安装包及校验值](packages/)；Publisher 清理版源码已收录，ZIP 因自动审批拒绝公开上传而暂缺，详情见 [待确认说明](packages/PUBLISHER-PENDING.json)；运行 `python3 tools/build-packages.py --output packages` 可重建它们。已有站点更新时保留数据库、上传目录及原设置。WP Super Cache 是可选第三方依赖，请从 WordPress 官方插件目录安装，本仓库不重复收录。

## 组件说明

- 主题包含 About、Wayfarer、Boughs、Markets、Keepsakes 等栏目，以及首访资源优化、导航资源预热和分享元数据。2.4.97 合并地图关键样式、按可见性暂停行情刷新，并保留首次加载的附加脚本。页面 Logo、独立分享缩略图及微信分享配置沿用原设置。
- Echoes 包含 WordPress 界面和 `tools/` 内的 Python 运行服务；其安装说明与依赖见插件文档。登录、模型、MCP 与运行目录均需在自己的环境配置。
- Publisher 包含既有平台发布逻辑和独立朋友圈模块；各平台实际能力以配置、平台回执和验证状态为准。1.34.3 为本次清理后的仓库分发版：移除了抖音设备环境依赖，抖音连接与自动发表未启用；原账号和历史记录格式保留。详见 [Publisher 说明](plugins/crolord-publisher/README.md)。
- Publisher 保留 WordPress 侧的朋友圈模块与服务适配器。微信执行节点的内部源码不包含在此公开仓库；插件需连接另行部署的现有节点。扫码登录与心跳成功不能证明允许发表，真实朋友圈发表仍需本人账号验收。
- 网页分享到微信与个人微信朋友圈执行节点是两个独立功能。微信内的图文卡片仍需有效的公众号 JS-SDK 配置及手机实测；页面元数据或系统分享返回不等于发送成功。

本次只更新仓库源码和安装包，不执行生产部署，也不改变线上文件、账号、微信设备身份或任务。roliyal.com 继续使用线上已有插件版本；仍需现有抖音能力的站点不要安装此分发版。`release.json` 记录组件版本与源码校验值，便于核对。

## 构建与验证

主题与插件已包含生产 CSS／JavaScript。主题资源工具依赖可用 `npm install --prefix validation` 安装；安装 ZIP 可用根目录的 Python 打包工具重建。

本次打包前已执行 PHP、JavaScript、Python 与 Shell 语法检查，以及前端、历史任务兼容、分发版不可用边界、SEO 和 WordPress 朋友圈适配器的离线回归。依赖可选私有文章备份的检查跳过；PHP 7.4 WASM 的 XML 运行问题使用 PHP 8.3 复核通过。协议研究测试资料不随公开仓库分发。

真实微信、第三方发表及手机表现仍需在自己的环境验收；离线检查不会扫码或发表。本仓库不分发微信执行节点内部源码，不构建或更新节点镜像，现有网站及已部署节点保持原样。

## 授权与数据

各组件授权以各目录的 `LICENSE`、`LICENSE.txt`、`NOTICE` 等文件为准；保留已有版权和第三方署名。仓库不包含站点数据库、上传内容、登录会话、密钥、容器数据、私有运行产物或历史安装压缩包；`packages/` 仅包含本次的八个当前 WordPress 安装包。
