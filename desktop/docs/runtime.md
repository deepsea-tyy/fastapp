# 运行时

应用启动后的 **消费侧**：Manifest → 下 7z → AppData → 起服务 → UI。  
不打 7z、不写 `storage/pkg`。总架构与壳/包命令只认 [README](../README.md)。

## 边界

| 本文件 | 不在本文件 |
|--------|------------|
| `ensure_runtime` / `check_runtime` / `start_services` | 如何 `pnpm run pack` |
| 本壳 Hyperf `start` / `stop` | tools / inferkit |
| Manifest / pkg API 或本地 `file://` | 空壳安装包内容 |
| AppData、`runtime.json`、解压策略 | `storage/pkg` 如何生成 |

## 启动流程

```mermaid
flowchart TD
  splash[Splash]
  ensure["ensure_runtime"]
  plan[plan: pending items]
  loop[串行: download → install]
  check["check_runtime"]
  start["start_services"]
  nav["navigate /#/login"]

  splash --> ensure --> plan --> loop
  loop -->|"下一组件"| loop
  loop -->|"齐 / 跳过"| check --> start --> nav
```

| 层 | 职责 |
|----|------|
| Tauri 空壳 | splash → ensure → check → `process::start` → `/#/login` |
| Hyperf SFX | API + 托管 `AppData/ui/`；`GET /health` |
| admin | `VITE_APP_ROOT_BASE=/` |

`fastapp` 单文件 SFX，须 `--self`。直跑只认 [README](../README.md)。

## 进程

受管仅 Hyperf（`AppData/fastapp`）。

| API | 行为 |
|-----|------|
| `process::start` | `stop` → 清 `runtime/` 文件（留目录）→ spawn → `/health` |
| `process::stop` | graceful → pid → 本组件端口（幂等） |

脚本同语义：`lib/shell/lifecycle.sh`（仅壳；不进 pack）。

## AppData

`macOS` `~/Library/Application Support/<dataDir>/`；`Windows` `%APPDATA%/<dataDir>/`。

```
<dataDir>/
├── fastapp / cmd/ / ui/ / storage/ / tools/
├── runtime/          # 启前清文件、留目录
├── runtime.json      # version + sha256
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
模块边界：`download` ⊥ `install` ⊥ `process`；`bootstrap` 只编排。

## Manifest

有 `manifestUrl` 时同 origin 拼 `/pkg`；否则本地 `server/storage/pkg/v1/<platform>/manifest.json`。

| 接口 | 用途 |
|------|------|
| `GET /api/file/manifest?platform=&v=1` | 清单 |
| `GET /api/file/pkg?platform=&component=&v=1` | 组件 7z |

| 层 | 职责 |
|----|------|
| `download::fetch_manifest` | 远程 → 写/读 `.download/manifest.json`；无则 Err |
| `bootstrap::prepare_runtime` | 有清单则算 plan；缓存只补缺失；无清单且组件已齐则空 plan；首次 Err |

`runtime.json` 不能代替入口文件检查。
