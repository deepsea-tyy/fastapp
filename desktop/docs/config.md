# 配置（`tauri.conf.json`）

命令只认 [README](../README.md)。文件：[`src-tauri/tauri.conf.json`](../src-tauri/tauri.conf.json)。

壳与包都读；**仅壳**写派生字段。包只读、不生成 icons。

## 手改

| 字段 | 说明 |
|------|------|
| `productName` | 壳→标题/splash/`mainBinaryName`；包 ui→`VITE_APP_TITLE` |
| `identifier` | bundle id |
| `app.windows[].dragDropEnabled` | 须 `false` |
| `plugins.desktop.dataDir` | AppData 名 |
| `plugins.desktop.logo` | 相对 `desktop/`；壳→icons；包 ui→`admin/public/logo.png` |
| `plugins.desktop.manifestUrl` | 须含 `/manifest`；空则本地 pkg manifest；壳不改 |
| `plugins.desktop.appPort` / `appWsPort` | 空壳 HTTP/WS；包 ui→`VITE_*` |

## 端口

`tauri.conf` 端口 ↔ 空壳 / ui；`server/.env` `APP_PORT`/`APP_WS_PORT` ↔ 本机 PHP（进 fastapp.7z）。互不读写。`manifestUrl` 勿撞 `appPort`。

## 壳写入

`mainBinaryName`、窗口/splash 标题、`bundle.targets`/`icon`。不改端口 / `manifestUrl` / `dataDir` / `logo`。
