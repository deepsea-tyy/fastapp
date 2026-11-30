# 包 cmd：仅 ffmpeg/ffprobe/uv → DESKTOP_CMD_PREP → cmd.7z。
# 本地 desktop/cmd/<os-arch>/，无下载。不碰 swoole / storage / tools / fastapp。

desktop_cmd_fix_exec() {
  local f
  for f in "$@"; do
    [ -f "$f" ] || continue
    chmod +x "$f" || return 1
    if [ "${DESKTOP_OS:-}" = Darwin ]; then
      xattr -d com.apple.quarantine "$f" 2>/dev/null || true
    fi
  done
}

# 解析并校验本地 ffmpeg/ffprobe/uv，写入 DESKTOP_*_SRC。
desktop_cmd_resolve_bins() {
  local plat hint
  plat=$(desktop_resolve_cmd_platform) || return 1
  hint="desktop/cmd/${plat#"$DESKTOP_CMD_SRC/"}/"

  if desktop_pkg_is_windows; then
    DESKTOP_FFMPEG_SRC="$plat/ffmpeg.exe"
    DESKTOP_FFPROBE_SRC="$plat/ffprobe.exe"
    DESKTOP_UV_SRC="$plat/uv.exe"
  else
    DESKTOP_FFMPEG_SRC="$plat/ffmpeg"
    DESKTOP_FFPROBE_SRC="$plat/ffprobe"
    DESKTOP_UV_SRC="$plat/uv"
  fi

  if [ ! -f "$DESKTOP_FFMPEG_SRC" ] || [ ! -f "$DESKTOP_FFPROBE_SRC" ] || [ ! -f "$DESKTOP_UV_SRC" ]; then
    echo "cmd 本地二进制缺失（ffmpeg/ffprobe/uv），请放到 $hint" >&2
    return 1
  fi
}

desktop_prepare_cmd() {
  desktop_cmd_resolve_bins || return 1
  mkdir -p "$DESKTOP_CMD_PREP"
  rm -rf "$DESKTOP_CMD_PREP"/*

  if desktop_pkg_is_windows; then
    cp "$DESKTOP_FFMPEG_SRC" "$DESKTOP_CMD_PREP/ffmpeg.exe"
    cp "$DESKTOP_FFPROBE_SRC" "$DESKTOP_CMD_PREP/ffprobe.exe"
    cp "$DESKTOP_UV_SRC" "$DESKTOP_CMD_PREP/uv.exe"
  else
    cp "$DESKTOP_FFMPEG_SRC" "$DESKTOP_CMD_PREP/ffmpeg"
    cp "$DESKTOP_FFPROBE_SRC" "$DESKTOP_CMD_PREP/ffprobe"
    cp "$DESKTOP_UV_SRC" "$DESKTOP_CMD_PREP/uv"
    desktop_cmd_fix_exec \
      "$DESKTOP_CMD_PREP/ffmpeg" \
      "$DESKTOP_CMD_PREP/ffprobe" \
      "$DESKTOP_CMD_PREP/uv" || return 1
  fi
}
