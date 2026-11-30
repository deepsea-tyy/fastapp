# 共用：仅 paths / platform（PKG 选型）。
# 壳另载 lib/shell/*；包另载 lib/pack/*。互不 source 对方。

if [ -n "${DESKTOP_LOADED:-}" ]; then
  return 0 2>/dev/null || exit 0
fi
DESKTOP_LOADED=1

_lib_dir=$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)

# shellcheck source=core/paths.sh
source "$_lib_dir/core/paths.sh"
# shellcheck source=core/platform.sh
source "$_lib_dir/core/platform.sh"
