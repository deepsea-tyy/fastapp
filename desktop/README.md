# Desktop

Tauri **空壳** + 运行时按 Manifest **下载**五组件 7z。  
命令与边界只认本文；细节见文末索引。

配置：[`src-tauri/tauri.conf.json`](src-tauri/tauri.conf.json) → [配置](docs/config.md)。  
平台：`macArm` / `macIntel` / `win`。包命令须 `pnpm run pack <component>`（必带组件，无参报错；勿用 `pnpm pack`）。

---

## 流程架构

三条链路：**壳**与**包**互不调用；运行时只消费包产物（或已部署的 `pkg/v1`）。

```mermaid
flowchart TB
  subgraph shell["A 壳 · 安装包 / 开发"]
    tauriCmd["pnpm dev | build"]
    tauriSh["tauri.sh"]
    prepSh["shell-prep.sh · lib/shell"]
    tauriBin["tauri dev / build"]
    emptyApp["空壳 .app / .dmg / NSIS"]
    tauriCmd --> tauriSh --> prepSh --> tauriBin --> emptyApp
  end

  subgraph pack["B 包 · 五组件 7z"]
    packCmd["pnpm run pack 单组件"]
    packSh["pack.sh · lib/pack + vendor"]
    one["组件内 source→prepare→artifact"]
    pack7z["pack7z crate · ⊥ src-tauri"]
    art["*.7z + manifest"]
    packCmd --> packSh --> one --> pack7z --> art
  end

  conf["tauri.conf · 只读共享<br/>productName / logo；端口仅壳"]
  conf -.-> shell
  conf -.-> pack

  art --> pkg["server/storage/pkg/v1"]
  emptyApp --> run["C 运行时 · AppData"]
  pkg --> run
  run --> ui["/#/login"]
```

```text
A 壳    产出空壳；不打 7z、不写 storage/pkg、不跑 lib/pack / pack7z
B 包    产出 pkg/v1；不跑 shell-prep、不生成 icons、不启 Tauri、不编 src-tauri
C 运行  读 Manifest → 下 7z → 安装 → 起 fastapp → 打开 UI
        tools 就绪后壳异步 uv sync（不挡登录；标题仅 sync 文案）
        细节 → docs/runtime.md
```

脚本树与谁可 source → [scripts](docs/scripts.md)。

---

## A. 壳

```bash
cd desktop && pnpm install
pnpm dev                  # stop 本壳 Hyperf → shell prep → tauri dev
pnpm build macArm         # clean target → shell prep → tauri build
pnpm clean                # stop → 清 AppData + /Applications 本壳 + src-tauri/target（含 bundle/macos），避免两份干扰
```

```text
tauri.sh
  ├── clean → lifecycle stop + wipe AppData + Applications + target
  ├── lib/shell/targets · lifecycle（仅 dev）
  └── shell-prep.sh → gates / tauri-conf / icons / splash
        └── tauri dev | build
```

本地联调需另有 `storage/pkg`（B 或人工拷贝）。进程 → [运行时](docs/runtime.md)。

---

## B. 包（7z）

```bash
pnpm run pack <component>             # 必带组件；当前主机平台，如 pnpm run pack cmd
pnpm run pack macArm cmd              # → <platform>/cmd.7z
pnpm run pack macArm fastapp          # → <platform>/fastapp.7z
pnpm run pack ui                      # → common/ui.7z（三组件共用，不带平台）
pnpm run pack storage                 # → common/storage.7z
pnpm run pack tools                   # → common/tools.7z
```

```text
pack.sh
  └── DESKTOP_PACK_COMPONENTS（pack-common 唯一清单）
        组件内闭环：source → prepare → artifact
        cmd | fastapp | ui | storage | tools
        artifact：独立 crate desktop/pack7z（⊥ src-tauri；壳 clean target 不影响）
        fastapp：phar + swoole（vendor）→ SFX；不含 ffmpeg/uv
```

落点：`pkg/v1/<platform>/{cmd,fastapp}.7z`；`pkg/v1/common/{ui,storage,tools}.7z`。  
每次只重建指定组件（需五包时依次执行五条单组件命令）；打包同步刷新 manifest：已有 7z 按文件重算签名，缺包沿用清单历史签名（保持五组件齐全），两者都无则不写。manifest `version` = `tauri.conf.json` 的 `version`（五组件同串），仅作版本标识；每组件签名 = 该组件 7z 的 `sha256`（清单检查要求非空且五组件两两不同）。客户端**只按签名是否变化**决定该组件是否更新——版本 bump 但内容未动的组件签名不变，跳过不重下 → [运行时](docs/runtime.md)。  
前置：`server/.env`、`fastapp.sqlite`、[`cmd`](docs/cmd.md)、[普惠体](../admin/public/font/alibaba-pu-hui-ti-3/README.md)。  
发布：部署 `storage/pkg/v1`（壳）与 `storage/pkg/models`（tools 模型包）；`manifestUrl` / `modelPkgBase` 见 [配置](docs/config.md)。

| conf 字段 | 空 | 有值 |
|-----------|----|------|
| `manifestUrl` | 本地 `file://` pkg manifest | `GET …/manifest` + 同 origin `/pkg` |
| `modelPkgBase` | tools 不写 `MODEL_PKG_BASE`（走 HF） | 写入 AppData `tools/.env` → `GET …/model` |

### fastapp 直跑

`-d swoole.use_shortname=Off --self <子命令>`；不要系统 php / swoole-cli / `bin/hyperf.php`。

```bash
cd desktop/build/macArm   # 或 AppData（dataDir 见 conf）
./fastapp -d swoole.use_shortname=Off --self start
./fastapp -d swoole.use_shortname=Off --self stop
curl -s http://127.0.0.1:8501/health
```

---

## 文档

| 文档 | 只写 |
|------|------|
| **本文** | 命令 + 总流程架构（唯一） |
| [scripts](docs/scripts.md) | 脚本树 / source 边界 |
| [构建](docs/build.md) | 环境变量、本机要求 |
| [配置](docs/config.md) | `tauri.conf.json` |
| [运行时](docs/runtime.md) | AppData、下载安装流程 |
| [cmd](docs/cmd.md) | `desktop/cmd` 本地二进制 |
| [打包内容](docs/contents.md) | 五组件 7z 内装什么 |
