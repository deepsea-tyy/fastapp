# 仅壳：Rust target / bundle / 打开安装包。pack 禁止 source。

desktop_init_shell_targets() {
  case "$DESKTOP_PKG_PLATFORM" in
    macArm)
      DESKTOP_RUST_TARGET=aarch64-apple-darwin
      DESKTOP_TAURI_BUNDLES=app,dmg
      ;;
    macIntel)
      DESKTOP_RUST_TARGET=x86_64-apple-darwin
      DESKTOP_TAURI_BUNDLES=app,dmg
      ;;
    win)
      DESKTOP_RUST_TARGET=x86_64-pc-windows-msvc
      DESKTOP_TAURI_BUNDLES=nsis
      ;;
  esac
  export DESKTOP_RUST_TARGET DESKTOP_TAURI_BUNDLES
}

desktop_check_rust_target() {
  local target=$1
  if ! command -v rustup >/dev/null 2>&1; then
    echo "未找到 rustup，请手动安装 Rust 工具链" >&2
    return 1
  fi
  if ! rustup target list --installed | grep -q "^${target}\$"; then
    echo "未安装 Rust target: $target" >&2
    echo "请手动执行: rustup target add $target" >&2
    return 1
  fi
  return 0
}

desktop_check_win_cross_compile() {
  local host_os
  host_os=$(uname -s)
  case "$host_os" in
    Darwin)
      ;;
    MINGW* | MSYS* | CYGWIN* | Windows*)
      return 0
      ;;
    *)
      echo "当前主机 ($host_os) 不支持打 Windows 包" >&2
      return 1
      ;;
  esac

  desktop_check_rust_target x86_64-pc-windows-msvc || return 1

  if command -v x86_64-w64-mingw32-gcc >/dev/null 2>&1; then
    return 0
  fi
  if command -v cargo-xwin >/dev/null 2>&1; then
    return 0
  fi
  if [ -f "$HOME/.cargo/config.toml" ] && grep -q x86_64-pc-windows-msvc "$HOME/.cargo/config.toml" 2>/dev/null; then
    return 0
  fi

  echo "macOS 交叉编译 Windows 需要以下之一：" >&2
  echo "  - brew install mingw-w64（提供 x86_64-w64-mingw32-gcc）" >&2
  echo "  - cargo install cargo-xwin，并在 .cargo/config.toml 配置 linker" >&2
  return 1
}

desktop_tauri_output_dir() {
  echo "$DESKTOP_ROOT/src-tauri/target/$DESKTOP_RUST_TARGET/release/bundle"
}

desktop_open_after_build() {
  desktop_env_truthy "${DESKTOP_OPEN_AFTER_BUILD:-0}"
}

desktop_open_bundle_artifact() {
  local bundle_dir artifact

  bundle_dir=$(desktop_tauri_output_dir)
  case "$DESKTOP_PKG_PLATFORM" in
    macArm | macIntel)
      shopt -s nullglob
      for artifact in "$bundle_dir/dmg"/*.dmg; do
        echo "==> open $artifact"
        open "$artifact"
        return 0
      done
      shopt -u nullglob
      echo "未找到 DMG: $bundle_dir/dmg/*.dmg" >&2
      return 1
      ;;
    *)
      return 0
      ;;
  esac
}
