#!/usr/bin/env bash
#
# DNS 解析功能测试 — 安装脚本（一期骨架）
#
# 在探测机上以 root 执行：
#   ./install.sh
#
# 做的事情：
#   1. 落位脚本到 /usr/local/bin、agent 配置到 zabbix_agent2.d
#   2. 创建期望值/基线目录与示例文件（已存在则不覆盖）
#   3. 安装 systemd 低频委派链任务
#   4. 预检 dig / 53 出站 / 期望文件
#   5. 重启 agent（若存在）并启用 timer
#
set -euo pipefail

SRC_DIR="$(cd "$(dirname "$0")" && pwd)"
AGENT2_CONF_DIR="${AGENT2_CONF_DIR:-/etc/zabbix/zabbix_agent2.d}"
ZBX_USER="${ZBX_USER:-zabbix}"
ZBX_GROUP="${ZBX_GROUP:-zabbix}"

log()  { printf '[install] %s\n' "$*"; }
warn() { printf '[install] WARNING: %s\n' "$*" >&2; }
die()  { printf '[install] ERROR: %s\n' "$*" >&2; exit 1; }

[ "$(id -u)" -eq 0 ] || die "please run as root"
command -v dig >/dev/null 2>&1 || die "dig not found; install bind-utils / dnsutils first"
command -v zabbix_sender >/dev/null 2>&1 || warn "zabbix_sender not found; delegation trace push will fail until installed"

log "installing scripts to /usr/local/bin"
install -m 0755 "$SRC_DIR/scripts/dns-check.sh" /usr/local/bin/dns-check.sh
install -m 0755 "$SRC_DIR/scripts/dns-trace.sh" /usr/local/bin/dns-trace.sh

log "installing agent configuration"
install -d -m 0755 "$AGENT2_CONF_DIR"
install -m 0644 "$SRC_DIR/zabbix_agent2.d/dns.conf" "$AGENT2_CONF_DIR/dns.conf"

log "installing expectation file"
install -d -m 0755 /etc/zabbix
if [ -f /etc/zabbix/dns-expect.yaml ]; then
    log "/etc/zabbix/dns-expect.yaml already exists, keeping it"
else
    install -m 0644 "$SRC_DIR/etc/dns-expect.yaml" /etc/zabbix/dns-expect.yaml
fi

if [ -f /etc/zabbix/dns-trace.env ]; then
    log "/etc/zabbix/dns-trace.env already exists, keeping it"
else
    install -m 0644 "$SRC_DIR/etc/dns-trace.env.example" /etc/zabbix/dns-trace.env
fi

log "creating state directories"
install -d -m 0755 /var/lib/zabbix
install -d -o "$ZBX_USER" -g "$ZBX_GROUP" -m 0755 /var/lib/zabbix/dns-baseline
install -d -o "$ZBX_USER" -g "$ZBX_GROUP" -m 0755 /var/lib/zabbix/dns-resolve

log "installing systemd units"
install -m 0644 "$SRC_DIR/systemd/zabbix-dns-trace.service" /etc/systemd/system/zabbix-dns-trace.service
install -m 0644 "$SRC_DIR/systemd/zabbix-dns-trace.timer" /etc/systemd/system/zabbix-dns-trace.timer
systemctl daemon-reload

log "running preflight (dns-check.sh selfcheck)"
if ! /usr/local/bin/dns-check.sh selfcheck | grep -q '"ok":1'; then
    warn "preflight failed; DNS business data will not be trusted until fixed:"
    /usr/local/bin/dns-check.sh selfcheck >&2 || true
fi

if systemctl list-unit-files | grep -q '^zabbix-agent2\.service'; then
    log "restarting zabbix-agent2"
    systemctl restart zabbix-agent2
elif systemctl list-unit-files | grep -q '^zabbix-agent\.service'; then
    log "restarting zabbix-agent"
    systemctl restart zabbix-agent
else
    warn "zabbix-agent2 service not found; restart it manually"
fi

if systemctl list-unit-files | grep -q '^zabbix-dns-trace\.timer'; then
    systemctl enable --now zabbix-dns-trace.timer
fi

cat <<'NEXT'

[install] done. 下一步：
  1. 编辑 /etc/zabbix/dns-expect.yaml，替换成人工确认过的域名与期望值
  2. 编辑 /etc/zabbix/dns-trace.env（ZBX_SERVER / ZBX_HOST）
  3. 在 Zabbix 中导入 template_dns_resolve.yaml
  4. 把模板链接到探测机主机（Host name 必须与 ZBX_HOST 一致）
  5. 等待 LLD 发现（默认 1h）后检查 Prototype 是否生成
  6. 验收：见 README.md 的 TC-01 ~ TC-12 对应关系
NEXT
