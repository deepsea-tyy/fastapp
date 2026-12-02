# scripts

命令与总架构只认 [README](../README.md)。本文只列树与 source 边界。

```text
scripts/
  tauri.sh shell-prep.sh   A 壳
  pack.sh                  B 包
  lib/common.sh
  lib/core/                共用：paths（仅 ROOT）/ PKG 平台
  lib/shell/               仅壳：targets / gates / tauri-conf / lifecycle / ports
  lib/pack/                仅包：路径 + 组件清单在 pack-common.sh；cmd ⊥ fastapp ⊥ ui…
  lib/vendor/              仅包 fastapp：swoole-cli.sh + pack-sfx.php
pack7z/                    B 包专用 crate（打 7z；⊥ src-tauri）
src-tauri/                 A 壳
```

```mermaid
flowchart LR
  common["lib/common + core"]
  shell["lib/shell"]
  pack["lib/pack + vendor"]
  pack7z["pack7z crate"]
  tauri["tauri.sh / shell-prep.sh"] --> common
  tauri --> shell
  packSh["pack.sh"] --> common
  packSh --> pack
  pack --> pack7z
  shell -.-x pack
  pack -.-x shell
  shell -.-x pack7z
```

| 入口 | 可 source / 调用 | 禁止 |
|------|------------------|------|
| 壳 | `common` + `lib/shell/*` | `lib/pack`、`lib/vendor`、`pack7z/` |
| 包 | `common` + `lib/pack/*` + `lib/vendor/*` + `pack7z/` | `lib/shell`、`shell-prep.sh`、`src-tauri` cargo |

| 谁写 | 路径 |
|------|------|
| 包 | `build/<platform>/`、`server/storage/pkg/v1/`、`pack7z/target/release/pack7z` |
| 壳 | `src-tauri/icons/`、splash、conf 派生、`src-tauri/target/.../bundle/` |
| 壳 clean | 删 AppData（`dataDir`）；macOS 另删 `/Applications` / `~/Applications` 本壳 `.app`；全平台另删 `src-tauri/target`（含 `bundle/macos/<productName>.app`） |
