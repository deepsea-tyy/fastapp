#!/bin/bash

# 本地生成 Git 签名用 GPG Key，导出公钥方便复制，并配置全局 git 签名
# 用法:
#   ./script/git-gpg.sh              # 生成（若无）→ 全局签名配置 → 展示公钥
#   ./script/git-gpg.sh show         # 展示当前签名密钥公钥
#   ./script/git-gpg.sh config       # 仅配置全局 commit 签名
#   ./script/git-gpg.sh list         # 列出本地密钥
#   ./script/git-gpg.sh test         # 试签一条消息验证可用
#   ./script/git-gpg.sh local        # 当前仓库用 local 覆盖 signingkey + gpgsign

set -euo pipefail

prompt_default() {
  local label="$1"
  local current="$2"
  local value=""
  if [ -n "$current" ]; then
    read -r -p "${label} [${current}]: " value
    echo "${value:-$current}"
  else
    while [ -z "${value}" ]; do
      read -r -p "${label}: " value
      if [ -z "$value" ]; then
        echo "不能为空" >&2
      fi
    done
    echo "$value"
  fi
}

need_gpg() {
  if ! command -v gpg >/dev/null 2>&1; then
    echo "❌ 未找到 gpg。macOS 可: brew install gnupg" >&2
    exit 1
  fi
}

# 优先：git 已配的 signingkey → 否则 secret key 列表第一条
resolve_key_id() {
  local configured
  configured="$(git config --global user.signingkey 2>/dev/null || true)"
  if [ -n "$configured" ]; then
    echo "$configured"
    return 0
  fi
  gpg --list-secret-keys --keyid-format LONG 2>/dev/null \
    | awk '/^sec/{print $2}' | head -1 | awk -F/ '{print $NF}'
}

list_keys() {
  need_gpg
  echo "🔑 本地 GPG 密钥:"
  gpg --list-secret-keys --keyid-format LONG
}

export_pubkey() {
  need_gpg
  local key_id="${1:-}"
  if [ -z "$key_id" ]; then
    key_id="$(resolve_key_id)"
  fi
  if [ -z "$key_id" ]; then
    echo "❌ 没有可用密钥。先执行: $0 gen" >&2
    exit 1
  fi

  local armored
  armored="$(gpg --armor --export "$key_id")"
  if [ -z "$armored" ]; then
    echo "❌ 导出失败，Key ID: $key_id" >&2
    exit 1
  fi

  echo ""
  echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━"
  echo "📋 GPG 公钥（整段复制到 GitHub → SSH and GPG keys → New GPG key）"
  echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━"
  echo "Key ID: $key_id"
  echo ""
  echo "$armored"
  echo ""
  echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━"
  if command -v pbcopy >/dev/null 2>&1; then
    printf '%s\n' "$armored" | pbcopy
    echo "✅ 已复制到剪贴板（pbcopy）"
  fi
}

generate_key() {
  need_gpg

  local existing
  existing="$(gpg --list-secret-keys --keyid-format LONG 2>/dev/null | awk '/^sec/{print $2}' | head -1 || true)"
  if [ -n "$existing" ]; then
    echo "ℹ️  已有密钥: $existing"
    local overwrite=""
    read -r -p "再生成一把新密钥？(y/N): " overwrite
    if [[ ! "$overwrite" =~ ^[Yy]$ ]]; then
      echo "跳过生成，使用现有密钥"
      return 0
    fi
  fi

  local name email
  name="$(git config --global user.name 2>/dev/null || true)"
  email="$(git config --global user.email 2>/dev/null || true)"
  name="$(prompt_default "真实姓名 (Real name)" "$name")"
  email="$(prompt_default "邮箱 (Email)" "$email")"

  echo "🔑 批量生成 Ed25519 密钥（无口令，便于本地开发）..."
  # %no-protection：无 passphrase；若要口令，删掉该行后改用交互 gpg --full-generate-key
  gpg --batch --generate-key <<EOF
%no-protection
Key-Type: EDDSA
Key-Curve: Ed25519
Subkey-Type: ECDH
Subkey-Curve: Curve25519
Name-Real: ${name}
Name-Email: ${email}
Expire-Date: 0
%commit
EOF

  local key_id
  key_id="$(gpg --list-secret-keys --keyid-format LONG --with-colons "$email" 2>/dev/null \
    | awk -F: '/^sec:/{print $5; exit}')"
  if [ -z "$key_id" ]; then
    key_id="$(resolve_key_id)"
  fi
  echo "✅ 已生成 Key ID: $key_id"
  # 供后续 config 使用
  export GIT_GPG_NEW_KEY_ID="$key_id"
}

config_git_global() {
  need_gpg

  local key_id name email
  key_id="${GIT_GPG_NEW_KEY_ID:-$(resolve_key_id)}"
  if [ -z "$key_id" ]; then
    echo "❌ 没有可配置的 signingkey" >&2
    exit 1
  fi

  name="$(git config --global user.name 2>/dev/null || true)"
  email="$(git config --global user.email 2>/dev/null || true)"
  name="$(prompt_default "git user.name" "$name")"
  email="$(prompt_default "git user.email" "$email")"
  key_id="$(prompt_default "git user.signingkey" "$key_id")"

  local gpg_bin
  gpg_bin="$(command -v gpg)"

  git config --global user.name "$name"
  git config --global user.email "$email"
  git config --global user.signingkey "$key_id"
  git config --global commit.gpgsign true
  git config --global tag.gpgsign true
  git config --global gpg.program "$gpg_bin"

  # 终端里 GPG 弹窗需要 TTY；写入 shell rc 若不存在
  ensure_gpg_tty_hint

  echo ""
  echo "✅ 全局 git 签名已配置:"
  echo "   user.name       = $(git config --global user.name)"
  echo "   user.email      = $(git config --global user.email)"
  echo "   user.signingkey = $(git config --global user.signingkey)"
  echo "   commit.gpgsign  = $(git config --global commit.gpgsign)"
  echo "   tag.gpgsign     = $(git config --global tag.gpgsign)"
  echo "   gpg.program     = $(git config --global gpg.program)"
}

config_git_local() {
  need_gpg
  if ! git rev-parse --git-dir >/dev/null 2>&1; then
    echo "❌ 当前目录不是 git 仓库" >&2
    exit 1
  fi

  local key_id
  key_id="$(resolve_key_id)"
  key_id="$(prompt_default "本仓库 user.signingkey" "$key_id")"

  git config --local user.signingkey "$key_id"
  git config --local commit.gpgsign true
  git config --local tag.gpgsign true

  echo "✅ 本仓库签名已配置:"
  echo "   user.signingkey = $(git config --local user.signingkey)"
  echo "   commit.gpgsign  = $(git config --local commit.gpgsign)"
}

ensure_gpg_tty_hint() {
  local line='export GPG_TTY=$(tty)'
  local rc=""
  if [ -n "${ZSH_VERSION:-}" ] || [ "$(basename "${SHELL:-}")" = "zsh" ]; then
    rc="${HOME}/.zshrc"
  else
    rc="${HOME}/.bashrc"
  fi
  if [ -f "$rc" ] && grep -qF 'GPG_TTY' "$rc" 2>/dev/null; then
    echo "ℹ️  $rc 已有 GPG_TTY"
    return 0
  fi
  local ans=""
  read -r -p "写入 ${rc}: ${line} ?(Y/n): " ans
  if [[ "$ans" =~ ^[Nn]$ ]]; then
    echo "跳过。签 commit 前请自行: export GPG_TTY=\$(tty)"
    return 0
  fi
  {
    echo ""
    echo "# git GPG 签名"
    echo "$line"
  } >> "$rc"
  echo "✅ 已追加到 $rc（新开终端生效）"
  export GPG_TTY
  GPG_TTY="$(tty)"
}

test_sign() {
  need_gpg
  export GPG_TTY
  GPG_TTY="$(tty 2>/dev/null || true)"

  local key_id
  key_id="$(resolve_key_id)"
  if [ -z "$key_id" ]; then
    echo "❌ 没有 signingkey" >&2
    exit 1
  fi

  echo "🔏 用 Key $key_id 试签..."
  local out
  out="$(echo "git-gpg-test" | gpg --local-user "$key_id" --clearsign 2>&1)"
  if echo "$out" | grep -q "BEGIN PGP SIGNED MESSAGE"; then
    echo "✅ 签名成功"
    echo ""
    echo "也可验证最近一次 commit:"
    echo "  git log --show-signature -1"
  else
    echo "$out"
    echo "❌ 签名失败" >&2
    exit 1
  fi
}

usage() {
  echo "用法: $0 [show|config|list|test|local|gen]"
  echo ""
  echo "  （无参数） 生成密钥（若无）→ 全局签名配置 → 展示公钥"
  echo "  gen      走生成流程后配置并展示公钥"
  echo "  show     导出 armored 公钥（并尝试 pbcopy）"
  echo "  config   仅配置全局 user.signingkey / commit.gpgsign / gpg.program"
  echo "  local    当前仓库 local 覆盖签名配置"
  echo "  list     gpg --list-secret-keys"
  echo "  test     clearsign 试签"
}

case "${1:-}" in
  show)
    export_pubkey
    ;;
  config)
    config_git_global
    ;;
  local)
    config_git_local
    ;;
  list)
    list_keys
    ;;
  test)
    test_sign
    ;;
  gen|"")
    generate_key
    config_git_global
    export_pubkey "${GIT_GPG_NEW_KEY_ID:-}"
    echo ""
    echo "下一步: 把上面公钥贴到 GitHub → Settings → SSH and GPG keys → New GPG key"
    echo "邮箱需与 git user.email / GitHub 账号邮箱一致（或用 GitHub noreply）"
    echo "然后: $0 test   或   git commit + git log --show-signature -1"
    ;;
  -h|--help|help)
    usage
    ;;
  *)
    usage
    exit 1
    ;;
esac
