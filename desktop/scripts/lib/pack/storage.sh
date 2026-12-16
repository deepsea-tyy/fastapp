# 包 storage：languages / vfx / vrm / fastapp.sqlite / uploads/20240727 → DESKTOP_STORAGE_PREP。

desktop_prepare_storage() {
  local src="$DESKTOP_SERVER_SRC/storage"
  local seed_uploads="$src/uploads/20240727"

  if [ ! -d "$src/languages" ]; then
    echo "server/storage/languages 不存在" >&2
    return 1
  fi
  if [ ! -d "$src/vrm" ]; then
    echo "server/storage/vrm 不存在" >&2
    return 1
  fi
  if [ ! -d "$src/vfx" ]; then
    echo "server/storage/vfx 不存在" >&2
    return 1
  fi
  if [ ! -f "$src/fastapp.sqlite" ]; then
    echo "server/storage/fastapp.sqlite 不存在，请先初始化数据库" >&2
    return 1
  fi
  if [ ! -d "$seed_uploads" ]; then
    echo "server/storage/uploads/20240727 不存在" >&2
    return 1
  fi

  rm -rf "$DESKTOP_STORAGE_PREP"
  mkdir -p "$DESKTOP_STORAGE_PREP/uploads"
  desktop_rsync_tree "$src/languages" "$DESKTOP_STORAGE_PREP/languages" || return 1
  desktop_rsync_tree "$src/vrm" "$DESKTOP_STORAGE_PREP/vrm" || return 1
  desktop_rsync_tree "$src/vfx" "$DESKTOP_STORAGE_PREP/vfx" || return 1
  cp "$src/fastapp.sqlite" "$DESKTOP_STORAGE_PREP/fastapp.sqlite"
  desktop_rsync_tree "$seed_uploads" "$DESKTOP_STORAGE_PREP/uploads/20240727" || return 1
}
