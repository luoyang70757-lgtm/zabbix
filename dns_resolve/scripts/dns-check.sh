#!/usr/bin/env bash
#
# DNS 解析功能测试 — 核心探测脚本（一期骨架）
#
# 设计要点：
#   - 正确性判定一律直连权威 IP 且 RD=0（dig @IP +norecurse），不经系统解析器
#   - 期望值来自 /etc/zabbix/dns-expect.yaml（YAML 子集，见 README）
#   - 所有命令输出 JSON，供 Zabbix dependent item 用 JSONPATH 预处理
#
# 用法：
#   dns-check.sh selfcheck
#   dns-check.sh discover
#   dns-check.sh discover-domain
#   dns-check.sh check        <domain> <rtype> <nsip|->      # rtype=NX 表示负向用例
#   dns-check.sh consistency  <domain> <rtype>
#   dns-check.sh recursive    <domain> <rtype>
#
# 环境变量：
#   DNS_EXPECT_FILE   默认 /etc/zabbix/dns-expect.yaml
#   DNS_DIG_TIMEOUT   默认 2（秒）
#
set -u
PATH=/usr/local/sbin:/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin

EXPECT_FILE=""
for _p in "${DNS_EXPECT_FILE:-}" /etc/zabbix/dns-expect.yaml /usr/local/etc/zabbix/dns-expect.yaml; do
    if [ -n "$_p" ] && [ -r "$_p" ]; then EXPECT_FILE="$_p"; break; fi
done
[ -n "$EXPECT_FILE" ] || EXPECT_FILE="${DNS_EXPECT_FILE:-/etc/zabbix/dns-expect.yaml}"
unset _p
DIG_TIMEOUT="${DNS_DIG_TIMEOUT:-2}"

# ── 基础工具 ───────────────────────────────────────────────────────────────

have_dig() { command -v dig >/dev/null 2>&1; }

json_esc() {
    printf '%s' "${1:-}" \
        | sed -e 's/\\/\\\\/g' -e 's/"/\\"/g' \
        | tr -d '\r' | tr '\n' ' '
}

trim() {
    printf '%s' "${1:-}" | sed -e 's/^[[:space:]]*//' -e 's/[[:space:]]*$//'
}

# 规范化记录值：小写、去首尾空格、去所有引号、去尾部点
normalize_value() {
    printf '%s\n' "${1:-}" \
        | tr '[:upper:]' '[:lower:]' \
        | sed -e 's/"//g' \
              -e 's/[[:space:]]\+/ /g' \
              -e 's/^[[:space:]]*//' \
              -e 's/[[:space:]]*$//' \
              -e 's/\.$//'
}

# ── 期望值文件解析（YAML 子集） ─────────────────────────────────────────────
#
# 格式：
#   example.com:
#     A: [1.2.3.4, 5.6.7.8]
#     AAAA: 2001:db8::1
#     negative: [nope.example.com]
#
# 限制：值按逗号切分，因此含逗号的 TXT（如 v=spf1 ...,...）一期不支持；
#       行内 # 注释会截断值。二期换真正的 YAML 解析器。

expect_domains() {
    awk '
        /^[[:space:]]*#/ { next }
        /^[[:space:]]*$/ { next }
        /^[^[:space:]]/ {
            line = $0
            sub(/#.*/, "", line)
            if (line !~ /:/) next
            key = line
            sub(/:.*/, "", key)
            gsub(/[[:space:]]/, "", key)
            if (key != "") print key
        }
    ' "$EXPECT_FILE"
}

expect_types() { # $1 = domain
    awk -v target="$1" '
        function trim(s) { gsub(/^[ \t]+/, "", s); gsub(/[ \t]+$/, "", s); return s }
        { line = $0; sub(/#.*/, "", line); if (line ~ /^[ \t]*$/) next
          if (line ~ /^[^ \t]/) { k = line; sub(/:.*/, "", k); dom = trim(k); next }
          if (dom != target) next
          k = line; sub(/:.*/, "", k); k = trim(k)
          if (k != "" && k != "negative") print k
        }
    ' "$EXPECT_FILE"
}

expect_values() { # $1 = domain, $2 = type (negative 也可)
    awk -v target="$1" -v want="$2" '
        function trim(s) { gsub(/^[ \t]+/, "", s); gsub(/[ \t]+$/, "", s); return s }
        { line = $0; sub(/#.*/, "", line); if (line ~ /^[ \t]*$/) next
          if (line ~ /^[^ \t]/) { k = line; sub(/:.*/, "", k); dom = trim(k); next }
          if (dom != target) next
          k = line; sub(/:.*/, "", k); k = trim(k)
          if (k != want) next
          v = line; sub(/^[^:]*:/, "", v); v = trim(v)
          if (v ~ /^\[/ && v ~ /\]$/) v = substr(v, 2, length(v) - 2)
          n = split(v, a, ",")
          for (i = 1; i <= n; i++) {
              x = trim(a[i]); gsub(/^"/, "", x); gsub(/"$/, "", x)
              if (x != "") print x
          }
        }
    ' "$EXPECT_FILE"
}

# ── DNS 查询 ───────────────────────────────────────────────────────────────

# run_dig <nsip|-> <name> <rtype> [recurse=0]
run_dig() {
    local nsip="$1" name="$2" rtype="$3" recurse="${4:-0}"
    local -a common=(+time="$DIG_TIMEOUT" +tries=1 +noall +comments +answer +authority)

    if [ "$recurse" = "1" ] || [ -z "$nsip" ] || [ "$nsip" = "-" ]; then
        dig "$name" "$rtype" "${common[@]}" 2>&1
    else
        dig "@$nsip" "$name" "$rtype" +norecurse "${common[@]}" 2>&1
    fi
}

parse_status() {
    printf '%s\n' "${1:-}" \
        | sed -n 's/.*status: \([A-Z][A-Z]*\).*/\1/p' \
        | head -n1
}

# parse_answers <dig-output> <rtype>
parse_answers() {
    printf '%s\n' "${1:-}" | awk -v t="$2" '
        $3 == "IN" && $4 == t {
            $1 = $2 = $3 = $4 = ""
            sub(/^[ \t]+/, "")
            print
        }
    '
}

parse_ttl() {
    printf '%s\n' "${1:-}" | awk -v t="$2" '
        $3 == "IN" && $4 == t { print $2 }
    ' | sort -n | head -n1
}

# ns_name_ips <domain> → 每行 "nsname<TAB>ip"
ns_name_ips() {
    local domain="$1" ns ip
    dig +short NS "$domain" +time="$DIG_TIMEOUT" +tries=1 2>/dev/null \
        | sed 's/\.$//' | sort -u \
        | while IFS= read -r ns; do
            [ -n "$ns" ] || continue
            for ip in $(dig +short A "$ns" +time="$DIG_TIMEOUT" +tries=1 2>/dev/null) \
                        $(dig +short AAAA "$ns" +time="$DIG_TIMEOUT" +tries=1 2>/dev/null); do
                [ -n "$ip" ] && printf '%s\t%s\n' "$ns" "$ip"
            done
        done | grep -E '^[^[:space:]]+[[:space:]][0-9a-fA-F:.]+$' | sort -u
}

# ── JSON 输出 ──────────────────────────────────────────────────────────────

out_check() { # ok rcode detail answers error
    printf '{"ok":%s,"rcode":"%s","detail":"%s","answers":"%s","error":"%s"}\n' \
        "$1" "$(json_esc "$2")" "$(json_esc "$3")" "$(json_esc "$4")" "$(json_esc "$5")"
}

out_consistency() { # ok detail error
    printf '{"ok":%s,"detail":"%s","error":"%s"}\n' \
        "$1" "$(json_esc "$2")" "$(json_esc "$3")"
}

out_recursive() { # ok rcode answers error
    printf '{"ok":%s,"rcode":"%s","answers":"%s","error":"%s"}\n' \
        "$1" "$(json_esc "$2")" "$(json_esc "$3")" "$(json_esc "$4")"
}

# ── 命令实现 ───────────────────────────────────────────────────────────────

cmd_selfcheck() {
    local ok=1 dig_ok=1 dns53=0 expect_ok=1 err="" probe status dcount probe_ip

    have_dig || { ok=0; dig_ok=0; err="dig not found"; }

    if [ -r "$EXPECT_FILE" ]; then
        dcount=$(expect_domains | wc -l | tr -d ' ')
        [ "$dcount" -gt 0 ] || { ok=0; expect_ok=0; err="${err:+$err; }expect file empty or unparsable"; }
    else
        ok=0; expect_ok=0; err="${err:+$err; }expect file not readable: $EXPECT_FILE"
    fi

    if [ "$dig_ok" = 1 ]; then
        # 公共递归只用来证明 53 出站可用，不参与内容判定；任一连通即可
        for probe_ip in 1.1.1.1 8.8.8.8; do
            probe=$(dig @"$probe_ip" . NS +time=2 +tries=1 +noall +comments 2>&1)
            status=$(parse_status "$probe")
            if [ -n "$status" ]; then dns53=1; break; fi
        done
        [ "$dns53" = 1 ] || { ok=0; err="${err:+$err; }udp/53 outbound unreachable"; }
    fi

    printf '{"ok":%s,"dig":%s,"dns53":%s,"expect":%s,"error":"%s"}\n' \
        "$ok" "$dig_ok" "$dns53" "$expect_ok" "$(json_esc "$err")"
}

cmd_check() {
    local name="${1:-}" rtype="${2:-}" nsip="${3:--}"
    local out status actual expected missing unexpected ttl detail ok first

    if [ -z "$name" ] || [ -z "$rtype" ]; then
        out_check 0 "" "usage: check <domain> <rtype> <nsip>" "" "invalid arguments"
        return
    fi
    have_dig || { out_check 0 "" "dig not found" "" "dig not found"; return; }

    # 负向用例：用 A 查询，断言 NXDOMAIN
    if [ "$rtype" = "NX" ]; then
        out=$(run_dig "$nsip" "$name" A)
    else
        out=$(run_dig "$nsip" "$name" "$rtype")
    fi

    status=$(parse_status "$out")
    if [ -z "$status" ]; then
        detail="no response from ${nsip}"
        out_check 0 "" "$detail" "" "timeout"
        return
    fi

    if [ "$rtype" = "NX" ]; then
        if [ "$status" = "NXDOMAIN" ]; then
            out_check 1 "$status" "NXDOMAIN as expected" "" ""
        else
            actual=$(parse_answers "$out" A | while IFS= read -r v; do [ -n "$v" ] && normalize_value "$v"; done | sort -u | paste -sd ';' -)
            out_check 0 "$status" "expected NXDOMAIN, got $status; answers=$actual" "$actual" ""
        fi
        return
    fi

    actual=$(parse_answers "$out" "$rtype" \
        | while IFS= read -r v; do [ -n "$v" ] && normalize_value "$v"; done \
        | sort -u)
    expected=$(expect_values "$name" "$rtype" \
        | while IFS= read -r v; do [ -n "$v" ] && normalize_value "$v"; done \
        | sort -u)

    missing=$(comm -23 <(printf '%s\n' "$expected") <(printf '%s\n' "$actual") | grep -v '^$' | paste -sd ';' -)
    unexpected=$(comm -13 <(printf '%s\n' "$expected") <(printf '%s\n' "$actual") | grep -v '^$' | paste -sd ';' -)

    ttl=$(parse_ttl "$out" "$rtype")
    ok=1
    detail=""
    [ "$status" = "NOERROR" ] || { ok=0; detail="rcode=$status"; }
    [ -n "$missing" ] && { ok=0; detail="${detail:+$detail; }missing=$missing"; }
    [ -n "$unexpected" ] && { ok=0; detail="${detail:+$detail; }unexpected=$unexpected"; }
    if [ "$ok" = 1 ] && [ -z "$actual" ] && [ -n "$expected" ]; then
        ok=0; detail="${detail:+$detail; }empty answer"
    fi

    printf '{"ok":%s,"rcode":"%s","detail":"%s","answers":"%s","error":"","ttl":"%s"}\n' \
        "$ok" "$(json_esc "$status")" "$(json_esc "$detail")" \
        "$(json_esc "$(printf '%s\n' "$actual" | paste -sd ';' -)")" \
        "$(json_esc "$ttl")"
}

cmd_discover() {
    local domain type ns ip neg first=1

    printf '{"data":['
    while IFS= read -r domain; do
        [ -n "$domain" ] || continue
        local pairs
        pairs=$(ns_name_ips "$domain")
        [ -n "$pairs" ] || continue

        while IFS= read -r type; do
            [ -n "$type" ] || continue
            while IFS=$'\t' read -r ns ip; do
                [ -n "$ip" ] || continue
                [ "$first" = 1 ] || printf ','
                first=0
                printf '{"{#DOMAIN}":"%s","{#RTYPE}":"%s","{#NSNAME}":"%s","{#NSIP}":"%s"}' \
                    "$(json_esc "$domain")" "$(json_esc "$type")" "$(json_esc "$ns")" "$(json_esc "$ip")"
            done <<< "$pairs"
        done < <(expect_types "$domain")

        while IFS= read -r neg; do
            [ -n "$neg" ] || continue
            while IFS=$'\t' read -r ns ip; do
                [ -n "$ip" ] || continue
                [ "$first" = 1 ] || printf ','
                first=0
                printf '{"{#DOMAIN}":"%s","{#RTYPE}":"NX","{#NSNAME}":"%s","{#NSIP}":"%s"}' \
                    "$(json_esc "$neg")" "$(json_esc "$ns")" "$(json_esc "$ip")"
            done <<< "$pairs"
        done < <(expect_values "$domain" negative)
    done < <(expect_domains)
    printf ']}\n'
}

cmd_discover_domain() {
    local domain type first=1
    printf '{"data":['
    while IFS= read -r domain; do
        [ -n "$domain" ] || continue
        while IFS= read -r type; do
            [ -n "$type" ] || continue
            [ "$first" = 1 ] || printf ','
            first=0
            printf '{"{#DOMAIN}":"%s","{#RTYPE}":"%s"}' \
                "$(json_esc "$domain")" "$(json_esc "$type")"
        done < <(expect_types "$domain")
    done < <(expect_domains)
    printf ']}\n'
}

cmd_consistency() {
    local domain="${1:-}" rtype="${2:-}"
    local pairs ns ip out status norm first_norm="" diff=0 ok=1 detail="" n=0 responded=0

    [ -n "$domain" ] && [ -n "$rtype" ] || {
        out_consistency 0 "usage: consistency <domain> <rtype>" "invalid arguments"; return
    }
    have_dig || { out_consistency 0 "dig not found" "dig not found"; return; }

    pairs=$(ns_name_ips "$domain")
    if [ -z "$pairs" ]; then
        out_consistency 1 "no authorities discovered" ""
        return
    fi

    while IFS=$'\t' read -r ns ip; do
        [ -n "$ip" ] || continue
        n=$((n + 1))
        out=$(run_dig "$ip" "$domain" "$rtype")
        status=$(parse_status "$out")
        if [ -z "$status" ]; then
            # 该权威不可达（超时/无路由），不参与一致性判定；由单 IP 的 check item 负责报错
            detail="${detail:+$detail; }${ns}(${ip}) NO-RESPONSE"
            continue
        fi
        responded=$((responded + 1))
        norm=$(parse_answers "$out" "$rtype" \
            | while IFS= read -r v; do [ -n "$v" ] && normalize_value "$v"; done \
            | sort -u | paste -sd ';' -)
        detail="${detail:+$detail; }${ns}(${ip}) ${status} [${norm}]"
        if [ "$responded" = 1 ]; then
            first_norm="$norm"
        elif [ "$norm" != "$first_norm" ]; then
            diff=1
        fi
    done <<< "$pairs"

    if [ "$responded" = 0 ]; then
        out_consistency 0 "no authority responded; detail: $detail" ""
        return
    fi
    [ "$diff" = 1 ] && ok=0

    out_consistency "$ok" "$detail" ""
}

cmd_recursive() {
    local domain="${1:-}" rtype="${2:-}" out status answers ok=1

    [ -n "$domain" ] && [ -n "$rtype" ] || {
        out_recursive 0 "" "" "usage: recursive <domain> <rtype>"; return
    }
    have_dig || { out_recursive 0 "" "" "dig not found"; return; }

    out=$(run_dig - "$domain" "$rtype" 1)
    status=$(parse_status "$out")
    answers=$(parse_answers "$out" "$rtype" \
        | while IFS= read -r v; do [ -n "$v" ] && normalize_value "$v"; done \
        | sort -u | paste -sd ';' -)

    [ -n "$status" ] || status="NO-RESPONSE"
    if [ "$status" != "NOERROR" ] || [ -z "$answers" ]; then
        ok=0
    fi

    out_recursive "$ok" "$status" "$answers" ""
}

# ── 入口 ───────────────────────────────────────────────────────────────────

cmd="${1:-}"
shift || true

case "$cmd" in
    selfcheck)        cmd_selfcheck ;;
    discover)         cmd_discover ;;
    discover-domain)  cmd_discover_domain ;;
    check)            cmd_check "$@" ;;
    consistency)      cmd_consistency "$@" ;;
    recursive)        cmd_recursive "$@" ;;
    ""|-h|--help)
        cat <<'USAGE'
用法:
  dns-check.sh selfcheck
  dns-check.sh discover
  dns-check.sh discover-domain
  dns-check.sh check       <domain> <rtype> <nsip|->
  dns-check.sh consistency <domain> <rtype>
  dns-check.sh recursive   <domain> <rtype>
环境变量:
  DNS_EXPECT_FILE   默认 /etc/zabbix/dns-expect.yaml
  DNS_DIG_TIMEOUT   默认 2
USAGE
        ;;
    *)
        echo "unknown command: $cmd" >&2
        exit 2
        ;;
esac
