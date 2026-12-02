# 构建

命令只认 [README](../README.md)。

## 环境变量

| 变量 | 归属 | 用途 |
|------|------|------|
| `DESKTOP_PKG_PLATFORM` | 壳 build / 包 | `macArm` / `macIntel` / `win` |
| `DESKTOP_SHELL_PROFILE` | 壳 | `dev` 可跳 icons；`build` 强制重生 |
| `DESKTOP_FORCE=1` | 壳 | 强制重生 icons |
| `DESKTOP_KEEP_PHAR` | 包 fastapp | 保留 `.work/fastapp.phar` |
| `DESKTOP_BUILD_DIR` | 包（仅 pack-common） | 覆盖 pack 中间目录 |
| `DESKTOP_OPEN_AFTER_BUILD` | 壳 build | 成功后 `open` 安装包 |

## 本机

Node + pnpm、`PHP 8.1+`；macOS 另需 Xcode CLT。壳 build 需 rustup+target；包打 7z 按需编独立 crate `desktop/pack7z`（`pack.sh` 自动 `cargo build --release`，不进 `src-tauri`）。缺工具手动装（Agent 不代装）。

## 调试

日志：`~/Library/Application Support/StoryStudio/logs/desktop.log`、`runtime/hyperf.log`。改包内容：先 README 包命令，再 `pnpm dev`。
