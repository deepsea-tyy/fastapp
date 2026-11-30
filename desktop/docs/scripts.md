# scripts

命令与总架构只认 [README](../README.md)。本文只列树与 source 边界。

```text
scripts/
  tauri.sh stage.sh     A 壳
  pack.sh               B 包
  lib/common.sh
  lib/core/             共用：paths / PKG 平台
  lib/shell/            仅壳：targets / gates / tauri-conf / lifecycle / ports
  lib/pack/             仅包：组件清单在 pack-common.sh；cmd ⊥ fastapp ⊥ ui…
  lib/vendor/           仅包 fastapp：swoole-cli.sh + pack-sfx.php
```

```mermaid
flowchart LR
  common["lib/common + core"]
  shell["lib/shell"]
  pack["lib/pack + vendor"]
  tauri["tauri.sh / stage.sh"] --> common
  tauri --> shell
  packSh["pack.sh"] --> common
  packSh --> pack
  shell -.-x pack
  pack -.-x shell
```

| 入口 | 可 source | 禁止 |
|------|-----------|------|
| 壳 | `common` + `lib/shell/*` | `lib/pack`、`lib/vendor` |
| 包 | `common` + `lib/pack/*` + `lib/vendor/*` | `lib/shell`、`stage.sh`、`tauri` |

| 谁写 | 路径 |
|------|------|
| 包 | `build/<platform>/`、`server/storage/pkg/v1/`、`target/release/pack7z` |
| 壳 | `src-tauri/icons/`、splash、conf 派生、`target/.../bundle/` |
