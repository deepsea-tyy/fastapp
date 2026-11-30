# 读 tauri.conf 端口。仅壳 lifecycle；pack/ui 自读 conf，不 source 本文件。

desktop_read_tauri_ports() {
  local conf parsed

  conf="$DESKTOP_ROOT/src-tauri/tauri.conf.json"
  if [ ! -f "$conf" ]; then
    echo "tauri.conf.json 不存在: $conf" >&2
    return 1
  fi

  parsed=$(node -e "
    const c = JSON.parse(require('fs').readFileSync(process.argv[1], 'utf8'));
    const d = c.plugins?.desktop || {};
    if (!Number.isFinite(d.appPort) || !Number.isFinite(d.appWsPort)) process.exit(2);
    process.stdout.write(d.appPort + ' ' + d.appWsPort);
  " "$conf") || {
    echo "tauri.conf.json 缺少有效 plugins.desktop.appPort / appWsPort" >&2
    return 1
  }

  DESKTOP_APP_PORT="${parsed%% *}"
  DESKTOP_APP_WS_PORT="${parsed##* }"
  export DESKTOP_APP_PORT DESKTOP_APP_WS_PORT
}
