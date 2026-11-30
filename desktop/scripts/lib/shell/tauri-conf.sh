# 壳：同步 tauri.conf / icons / splash。不改 appPort/appWsPort；不加载 lib/pack。

desktop_sync_tauri_conf() {
  local shell_lib_dir

  echo "==> sync tauri.conf.json" >&2

  desktop_export_icon_paths
  shell_lib_dir=$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)
  export DESKTOP_ROOT DESKTOP_PKG_PLATFORM DESKTOP_TAURI_BUNDLES DESKTOP_ICON_PATHS
  node "$shell_lib_dir/sync-tauri-conf.mjs"
}

desktop_sync_icons() {
  local logo_rel="$1"
  local logo_abs="$DESKTOP_ROOT/$logo_rel"

  if ! desktop_should_rebuild_icons "$logo_abs"; then
    echo "==> skip icons (profile=dev; unchanged)"
    return 0
  fi

  local icons_dir="$DESKTOP_ROOT/src-tauri/icons"

  echo "==> generate icons from $logo_abs"
  rm -rf "$icons_dir"
  (cd "$DESKTOP_ROOT" && pnpm exec tauri icon "$logo_abs")

  rm -rf "$icons_dir/android" "$icons_dir/ios"
  rm -f "$icons_dir/64x64.png" "$icons_dir/StoreLogo.png"
  rm -f "$icons_dir"/Square*.png
}

desktop_shell_sync_conf() {
  local logo_rel

  logo_rel=$(desktop_sync_tauri_conf) || return 1
  desktop_sync_icons "$logo_rel"

  echo "==> tauri.conf sync done"
}
