#!/usr/bin/env bash
# 仓库根语法检查：PHP / plugin locale YAML / Python / Vue SFC。全部跑完再汇总，不中途退出。
# 用法：bash script/check.sh [all|php|yaml|py|vue|changed] [目标路径...]
#   all      全部检查（默认；无目标时扫约定目录）
#   php      仅 PHP 语法
#   yaml     仅 plugin locale YAML
#   py       仅 Python 语法
#   vue      仅 Vue SFC（template + script）
#   changed  仅 git 相对 HEAD 的变更（含未跟踪），兼容旧默认
set -u
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
cd "$ROOT"

usage() {
  printf '%s\n' \
    'Usage: bash script/check.sh [all|php|yaml|py|vue|changed] [目标路径...]' \
    '  all      全部检查（默认；无目标时扫约定目录）' \
    '  php      仅 PHP 语法' \
    '  yaml     仅 plugin locale YAML' \
    '  py       仅 Python 语法' \
    '  vue      仅 Vue SFC（template + script）' \
    '  changed  仅 git 相对 HEAD 的变更（含未跟踪）' \
    '  --all    等同 all，兼容旧用法'
}

MODE=all
if [ "$#" -gt 0 ]; then
  case "$1" in
    -h|--help) usage; exit 0 ;;
    all|--all) MODE=all; shift ;;
    php) MODE=php; shift ;;
    yaml) MODE=yaml; shift ;;
    py|python) MODE=py; shift ;;
    vue) MODE=vue; shift ;;
    changed) MODE=changed; shift ;;
  esac
fi

PATHS=()
for arg in "$@"; do
  case "$arg" in
    -h|--help) usage; exit 0 ;;
    --all) MODE=all ;;
    *) PATHS+=("$arg") ;;
  esac
done

tmp="$(mktemp -d)"
trap 'rm -rf "$tmp"' EXIT
: >"$tmp/php" ; : >"$tmp/yaml" ; : >"$tmp/py" ; : >"$tmp/vue"

rel() {
  local p="$1"
  case "$p" in
    "$ROOT"/*) printf '%s\n' "${p#"$ROOT"/}" ;;
    /*) printf '%s\n' "$p" ;;
    *) printf '%s\n' "$p" ;;
  esac
}

abs() {
  local p="$1"
  case "$p" in
    /*) printf '%s\n' "$p" ;;
    *) printf '%s\n' "$ROOT/$p" ;;
  esac
}

skip_php() {
  case "$1" in
    */vendor/*|vendor/*|*/runtime/*|runtime/*) return 0 ;;
  esac
  return 1
}

skip_py() {
  case "$1" in
    */.venv/*|.venv/*|*/__pycache__/*|*/models/*|tools/models/*|*/runtime/*|tools/runtime/*) return 0 ;;
  esac
  return 1
}

skip_vue() {
  case "$1" in
    */node_modules/*|admin/src/plugins/*|admin/dist/*) return 0 ;;
  esac
  return 1
}

is_locale_yaml() {
  case "$1" in
    server/plugin/*/web/locales/*.yaml|server/plugin/*/web/locales/*.yml) return 0 ;;
    server/plugin/*/*/web/locales/*.yaml|server/plugin/*/*/web/locales/*.yml) return 0 ;;
  esac
  return 1
}

check_enabled() {
  case "$1" in
    php) [ "$MODE" = all ] || [ "$MODE" = php ] || [ "$MODE" = changed ] ;;
    yaml) [ "$MODE" = all ] || [ "$MODE" = yaml ] || [ "$MODE" = changed ] ;;
    py) [ "$MODE" = all ] || [ "$MODE" = py ] || [ "$MODE" = changed ] ;;
    vue) [ "$MODE" = all ] || [ "$MODE" = vue ] || [ "$MODE" = changed ] ;;
  esac
}

add_php() {
  local f r
  f="$(abs "$1")"
  [ -f "$f" ] || return 0
  r="$(rel "$f")"
  skip_php "$r" && return 0
  case "$r" in *.php) printf '%s\n' "$r" >>"$tmp/php" ;; esac
}

add_py() {
  local f r
  f="$(abs "$1")"
  [ -f "$f" ] || return 0
  r="$(rel "$f")"
  skip_py "$r" && return 0
  case "$r" in *.py) printf '%s\n' "$r" >>"$tmp/py" ;; esac
}

add_yaml() {
  local f r
  f="$(abs "$1")"
  [ -f "$f" ] || return 0
  r="$(rel "$f")"
  is_locale_yaml "$r" || return 0
  printf '%s\n' "$r" >>"$tmp/yaml"
}

add_vue() {
  local f r
  f="$(abs "$1")"
  [ -f "$f" ] || return 0
  r="$(rel "$f")"
  skip_vue "$r" && return 0
  case "$r" in *.vue) printf '%s\n' "$r" >>"$tmp/vue" ;; esac
}

add_path() {
  local f r
  f="$(abs "$1")"
  [ -e "$f" ] || return 0
  r="$(rel "$f")"
  if [ -d "$f" ]; then
    find "$f" -type f \( -name '*.php' -o -name '*.py' -o -name '*.yaml' -o -name '*.yml' -o -name '*.vue' \) -print |
      while IFS= read -r p; do add_path "$p"; done
    return 0
  fi
  case "$r" in
    *.php) check_enabled php && add_php "$r" ;;
    *.py) check_enabled py && add_py "$r" ;;
    *.yaml|*.yml) check_enabled yaml && add_yaml "$r" ;;
    *.vue) check_enabled vue && add_vue "$r" ;;
  esac
}

scan_php() {
  find "$ROOT/server" -type f -name '*.php' ! -path '*/vendor/*' ! -path '*/runtime/*' -print |
    while IFS= read -r p; do add_php "$p"; done
}

scan_yaml() {
  find "$ROOT/server/plugin" -type f \( -name '*.yaml' -o -name '*.yml' \) -path '*/web/locales/*' -print |
    while IFS= read -r p; do add_yaml "$p"; done
}

scan_py() {
  find "$ROOT/tools" "$ROOT/script" -type f -name '*.py' \
    ! -path '*/.venv/*' ! -path '*/__pycache__/*' ! -path '*/models/*' ! -path '*/runtime/*' -print 2>/dev/null |
    while IFS= read -r p; do add_py "$p"; done
}

scan_vue() {
  {
    find "$ROOT/server/plugin" -type f -name '*.vue' -path '*/web/*' -print
    find "$ROOT/admin/src" -type f -name '*.vue' ! -path '*/plugins/*' -print
    find "$ROOT/website" -type f -name '*.vue' ! -path '*/node_modules/*' -print 2>/dev/null
  } | while IFS= read -r p; do add_vue "$p"; done
}

scan_changed() {
  git -C "$ROOT" rev-parse --is-inside-work-tree >/dev/null 2>&1 || return 0
  {
    git -C "$ROOT" diff --name-only HEAD
    git -C "$ROOT" ls-files --others --exclude-standard
  } | while IFS= read -r p; do
    [ -n "$p" ] || continue
    add_path "$p"
  done
}

if [ -z "${PATHS[@]+x}" ]; then
  case "$MODE" in
    all)
      scan_php
      scan_yaml
      scan_py
      scan_vue
      ;;
    php) scan_php ;;
    yaml) scan_yaml ;;
    py) scan_py ;;
    vue) scan_vue ;;
    changed) scan_changed ;;
  esac
fi
for p in "${PATHS[@]+"${PATHS[@]}"}"; do
  [ -e "$p" ] || printf 'WARN target not found: %s\n' "$p" >&2
  add_path "$p"
done

sort -u "$tmp/php" -o "$tmp/php"
sort -u "$tmp/yaml" -o "$tmp/yaml"
sort -u "$tmp/py" -o "$tmp/py"
sort -u "$tmp/vue" -o "$tmp/vue"

php_n=0 yaml_n=0 py_n=0 vue_n=0
php_fail=0 yaml_fail=0 py_fail=0 vue_fail=0
php_ok=0 yaml_ok=0 py_ok=0 vue_ok=0

check_php() {
  echo "== php =="
  if [ ! -s "$tmp/php" ]; then
    echo "(skip: no php files)"
    return 0
  fi
  if ! command -v php >/dev/null 2>&1; then
    echo "FAIL php not found"
    php_fail=1
    return 0
  fi
  while IFS= read -r r; do
    php_n=$((php_n + 1))
    out="$(php -l "$ROOT/$r" 2>&1)" || true
    case "$out" in
      *"No syntax errors detected"*)
        php_ok=$((php_ok + 1))
        echo "OK $r"
        ;;
      *)
        php_fail=$((php_fail + 1))
        echo "FAIL $r"
        printf '%s\n' "$out"
        ;;
    esac
  done <"$tmp/php"
  echo "php ok=$php_ok fail=$php_fail / $php_n"
}

check_yaml() {
  echo "== yaml =="
  if [ ! -s "$tmp/yaml" ]; then
    echo "(skip: no locale yaml files)"
    return 0
  fi
  yaml_out="$(
    cd "$ROOT/admin" && CHECK_ROOT="$ROOT" node --input-type=module -e '
import { parseForESLint } from "yaml-eslint-parser";
import fs from "fs";
import path from "path";
const root = process.env.CHECK_ROOT || "";
const files = fs.readFileSync(0, "utf8").split("\n").filter(Boolean);
let failed = 0;
let ok = 0;
for (const rel of files) {
  const file = path.join(root, rel);
  try {
    parseForESLint(fs.readFileSync(file, "utf8"), { filePath: file });
    ok += 1;
    console.log("OK", rel);
  } catch (e) {
    failed += 1;
    console.error("FAIL", rel, e && e.message ? e.message : e);
  }
}
console.log("yaml ok=" + ok + " fail=" + failed + " / " + files.length);
process.exit(failed ? 1 : 0);
' <"$tmp/yaml" 2>&1
  )" && yaml_st=0 || yaml_st=$?
  printf '%s\n' "$yaml_out"
  yaml_fail="$(printf '%s\n' "$yaml_out" | grep -c '^FAIL ' || true)"
  yaml_ok="$(printf '%s\n' "$yaml_out" | grep -c '^OK ' || true)"
  if [ "$yaml_st" -ne 0 ] && [ "$yaml_fail" -eq 0 ]; then
    yaml_fail=1
  fi
}

check_py() {
  echo "== python =="
  if [ ! -s "$tmp/py" ]; then
    echo "(skip: no python files)"
    return 0
  fi
  PY=""
  PY_UV=0
  if [ -x "$ROOT/tools/.venv/bin/python" ]; then
    PY="$ROOT/tools/.venv/bin/python"
  elif command -v uv >/dev/null 2>&1; then
    PY_UV=1
  elif command -v python3 >/dev/null 2>&1; then
    PY="python3"
  else
    echo "FAIL python not found (tools/.venv, uv, or python3)"
    py_fail=1
    return 0
  fi
  while IFS= read -r r; do
    py_n=$((py_n + 1))
    if [ "$PY_UV" -eq 1 ]; then
      out="$(cd "$ROOT/tools" && uv run python -m py_compile "$ROOT/$r" 2>&1)" && st=0 || st=$?
    else
      out="$("$PY" -m py_compile "$ROOT/$r" 2>&1)" && st=0 || st=$?
    fi
    if [ "$st" -eq 0 ]; then
      py_ok=$((py_ok + 1))
      echo "OK $r"
    else
      py_fail=$((py_fail + 1))
      echo "FAIL $r"
      printf '%s\n' "$out"
    fi
  done <"$tmp/py"
  echo "python ok=$py_ok fail=$py_fail / $py_n"
}

check_vue() {
  echo "== vue =="
  if [ ! -s "$tmp/vue" ]; then
    echo "(skip: no vue files)"
    return 0
  fi
  if [ ! -d "$ROOT/admin/node_modules/@vue/compiler-sfc" ] || [ ! -d "$ROOT/admin/node_modules/typescript" ]; then
    echo "FAIL vue parser not found (admin/node_modules: @vue/compiler-sfc, typescript)"
    vue_fail=1
    return 0
  fi
  vue_out="$(
    cd "$ROOT/admin" && CHECK_ROOT="$ROOT" node --input-type=module -e '
import { parse, compileTemplate } from "@vue/compiler-sfc";
import ts from "typescript";
import fs from "fs";
import path from "path";
const root = process.env.CHECK_ROOT || "";
const files = fs.readFileSync(0, "utf8").split("\n").filter(Boolean);
let failed = 0;
let ok = 0;
for (const rel of files) {
  const file = path.join(root, rel);
  const errs = [];
  try {
    const src = fs.readFileSync(file, "utf8");
    const { descriptor, errors } = parse(src, { filename: file });
    errs.push(...errors);
    if (descriptor.template && descriptor.template.content) {
      const r = compileTemplate({ id: "vue-check", filename: file, source: descriptor.template.content, compilerOptions: { expressionPlugins: ["typescript"] } });
      errs.push(...r.errors);
    }
    for (const block of [descriptor.script, descriptor.scriptSetup]) {
      if (!block) continue;
      const lang = block.lang || "js";
      const ext = lang == "tsx" ? ".tsx" : lang == "jsx" ? ".jsx" : lang == "ts" ? ".ts" : ".js";
      const compilerOptions = { target: ts.ScriptTarget.ESNext, module: ts.ModuleKind.ESNext, allowJs: true };
      if (ext == ".tsx" || ext == ".jsx") compilerOptions.jsx = ts.JsxEmit.Preserve;
      const out = ts.transpileModule(block.content, { fileName: file + ext, compilerOptions, reportDiagnostics: true });
      for (const d of out.diagnostics || []) {
        if (d.category == ts.DiagnosticCategory.Error) {
          errs.push(typeof d.messageText == "string" ? d.messageText : d.messageText.messageText);
        }
      }
    }
  } catch (e) {
    errs.push(e && e.message ? e.message : String(e));
  }
  if (errs.length > 0) {
    failed += 1;
    const msg = errs.slice(0, 2).map(String).join(" | ").replace(/\n/g, " ");
    console.error("FAIL", rel, msg);
  } else {
    ok += 1;
    console.log("OK", rel);
  }
}
console.log("vue ok=" + ok + " fail=" + failed + " / " + files.length);
process.exit(failed ? 1 : 0);
' <"$tmp/vue" 2>&1
  )" && vue_st=0 || vue_st=$?
  printf '%s\n' "$vue_out"
  vue_fail="$(printf '%s\n' "$vue_out" | grep -c '^FAIL ' || true)"
  vue_ok="$(printf '%s\n' "$vue_out" | grep -c '^OK ' || true)"
  if [ "$vue_st" -ne 0 ] && [ "$vue_fail" -eq 0 ]; then
    vue_fail=1
  fi
}

if check_enabled php; then
  check_php
fi
if check_enabled yaml; then
  echo
  check_yaml
fi
if check_enabled py; then
  echo
  check_py
fi
if check_enabled vue; then
  echo
  check_vue
fi

echo
summary_fail=0
[ "$php_fail" -eq 0 ] || summary_fail=1
[ "$yaml_fail" -eq 0 ] || summary_fail=1
[ "$py_fail" -eq 0 ] || summary_fail=1
[ "$vue_fail" -eq 0 ] || summary_fail=1
if [ "$summary_fail" -eq 0 ]; then
  echo "== summary == OK"
  exit 0
fi
echo "== summary == FAIL php=$php_fail yaml=$yaml_fail python=$py_fail vue=$vue_fail"
exit 1
