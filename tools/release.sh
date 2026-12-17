#!/usr/bin/env bash
# =====================================================================
# 一键发版：打出一个「新站老站都能用」的通用包 + 校验清单 + latest.json
#
#   bash tools/release.sh             # 版本号读 version.txt
#   bash tools/release.sh 2.8.3       # 指定版本号（会同步写回 version.txt）
#
# 产出（dist/ 目录）：
#   dsjie-universal-<版本>.zip   通用包：不含 data/ uploads/ files/ config.php
#   SHA256SUMS.txt               校验清单（站长可 sha256sum -c）
#   latest.json                  给后台「检查更新」和 GitHub Release 用
#
# 规矩：包里绝不含运行数据，所以「解压覆盖」不会动站长已有内容。
# =====================================================================
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT"

VER_ARG="${1:-}"
if [ -n "$VER_ARG" ]; then
  VER="${VER_ARG#v}"; VER="V${VER#V}"
  printf '%s' "$VER" > version.txt
else
  VER="$(tr -d ' \r\n' < version.txt)"
fi

SLUG="$(printf "%s" "$VER" | tr "A-Z" "a-z" | sed "s/^v//")"
NAME="dsjie-universal-${SLUG}"
DIST="$ROOT/dist"
mkdir -p "$DIST"
rm -f "$DIST/${NAME}.zip" "$DIST/SHA256SUMS.txt" "$DIST/latest.json"

echo "== 打包 $VER =="

# 打包前先做一次语法检查（有 PHP 就查，没有就跳过）
if command -v php >/dev/null 2>&1; then
  FAIL=0
  while IFS= read -r f; do
    if ! php -l "$f" >/dev/null 2>&1; then echo "语法错误：$f"; FAIL=1; fi
  done < <(find . -name '*.php' -not -path './dist/*' -not -path './data/*' -not -path './install-data/content.example.php')
  if [ "$FAIL" -ne 0 ]; then echo "有文件语法不通过，已中止打包"; exit 1; fi
  echo "PHP 语法检查通过"
fi

TMP="$(mktemp -d)"
trap 'rm -rf "$TMP"' EXIT
STAGE="$TMP/$NAME"
mkdir -p "$STAGE"

# 程序文件照搬，运行数据一律不带
rsync -a \
  --exclude 'data/' --exclude 'uploads/' --exclude 'files/' --exclude 'img/' \
  --exclude 'dist/' --exclude '.git/' \
  --exclude 'config.php' --exclude 'config.php.bak' --exclude '*.bak' \
  --exclude '.htaccess' --exclude 'opcache-reset-*.php' --exclude 'diag-*.php' \
  --exclude '.user.ini' --exclude 'install-token.txt' \
  --exclude 'sitemap.xml' --exclude 'robots.txt' \
  --exclude '*.log' --exclude '.DS_Store' \
  ./ "$STAGE/"

# 空目录占位（有些解压工具会丢空目录）
mkdir -p "$STAGE/uploads" "$STAGE/files" "$STAGE/data"
: > "$STAGE/uploads/.gitkeep"
: > "$STAGE/files/.gitkeep"

# 打包前自检：绝不带运行数据/配置/备份残留
LEAK="$(cd "$STAGE" && find . \( -name 'config.php' -o -name '*.bak' -o -name 'install-token.txt' \) -print)"
if [ -n "$LEAK" ]; then
  echo "打包自检失败：包内混入敏感文件：$LEAK" >&2
  exit 1
fi
if [ -n "$(find "$STAGE/data" -type f ! -name '.gitkeep' ! -name '.htaccess' ! -name 'index.php' -print 2>/dev/null)" ]; then
  echo "打包自检失败：data/ 里混入运行数据" >&2
  exit 1
fi

( cd "$STAGE" && zip -qr "$DIST/${NAME}.zip" . -x "*/__MACOSX/*" "*.DS_Store" )

SHA="$(shasum -a 256 "$DIST/${NAME}.zip" 2>/dev/null | awk '{print $1}' || sha256sum "$DIST/${NAME}.zip" | awk '{print $1}')"
SIZE="$(wc -c < "$DIST/${NAME}.zip" | tr -d ' ')"

cat > "$DIST/SHA256SUMS.txt" <<EOF
# DSJIE 个人主页 $VER 校验清单
# 用法：sha256sum -c SHA256SUMS.txt
${SHA}  ${NAME}.zip
EOF

REPO_SLUG="${GITHUB_REPOSITORY:-}"
cat > "$DIST/latest.json" <<EOF
{
  "version": "$VER",
  "released_at": "$(date -u +%Y-%m-%dT%H:%M:%SZ)",
  "notes": "见 CHANGELOG.md",
  "packages": {
    "universal": {
      "file": "${NAME}.zip",
      "url": "${NAME}.zip",
      "sha256": "${SHA}",
      "size": ${SIZE}
    }
  }
}
EOF

echo "== 完成 =="
echo "包：dist/${NAME}.zip（$(awk "BEGIN{printf \"%.2f\", $SIZE/1048576}") MB）"
echo "SHA256：$SHA"
echo "清单：dist/SHA256SUMS.txt"
echo "版本：dist/latest.json"
echo
echo "上传 GitHub Release 时，把这三个文件一起传上去；后台「在线升级」就能读到。"
