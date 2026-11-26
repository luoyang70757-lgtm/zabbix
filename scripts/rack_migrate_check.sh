#!/usr/bin/env bash
# 机柜模块(zabbix_rack)迁移体检脚本
#
# 用途：在把 zabbix_rack 模块迁移到另一个 Zabbix 项目前后，做一次数据快照与比对，
#       确认没有数据丢失或“看不见”的情况。
#
# 用法：
#   ./rack_migrate_check.sh pre  <postgres容器名> <快照文件>
#   ./rack_migrate_check.sh post <postgres容器名> <快照文件>
#   ./rack_migrate_check.sh orphan <postgres容器名>
#
# 示例：
#   ./rack_migrate_check.sh pre  my-zabbix-postgres ./rack-snapshot-pre.txt
#   # ... 执行模块迁移 ...
#   ./rack_migrate_check.sh post my-zabbix-postgres ./rack-snapshot-pre.txt

set -euo pipefail

PG_USER="${PG_USER:-zabbix}"
PG_DB="${PG_DB:-zabbix}"

die() { echo "错误: $*" >&2; exit 1; }

psql_q() {
  local c="$1" sql="$2"
  docker exec "$c" psql -U "$PG_USER" -d "$PG_DB" -tAc "$sql" 2>/dev/null | tr -d ' \n' || true
}

collect() {
  local c="$1"
  echo "table_rack_room=$(psql_q "$c" "SELECT CASE WHEN to_regclass('public.rack_room') IS NULL THEN 'absent' ELSE 'present' END")"
  echo "table_rack_rack=$(psql_q "$c" "SELECT CASE WHEN to_regclass('public.rack_rack') IS NULL THEN 'absent' ELSE 'present' END")"
  echo "table_rack_placeholder=$(psql_q "$c" "SELECT CASE WHEN to_regclass('public.rack_placeholder') IS NULL THEN 'absent' ELSE 'present' END")"

  echo "rooms=$(psql_q "$c" "SELECT count(*) FROM rack_room")"
  echo "racks=$(psql_q "$c" "SELECT count(*) FROM rack_rack")"
  echo "placeholders=$(psql_q "$c" "SELECT count(*) FROM rack_placeholder")"

  echo "hosts_rack_room=$(psql_q "$c" "SELECT count(DISTINCT hostid) FROM host_tag WHERE tag='rack_room'")"
  echo "hosts_rack_name=$(psql_q "$c" "SELECT count(DISTINCT hostid) FROM host_tag WHERE tag='rack_name'")"
  echo "hosts_rack_sn=$(psql_q "$c" "SELECT count(DISTINCT hostid) FROM host_tag WHERE tag='rack_sn'")"

  echo "ids_rack_room=$(psql_q "$c" "SELECT COALESCE((SELECT nextid::text FROM ids WHERE table_name='rack_room' AND field_name='roomid'),'none')")"
  echo "ids_rack_rack=$(psql_q "$c" "SELECT COALESCE((SELECT nextid::text FROM ids WHERE table_name='rack_rack' AND field_name='rackid'),'none')")"

  echo "module_row=$(psql_q "$c" "SELECT COALESCE((SELECT id||'/status='||status FROM module WHERE relative_path='modules/zabbix_rack'),'none')")"

  echo "host_tag_names=$(psql_q "$c" "SELECT COALESCE(string_agg(DISTINCT tag, ',' ORDER BY tag),'none') FROM host_tag WHERE tag LIKE 'rack%'")"
}

cmd_pre() {
  local c="$1" out="$2"
  docker exec "$c" true >/dev/null 2>&1 || die "无法访问容器 $c"
  collect "$c" > "$out"
  echo "已写入快照: $out"
  echo "----------------------------------------"
  cat "$out"
  echo "----------------------------------------"
  echo "提示：迁移前请先备份数据库："
  echo "  docker exec $c pg_dump -U $PG_USER -Fc $PG_DB > rack-migration-before.dump"
}

cmd_post() {
  local c="$1" pre="$2"
  [ -f "$pre" ] || die "找不到迁移前快照: $pre"

  local tmp; tmp="$(mktemp)"
  collect "$c" > "$tmp"

  echo "迁移前后比对："
  echo "----------------------------------------"
  local rc=0
  while IFS='=' read -r k v; do
    local now; now="$(grep -E "^${k}=" "$tmp" | head -1 | cut -d= -f2-)"
    if [ "$now" = "$v" ]; then
      printf "  %-18s %s (未变)\n" "$k" "$v"
    else
      printf "  %-18s %s -> %s\n" "$k" "$v" "$now"
      case "$k" in
        rooms|racks|placeholders|hosts_rack_room|hosts_rack_name|hosts_rack_sn)
          echo "    ⚠ 数据量发生变化，请确认是否符合预期"
          rc=1
          ;;
      esac
    fi
  done < "$pre"
  echo "----------------------------------------"
  rm -f "$tmp"

  cmd_orphan "$c"
  echo "----------------------------------------"
  if [ "$rc" -eq 0 ]; then
    echo "结论：机房/机柜/主机分配数量均未变化。"
  else
    echo "结论：检测到数据量变化，请对照上面的差异项确认。"
  fi
  return "$rc"
}

cmd_orphan() {
  local c="$1"
  echo "孤儿标签检查（主机引用了不存在的机房/机柜）："
  echo -n "  rack_room 引用无效: "
  echo "$(psql_q "$c" "SELECT count(DISTINCT h.hostid) FROM host_tag h WHERE h.tag='rack_room' AND NOT EXISTS (SELECT 1 FROM rack_room r WHERE r.name=h.value)")"
  echo -n "  rack_name 引用无效: "
  echo "$(psql_q "$c" "SELECT count(DISTINCT h.hostid) FROM host_tag h WHERE h.tag='rack_name' AND NOT EXISTS (SELECT 1 FROM rack_rack r WHERE r.name=h.value)")"
}

case "${1:-}" in
  pre)    [ $# -eq 3 ] || die "用法: $0 pre <postgres容器名> <快照文件>"; cmd_pre "$2" "$3" ;;
  post)   [ $# -eq 3 ] || die "用法: $0 post <postgres容器名> <快照文件>"; cmd_post "$2" "$3" ;;
  orphan) [ $# -eq 2 ] || die "用法: $0 orphan <postgres容器名>"; cmd_orphan "$2" ;;
  *) echo "用法: $0 {pre|post|orphan} <postgres容器名> [快照文件]"; exit 1 ;;
esac
