#!/usr/bin/env bash
#
# DNS 委派链指纹采集（一期骨架 / FR-06）
#
# 做法：自 root 起逐跳 +norecurse 迭代，每跳只记录 NS 名字集合并取哈希。
#   - 不记录交互服务器 IP（避免 root server 抖动导致指纹变化）
#   - 不使用 dig +trace（首跳会走本地解析器，且选中 root 会跳变）
#
# 用法：
#   dns-trace.sh trace <domain> [--accept-baseline]
#   dns-trace.sh all
#   dns-trace.sh push
#
# 环境变量：
#   DNS_EXPECT_FILE     默认 /etc/zabbix/dns-expect.yaml
#   DNS_BASELINE_DIR    默认 /var/lib/zabbix/dns-baseline
#   DNS_DIG_TIMEOUT     默认 2
#
set -u
PATH=/usr/local/sbin:/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin

EXPECT_FILE="${DNS_EXPECT_FILE:-/etc/zabbix/dns-expect.yaml}"
BASELINE_DIR="${DNS_BASELINE_DIR:-/var/lib/zabbix/dns-baseline}"
DIG_TIMEOUT="${DNS_DIG_TIMEOUT:-2}"
ENV_FILE="${DNS_TRACE_ENV:-/etc/zabbix/dns-trace.env}"

json_esc() {
    printf '%s' "${1:-}" \
        | sed -e 's/\\/\\\\/g' -e 's/"/\\"/g' \
        | tr -d '\r' | tr '\n' ' '
}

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

sha256() {
    if command -v sha256sum >/dev/null 2>&1; then
        sha256sum | awk '{print $1}'
    elif command -v shasum >/dev/null 2>&1; then
        shasum -a 256 | awk '{print $1}'
    else
        return 1
    fi
}

root_servers() {
    local ns ip
    for ns in a.root-servers.net b.root-servers.net c.root-servers.net d.root-servers.net \
              e.root-servers.net f.root-servers.net g.root-servers.net h.root-servers.net \
              i.root-servers.net j.root-servers.net k.root-servers.net l.root-servers.net; do
        for ip in $(dig +short A "$ns" +time="$DIG_TIMEOUT" +tries=1 2>/dev/null); do
            [ -n "$ip" ] && printf '%s\n' "$ip"
        done
    done | grep -E '^[0-9a-fA-F:.]+$' | sort -u
}

# query_one <server-ip> <domain>
query_one() {
    dig "@$1" "$2" A +norecurse +time="$DIG_TIMEOUT" +tries=1 \
        +noall +comments +answer +authority 2>&1
}

parse_status() {
    printf '%s\n' "${1:-}" \
        | sed -n 's/.*status: \([A-Z][A-Z]*\).*/\1/p' \
        | head -n1
}

ns_names() {
    printf '%s\n' "${1:-}" | awk '
        $3 == "IN" && $4 == "NS" { print $5 }
        $3 == "IN" && $4 == "SOA" { print $5 }
    ' | sed 's/\.$//' | sort -u
}

has_aa_flag() {
    printf '%s\n' "${1:-}" | grep -q 'flags:.*aa'
}

has_soa() {
    printf '%s\n' "${1:-}" | awk '$3 == "IN" && $4 == "SOA" { found = 1 } END { exit found ? 0 : 1 }'
}

resolve_ns_ips() {
    local ns ip
    while IFS= read -r ns; do
        [ -n "$ns" ] || continue
        for ip in $(dig +short A "$ns" +time="$DIG_TIMEOUT" +tries=1 2>/dev/null) \
                    $(dig +short AAAA "$ns" +time="$DIG_TIMEOUT" +tries=1 2>/dev/null); do
            [ -n "$ip" ] && printf '%s\n' "$ip"
        done
    done | grep -E '^[0-9a-fA-F:.]+$' | sort -u
}

# trace_fingerprint <domain> → "fingerprint<TAB>ns-detail"
trace_fingerprint() {
    local domain="$1"
    local -a servers=()
    local hop out status ns ip ns_set hops="" fp next

    mapfile -t servers < <(root_servers 2>/dev/null)
    if [ "${#servers[@]}" -eq 0 ]; then
        printf '\tno root servers\n'
        return 1
    fi

    for hop in 1 2 3 4 5 6 7 8; do
        out=""
        status=""
        for ip in "${servers[@]}"; do
            out=$(query_one "$ip" "$domain")
            status=$(parse_status "$out")
            [ -n "$status" ] && break
        done
        if [ -z "$status" ]; then
            printf '\tno response at hop %s\n' "$hop"
            return 1
        fi

        ns_set=$(ns_names "$out" | paste -sd ',' -)
        # 权威跳没有 NS/SOA（直接在 answer 里返回记录）时不记录空跳
        if [ -n "$ns_set" ]; then
            hops="${hops}hop${hop}=${ns_set}"$'\n'
        fi

        # 已到达权威：AA 置位，或返回 SOA（NXDOMAIN/区域顶点）
        if has_aa_flag "$out" || has_soa "$out"; then
            break
        fi

        next=$(ns_names "$out")
        if [ -z "$next" ]; then
            break
        fi

        mapfile -t servers < <(printf '%s\n' "$next" | resolve_ns_ips 2>/dev/null)
        [ "${#servers[@]}" -gt 0 ] || break
    done

    fp=$(printf '%s' "$hops" | sha256 2>/dev/null || true)
    if [ -z "$fp" ]; then
        printf '\tsha256 unavailable\n'
        return 1
    fi
    printf '%s\t%s\n' "$fp" "$(printf '%s' "$hops" | paste -sd ';' -)"
}

baseline_file() {
    printf '%s/%s.json' "$BASELINE_DIR" "$(printf '%s' "$1" | sed 's/[^A-Za-z0-9._-]/_/g')"
}

cmd_trace() {
    local domain="${1:-}" accept="${2:-}"
    local fp detail old="" changed=0 error="" baseline

    if [ -z "$domain" ]; then
        printf '{"fingerprint":"","changed":0,"old":"","detail":"","error":"please specify domain"}\n'
        return
    fi

    read -r fp detail <<< "$(trace_fingerprint "$domain")"
    if [ -z "${fp:-}" ]; then
        printf '{"fingerprint":"","changed":0,"old":"","detail":"%s","error":"trace failed"}\n' \
            "$(json_esc "${detail:-}")"
        return
    fi

    baseline=$(baseline_file "$domain")

    if [ ! -s "$baseline" ]; then
        printf '{"fingerprint":"%s","changed":0,"old":"","detail":"%s","error":""}\n' \
            "$(json_esc "$fp")" "$(json_esc "$detail")"
        if mkdir -p "$BASELINE_DIR" 2>/dev/null; then
            printf '%s\n' "$fp" > "$baseline" 2>/dev/null || true
        fi
        return
    fi

    old=$(head -n1 "$baseline" 2>/dev/null | tr -d '[:space:]')
    if [ "$old" != "$fp" ]; then
        if [ "$accept" = "--accept-baseline" ]; then
            printf '%s\n' "$fp" > "$baseline" 2>/dev/null || error="cannot write baseline"
        else
            changed=1
        fi
    fi

    printf '{"fingerprint":"%s","changed":%s,"old":"%s","detail":"%s","error":"%s"}\n' \
        "$(json_esc "$fp")" "$changed" "$(json_esc "$old")" "$(json_esc "$detail")" "$(json_esc "$error")"
}

cmd_all() {
    local domain
    while IFS= read -r domain; do
        [ -n "$domain" ] || continue
        printf '%s\t' "$domain"
        cmd_trace "$domain"
    done < <(expect_domains)
}

cmd_push() {
    # shellcheck disable=SC1090
    [ -r "$ENV_FILE" ] && . "$ENV_FILE"

    : "${ZBX_SERVER:?ZBX_SERVER not set (see $ENV_FILE)}"
    : "${ZBX_HOST:?ZBX_HOST not set (see $ENV_FILE)}"

    local domain json
    while IFS= read -r domain; do
        [ -n "$domain" ] || continue
        json=$(cmd_trace "$domain")
        zabbix_sender -z "$ZBX_SERVER" -s "$ZBX_HOST" \
            -k "dns.trace[$domain]" -o "$json" -t 10 >/dev/null 2>&1 \
            || echo "zabbix_sender failed for $domain" >&2
    done < <(expect_domains)
}

cmd="${1:-}"
shift || true

case "$cmd" in
    trace)         cmd_trace "$@" ;;
    all)           cmd_all ;;
    push)          cmd_push ;;
    ""|-h|--help)
        cat <<'USAGE'
用法:
  dns-trace.sh trace <domain> [--accept-baseline]
  dns-trace.sh all
  dns-trace.sh push
环境变量:
  DNS_EXPECT_FILE   默认 /etc/zabbix/dns-expect.yaml
  DNS_BASELINE_DIR  默认 /var/lib/zabbix/dns-baseline
  DNS_DIG_TIMEOUT   默认 2
USAGE
        ;;
    *)
        echo "unknown command: $cmd" >&2
        exit 2
        ;;
esac
