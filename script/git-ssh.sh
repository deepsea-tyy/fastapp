#!/bin/bash

# 本地生成 Git SSH Key，并配置全局 git
# 用法:
#   ./script/git-ssh.sh              # 交互生成 / 展示密钥 + 配置 git
#   ./script/git-ssh.sh show         # 仅展示公钥
#   ./script/git-ssh.sh config       # 仅配置全局 git user.name / user.email
#   ./script/git-ssh.sh test         # 测试 GitHub SSH 连通性

set -euo pipefail

KEY_TYPE="ed25519"
KEY_PATH="${HOME}/.ssh/id_${KEY_TYPE}"
PUB_PATH="${KEY_PATH}.pub"
SSH_DIR="${HOME}/.ssh"
SSH_CONFIG="${SSH_DIR}/config"

ensure_ssh_dir() {
  mkdir -p "$SSH_DIR"
  chmod 700 "$SSH_DIR"
}

prompt_default() {
  local label="$1"
  local current="$2"
  local value=""
  if [ -n "$current" ]; then
    read -r -p "${label} [${current}]: " value
    echo "${value:-$current}"
  else
    while [ -z "$value" ]; do
      read -r -p "${label}: " value
      if [ -z "$value" ]; then
        echo "不能为空" >&2
      fi
    done
    echo "$value"
  fi
}

show_pubkey() {
  if [ ! -f "$PUB_PATH" ]; then
    echo "❌ 公钥不存在: $PUB_PATH" >&2
    exit 1
  fi
  echo ""
  echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━"
  echo "📋 公钥（复制整行到 GitHub / GitLab → SSH Keys）"
  echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━"
  echo ""
  cat "$PUB_PATH"
  echo ""
  echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━"
  echo "路径: $PUB_PATH"
  if command -v pbcopy >/dev/null 2>&1; then
    pbcopy < "$PUB_PATH"
    echo "✅ 已复制到剪贴板（pbcopy）"
  fi
}

ensure_ssh_config() {
  ensure_ssh_dir
  if [ ! -f "$SSH_CONFIG" ]; then
    touch "$SSH_CONFIG"
    chmod 600 "$SSH_CONFIG"
  fi

  if ! grep -qE '^Host[[:space:]]+github\.com([[:space:]]|$)' "$SSH_CONFIG" 2>/dev/null; then
    cat >> "$SSH_CONFIG" <<EOF

Host github.com
  HostName github.com
  User git
  IdentityFile ${KEY_PATH}
  IdentitiesOnly yes
  AddKeysToAgent yes
  UseKeychain yes
EOF
    echo "✅ 已写入 ~/.ssh/config（github.com）"
  else
    echo "ℹ️  ~/.ssh/config 已有 github.com，跳过"
  fi
}

load_key_agent() {
  if ! command -v ssh-add >/dev/null 2>&1; then
    return 0
  fi
  # macOS：写入钥匙串，重启后仍可用
  if ssh-add --apple-use-keychain "$KEY_PATH" 2>/dev/null; then
    echo "✅ 私钥已加入钥匙串"
  elif ssh-add "$KEY_PATH" 2>/dev/null; then
    echo "✅ 私钥已加入 ssh-agent"
  else
    echo "⚠️  未能自动加入 ssh-agent，可手动: ssh-add $KEY_PATH"
  fi
}

generate_key() {
  ensure_ssh_dir

  local email
  email="$(git config --global user.email 2>/dev/null || true)"
  email="$(prompt_default "SSH Key 注释用邮箱 (user.email)" "$email")"

  if [ -f "$KEY_PATH" ]; then
    echo "ℹ️  已存在密钥: $KEY_PATH"
    local overwrite=""
    read -r -p "覆盖重新生成？(y/N): " overwrite
    if [[ ! "$overwrite" =~ ^[Yy]$ ]]; then
      echo "跳过生成，使用现有密钥"
      return 0
    fi
    rm -f "$KEY_PATH" "$PUB_PATH"
  fi

  echo "🔑 生成 ${KEY_TYPE} 密钥 → $KEY_PATH"
  # -N "" 无密码；需要密码时去掉 -N，ssh-keygen 会交互询问
  ssh-keygen -t "$KEY_TYPE" -C "$email" -f "$KEY_PATH" -N ""
  chmod 600 "$KEY_PATH"
  chmod 644 "$PUB_PATH"
  echo "✅ 密钥已生成"
}

config_git_global() {
  local name email
  name="$(git config --global user.name 2>/dev/null || true)"
  email="$(git config --global user.email 2>/dev/null || true)"

  name="$(prompt_default "git user.name" "$name")"
  email="$(prompt_default "git user.email" "$email")"

  git config --global user.name "$name"
  git config --global user.email "$email"
  git config --global init.defaultBranch main
  git config --global pull.rebase false
  git config --global core.quotepath false

  echo ""
  echo "✅ 全局 git 已配置:"
  echo "   user.name  = $(git config --global user.name)"
  echo "   user.email = $(git config --global user.email)"
  echo "   init.defaultBranch = $(git config --global init.defaultBranch)"
  echo "   pull.rebase = $(git config --global pull.rebase)"
  echo "   core.quotepath = $(git config --global core.quotepath)"
}

test_github() {
  echo "🔌 测试 GitHub SSH..."
  # GitHub 认证成功时 exit 1，但仍打印 Hi xxx
  set +e
  local out
  out="$(ssh -T -o StrictHostKeyChecking=accept-new git@github.com 2>&1)"
  local code=$?
  set -e
  echo "$out"
  if echo "$out" | grep -qi "successfully authenticated"; then
    echo "✅ GitHub SSH 可用"
  else
    echo "⚠️  未通过认证（exit=$code）。请确认公钥已添加到 GitHub"
    exit 1
  fi
}

usage() {
  echo "用法: $0 [show|config|test|gen]"
  echo ""
  echo "  （无参数） 生成密钥（若无）→ 配 SSH config → 全局 git → 展示公钥"
  echo "  gen      强制走生成流程（可覆盖）后展示公钥"
  echo "  show     仅展示公钥（并尝试复制到剪贴板）"
  echo "  config   仅配置全局 git user.name / user.email 等"
  echo "  test     ssh -T git@github.com"
}

case "${1:-}" in
  show)
    show_pubkey
    ;;
  config)
    config_git_global
    ;;
  test)
    test_github
    ;;
  gen|"")
    generate_key
    ensure_ssh_config
    load_key_agent
    config_git_global
    show_pubkey
    echo ""
    echo "下一步: 把上面公钥贴到 GitHub → Settings → SSH and GPG keys"
    echo "然后执行: $0 test"
    ;;
  -h|--help|help)
    usage
    ;;
  *)
    usage
    exit 1
    ;;
esac
