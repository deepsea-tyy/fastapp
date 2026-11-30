# 包 tools：blender/html/inferkit/service_ctl + 根文件 + 可写空目录 → DESKTOP_TOOLS_PREP。
# 跳过 out 内容；uv 在 cmd.7z。

desktop_tools_ensure_writable_dirs() {
  local root="$1" rel
  chmod u+rwx "$root" || return 1
  for rel in logs models runtime blender/out inferkit/out; do
    mkdir -p "$root/$rel" || return 1
    chmod u+rwx,go+rx "$root/$rel" || return 1
  done
}

desktop_prepare_tools() {
  local tools_src="$REPO_ROOT/tools"
  local dir

  if [ ! -d "$tools_src" ]; then
    echo "tools 目录不存在: $tools_src" >&2
    return 1
  fi
  for dir in blender html inferkit service_ctl; do
    if [ ! -d "$tools_src/$dir" ]; then
      echo "tools/$dir 不存在" >&2
      return 1
    fi
  done

  rm -rf "$DESKTOP_TOOLS_PREP"
  mkdir -p "$DESKTOP_TOOLS_PREP"

  for dir in blender html inferkit service_ctl; do
    desktop_rsync_tree "$tools_src/$dir" "$DESKTOP_TOOLS_PREP/$dir" \
      'out/' '__pycache__/' '*.pyc' || return 1
  done

  # 根文件：含 .env.example 等；跳过本机 uv / lock / .env（运行时写）
  desktop_copy_root_files "$tools_src" "$DESKTOP_TOOLS_PREP" \
    'uv' 'uv.exe' 'uv.lock' 'uv.lock.*' '.env' || return 1

  desktop_tools_ensure_writable_dirs "$DESKTOP_TOOLS_PREP" || return 1
}
