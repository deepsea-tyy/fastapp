# 壳 icons 门控（仅 shell-prep.sh 加载）。

_DESKTOP_ICON_FILE_NAMES=(
  32x32.png
  128x128.png
  128x128@2x.png
  icon.png
  icon.icns
  icon.ico
)

desktop_export_icon_paths() {
  local f icon_paths=()
  for f in "${_DESKTOP_ICON_FILE_NAMES[@]}"; do
    icon_paths+=("icons/$f")
  done
  DESKTOP_ICON_PATHS=$(IFS=,; echo "${icon_paths[*]}")
  export DESKTOP_ICON_PATHS
}

desktop_force_icons() {
  desktop_env_truthy "${DESKTOP_FORCE:-0}"
}

desktop_icons_complete() {
  local icons_dir="$DESKTOP_ROOT/src-tauri/icons"
  local f
  for f in "${_DESKTOP_ICON_FILE_NAMES[@]}"; do
    if [ ! -f "$icons_dir/$f" ]; then
      return 1
    fi
  done
  return 0
}

desktop_should_rebuild_icons() {
  local logo_abs="$1"
  local icons_dir="$DESKTOP_ROOT/src-tauri/icons"
  local icon_marker="$icons_dir/icon.png"

  if desktop_force_icons; then
    return 0
  fi
  case "${DESKTOP_SHELL_PROFILE:-build}" in
    build) return 0 ;;
  esac
  if ! desktop_icons_complete; then
    return 0
  fi
  if [ "$logo_abs" -nt "$icon_marker" ]; then
    return 0
  fi
  return 1
}
