# 包 fastapp：phar + swoole → 单文件 SFX。不含 ffmpeg/uv（属 cmd）。不加载 lib/shell。

_fastapp_lib_dir=$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)
# shellcheck source=../vendor/swoole-cli.sh
source "$_fastapp_lib_dir/../vendor/swoole-cli.sh"
# shellcheck source=phar.sh
source "$_fastapp_lib_dir/phar.sh"

desktop_build_sfx() {
  local swoole_cli bundle sfx_target

  echo "==> build phar"
  desktop_build_phar || return 1

  desktop_ensure_swoole_cli || return 1
  swoole_cli=$DESKTOP_SWOOLE_CLI
  bundle=$DESKTOP_SWOOLE_BUNDLE

  if [ ! -f "$DESKTOP_PACK_SFX" ]; then
    echo "pack-sfx.php 不存在: $DESKTOP_PACK_SFX" >&2
    return 1
  fi

  sfx_target=$(desktop_sfx_target)
  rm -f "$sfx_target"

  echo "==> pack SFX ($swoole_cli)"
  "$swoole_cli" "$DESKTOP_PACK_SFX" "$DESKTOP_PHAR" "$sfx_target"

  if desktop_pkg_is_windows; then
    local runtime_dir="$bundle/bin"
    if [ -d "$runtime_dir" ]; then
      echo "==> copy Windows runtime libs"
      local f base
      for f in "$runtime_dir"/*; do
        base=$(basename "$f")
        if [ "$base" = "swoole-cli.exe" ]; then
          continue
        fi
        cp -a "$f" "$DESKTOP_BUILD_DIR/"
      done
    fi
  fi

  if ! desktop_env_truthy "${DESKTOP_KEEP_PHAR:-0}"; then
    rm -f "$DESKTOP_PHAR"
  fi

  echo "==> SFX ready: $sfx_target"
}

desktop_prepare_fastapp() {
  echo "    build SFX (phar + fastapp)"
  desktop_build_sfx || return 1

  local sfx_target
  sfx_target=$(desktop_sfx_target)
  if [ ! -f "$sfx_target" ]; then
    echo "fastapp 不存在: $sfx_target" >&2
    return 1
  fi
}
