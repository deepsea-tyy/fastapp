# 打包内容

命令与边界只认 [README](../README.md)。本文只列五组件 **7z 内装什么**；下载 / 安装 / AppData 落点见 [运行时](runtime.md)。

## 通则

- 归档根 = prepare 目录的内容，无顶层包裹目录。
- 落点：`pkg/v1/<platform>/{cmd,fastapp}.7z`、`pkg/v1/common/{ui,storage,tools}.7z`。
- 包命令只全量重建指定组件（如 `pnpm run pack macArm fastapp`），并同步刷新 manifest：已生成 7z 按文件重算签名，缺包沿用清单历史签名；两者都无则不写。

## cmd → `<platform>/cmd.7z`

源：`desktop/cmd/<os-arch>/`，本地放置、无下载。

| 平台 | 源目录 |
|------|--------|
| `macArm` | `desktop/cmd/darwin-arm64/` |
| `macIntel` | `desktop/cmd/darwin-x64/` |
| `win` | `desktop/cmd/windows-x64/` |

| 归档根 | 说明 |
|--------|------|
| `ffmpeg`、`ffprobe`、`uv`（Win 加 `.exe`） | 平铺，无子目录 |

不含 swoole：`swoole-cli-v*` / `swoole-v*` 仅构建期打 fastapp SFX，不进 cmd.7z（→ [cmd](cmd.md)）。

## fastapp → `<platform>/fastapp.7z`

| 归档根 | 平台 | 说明 |
|--------|------|------|
| `fastapp` | macOS | 单文件 SFX，须 `--self` 直跑（见 [README](../README.md)） |
| `fastapp.exe`、`*.dll` / `*.pdb` | Win | SFX 加运行库 |

SFX 内的 phar 镜像 `server/`：

| phar 内 | 来源 / 规则 |
|---------|-------------|
| `app/`、`bin/`、`config/`、`plugin/`、`vendor/` | `server/` 同名目录，排除 `docs/`、`databases/`、`.DS_Store` |
| 根文件 | 仅 `.env`（其余隐藏文件不打包）；排除 `composer.phar`、`qqwry.ipdb` |
| `plugin/**/install.lock` | 每个 `plugin/**/config.json` 同级生成 |
| 剪除 | `plugin/**/{Database,database,databases}/` |

不含 ffmpeg / uv（属 cmd）。

## ui → `common/ui.7z`

源：`build/<platform>/ui/` = `admin/dist` 全量。

| 归档根 | 说明 |
|--------|------|
| `admin/dist` 全部内容 | Vite 构建 |

## storage → `common/storage.7z`

源：`server/storage/`，五项平铺在归档根：

| 归档根 | 来源 |
|--------|------|
| `languages/` | `server/storage/languages/` |
| `vfx/` | `server/storage/vfx/` |
| `vrm/` | `server/storage/vrm/` |
| `fastapp.sqlite` | `server/storage/fastapp.sqlite`（需先初始化） |
| `uploads/20240727/` | `server/storage/uploads/20240727/` |

运行时解压 only-missing，不覆盖已有用户数据（→ [运行时](runtime.md)）。

## tools → `common/tools.7z`

源：`tools/`。

| 归档根 | 来源 / 规则 |
|--------|-------------|
| `blender/`、`html/`、`inferkit/`、`service_ctl/` | `tools/` 同名目录；排除 `out/`、`__pycache__/`、`*.pyc` |
| 根文件 | `tools/` 根目录（含 `.env.example`）；排除 `uv`、`uv.exe`、`uv.lock*`、`.env` |
| `logs/`、`models/`、`runtime/`、`blender/out/`、`inferkit/out/` | 可写空目录 |

uv 在 cmd.7z。
