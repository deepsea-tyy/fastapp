#!/bin/bash
set -euo pipefail

_scripts_dir=$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)
_desktop_root=$(cd "$_scripts_dir/.." && pwd)

desktop_tauri_build() {
  local platform="${1:-}"
  if [ -z "$platform" ]; then
    echo "usage: pnpm tauri build <macArm|macIntel|win>" >&2
    echo "  macArm   aarch64-apple-darwin  (.app + .dmg)" >&2
    echo "  macIntel x86_64-apple-darwin  (.app + .dmg)" >&2
    echo "  win      x86_64-pc-windows-msvc (NSIS)" >&2
    exit 1
  fi

  # shellcheck source=lib/common.sh
  source "$_scripts_dir/lib/common.sh"
  # shellcheck source=lib/shell/targets.sh
  source "$_scripts_dir/lib/shell/targets.sh"

  export DESKTOP_PKG_PLATFORM="$platform"
  desktop_init
  desktop_init_shell_targets

  case "$DESKTOP_PKG_PLATFORM" in
    macArm | macIntel)
      desktop_check_rust_target "$DESKTOP_RUST_TARGET" || exit 1
      ;;
    win)
      desktop_check_win_cross_compile || exit 1
      ;;
  esac

  echo "==> clean rust target: $DESKTOP_ROOT/src-tauri/target"
  rm -rf "$DESKTOP_ROOT/src-tauri/target"

  bash "$_scripts_dir/shell-prep.sh" build

  local open_after_build=false
  desktop_open_after_build && open_after_build=true

  # DMG 打包始终走 --skip-jenkins（CI=true），避免 Finder AppleScript 在本地失败。
  # DESKTOP_OPEN_AFTER_BUILD 只控制打包完成后是否 open 安装包。
  export CI=true

  echo "==> tauri build platform=$DESKTOP_PKG_PLATFORM target=$DESKTOP_RUST_TARGET bundles=$DESKTOP_TAURI_BUNDLES"
  if $open_after_build; then
    echo "    open after build: on"
  else
    echo "    open after build: off"
  fi

  cd "$DESKTOP_ROOT"
  if $open_after_build; then
    pnpm exec tauri build --target "$DESKTOP_RUST_TARGET" --bundles "$DESKTOP_TAURI_BUNDLES"
  else
    pnpm exec tauri build --target "$DESKTOP_RUST_TARGET" --bundles "$DESKTOP_TAURI_BUNDLES" --ci
  fi

  echo "==> build done"
  echo "    bundle:  $(desktop_tauri_output_dir)"

  if $open_after_build; then
    desktop_open_bundle_artifact || true
  fi
}

desktop_tauri_dev() {
  # shellcheck source=lib/common.sh
  source "$_scripts_dir/lib/common.sh"
  # shellcheck source=lib/shell/targets.sh
  source "$_scripts_dir/lib/shell/targets.sh"
  # shellcheck source=lib/shell/lifecycle.sh
  source "$_scripts_dir/lib/shell/lifecycle.sh"
  desktop_init
  desktop_init_shell_targets

  bash "$_scripts_dir/shell-prep.sh" dev

  _desktop_dev_stopped=0
  _desktop_dev_stop() {
    if [ "$_desktop_dev_stopped" = 1 ]; then
      return 0
    fi
    _desktop_dev_stopped=1
    desktop_lifecycle_stop
  }
  # 启前 / 退出：同一 stop（清过期 + 关本壳 Hyperf）。不用 exec，保留 trap。
  _desktop_dev_stop
  trap '_desktop_dev_stop' EXIT
  trap '_desktop_dev_stop; exit 130' INT
  trap '_desktop_dev_stop; exit 143' TERM

  cd "$_desktop_root"
  pnpm exec tauri dev
}

desktop_tauri_clean() {
  # shellcheck source=lib/common.sh
  source "$_scripts_dir/lib/common.sh"
  # shellcheck source=lib/shell/lifecycle.sh
  source "$_scripts_dir/lib/shell/lifecycle.sh"
  desktop_init
  desktop_lifecycle_clean
}

case "${1:-}" in
  build)
    shift
    desktop_tauri_build "${1:-}"
    ;;
  clean)
    desktop_tauri_clean
    ;;
  dev)
    desktop_tauri_dev
    ;;
  *)
    cd "$_desktop_root" && exec pnpm exec tauri "$@"
    ;;
esac
