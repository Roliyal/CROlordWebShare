# 构建 WordPress 安装包

从仓库根目录运行打包脚本，按固定文件顺序和时间戳在 `dist/` 生成 ZIP 和 SHA-256 校验清单。

```sh
python3 tools/build-packages.py
```

安装时在 WordPress 后台上传本地生成的 ZIP。仓库从 2026-12-02 起提供当前源码和本地构建流程，历史 ZIP、校验清单和分发记录可在 Git 历史中查看。

- Echoes 1.22.48 的安装包包含对应的 Python 运行源码。部署与账号配置详见[插件文档](../plugins/crolord-chatgpt/)。
- Publisher 1.34.7 通过[公开源码](../plugins/crolord-publisher/)分发。旧版 Publisher ZIP 的公开上传曾被自动审批拒绝，记录见 Git 历史。
