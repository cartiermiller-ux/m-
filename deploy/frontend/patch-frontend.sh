#!/usr/bin/env bash
# =============================================================================
# Vexus 交易所前端（PC + WAP）静态部署补丁脚本（Linux / macOS bash）
#
# 功能（与 Windows 版 patch-frontend.ps1 一致）：
#   1. 把原始 zcx 复制到 deploy/frontend/zcx（幂等：每次先删旧副本再重新复制）；
#   2. 排除 wap/api/ 卖家接口响应快照目录（约 200 个 *.action 假数据）；
#   3. 清理 PC/WAP index.html 注入：365ym.com 外链/WhatsApp 按钮、cdnjs
#      page-accelerator、base64 伪 SEO 脚本、block.js 防调试脚本，标题改 Vexus；
#   4. 删除 block.js（PC+WAP）、默认不发布 Vexus.apk / Vexus.mobileconfig；
#   5. 清理卖家后门：PC 下载页第三方域名 down.uchajq0.com、WAP 入口
#      getConditionUrl() 指纹回传（www.anedhaude.xyz）、PWA 名称广告、
#      app.html 里的 asiaex-pro.com 来源注释；
#   6. 硬编码域名 kelubit.id -> 你的域名（含 wss:// 与 vexus.kelubit.id 子域）；
#   7. 输出替换/删除统计与残留自检，并写 patch-report.json。
#
# 用法：
#   bash patch-frontend.sh -d vexus.io
#   bash patch-frontend.sh -d vexus.io -s /data/src/zcx -o /data/out/zcx
#   bash patch-frontend.sh -d vexus.io --keep-app-packages     # 保留 APK/描述文件（不推荐）
#   VEXUS_SRC=/data/src/zcx bash patch-frontend.sh -d vexus.io
#
# 参数：
#   -d, --domain <域名>    新域名（不带协议/路径），默认 your-domain.com
#   -s, --source <目录>    原始 zcx 目录（默认按项目相对路径自动定位）
#   -o, --out   <目录>     输出目录，默认本脚本同级 zcx
#       --keep-app-packages 保留 Vexus.apk / Vexus.mobileconfig（安全风险自负）
#   -h, --help             显示帮助
#
# 依赖：bash + coreutils + sed + awk + find + grep，无需 Python/Node。
# 原始目录只读；脚本只写输出目录和本目录下的 patch-report.json。
# =============================================================================
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
WS_ROOT="$(cd "$SCRIPT_DIR/../.." && pwd)"

DOMAIN="your-domain.com"
SRC=""
OUT="$SCRIPT_DIR/zcx"
KEEP_APK=0

usage() {
    sed -n '2,40p' "${BASH_SOURCE[0]}" | sed -e 's/^# \{0,1\}//' | sed -e '/^$/d'
    exit 0
}

die() { echo "[错误] $*" >&2; exit 1; }
log() { echo "$*"; }

count_files() { find "$1" -type f 2>/dev/null | wc -l | tr -d ' '; }
dir_bytes()   { find "$1" -type f -printf '%s\n' 2>/dev/null | awk '{s+=$1} END{printf "%d", s+0}'; }
# 计数辅助：脚本开了 pipefail，grep 无匹配会返回 1，必须用 || true 兜住
grep_count()  { { grep -o "$1" "$2" 2>/dev/null || true; } | wc -l | tr -d ' '; }
grep_files()  { { grep -rlI "$1" "$2" 2>/dev/null || true; } | wc -l | tr -d ' '; }
fmt_size()    {
    local b="${1:-0}"
    if   [ "$b" -ge 1073741824 ]; then awk -v x="$b" 'BEGIN{printf "%.2f GB", x/1073741824}'
    elif [ "$b" -ge 1048576 ];    then awk -v x="$b" 'BEGIN{printf "%.2f MB", x/1048576}'
    elif [ "$b" -ge 1024 ];       then awk -v x="$b" 'BEGIN{printf "%.1f KB", x/1024}'
    else echo "${b} B"; fi
}

while [ $# -gt 0 ]; do
    case "$1" in
        -d|--domain) DOMAIN="${2:-}"; shift 2 ;;
        -s|--source) SRC="${2:-}";    shift 2 ;;
        -o|--out)    OUT="${2:-}";    shift 2 ;;
        --keep-app-packages) KEEP_APK=1; shift ;;
        -h|--help) usage ;;
        *) die "未知参数：$1（用 -h 查看帮助）" ;;
    esac
done

# 域名规范化：允许误输入 https:// 或结尾斜杠
DOMAIN="${DOMAIN#http://}"; DOMAIN="${DOMAIN#https://}"; DOMAIN="${DOMAIN%/}"
case "$DOMAIN" in
    ''|*[!A-Za-z0-9.-]*) die "域名参数不合法：'$DOMAIN'，请传纯域名，例如 -d vexus.io" ;;
esac
echo "$DOMAIN" | grep -Eq '^[A-Za-z0-9]([A-Za-z0-9.-]*[A-Za-z0-9])?$' || die "域名参数不合法：'$DOMAIN'"

# 原始目录定位
if [ -z "$SRC" ]; then
    if [ -n "${VEXUS_SRC:-}" ]; then
        SRC="$VEXUS_SRC"
    else
        SRC="$WS_ROOT/Vexus虚拟货币交易所源码 Java多语言交易所现货合约闪兑/前端wap+pc编译后/zcx"
    fi
fi
[ -d "$SRC" ] || die "找不到原始前端目录：$SRC
请用 -s 指定，例如：bash patch-frontend.sh -d vexus.io -s /data/src/zcx"
SRC="$(cd "$SRC" && pwd)"
[ -f "$SRC/index.html" ] || die "$SRC 下没有 index.html，确认 -s 指向的是 zcx 目录"

# 输出目录不能等于/位于原始目录内部
OUT_ABS="$(cd "$(dirname "$OUT")" 2>/dev/null && pwd || echo "")/$(basename "$OUT")"
case "$OUT_ABS" in
    "$SRC"/*) die "输出目录不能位于原始目录内部：$OUT" ;;
esac

echo ""
echo "============================================================"
echo " Vexus 前端补丁（PC + WAP，Linux 版）"
echo "============================================================"
log "  原始目录 : $SRC"
log "  输出目录 : $OUT"
log "  目标域名 : $DOMAIN"
if [ "$KEEP_APK" -eq 1 ]; then log "  APP 安装包: 保留（不推荐）"; else log "  APP 安装包: 删除（默认）"; fi
echo ""
[ "$DOMAIN" = "your-domain.com" ] && log "  [提示] 当前仍是占位域名 your-domain.com，正式发布前请用 -d 你的域名 重新生成。"
echo ""

# ---------------------------------------------------------------------------
# 1. 清空旧副本并复制
# ---------------------------------------------------------------------------
log "[1/6] 复制原始前端 ..."
[ -e "$OUT" ] && rm -rf "$OUT"
mkdir -p "$(dirname "$OUT")"
cp -a "$SRC" "$OUT"
[ -f "$OUT/index.html" ] || die "复制结果异常：$OUT 下没有 index.html"
SRC_FILES=$(count_files "$SRC");  SRC_BYTES=$(dir_bytes "$SRC")
CP_FILES=$(count_files "$OUT");   CP_BYTES=$(dir_bytes "$OUT")
log "      已复制 $CP_FILES 个文件，$(fmt_size "$CP_BYTES")"

# ---------------------------------------------------------------------------
# 2. 排除 wap/api/（卖家保存的接口响应快照）
#    原因：该目录在 WAP 静态根下，原样部署后 nginx 会把 /wap/api/xxx.action
#    当静态文件返回；后台 JSP 里 <base> + "wap/api/realtime!execute.action"
#    会读到过期 JSON，导致后台显示假数据。
# ---------------------------------------------------------------------------
log "[2/6] 排除 wap/api/ 接口快照目录 ..."
WAP_API_FILES=0; WAP_API_BYTES=0
if [ -d "$OUT/wap/api" ]; then
    WAP_API_FILES=$(count_files "$OUT/wap/api")
    WAP_API_BYTES=$(dir_bytes "$OUT/wap/api")
    rm -rf "$OUT/wap/api"
fi
log "      已排除 $WAP_API_FILES 个文件，$(fmt_size "$WAP_API_BYTES")（部署包中不再包含 wap/api/）"

# ---------------------------------------------------------------------------
# 3. 清理 PC/WAP index.html 注入内容
# ---------------------------------------------------------------------------
log "[3/6] 清理 PC/WAP index.html 注入内容 ..."

clean_injected_index() {
    local f="$1" label="$2"
    local lines_before lines_after
    lines_before=$(wc -l < "$f")
    # 3.1 删除整行：block.js 引用（含 WAP 注释掉的）、cdnjs page-accelerator
    sed -i -E '/block\.js/d; /cdnjs\.cloudflare\.com/d' "$f"
    # 3.2 删除广告尾巴：<a href="https://www.365ym.com"> ... 到 base64 脚本最后的 </script>
    awk '
        BEGIN { drop = 0 }
        /<a href="https:\/\/www\.365ym\.com">/ { drop = 1 }
        drop == 1 { if ($0 ~ /^<\/script>$/) { drop = 0 } ; next }
        { print }
    ' "$f" > "$f.tmp" && cat "$f.tmp" > "$f" && rm -f "$f.tmp"
    # 3.3 标题改成 Vexus
    sed -i -E 's#<title>[^<]*</title>#<title>Vexus</title>#' "$f"
    lines_after=$(wc -l < "$f")
    log "      $label: 删除 $((lines_before - lines_after)) 行；标题已改"
}

[ -f "$OUT/index.html" ]     && clean_injected_index "$OUT/index.html" "index.html"     || log "      [警告] 未找到 index.html"
[ -f "$OUT/wap/index.html" ] && clean_injected_index "$OUT/wap/index.html" "wap/index.html" || log "      [警告] 未找到 wap/index.html"

# ---------------------------------------------------------------------------
# 4. 删除 block.js / APP 包，并清理第三方后门
# ---------------------------------------------------------------------------
log "[4/6] 删除防调试脚本 / APP 安装包 / 第三方后门 ..."
DELETED_FILES=0

if [ -f "$OUT/block.js" ]; then
    rm -f "$OUT/block.js"; DELETED_FILES=$((DELETED_FILES+1))
    log "      已删除 block.js"
fi
if [ -f "$OUT/wap/block.js" ]; then
    rm -f "$OUT/wap/block.js"; DELETED_FILES=$((DELETED_FILES+1))
    log "      已删除 wap/block.js"
fi

APP_HTML="$OUT/app.html"
if [ "$KEEP_APK" -eq 0 ]; then
    for f in Vexus.apk Vexus.mobileconfig; do
        if [ -f "$OUT/$f" ]; then rm -f "$OUT/$f"; DELETED_FILES=$((DELETED_FILES+1)); log "      已删除 $f"; fi
    done
    if [ -f "$APP_HTML" ]; then
        # 摘掉 APK / mobileconfig 下载按钮，隐藏下载容器
        sed -i -E '/<a href="Vexus\.mobileconfig">/,/<\/a>/d' "$APP_HTML"
        sed -i -E '/<a href="Vexus\.apk">/,/<\/a>/d' "$APP_HTML"
        sed -i 's#<div class="download">#<div class="download" style="display:none">#' "$APP_HTML"
        log "      已摘除 app.html 内的 APK / mobileconfig 下载链接（容器隐藏）"
    fi
else
    log "      [保留] Vexus.apk / Vexus.mobileconfig（安全风险自负，建议自行重签名）"
fi

# 4.1 PC 下载页：iOS 下载指向卖家第三方域名 down.uchajq0.com，Android 指向不存在的 android.apk
CHUNK_DOWN="$OUT/js/chunk-66efdf58.8c9b61d3.js"
if [ -f "$CHUNK_DOWN" ] && grep -qE 'uchajq0|android\.apk' "$CHUNK_DOWN"; then
    sed -i -e 's#https://down\.uchajq0\.com/Vrex\.app#/wap/#g' \
           -e 's#"android\.apk"#"/wap/"#g' "$CHUNK_DOWN"
    log "      已改 js/chunk-66efdf58：第三方下载域名 / android.apk 引用 -> /wap/"
fi

# 4.2 WAP 入口：清空 getConditionUrl() 指纹回传/远程控制后门（www.anedhaude.xyz）
WAP_APP_JS="$OUT/wap/js/app.b1f9f5578f88f56a.js"
if [ -f "$WAP_APP_JS" ] && grep -q 'getConditionUrl' "$WAP_APP_JS"; then
    awk '
        {
            line = $0
            s = index(line, "getConditionUrl(){")
            if (s > 0) {
                rest = substr(line, s)
                e = index(rest, ",computed:{")
                if (e > 0) {
                    line = substr(line, 1, s - 1) "getConditionUrl(){}}" substr(rest, e)
                }
            }
            print line
        }
    ' "$WAP_APP_JS" > "$WAP_APP_JS.tmp" && cat "$WAP_APP_JS.tmp" > "$WAP_APP_JS" && rm -f "$WAP_APP_JS.tmp"
    log "      已清空 wap/js/app.*：getConditionUrl() 回传后门"
fi

# 4.3 WAP PWA manifest 名称去广告（yxymk.com）
MANIFEST="$OUT/wap/desk/manifest.json"
if [ -f "$MANIFEST" ]; then
    sed -i -E 's/"name"[[:space:]]*:[[:space:]]*"[^"]*"/"name": "Vexus"/' "$MANIFEST"
    log "      已修正 wap/desk/manifest.json 的 PWA 名称"
fi

# 4.4 app.html 头部 "saved from ... asiaex-pro.com" 注释
if [ -f "$APP_HTML" ]; then
    sed -i '/saved from url=/d' "$APP_HTML"
fi

# ---------------------------------------------------------------------------
# 5. 全局替换硬编码域名 kelubit.id -> 新域名
# ---------------------------------------------------------------------------
log "[5/6] 替换硬编码域名 kelubit.id ..."

mapfile -t KELUBIT_FILES < <(grep -rlI 'kelubit\.id' "$OUT" \
    --include='*.js' --include='*.html' --include='*.htm' --include='*.css' \
    --include='*.json' --include='*.xml' --include='*.txt' --include='*.mobileconfig' 2>/dev/null || true)

TOTAL_REPL=0
FILES_CHANGED=0
C_VEXUS=0; C_WSS=0; C_HTTPS=0
for f in "${KELUBIT_FILES[@]:-}"; do
    [ -z "$f" ] && continue
    n_total=$(grep_count 'kelubit\.id' "$f")
    n_vexus=$(grep_count 'https://vexus\.kelubit\.id' "$f")
    n_wss=$(grep_count 'wss://kelubit\.id' "$f")
    n_https=$(grep_count 'https://kelubit\.id' "$f")
    C_VEXUS=$((C_VEXUS + n_vexus)); C_WSS=$((C_WSS + n_wss)); C_HTTPS=$((C_HTTPS + n_https))
    sed -i \
        -e "s#https://vexus\.kelubit\.id#https://$DOMAIN#g" \
        -e "s#wss://kelubit\.id#wss://$DOMAIN#g" \
        -e "s#https://kelubit\.id#https://$DOMAIN#g" \
        -e "s#kelubit\.id#$DOMAIN#g" "$f"
    TOTAL_REPL=$((TOTAL_REPL + n_total)); FILES_CHANGED=$((FILES_CHANGED + 1))
    log "        - ${f#"$OUT"/} x$n_total"
done
C_BARE=$((TOTAL_REPL - C_VEXUS - C_WSS - C_HTTPS))
log "      替换 $TOTAL_REPL 处（vexus子域 $C_VEXUS / wss $C_WSS / https $C_HTTPS / 裸域名兜底 $C_BARE），$FILES_CHANGED 个文件"

# 5.1 断言：全量兜底 + 0 命中校验（防止个别文件写入失败残留；最多重试 3 轮）
KELUBIT_ZERO=0
for round in 1 2 3; do
    mapfile -t LEFT < <(grep -rlI 'kelubit' "$OUT" 2>/dev/null || true)
    # 过滤空元素并排除二进制扩展名
    LEFT_ARR=()
    for f in "${LEFT[@]:-}"; do
        [ -z "$f" ] && continue
        case "${f##*.}" in
            png|jpg|jpeg|gif|webp|ico|svg|woff|woff2|ttf|eot|otf|apk|map) continue ;;
        esac
        LEFT_ARR+=("$f")
    done
    if [ "${#LEFT_ARR[@]}" -eq 0 ]; then KELUBIT_ZERO=1; break; fi
    log "      [重试 $round/3] 仍有 ${#LEFT_ARR[@]} 个文件含 kelubit，重新全量替换 ..."
    for f in "${LEFT_ARR[@]}"; do
        n=$(grep_count 'kelubit\.id' "$f")
        sed -i -E "s#(https?://)?([a-z0-9-]+\.)?kelubit\.id#$DOMAIN#g" "$f"
        C_BARE=$((C_BARE + n))
    done
done
if [ "$KELUBIT_ZERO" -ne 1 ]; then
    echo "[错误] 域名替换断言失败：仍有 kelubit 残留，脚本中止（不会产出带残留的部署包）。" >&2
    grep -rlI 'kelubit' "$OUT" >&2 2>/dev/null || true
    exit 1
fi
log "      [断言通过] kelubit 全量 0 命中"

# 5.2 断言：所有 wss:// 地址必须是新域名（尤其 WAP 行情/交易 WS，不能连卖家服务器）
mapfile -t WS_LIST < <(grep -rhoE 'wss?://[A-Za-z0-9._:/-]+' "$OUT/js" "$OUT/wap/js" --include='*.js' 2>/dev/null | sort -u | sed '/^ws:\/\/$/d' || true)
WS_BAD=0
for u in "${WS_LIST[@]:-}"; do
    [ -z "$u" ] && continue
    case "$u" in
        *"$DOMAIN"*) log "      WebSocket: $u" ;;
        *) WS_BAD=$((WS_BAD+1)); log "      [警告] 非新域名 WebSocket: $u" ;;
    esac
done
if [ "$WS_BAD" -eq 0 ]; then
    log "      [断言通过] 所有 WebSocket 地址均为新域名 wss://$DOMAIN"
else
    log "      [警告] 有 $WS_BAD 个 WebSocket 地址不是新域名，请人工复核"
fi

# ---------------------------------------------------------------------------
# 6. 自检 + 统计 + 报告
# ---------------------------------------------------------------------------
log "[6/6] 自检与统计 ..."

res_kelubit=$(grep_files 'kelubit' "$OUT")
res_ad=$( { grep -rlIE '365ym|wukungymw|wukongyw|cdnjs\.cloudflare\.com|page-accelerator|block\.js|wabutton' "$OUT" --include='*.html' 2>/dev/null || true; } | wc -l | tr -d ' ' )
res_backdoor=$( { grep -rlIE 'anedhaude|uchajq0|asiaex-pro' "$OUT" --include='*.js' 2>/dev/null || true; } | wc -l | tr -d ' ' )
wap_api_present=0; [ -d "$OUT/wap/api" ] && wap_api_present=1

OUT_FILES=$(count_files "$OUT"); OUT_BYTES=$(dir_bytes "$OUT")

echo ""
echo "--------------------- 结果汇总 ---------------------"
echo "  原始目录 : $SRC_FILES 个文件 / $(fmt_size "$SRC_BYTES")"
echo "  部署目录 : $OUT_FILES 个文件 / $(fmt_size "$OUT_BYTES")"
echo "  域名替换 : $TOTAL_REPL 处（$FILES_CHANGED 个文件被改写）"
echo "  删除文件 : $DELETED_FILES 个 + wap/api 快照 $WAP_API_FILES 个"
echo "  残留自检 : kelubit=$res_kelubit 项；广告/注入=$res_ad 项；后门域名=$res_backdoor 项；wap/api 目录存在=$wap_api_present"
echo "  强制断言 : kelubit 0 命中=$KELUBIT_ZERO；非新域名 WebSocket=$WS_BAD 个"
echo "----------------------------------------------------"
[ "$res_kelubit" -gt 0 ]    && echo "  [警告] 仍有 kelubit 残留，请检查输出目录"
[ "$res_ad" -gt 0 ]         && echo "  [警告] 仍有广告/注入关键字残留（html），请人工复核"
[ "$res_backdoor" -gt 0 ]   && echo "  [警告] 仍有第三方后门域名残留（js），请人工复核"

REPORT="$SCRIPT_DIR/patch-report.json"
cat > "$REPORT" <<EOF
{
  "generatedAt": "$(date '+%Y-%m-%d %H:%M:%S %z')",
  "script": "patch-frontend.sh",
  "domain": "$DOMAIN",
  "sourceDir": "$SRC",
  "outDir": "$OUT",
  "keepAppPackages": $([ "$KEEP_APK" -eq 1 ] && echo true || echo false),
  "source": { "files": $SRC_FILES, "bytes": $SRC_BYTES },
  "output": { "files": $OUT_FILES, "bytes": $OUT_BYTES },
  "wapApiExcluded": { "files": $WAP_API_FILES, "bytes": $WAP_API_BYTES },
  "domainReplacements": {
    "total": $TOTAL_REPL,
    "vexusSub": $C_VEXUS,
    "wss": $C_WSS,
    "https": $C_HTTPS,
    "bareFallback": $C_BARE,
    "filesChanged": $FILES_CHANGED
  },
  "deletedStaticFiles": $DELETED_FILES,
  "checks": {
    "residualKelubitFiles": $res_kelubit,
    "residualInjectionHtmlFiles": $res_ad,
    "residualBackdoorJsFiles": $res_backdoor,
    "wapApiDirPresent": $([ "$wap_api_present" -eq 1 ] && echo true || echo false),
    "kelubitZeroHit": $([ "$KELUBIT_ZERO" -eq 1 ] && echo true || echo false),
    "wsNonDomainUrls": $WS_BAD,
    "wsAssertionPassed": $([ "$WS_BAD" -eq 0 ] && echo true || echo false)
  }
}
EOF
echo "  报告已写入：$REPORT"
[ "$KELUBIT_ZERO" -ne 1 ] && { echo "[错误] 部署包含 kelubit 残留，退出码 1" >&2; exit 1; }
echo ""
echo "完成。把 $OUT 目录内容上传到服务器 /www/wwwroot/vexus/site 即可。"
[ "$DOMAIN" = "your-domain.com" ] && echo "注意：目前仍是占位域名，正式发布前务必用 -d 你的域名 重新生成。"
exit 0
