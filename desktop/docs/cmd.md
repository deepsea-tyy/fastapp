# cmd（`desktop/cmd/` → cmd.7z）

命令见 [README](../README.md)。本文只描述本地源目录（大文件 gitignore）。

## 目录

| 目录 | 平台 |
|------|------|
| `darwin-arm64/` | macOS Apple Silicon |
| `darwin-x64/` | macOS Intel |
| `windows-x64/` | Windows x64 |

| 文件 | 用途 | 进 cmd.7z |
|------|------|-----------|
| `ffmpeg` / `ffprobe`（Win：`.exe`） | 音视频 | 是 |
| `uv` / `uv.exe` | tools 推理环境 | 是 |
| `swoole-cli-v*`（Win：`swoole-v*`） | 打 fastapp SFX | 否（仅构建期） |

全部本地放置，**无下载**。

```text
desktop/cmd/<os-arch>/
├── ffmpeg, ffprobe, uv ── pack cmd → cmd.7z → AppData/cmd/
└── swoole-* ── pack fastapp → SFX（不进 cmd.7z）
```
