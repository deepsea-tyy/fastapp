# 运行时

应用启动后的 **消费侧**：Manifest → 下 7z → AppData → 起服务 → UI。  
不打 7z、不写 `storage/pkg`。总架构与壳/包命令只认 [README](../README.md)。

## 边界

| 本文件 | 不在本文件 |
|--------|------------|
| `ensure_runtime` / `check_runtime` / `start_services` | 如何 `pnpm run pack` |
| 本壳 Hyperf `start` / `stop`；异步 `uv_sync` | tools/inferkit 起停；Python 内 uv |
| Manifest / pkg API 或本地 `file://` | 空壳安装包内容 |
| AppData、`runtime.json`、解压策略 | `storage/pkg` 如何生成 |

## 启动流程

```mermaid
flowchart TD
  splash[Splash]
  ensure["ensure_runtime"]
  plan[plan: pending items]
  loop[串行: download → install]
  uvSpawn["spawn uv_sync 非阻塞"]
  check["check_runtime"]
  start["start_services"]
  nav["navigate /#/login"]
  uvBg["后台 cp pyproject + uv sync"]

  splash --> ensure --> plan --> loop
  loop -->|"下一组件"| loop
  loop -->|"齐 / 跳过"| uvSpawn
  uvSpawn --> check --> start --> nav
  uvSpawn -.-> uvBg
```

| 层 | 职责 |
|----|------|
| Tauri 空壳 | splash → ensure →（异步 uv sync）→ check → `process::start` → `/#/login` |
| Hyperf SFX | API + 托管 `AppData/ui/`；`GET /health` |
| admin | `VITE_APP_ROOT_BASE=/` |

`fastapp` 单文件 SFX，须 `--self`。直跑只认 [README](../README.md)。

## 进程

受管仅 Hyperf（`AppData/fastapp`）。**不管** tools / inferkit / blender 起停。

| API | 行为 |
|-----|------|
| `process::start` | `stop` → 清 `runtime/` 文件（留目录）→ spawn → `/health` |
| `process::stop` | graceful → pid → 本组件端口（幂等） |

脚本同语义：`lib/shell/lifecycle.sh`（仅壳；不进 pack）。

## uv sync（壳独占、异步）

`ensure_runtime` 末尾 `uv_sync::spawn_if_needed`：**fire-and-forget**，不 await，不挡 check / start / 登录；失败不回滚已起服务。  
Python（inferkit / blender / service_ctl）**不**检测 `.venv`、不跑 `uv`、不读完成标记。

| 项 | 约定 |
|----|------|
| 触发 | tools 已装且标记缺失/不匹配；已完成则跳过 |
| 清单 | macOS → `pyproject.mlx.toml`；Windows → `pyproject.cuda.toml` → 写成 `tools/pyproject.toml` |
| 二进制 | `AppData/cmd/uv`（与 ffmpeg 同布局） |
| 标记 | `tools/runtime/uv_sync.json`（`profile` + 源清单 sha256）；且 `.venv` 存在才算完成 |
| 标题 | 默认空（不显示产品名）；仅 running / failed 写进度或失败摘要；done / skipped 后 `set_title("")` |
| 重试 | 托盘「Retry uv sync」；下次启动缺标记再 spawn |

## AppData

`macOS` `~/Library/Application Support/<dataDir>/`；`Windows` `%APPDATA%/<dataDir>/`。

```
<dataDir>/
├── fastapp / cmd/ / ui/ / storage/ / tools/
├── tools/.venv/              # uv sync 产出（壳管）
├── tools/runtime/uv_sync.json
├── runtime/                  # 启前清文件、留目录
├── runtime.json              # version + sha256
├── logs/
└── .download/
```

## 更新策略

| 场景 | 行为 |
|------|------|
| 首次 / version+sha 变 | 串行下载安装：`cmd` → `fastapp` → `ui` → `tools` → `storage` |
| 未变且入口在 | 跳过下载，校验后起服务 |
| `tauri dev` | 非 storage 强制刷新；storage 只补缺失 |
| storage | only-missing，不覆盖已有数据 |

比较：`runtime.json` ↔ manifest 的 version + sha256（`needs_update`）。dev 下非 storage `force_refresh`。  
模块边界：`download` ⊥ `install` ⊥ `process` ⊥ `uv_sync`（互不调用）；`bootstrap` 只编排组件更新；`commands` 只串联 IPC。

## Manifest

有 `manifestUrl` 时同 origin 拼 `/pkg`；否则本地 `server/storage/pkg/v1/<platform>/manifest.json`。  
`modelPkgBase` → AppData `tools/.env` 的 `MODEL_PKG_BASE`（空则删键，tools 走 HF）；见 [配置](config.md)。

| 接口 | 用途 |
|------|------|
| `GET /api/file/manifest?platform=&v=1` | 清单 |
| `GET /api/file/pkg?platform=&component=&v=1` | 组件 7z |
| `GET /api/file/model?runtime=&key=&artifact=` | 模型 7z（tools，非壳下载） |

| 层 | 职责 |
|----|------|
| `download::fetch_manifest` | 远程 → 写/读 `.download/manifest.json`；无则 Err |
| `bootstrap::prepare_runtime` | 有清单则算 plan；缓存只补缺失；无清单且组件已齐则空 plan；首次 Err |

`runtime.json` 不能代替入口文件检查。
