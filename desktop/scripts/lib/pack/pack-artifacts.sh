# 包产物：已 prepare 目录 → 7z + manifest。不做 prepare / 白名单。

desktop_pack_cmd_7z() {
  local archive src
  archive="$(desktop_pkg_platform_dir)/cmd.7z"
  src="$DESKTOP_CMD_PREP"

  if desktop_pkg_is_windows; then
    if [ ! -f "$src/ffmpeg.exe" ] || [ ! -f "$src/ffprobe.exe" ] || [ ! -f "$src/uv.exe" ]; then
      echo "cmd 未就绪: $src 需要 ffmpeg.exe ffprobe.exe uv.exe（先 prepare cmd）" >&2
      return 1
    fi
  else
    if [ ! -f "$src/ffmpeg" ] || [ ! -f "$src/ffprobe" ] || [ ! -f "$src/uv" ]; then
      echo "cmd 未就绪: $src 需要 ffmpeg ffprobe uv（先 prepare cmd）" >&2
      return 1
    fi
  fi

  desktop_7z_dir_contents "$src" "$archive" || return 1
  echo "    packed $(basename "$archive") -> $archive"
}

desktop_pack_fastapp_7z() {
  local sfx archive tmp f base
  sfx=$(desktop_sfx_target)
  archive="$(desktop_pkg_platform_dir)/fastapp.7z"
  tmp="$DESKTOP_WORK_DIR/fastapp-7z"

  if [ ! -f "$sfx" ]; then
    echo "fastapp 不存在: $sfx" >&2
    return 1
  fi

  rm -rf "$tmp"
  mkdir -p "$tmp"
  cp "$sfx" "$tmp/"

  if desktop_pkg_is_windows; then
    local dlls=()
    while IFS= read -r -d '' f; do
      dlls+=("$f")
    done < <(find "$DESKTOP_BUILD_DIR" -maxdepth 1 \( -name '*.dll' -o -name '*.pdb' \) -print0 2>/dev/null)
    for f in "${dlls[@]+"${dlls[@]}"}"; do
      base=$(basename "$f")
      cp "$f" "$tmp/$base"
    done
  fi

  desktop_7z_dir_contents "$tmp" "$archive" || return 1
  rm -rf "$tmp"
  echo "    packed $(basename "$archive") -> $archive"
}

desktop_pack_ui_7z() {
  local archive
  archive="$(desktop_pkg_common_dir)/ui.7z"
  if [ ! -f "$DESKTOP_UI_DIR/index.html" ]; then
    echo "ui 未就绪: $DESKTOP_UI_DIR/index.html" >&2
    return 1
  fi
  desktop_7z_dir_contents "$DESKTOP_UI_DIR" "$archive" || return 1
  echo "    packed $(basename "$archive") -> $archive"
}

desktop_pack_storage_7z() {
  local archive
  archive="$(desktop_pkg_common_dir)/storage.7z"
  if [ ! -f "$DESKTOP_STORAGE_PREP/fastapp.sqlite" ]; then
    echo "storage 未就绪: $DESKTOP_STORAGE_PREP/fastapp.sqlite" >&2
    return 1
  fi
  desktop_7z_dir_contents "$DESKTOP_STORAGE_PREP" "$archive" || return 1
  echo "    packed $(basename "$archive") -> $archive"
}

desktop_pack_tools_7z() {
  local archive
  archive="$(desktop_pkg_common_dir)/tools.7z"
  if [ ! -d "$DESKTOP_TOOLS_PREP" ] || [ -z "$(ls -A "$DESKTOP_TOOLS_PREP" 2>/dev/null)" ]; then
    echo "tools 未就绪: $DESKTOP_TOOLS_PREP" >&2
    return 1
  fi
  desktop_7z_dir_contents "$DESKTOP_TOOLS_PREP" "$archive" || return 1
  echo "    packed $(basename "$archive") -> $archive"
}

desktop_pack_archive_path() {
  case "$1" in
    cmd | fastapp) echo "$(desktop_pkg_platform_dir)/$1.7z" ;;
    ui | storage | tools) echo "$(desktop_pkg_common_dir)/$1.7z" ;;
    *)
      echo "未知组件: $1" >&2
      return 1
      ;;
  esac
}

# 缺包时从已有 manifest 沿用该组件签名（保持五组件齐全）。
desktop_manifest_entry() {
  local manifest="$1" component="$2"
  [ -f "$manifest" ] || return 0
  node -e '
const fs = require("fs");
const [file, name] = process.argv.slice(1);
let out = "";
try {
  const c = JSON.parse(fs.readFileSync(file, "utf8")).components[name];
  if (c && c.sha256 && c.size != null) out = c.sha256 + " " + c.size;
} catch (e) {}
process.stdout.write(out);
' "$manifest" "$component"
}

desktop_write_manifest() {
  local version platform plat manifest c path sha size entry
  local -a body=()

  version=$(node -e "const fs=require('fs');const p=process.argv[1];console.log(JSON.parse(fs.readFileSync(p,'utf8')).version)" \
    "$DESKTOP_ROOT/src-tauri/tauri.conf.json")
  platform="$DESKTOP_PKG_PLATFORM"
  plat=$(desktop_pkg_platform_dir)
  manifest="$plat/manifest.json"

  for c in "${DESKTOP_PACK_COMPONENTS[@]}"; do
    path=$(desktop_pack_archive_path "$c") || return 1
    if [ -f "$path" ]; then
      sha=$(desktop_sha256_file "$path") || return 1
      size=$(desktop_file_size "$path") || return 1
    else
      entry=$(desktop_manifest_entry "$manifest" "$c")
      if [ -z "$entry" ]; then
        echo "    skip manifest（$c 缺包且无历史签名）" >&2
        return 0
      fi
      sha="${entry%% *}"
      size="${entry##* }"
    fi
    body+=("    \"$c\": { \"version\": \"${version}\", \"sha256\": \"${sha}\", \"size\": ${size} }")
  done

  mkdir -p "$plat"
  {
    echo "{"
    echo "  \"schema\": ${DESKTOP_PKG_SCHEMA},"
    echo "  \"version\": \"${version}\","
    echo "  \"platform\": \"${platform}\","
    echo "  \"components\": {"
    local i
    for i in "${!body[@]}"; do
      if [ "$i" -lt $((${#body[@]} - 1)) ]; then
        echo "${body[$i]},"
      else
        echo "${body[$i]}"
      fi
    done
    echo "  }"
    echo "}"
  } >"$manifest"
  echo "    wrote manifest.json (version=$version platform=$platform schema=$DESKTOP_PKG_SCHEMA)"
}
