# 路径常量（壳/包共用：仅仓库根）。包中间目录见 lib/pack/pack-common.sh。
# 壳专用 open/target 见 lib/shell/targets.sh。

desktop_init() {
  local lib_dir
  lib_dir=$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)
  DESKTOP_ROOT="$(cd "$lib_dir/../../.." && pwd)"
  REPO_ROOT="$(cd "$DESKTOP_ROOT/.." && pwd)"

  DESKTOP_OS=$(uname -s)
  DESKTOP_ARCH=$(uname -m)

  desktop_resolve_pkg_platform || exit 1
  desktop_init_pkg_platform
}

desktop_env_truthy() {
  case "${1:-}" in
    1 | true | TRUE | yes | YES | on | ON) return 0 ;;
    *) return 1 ;;
  esac
}
