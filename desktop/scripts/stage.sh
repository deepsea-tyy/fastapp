#!/bin/bash
# 壳准备：只同步 tauri.conf / icons / splash。不打 7z；不加载 lib/pack。
set -euo pipefail

_scripts_dir=$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)
# shellcheck source=lib/common.sh
source "$_scripts_dir/lib/common.sh"
# shellcheck source=lib/shell/targets.sh
source "$_scripts_dir/lib/shell/targets.sh"
# shellcheck source=lib/shell/gates.sh
source "$_scripts_dir/lib/shell/gates.sh"

DESKTOP_SHELL_PROFILE="${1:-${DESKTOP_SHELL_PROFILE:-build}}"
export DESKTOP_SHELL_PROFILE

desktop_init
desktop_init_shell_targets

echo "==> shell profile: $DESKTOP_SHELL_PROFILE"

echo "==> [1/1] tauri-conf"
# shellcheck source=lib/shell/tauri-conf.sh
source "$_scripts_dir/lib/shell/tauri-conf.sh"
desktop_shell_sync_conf

echo "==> shell prep ready"
