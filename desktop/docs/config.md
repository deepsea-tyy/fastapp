# 配置（`tauri.conf.json`）

命令只认 [README](../README.md)。文件：[`src-tauri/tauri.conf.json`](../src-tauri/tauri.conf.json)。

壳与包都读；**仅壳**写派生字段。包只读、不生成 icons。

## 手改

| 字段 | 说明 |
|------|------|
| `version` | pack 写入 manifest 根与各组件 `version`（同串）；仅作清单标识，**不参与更新判断**（客户端按组件签名 sha256 是否变化决定是否重下，非 semver）→ [运行时](runtime.md) |
| `productName` | 壳→`mainBinaryName`/splash 文案；包 ui→`VITE_APP_TITLE`。**窗口标题默认空**，仅 `uv_sync` 写进度/失败 |
| `app.windows[].title` | 须 `""`（不显示产品名） |
| `identifier` | bundle id |
| `app.windows[].dragDropEnabled` | 须 `false` |
| `plugins.desktop.dataDir` | AppData 名 |
| `plugins.desktop.logo` | 相对 `desktop/`；壳→icons；包 ui→`admin/public/logo.png` |
| `plugins.desktop.manifestUrl` | 须含 `/manifest`；空则本地 pkg manifest；壳不改 |
| `plugins.desktop.modelPkgBase` | 须含 `/model`；写入 AppData `tools/.env` 的 `MODEL_PKG_BASE`；空则不写该键（tools 走 HF）；壳不改 |
| `plugins.desktop.appPort` / `appWsPort` | 仅空壳（启停 /health / 打开 UI）；**不**写进 ui 包 |

端口各组件手控、互不覆盖：壳 `appPort`/`appWsPort`；admin `.env.production` 的 `VITE_*`；server `.env` 的 `APP_PORT`/`APP_WS_PORT`（进 fastapp.7z）。须自行对齐。`manifestUrl` / `modelPkgBase` 勿撞 `appPort`。

## 下载基址（平行）

| 字段 | 消费方 | 接口 |
|------|--------|------|
| `manifestUrl` | 壳 `download` | `GET /api/file/manifest` · `GET /api/file/pkg` |
| `modelPkgBase` | tools（`.env`） | `GET /api/file/model` |

`ensure_runtime` 在 tools 目录存在时把 `modelPkgBase` 同步进 `tools/.env`（与 `uv`/`ffmpeg` 同写）。

## 壳写入

`mainBinaryName`、splash 文案、`bundle.targets`/`icon`。窗口标题留给 `uv_sync`。不改端口 / `manifestUrl` / `modelPkgBase` / `dataDir` / `logo`。
