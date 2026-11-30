# 平台：仅 DESKTOP_PKG_*（壳/包共用选型）。Rust target 见 lib/shell/targets.sh。

desktop_validate_pkg_platform() {
  case "${1:-}" in
    macArm | macIntel | win) return 0 ;;
    *)
      echo "未知平台: ${1:-<empty>}（可选: macArm | macIntel | win）" >&2
      return 1
      ;;
  esac
}

desktop_infer_pkg_platform_from_host() {
  case "$DESKTOP_OS" in
    Darwin)
      case "$DESKTOP_ARCH" in
        arm64 | aarch64) echo macArm ;;
        x86_64) echo macIntel ;;
        *)
          echo "不支持的 macOS 架构: $DESKTOP_ARCH" >&2
          return 1
          ;;
      esac
      ;;
    MINGW* | MSYS* | CYGWIN* | Windows*)
      echo win
      ;;
    *)
      echo "不支持的主机系统: $DESKTOP_OS（请设置 DESKTOP_PKG_PLATFORM）" >&2
      return 1
      ;;
  esac
}

desktop_resolve_pkg_platform() {
  if [ -n "${DESKTOP_PKG_PLATFORM:-}" ]; then
    desktop_validate_pkg_platform "$DESKTOP_PKG_PLATFORM"
    return $?
  fi

  local inferred
  inferred=$(desktop_infer_pkg_platform_from_host) || return 1
  DESKTOP_PKG_PLATFORM=$inferred
  export DESKTOP_PKG_PLATFORM
}

desktop_init_pkg_platform() {
  desktop_validate_pkg_platform "$DESKTOP_PKG_PLATFORM" || exit 1
  case "$DESKTOP_PKG_PLATFORM" in
    macArm)
      DESKTOP_PKG_OS=Darwin
      DESKTOP_PKG_ARCH=arm64
      ;;
    macIntel)
      DESKTOP_PKG_OS=Darwin
      DESKTOP_PKG_ARCH=x86_64
      ;;
    win)
      DESKTOP_PKG_OS=Windows
      DESKTOP_PKG_ARCH=x86_64
      ;;
  esac
}

desktop_pkg_is_windows() {
  case "$DESKTOP_PKG_OS" in
    MINGW* | MSYS* | CYGWIN* | Windows*) return 0 ;;
    *) return 1 ;;
  esac
}

desktop_resolve_cmd_platform() {
  case "${DESKTOP_PKG_PLATFORM:-}" in
    macArm) echo "$DESKTOP_CMD_SRC/darwin-arm64" ;;
    macIntel) echo "$DESKTOP_CMD_SRC/darwin-x64" ;;
    win) echo "$DESKTOP_CMD_SRC/windows-x64" ;;
    *)
      echo "未知 DESKTOP_PKG_PLATFORM，无法解析 cmd 目录" >&2
      return 1
      ;;
  esac
}
