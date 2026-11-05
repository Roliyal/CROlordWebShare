=== Publisher ===
Contributors: issac
Requires at least: 6.2
Requires PHP: 7.4
Stable tag: 1.34.3
License: GPLv2 or later

写在这里，也分享给远方。

== Description ==
WordPress 文章同步与独立朋友圈管理模块。微博、小红书、X／Buffer 沿用各自配置和平台回执；朋友圈管理连接另行部署的执行服务。本公开仓库不分发微信执行节点内部协议源码。

本仓库分发版已移除抖音协议实现、设备兼容资料及渲染哈希，只保留数据兼容入口和未启用提示。抖音连接、短信验证、接口核对和自动发表不可用；原加密设置、任务摘要和作品编号不删除。

== Installation ==
使用 WordPress 后台上传安装 ZIP。保留原数据库、媒体和配置；仍需现有抖音能力的站点不要安装本分发版。仓库更新不自动部署到网站，roliyal.com 的线上文件及账号保持原样。

== Changelog ==
= 1.34.3 =
公开分发清理：排除设备环境资料、抖音协议实现与研究记录，保留固定不可用提示及 WordPress 数据兼容接口。数据库迁移版本不变。此版本仅用于仓库分发，未部署到线上站点。
