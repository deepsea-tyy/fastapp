# 运行时

应用启动后的 **消费侧**：Manifest → 下 7z → AppData → 起服务 → UI。  
不打 7z、不写 `storage/pkg`。总架构与壳/包命令只认 [README](../README.md)。

## 边界

| 本文件 | 不在本文件 |
|--------|------------|
| `ensure_runtime` / `check_runtime` / `start_services` | 包命令与参数（见 README） |
| 本壳 Hyperf `start` / `stop`；异步 `uv_sync`（退出杀子进程） | tools/inferkit 起停；Python 启停走 `uv run` |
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
  loop -->|"齐 / 失败沿用本地"| uvSpawn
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

受管仅 Hyperf（`AppData/fastapp`）。**不管** tools / inferkit / blender 起停；关桌面不联动停 scheduler / worker（`tools/main.py stop` 或 idle 释放才停，见 `tools/service_ctl`）。

| API | 行为 |
|-----|------|
| `process::start` | `stop` → 清 `runtime/` 文件（留目录）→ spawn → `/health` |
| `process::stop` | graceful → pid → 本组件端口（幂等） |

脚本同语义：`lib/shell/lifecycle.sh`（仅壳；不进 pack）。本地两份干扰 → README `pnpm clean`（stop + 清 AppData / Applications / target）。

## uv sync（壳独占、异步）

`ensure_runtime` 末尾 `uv_sync::spawn_if_needed`：**fire-and-forget**，不 await，不挡 check / start / 登录；失败不回滚已起服务。  
Python（inferkit / blender / service_ctl）**不显式** `uv sync`、不读完成标记；启停走 `uv run` + `cmd_bin("uv")` 复用壳的 `.venv`（开发侧见 [`tools/README.md`](../../tools/README.md) 手工 `cp + uv sync`）。

| 项 | 约定 |
|----|------|
| 触发 | tools 已装且标记缺失/不匹配；已完成则跳过 |
| 清单 | macOS → `pyproject.mlx.toml`；Windows → `pyproject.cuda.toml` → 写成 `tools/pyproject.toml` |
| 二进制 | `AppData/cmd/uv`（与 ffmpeg 同布局） |
| 标记 | `tools/runtime/uv_sync.json`（`profile` + 源清单 sha256）；且 `.venv` 存在才算完成 |
| 标题 | 默认空（不显示产品名）；仅 running / failed 写进度或失败摘要；done / skipped 后 `set_title("")` |
| 重试 | 托盘「Retry uv sync」；下次启动缺标记再 spawn |
| 退出 | `Exit` / `ctrlc` / 托盘 Quit 先杀 `uv sync` 子进程再停 Hyperf，避免孤儿写 `tools/` |

## AppData

`macOS` `~/Library/Application Support/<dataDir>/`；`Windows` `%APPDATA%/<dataDir>/`。

```
<dataDir>/
├── fastapp / cmd/ / ui/ / storage/ / tools/
├── tools/.venv/              # uv sync 产出（壳管）
├── tools/runtime/uv_sync.json
├── runtime/                  # 启前清文件、留目录
├── runtime.json              # 顶层 version + 每组件 version/sha256
├── logs/
└── .download/
```

## 更新策略

| 场景 | 行为 |
|------|------|
| 组件入口缺失 | 必进 plan（补装） |
| manifest 签名校验失败（某组件 sha256 空 / 签名重复） | 整份 manifest 拒绝 |
| 远程 manifest 且组件签名（sha256）与本地不等 | 进 plan（重装） |
| 签名相等且入口在 | 跳过（不比 version） |
| 仅缓存 manifest（缺网） | **只补缺失**；不比签名 |
| `tauri dev` | 非 storage 强制刷新；storage 仍走上面规则 |
| storage 解压 | only-missing，不覆盖已有用户数据 |
| 更新失败但本地入口在 | 跳过该组件、沿用本地版本，继续后续组件与启动 |
| 首次安装失败（本地入口缺） | 中止 `ensure_runtime`，splash 显示失败、不启服务 |

失败跳过只判入口空/非空：dir 组件 staging + 备份、失败留旧目录；storage only-missing；下载阶段失败不碰已装文件。跳过时不写 `runtime.json`（不把新签名记成已装），下次启动仍按签名重试。

顺序：`cmd` → `fastapp` → `ui` → `tools` → `storage`。  
模块边界：`download` ⊥ `install` ⊥ `process` ⊥ `uv_sync`；`bootstrap` 只编排；`commands` 只串联 IPC 并按入口空/非空判定失败能否跳过。  
`runtime.json` 不能代替入口文件检查。

### 签名比较（`needs_update`）

**不是 semver**，不做大小比较；按组件签名（7z 的 sha256）做 **字符串全等**，不看 `version`：

```text
跳过  ⟺  local.sha256 == spec.sha256
否则  →  更新
```

version 只作 manifest 标识，不参与更新判断——版本 bump 常只改动部分组件，未改动的组件签名不变即跳过，不跟着重下。

| 变更 | 是否更新 |
|------|----------|
| 组件 7z 内容变（sha 变） | 是 |
| 仅 version bump、5 个组件 sha 都不变 | 否（全部跳过） |
| 部分组件 sha 变、其余不变 | 仅变了的组件更新 |
| 降级 / 同 version 换包（sha 变） | 是（只认 sha 不等） |

签名校验：`parse_manifest` 要求五组件 `sha256` 非空且两两不同，否则拒绝整份 manifest（避免按签名判重时互相误判）。  
版本来源：pack 写 manifest 时读 `src-tauri/tauri.conf.json` 的 `version`，根字段与五组件共用同一字符串。要推客户端更新：改对应组件内容使其 sha 变化后重新 `pnpm run pack <component>`（cmd/fastapp 可显式带平台）并部署 `pkg/v1`；单 bump `version` 不会触发任何组件重下。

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
| `download::needs_update` | 每组件按签名（sha256）**字符串相等**决定是否跳过；不看 version，非 semver |
| `download::verify_component_signatures` | 清单签名校验：五组件 sha256 非空且两两不同，否则拒绝 manifest |
| `bootstrap::prepare_runtime` | 有清单则算 plan；缓存只补缺失；无清单且组件已齐则空 plan；首次 Err |
