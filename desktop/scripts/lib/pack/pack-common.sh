# 包共用：路径 / 组件清单 / pkg / pack7z / 7z / 拷贝。壳不加载本文件。

DESKTOP_PKG_SCHEMA=1

# 组件唯一清单（增删组件只改这里 + prepare/artifact 分派）
DESKTOP_PACK_COMPONENTS=(cmd fastapp ui storage tools)

# 包专用路径（⊥ 壳；不进 lib/core/paths.sh）
desktop_init_pack_paths() {
  local lib_dir
  lib_dir=$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)

  DESKTOP_CMD_SRC="$DESKTOP_ROOT/cmd"
  DESKTOP_ADMIN_DIST="$REPO_ROOT/admin/dist"
  DESKTOP_SERVER_SRC="$REPO_ROOT/server"
  DESKTOP_PACK_SFX="$lib_dir/../vendor/pack-sfx.php"

  DESKTOP_BUILD_DIR="${DESKTOP_BUILD_DIR:-$DESKTOP_ROOT/build/$DESKTOP_PKG_PLATFORM}"
  DESKTOP_WORK_DIR="$DESKTOP_BUILD_DIR/.work"
  DESKTOP_PHAR="$DESKTOP_WORK_DIR/fastapp.phar"
  DESKTOP_PHAR_SRC="$DESKTOP_WORK_DIR/server-phar-src"
  DESKTOP_UI_DIR="$DESKTOP_BUILD_DIR/ui"
  DESKTOP_CMD_PREP="$DESKTOP_BUILD_DIR/cmd"
  DESKTOP_STORAGE_PREP="$DESKTOP_BUILD_DIR/storage"
  DESKTOP_TOOLS_PREP="$DESKTOP_BUILD_DIR/tools"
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

desktop_pack_is_component() {
  local c
  for c in "${DESKTOP_PACK_COMPONENTS[@]}"; do
    if [ "$1" = "$c" ]; then
      return 0
    fi
  done
  return 1
}

desktop_pkg_root() {
  echo "$DESKTOP_SERVER_SRC/storage/pkg/v${DESKTOP_PKG_SCHEMA}"
}

desktop_pkg_platform_dir() {
  echo "$(desktop_pkg_root)/$DESKTOP_PKG_PLATFORM"
}

desktop_pkg_common_dir() {
  echo "$(desktop_pkg_root)/common"
}

# pack 工具：独立 crate desktop/pack7z（⊥ src-tauri 壳；壳 clean target 不影响）。
desktop_pack7z_dir() {
  echo "$DESKTOP_ROOT/pack7z"
}

desktop_pack7z_bin() {
  echo "$(desktop_pack7z_dir)/target/release/pack7z"
}

desktop_ensure_pack7z() {
  local bin dir
  bin=$(desktop_pack7z_bin)
  if [ -x "$bin" ]; then
    return 0
  fi
  dir=$(desktop_pack7z_dir)
  echo "==> build pack7z (pack tool; $dir)" >&2
  (cd "$dir" && cargo build --release) || return 1
  [ -x "$bin" ] || {
    echo "pack7z 构建失败: $bin" >&2
    return 1
  }
}

desktop_sfx_target() {
  if desktop_pkg_is_windows; then
    echo "$DESKTOP_BUILD_DIR/fastapp.exe"
  else
    echo "$DESKTOP_BUILD_DIR/fastapp"
  fi
}

desktop_sha256_file() {
  local file="$1"
  if command -v shasum >/dev/null 2>&1; then
    shasum -a 256 "$file" | awk '{print $1}'
  elif command -v sha256sum >/dev/null 2>&1; then
    sha256sum "$file" | awk '{print $1}'
  else
    echo "需要 shasum 或 sha256sum" >&2
    return 1
  fi
}

desktop_file_size() {
  wc -c <"$1" | tr -d '[:space:]'
}

desktop_list_archive_root() {
  echo "    root:"
  # shellcheck disable=SC2012
  ls -1AF "$1" | sed 's/^/      /'
}

# 归档根 = 目录内容；打完列出根文件/目录
desktop_7z_dir_contents() {
  local src_dir="$1"
  local archive="$2"
  local pack7z abs_src abs_archive
  pack7z=$(desktop_pack7z_bin)
  desktop_ensure_pack7z || return 1

  rm -f "$archive"
  mkdir -p "$(dirname "$archive")"
  abs_src=$(cd "$src_dir" && pwd)
  abs_archive=$(cd "$(dirname "$archive")" && pwd)/$(basename "$archive")
  "$pack7z" "$abs_src" "$abs_archive" || return 1
  desktop_list_archive_root "$abs_src"
}

# 全局 exclude：docs/、databases/（复数）。额外 exclude 由调用方传入。
desktop_rsync_tree() {
  local src="$1"
  local dest="$2"
  shift 2
  local -a args=(-a
    --exclude 'docs/'
    --exclude 'databases/'
    --exclude '.DS_Store'
  )
  local x
  for x in "$@"; do
    args+=(--exclude "$x")
  done
  mkdir -p "$dest"
  rsync "${args[@]}" "$src/" "$dest/"
}

# 拷贝根目录文件（含点文件）。跳过 .DS_Store；其余 basename 用 case 模式跳过（可选）
# --hidden-keep <name>：隐藏文件仅保留该 basename（不传则保留全部隐藏文件）
# usage: desktop_copy_root_files <src> <dest> [--hidden-keep <name>] [skip_glob ...]
desktop_copy_root_files() {
  local src="$1"
  local dest="$2"
  shift 2
  local hidden_keep=""
  case "${1:-}" in
    --hidden-keep)
      hidden_keep="${2:-}"
      shift 2
      ;;
  esac
  local f base skip
  mkdir -p "$dest"
  for f in "$src"/* "$src"/.[!.]* "$src"/..?*; do
    [ -e "$f" ] || continue
    [ -f "$f" ] || continue
    base=$(basename "$f")
    if [ "$base" = .DS_Store ]; then
      continue
    fi
    if [ -n "$hidden_keep" ]; then
      case "$base" in
        .*)
          case "$base" in
            "$hidden_keep") ;;
            *) continue ;;
          esac
          ;;
      esac
    fi
    skip=false
    for pat in "$@"; do
      # shellcheck disable=SC2254
      case "$base" in
        $pat) skip=true; break ;;
      esac
    done
    if $skip; then
      continue
    fi
    cp "$f" "$dest/"
  done
}
