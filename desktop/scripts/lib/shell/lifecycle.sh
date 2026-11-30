# 空壳进程 stop（对齐 Rust process::stop；仅 tauri.sh → lib/shell，不进 pack）。
# 受管：AppData/fastapp。不管 tools/inferkit。
# 路径：graceful → pid → 本组件端口（端口只认 tauri.conf）。

# shellcheck source=tauri-ports.sh
source "$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)/tauri-ports.sh"

desktop_lifecycle_appdata() {
  local data_dir="${1:-}"
  if [ -z "$data_dir" ]; then
    echo "dataDir 为空" >&2
    return 1
  fi
  case "$(uname -s)" in
    Darwin)
      echo "$HOME/Library/Application Support/$data_dir"
      ;;
    *)
      echo "${XDG_DATA_HOME:-$HOME/.local/share}/$data_dir"
      ;;
  esac
}

desktop_lifecycle_data_dir() {
  if [ ! -f "$DESKTOP_ROOT/src-tauri/tauri.conf.json" ]; then
    echo ""
    return 0
  fi
  node -e "const c=JSON.parse(require('fs').readFileSync(process.argv[1],'utf8')); process.stdout.write(String(c.plugins?.desktop?.dataDir||''))" \
    "$DESKTOP_ROOT/src-tauri/tauri.conf.json"
}

desktop_lifecycle_kill_own_port() {
  local root="$1"
  local port="$2"
  local bin="$root/fastapp"
  local pids pid args

  [ -n "$port" ] || return 0
  pids=$(lsof -ti ":$port" 2>/dev/null || true)
  [ -n "$pids" ] || return 0

  for pid in $pids; do
    args=$(ps -p "$pid" -o args= 2>/dev/null || true)
    case "$args" in
      *"$bin"* | *'/fastapp '* | *'/fastapp')
        kill -TERM "$pid" 2>/dev/null || true
        ;;
    esac
  done
  sleep 0.3
  pids=$(lsof -ti ":$port" 2>/dev/null || true)
  for pid in $pids; do
    args=$(ps -p "$pid" -o args= 2>/dev/null || true)
    case "$args" in
      *"$bin"* | *'/fastapp '* | *'/fastapp')
        kill -KILL "$pid" 2>/dev/null || true
        ;;
    esac
  done
}

desktop_lifecycle_stop() {
  local data_dir root bin pid_file pid app_port app_ws_port

  data_dir=$(desktop_lifecycle_data_dir)
  if [ -z "$data_dir" ]; then
    echo "==> process stop skip: dataDir 未知"
    return 0
  fi

  root=$(desktop_lifecycle_appdata "$data_dir")
  bin="$root/fastapp"
  pid_file="$root/runtime/hyperf.pid"

  desktop_read_tauri_ports 2>/dev/null || true
  app_port="${DESKTOP_APP_PORT:-}"
  app_ws_port="${DESKTOP_APP_WS_PORT:-}"

  echo "==> process stop (AppData=$root)"

  if [ -x "$bin" ] || [ -f "$bin" ]; then
    (
      cd "$root" && "$bin" -d swoole.use_shortname=Off --self stop
    ) >/dev/null 2>&1 || true
  fi

  if [ -f "$pid_file" ]; then
    pid=$(tr -d '[:space:]' <"$pid_file" || true)
    if [ -n "$pid" ]; then
      kill -TERM "$pid" 2>/dev/null || true
      sleep 0.3
      kill -0 "$pid" 2>/dev/null && kill -KILL "$pid" 2>/dev/null || true
    fi
    rm -f "$pid_file"
  fi

  if [ -n "$app_port" ]; then
    desktop_lifecycle_kill_own_port "$root" "$app_port"
  fi
  if [ -n "$app_ws_port" ]; then
    desktop_lifecycle_kill_own_port "$root" "$app_ws_port"
  fi
}
