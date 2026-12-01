# 包 ui：admin dist → build/<platform>/ui/。全量重建。只读 tauri.conf，不加载 lib/shell。

desktop_read_ui_conf() {
  local conf parsed

  conf="$DESKTOP_ROOT/src-tauri/tauri.conf.json"
  if [ ! -f "$conf" ]; then
    echo "tauri.conf.json 不存在: $conf" >&2
    return 1
  fi

  # 只读 branding；API/WS 端口由 admin/.env.production 手控，不从 tauri.conf 覆盖
  parsed=$(node -e "
    const c = JSON.parse(require('fs').readFileSync(process.argv[1], 'utf8'));
    const d = c.plugins?.desktop || {};
    if (!c.productName || typeof c.productName !== 'string') process.exit(2);
    if (!d.logo || typeof d.logo !== 'string') process.exit(3);
    const q = (s) => \"'\" + String(s).replace(/'/g, \"'\\\\''\") + \"'\";
    process.stdout.write('PRODUCT_NAME=' + q(c.productName) + '\n');
    process.stdout.write('LOGO_REL=' + q(d.logo) + '\n');
  " "$conf") || {
    echo "tauri.conf.json 缺少 productName / logo" >&2
    return 1
  }

  eval "$parsed"
  export PRODUCT_NAME LOGO_REL
}

desktop_sync_admin_branding() {
  local logo_src

  logo_src="$DESKTOP_ROOT/$LOGO_REL"
  if [ ! -f "$logo_src" ]; then
    echo "logo 不存在: $logo_src" >&2
    return 1
  fi

  echo "    sync admin branding (productName=$PRODUCT_NAME)"
  cp "$logo_src" "$REPO_ROOT/admin/public/logo.png"
  cp "$logo_src" "$REPO_ROOT/admin/public/favicon.ico"
}

desktop_prepare_ui() {
  desktop_sync_fonts || return 1

  echo "    sync plugin web → admin"
  (cd "$REPO_ROOT/server" && php bin/hyperf.php plugin:sync-admin -a) || return 1

  desktop_read_ui_conf || return 1
  echo "==> clean admin dist: $DESKTOP_ADMIN_DIST"
  rm -rf "$DESKTOP_ADMIN_DIST"
  desktop_sync_admin_branding || return 1
  echo "    build admin dist (VITE_APP_TITLE=$PRODUCT_NAME; API/WS 用 admin/.env.production)"
  (
    cd "$REPO_ROOT/admin" &&
      VITE_APP_ROOT_BASE=/ \
        VITE_APP_TITLE="$PRODUCT_NAME" \
        VITE_APP_LOGO=/logo.png \
        VITE_APP_DESKTOP=1 \
        pnpm build
  ) || return 1

  if [ ! -d "$DESKTOP_ADMIN_DIST" ]; then
    echo "admin/dist 不存在" >&2
    return 1
  fi

  mkdir -p "$DESKTOP_UI_DIR"
  rsync -a --delete "$DESKTOP_ADMIN_DIST/" "$DESKTOP_UI_DIR/"
}
