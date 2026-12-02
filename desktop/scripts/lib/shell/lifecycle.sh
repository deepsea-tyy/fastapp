# 空壳进程 stop / clean（对齐 Rust process::stop；仅 tauri.sh → lib/shell，不进 pack）。
# 受管：AppData/fastapp。不管 tools/inferkit。
# stop：graceful → pid → 本组件端口（端口只认 tauri.conf）。
# clean：stop → 清 AppData + macOS 本壳 .app（含 bundle/macos 产物）+ src-tauri/target，
#       避免 /Applications 与 bundle 两份 StoryStudio 干扰 pnpm dev。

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

desktop_lifecycle_conf_field() {
  local field="$1"
  if [ ! -f "$DESKTOP_ROOT/src-tauri/tauri.conf.json" ]; then
    echo ""
    return 0
  fi
  node -e "
    const c = JSON.parse(require('fs').readFileSync(process.argv[1], 'utf8'));
    const key = process.argv[2];
    let v = '';
    if (key == 'dataDir') v = String(c.plugins?.desktop?.dataDir || '');
    else if (key == 'productName') v = String(c.productName || '');
    process.stdout.write(v);
  " "$DESKTOP_ROOT/src-tauri/tauri.conf.json" "$field"
}

desktop_lifecycle_data_dir() {
  desktop_lifecycle_conf_field dataDir
}

desktop_lifecycle_product_name() {
  desktop_lifecycle_conf_field productName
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

desktop_lifecycle_clean() {
  local data_dir root product app_path target_dir

  desktop_lifecycle_stop

  data_dir=$(desktop_lifecycle_data_dir)
  product=$(desktop_lifecycle_product_name)

  if [ -n "$data_dir" ]; then
    root=$(desktop_lifecycle_appdata "$data_dir")
    if [ -e "$root" ]; then
      echo "==> clean AppData: $root"
      rm -rf "$root"
    else
      echo "==> clean AppData skip: 不存在 ($root)"
    fi
  else
    echo "==> clean AppData skip: dataDir 未知"
  fi

  case "$(uname -s)" in
    Darwin)
      if [ -n "$product" ]; then
        if pgrep -xq "$product" 2>/dev/null; then
          echo "==> quit $product"
          killall "$product" 2>/dev/null || true
          sleep 0.3
          killall -9 "$product" 2>/dev/null || true
        fi
        for app_path in "/Applications/${product}.app" "$HOME/Applications/${product}.app"; do
          if [ -e "$app_path" ]; then
            echo "==> clean Applications: $app_path"
            rm -rf "$app_path"
          fi
        done
      fi
      ;;
  esac

  # build 产物：bundle/macos/<product>.app（含 dmg/nsis）与 target 二进制一并清
  if [ -n "${DESKTOP_ROOT:-}" ]; then
    target_dir="$DESKTOP_ROOT/src-tauri/target"
    if [ -e "$target_dir" ]; then
      echo "==> clean target: $target_dir"
      rm -rf "$target_dir"
    else
      echo "==> clean target skip: 不存在 ($target_dir)"
    fi
  fi

  echo "==> clean done"
}
