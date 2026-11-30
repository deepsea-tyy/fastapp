# 路径常量（壳/包共用）。壳专用 open/target 见 lib/shell/targets.sh。

desktop_init() {
  local lib_dir
  lib_dir=$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)
  DESKTOP_ROOT="$(cd "$lib_dir/../../.." && pwd)"
  REPO_ROOT="$(cd "$DESKTOP_ROOT/.." && pwd)"

  DESKTOP_CMD_SRC="$DESKTOP_ROOT/cmd"
  DESKTOP_ADMIN_DIST="$REPO_ROOT/admin/dist"
  DESKTOP_SERVER_SRC="$REPO_ROOT/server"
  DESKTOP_PACK_SFX="$lib_dir/../vendor/pack-sfx.php"

  DESKTOP_OS=$(uname -s)
  DESKTOP_ARCH=$(uname -m)

  desktop_resolve_pkg_platform || exit 1
  desktop_init_pkg_platform

  DESKTOP_BUILD_DIR="${DESKTOP_BUILD_DIR:-$DESKTOP_ROOT/build/$DESKTOP_PKG_PLATFORM}"

  DESKTOP_WORK_DIR="$DESKTOP_BUILD_DIR/.work"
  DESKTOP_PHAR="$DESKTOP_WORK_DIR/fastapp.phar"
  DESKTOP_PHAR_SRC="$DESKTOP_WORK_DIR/server-phar-src"
  DESKTOP_UI_DIR="$DESKTOP_BUILD_DIR/ui"
  DESKTOP_CMD_PREP="$DESKTOP_BUILD_DIR/cmd"
  DESKTOP_STORAGE_PREP="$DESKTOP_BUILD_DIR/storage"
  DESKTOP_TOOLS_PREP="$DESKTOP_BUILD_DIR/tools"
}

desktop_env_truthy() {
  case "${1:-}" in
    1 | true | TRUE | yes | YES | on | ON) return 0 ;;
    *) return 1 ;;
  esac
}
