# swoole-cli：仅构建期打 fastapp SFX。本地 desktop/cmd/<os-arch>/swoole*，无下载，不进 cmd.7z。

desktop_ensure_swoole_cli() {
  local plat pattern matches=() match bundle cli hint

  plat=$(desktop_resolve_cmd_platform) || return 1
  if desktop_pkg_is_windows; then
    pattern="$plat/swoole-v*"
    hint="desktop/cmd/${plat#"$DESKTOP_CMD_SRC/"}/swoole-v*/"
  else
    pattern="$plat/swoole-cli-v*"
    hint="desktop/cmd/${plat#"$DESKTOP_CMD_SRC/"}/swoole-cli-v*/"
  fi

  shopt -s nullglob
  for match in $pattern; do
    [ -d "$match" ] && matches+=("$match")
  done
  shopt -u nullglob

  if [ "${#matches[@]}" -eq 0 ]; then
    echo "未找到 swoole 预编译包，请放置到 $hint" >&2
    return 1
  fi
  if [ "${#matches[@]}" -gt 1 ]; then
    echo "警告: 多个 swoole 目录匹配，使用 ${matches[0]}" >&2
  fi
  bundle="${matches[0]}"

  if desktop_pkg_is_windows; then
    cli="$bundle/bin/swoole-cli.exe"
  else
    cli="$bundle/swoole-cli"
  fi
  if [ ! -f "$cli" ]; then
    echo "swoole-cli 不存在: $cli" >&2
    return 1
  fi

  DESKTOP_SWOOLE_BUNDLE=$bundle
  DESKTOP_SWOOLE_CLI=$cli
}
