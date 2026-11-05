> 小红书 1.20.0：当前实现、授权方式与验证边界见 README.md 及 licenses/XHS-PROTOCOL-NOTICES.md。以下为保留的微信历史调研，不是当前可用功能。

> 历史平台核查（1.9.0）。当前 1.20.1 已移除本地执行器及其运行入口，仅保留历史记录。当前功能与安装方式见 README.md。

# 个人微信朋友圈替代平台核查

核查日期：2026-10-22（Asia/Shanghai）。

## 结论

尚未选出可以负责任地交付为完整替代的平台。已清理旧接入，新微信自动发布暂停。这不代表市场上不存在可行服务；下表只说明本次核查实际获得的证据与缺口。

需要的完整链路是：本人平台注册 / 开通 → 本人微信登录 → 原图 1–9 张或单视频上传 → 标题与文章网址文案 → 微信原生地点 → 实际发表 → 原账号、媒体、地点与发布 ID 核验。能打开官网、出现注册入口、读取账号、HTTP 200 或模拟测试均不能证明链路可用。

| 平台 | 一手资料核查结果 | 未满足 / 未验证项 |
| --- | --- | --- |
| GeWe | 有个人号登录、媒体、转发 XML 与详情文档；上一版只测过公开入口，不曾完成注册或真实发表 | 用户实际无法注册；转发 XML 用于新建本人多图 / 视频与位置的语义也没有完整实证，本版删除 |
| Eyun / e云管家 | 官网及控制台可访问，个人微信图文 `/snsSendImage` 和异步视频接口有正式文档 | 没有完成平台注册；个人图文正式参数没有列出原生地点。企业微信 `poiInfo` 属于另一产品，不能用于个人号 |
| WTAPI / chuapi | 官网宣称 SaaS 与试用，控制台页面可访问，存在图文 / 视频文档 | 未完成注册和真实微信发表；原生地点完整接口没有确认，不能仅凭营销介绍判定可靠 |
| WechatApi | 新控制台入口可访问；正式个人号图文文档与博客示例均存在 | 博客中的路径、头部和位置字段与正式接口不一致，未确认实际版本与完整注册链路，未接入 |
| 聚合智能 / Juhe | 有个人号原始 XML 新建朋友圈与地点示例，注册页面可打开 | 正式媒体文档要求私有化云存储服务，不满足不自建组件；注册、云媒体与实发未验证 |

## 一手资料

- Eyun 个人号产品：https://www.eyunz.com/home/wechat-api
- Eyun 个人图文参数：https://www.eyunz.com/api-wen-dang2/peng-you-quan/snsSendImage.html
- Eyun 个人视频参数：https://www.eyunz.com/api-wen-dang2/peng-you-quan/asynSnsSendVideo.html
- Eyun 控制台：https://www.eyunz.com/console/
- WTAPI 个人号产品：https://www.chuapi.com/personal-wechat-api.html
- WTAPI 正式接口：https://weiti.apifox.cn/
- WechatApi 正式图片接口：https://post.wechatapi.net/sns/sendimgsns
- WechatApi 控制台：https://newmanager.wechatapi.net/
- Juhe 个人朋友圈发布：https://weixins.apifox.cn/api-316658315
- Juhe 媒体私有化要求：https://weixins.apifox.cn/doc-7164662
- Juhe 注册入口：https://juhebot.com/register/

## 验证边界

没有创建第三方账号、购买套餐、登录个人微信或发表公开测试内容；没有接触真实微信授权。新平台的真实注册成功、服务质量、账单与原生地点能力均未证实。插件代码测试只证明清理、历史保护与 Buffer 回归行为，不证明新微信平台可用。
