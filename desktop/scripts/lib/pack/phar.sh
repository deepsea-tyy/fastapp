# 包 fastapp 镜像：app/bin/config/plugin/vendor + 根文件（仅 composer.json / composer.lock / .env.desktop→.env）→ DESKTOP_PHAR_SRC。

desktop_phar_mirror() {
  local src="$DESKTOP_SERVER_SRC"
  local dest="$DESKTOP_PHAR_SRC"
  local dir

  echo "==> mirror server -> $dest (app/bin/config/plugin/vendor + root files)"
  rm -rf "$dest"
  mkdir -p "$dest"

  for dir in app bin config plugin vendor; do
    if [ ! -d "$src/$dir" ]; then
      echo "server/$dir 不存在" >&2
      return 1
    fi
    desktop_rsync_tree "$src/$dir" "$dest/$dir" || return 1
  done

  local f
  for f in composer.json composer.lock; do
    if [ ! -f "$src/$f" ]; then
      echo "server/$f 不存在" >&2
      return 1
    fi
    cp "$src/$f" "$dest/$f"
  done
  if [ ! -f "$src/.env.desktop" ]; then
    echo "server/.env.desktop 不存在" >&2
    return 1
  fi
  cp "$src/.env.desktop" "$dest/.env"
  desktop_phar_prune_plugin_database || return 1
}

# 剪除 plugin 下迁移目录 Database（范围仅 plugin/）
desktop_phar_prune_plugin_database() {
  local d
  [ -d "$DESKTOP_PHAR_SRC/plugin" ] || return 0
  while IFS= read -r -d '' d; do
    rm -rf "$d"
  done < <(
    find "$DESKTOP_PHAR_SRC/plugin" -type d \( -name Database -o -name database -o -name databases \) -print0 2>/dev/null
  )
}

desktop_stamp_plugin_install_locks() {
  echo "==> stamp plugin install.lock (baked into phar)"
  find "$DESKTOP_PHAR_SRC/plugin" -name config.json | while read -r config; do
    touch "$(dirname "$config")/install.lock"
  done
}

desktop_build_phar() {
  mkdir -p "$DESKTOP_WORK_DIR"
  rm -f "$DESKTOP_PHAR"

  desktop_phar_mirror || return 1
  desktop_stamp_plugin_install_locks

  echo "==> phar:build"
  cd "$DESKTOP_PHAR_SRC"
  php -d phar.readonly=Off bin/hyperf.php phar:build --name="$DESKTOP_PHAR"

  if [ ! -f "$DESKTOP_PHAR" ]; then
    echo "phar 构建失败: $DESKTOP_PHAR" >&2
    return 1
  fi

  rm -rf "$DESKTOP_PHAR_SRC"

  echo "==> phar ready: $DESKTOP_PHAR"
}
