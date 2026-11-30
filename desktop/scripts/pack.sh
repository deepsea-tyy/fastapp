#!/bin/bash
# 包：五组件 → 7z + manifest。只加载 lib/pack + vendor；禁止 lib/shell。
# usage: pnpm run pack [macArm|macIntel|win] [all|cmd|fastapp|ui|storage|tools]
set -euo pipefail

_scripts_dir=$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)
# shellcheck source=lib/common.sh
source "$_scripts_dir/lib/common.sh"

_arg1="${1:-}"
_arg2="${2:-}"
_platform=""
_component="all"

case "$_arg1" in
  '')
    ;;
  all | cmd | fastapp | ui | storage | tools)
    _component="$_arg1"
    ;;
  macArm | macIntel | win)
    _platform="$_arg1"
    _component="${_arg2:-all}"
    ;;
  *)
    echo "usage: pnpm run pack [macArm|macIntel|win] [all|cmd|fastapp|ui|storage|tools]" >&2
    exit 1
    ;;
esac

if [ -n "$_platform" ]; then
  export DESKTOP_PKG_PLATFORM="$_platform"
fi

desktop_init

# shellcheck source=lib/pack/pack-common.sh
source "$_scripts_dir/lib/pack/pack-common.sh"
# shellcheck source=lib/pack/pack-artifacts.sh
source "$_scripts_dir/lib/pack/pack-artifacts.sh"

if [ "$_component" != all ] && ! desktop_pack_is_component "$_component"; then
  echo "未知组件: $_component" >&2
  exit 1
fi

# 懒加载：每个组件只在这里 source 一次
desktop_pack_source() {
  case "$1" in
    cmd)
      # shellcheck source=lib/pack/cmd.sh
      source "$_scripts_dir/lib/pack/cmd.sh"
      ;;
    storage)
      # shellcheck source=lib/pack/storage.sh
      source "$_scripts_dir/lib/pack/storage.sh"
      ;;
    tools)
      # shellcheck source=lib/pack/tools.sh
      source "$_scripts_dir/lib/pack/tools.sh"
      ;;
    fastapp)
      # shellcheck source=lib/pack/fastapp.sh
      source "$_scripts_dir/lib/pack/fastapp.sh"
      ;;
    ui)
      # shellcheck source=lib/pack/fonts.sh
      source "$_scripts_dir/lib/pack/fonts.sh"
      # shellcheck source=lib/pack/ui.sh
      source "$_scripts_dir/lib/pack/ui.sh"
      ;;
    *)
      echo "未知组件: $1" >&2
      return 1
      ;;
  esac
}

desktop_pack_prepare() {
  case "$1" in
    cmd) desktop_prepare_cmd ;;
    storage) desktop_prepare_storage ;;
    tools) desktop_prepare_tools ;;
    fastapp) desktop_prepare_fastapp ;;
    ui) desktop_prepare_ui ;;
    *)
      echo "未知组件: $1" >&2
      return 1
      ;;
  esac
}

desktop_pack_artifact() {
  case "$1" in
    cmd) desktop_pack_cmd_7z ;;
    fastapp) desktop_pack_fastapp_7z ;;
    ui) desktop_pack_ui_7z ;;
    storage) desktop_pack_storage_7z ;;
    tools) desktop_pack_tools_7z ;;
    *)
      echo "未知组件: $1" >&2
      return 1
      ;;
  esac
}

desktop_pack_each() {
  local c
  if [ "$_component" = all ]; then
    for c in "${DESKTOP_PACK_COMPONENTS[@]}"; do
      "$1" "$c" || return 1
    done
  else
    "$1" "$_component" || return 1
  fi
}

echo "==> pack platform=$DESKTOP_PKG_PLATFORM component=$_component"
echo "    out: $(desktop_pkg_root)"

mkdir -p "$(desktop_pkg_platform_dir)" "$(desktop_pkg_common_dir)" "$DESKTOP_WORK_DIR"

desktop_pack_each desktop_pack_source || exit 1
desktop_pack_each desktop_pack_prepare || exit 1
desktop_pack_each desktop_pack_artifact || exit 1

if [ "$_component" = all ] || desktop_artifacts_ready; then
  desktop_write_manifest || exit 1
else
  echo "    skip manifest（五包未齐；补齐后执行 pnpm run pack $DESKTOP_PKG_PLATFORM 或再 pack 缺包）" >&2
fi

echo "==> pack done -> $(desktop_pkg_root)"
