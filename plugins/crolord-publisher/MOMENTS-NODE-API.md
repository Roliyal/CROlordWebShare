# 朋友圈执行节点协议

`Crolord_Publisher_WeChat_Moments_Adapter` 直接调用一个管理员配置的 GeWe 兼容执行节点。PHP 适配器不是个人微信协议引擎，也不会启动第二个 HTTP 代理、浏览器或桌面客户端。节点地址和令牌必须来自实际可用、已授权的执行节点；仅安装 Publisher 不会生成这个底层能力。

节点配置 `endpoint` 可填 HTTPS 域名根地址（自动补 `/gewe/v2/api`），或完整 API 基地址。仅字面回环地址 `127.0.0.1` / `::1` 可使用 HTTP。所有请求使用 `X-GEWE-TOKEN`，固定动作白名单、禁止重定向、验证 TLS、限制响应大小。应用 `app_id` 是执行节点中的微信会话，不是微信公众号 AppID。

| 能力 | 固定节点接口 | 适配器核对 |
| --- | --- | --- |
| 获取扫码图 | `/login/getLoginQrCode` | `appId`、`uuid`、有效 PNG/JPEG 数据图；候选有效期 150 秒 |
| 轮询扫码 | `/login/checkLogin` | 仅手动验证模式；扫码未确认继续等待；遇验证要求停止并提示 |
| 检测在线 | `/login/checkOnline` + `/personal/getProfile` | `data === true` 并取得本人 `wxid`；丢弃手机号、地区等无关资料 |
| 退出连接 | `/login/logout` | 只由明确的退出操作调用 |
| 图片上传 | `/sns/uploadSnsImage` | 保存上传后的 URL、缩略图、MD5、长度和尺寸 |
| 视频上传 | `/sns/uploadSnsVideo` | 同时提交视频及封面，保存上传后的媒体信息 |
| 发布文字 / 图片 / 视频 / 链接 | `/sns/sendTextSns`、`sendImgSns`、`sendVideoSns`、`sendUrlSns` | 检测本人在线，取得平台 ID、作者及发表时间 |
| 发布结果回查 | `/sns/snsDetails` | 本人、平台 ID、时间、完整文字和实际媒体逐项匹配 |

发布回执和回查分开。成功响应但缺少回执、网络中断或身份不一致属于未知结果；适配器不自动重发。所有平台 ID 在 PHP 和存储层使用精确字符串，回查接口需要整数 JSON 字段时只写入已校验的原始十进制数字。

回查解析平台 `snsXml`，禁止 DTD 与外部实体。图片、视频优先以平台上传结果的媒体 MD5 核对，允许不同 CDN 域名。链接缩略图可能被平台重新托管：仅当原 URL 可核对，或任务另有 `thumb_md5` 且实际媒体匹配时，才认定缩略图已核验。证据不足时 `verify()` 返回严格布尔 `false`，不能用非空数组或 `ret=200` 代替。

当前公开文档的二维码示例没有完整展示 `uuid`；实际节点若不返回该轮询标识，适配器会明确停止，不能从二维码网址猜一个会话标识。节点协议升级后应以真实返回补充兼容测试。新设备可能需要额外的人脸或滑块验证，且朋友圈发布存在平台限制；适配器不会自动解题或保证所有账号仅扫码一次就能接入。

首次扫码前需明确填写节点支持的 `region_id`，不把文档的江苏示例替用户选为真实登录地区。若节点使用有效六位 `aid`，则地区字段按其一手文档要求留空。三项出口信息全部为空时不向节点创建登录请求，避免把未知前提当作已可扫码。

## 一手协议资料

- [GeWe 文档目录](https://doc.geweapi.com/llms.txt)
- [扫码图](https://doc.geweapi.com/api-139908278)、[登录轮询](https://doc.geweapi.com/api-139908279)、[在线检测](https://doc.geweapi.com/api-139908282)
- [本人资料](https://doc.geweapi.com/api-139908355)、[退出](https://doc.geweapi.com/api-139908281)
- [文字](https://doc.geweapi.com/api-139908340)、[图片](https://doc.geweapi.com/api-139908341)、[视频](https://doc.geweapi.com/api-139908342)、[链接](https://doc.geweapi.com/api-139908343)
- [图片上传](https://doc.geweapi.com/api-139908344)、[视频上传](https://doc.geweapi.com/api-139908345)、[朋友圈详情](https://doc.geweapi.com/api-139908349)

离线测试只使用模拟节点响应，没有生成真实登录二维码、登录微信或发表任何朋友圈。真实账号验收需在管理员配置节点后执行。
