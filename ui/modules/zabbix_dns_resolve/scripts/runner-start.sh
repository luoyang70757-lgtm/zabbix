#!/usr/bin/env bash
#
# Start the DNS task background runner on the host.
#
# Requirements:
#   - host PHP with pdo_pgsql (macOS Homebrew php is fine)
#   - Zabbix Postgres published on 127.0.0.1:5433 (compose.zabbix-modules820.yml)
#
# Usage:
#   ./runner-start.sh [interval_seconds]
#
set -u

DIR="$(cd "$(dirname "$0")/.." && pwd)"
LOG="${DNS_RUNNER_LOG:-$HOME/Library/Logs/zabbix-dns-runner.log}"
PIDFILE="${DNS_RUNNER_PID:-/tmp/zabbix-dns-runner.pid}"
INTERVAL="${1:-3}"

export TZ="${TZ:-Asia/Shanghai}"
export DNS_DB_TYPE="${DNS_DB_TYPE:-POSTGRESQL}"
export DNS_DB_HOST="${DNS_DB_HOST:-127.0.0.1}"
export DNS_DB_PORT="${DNS_DB_PORT:-5433}"
export DNS_DB_NAME="${DNS_DB_NAME:-zabbix}"
export DNS_DB_USER="${DNS_DB_USER:-zabbix}"
export DNS_DB_PASSWORD="${DNS_DB_PASSWORD:-zabbix}"

mkdir -p "$(dirname "$LOG")" 2>/dev/null || true

if [ -f "$PIDFILE" ] && kill -0 "$(cat "$PIDFILE")" 2>/dev/null; then
    echo "runner already running: pid=$(cat "$PIDFILE")"
    exit 0
fi

nohup php -d snmp.enable_mibs=0 "$DIR/scripts/runner.php" --interval="$INTERVAL" >> "$LOG" 2>&1 &
echo $! > "$PIDFILE"
echo "runner started: pid=$(cat "$PIDFILE") log=$LOG"
