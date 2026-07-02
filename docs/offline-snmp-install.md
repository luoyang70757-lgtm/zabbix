# 离线安装 PHP SNMP 扩展（CentOS Stream 10）

## 离线安装命令

```bash
# 1. 拷贝 RPM 到容器
docker cp php_pkg/ zabbix-web:/tmp/

# 2. 安装（--nodeps 跳过 perl/mariadb 等冗余依赖）
docker exec -u root zabbix-web rpm -ivh --nodeps \
  /tmp/php_pkg/net-snmp-libs-*.rpm \
  /tmp/php_pkg/php-snmp-*.rpm

# 3. 重启 FPM
docker exec -u root zabbix-web killall -USR2 php-fpm
```

## 包清单（php_pkg/）

| 包名 | 大小 | 说明 |
|------|------|------|
| `net-snmp-libs-5.9.4-20.el10.x86_64.rpm` | 757 KB | SNMP 核心库（提供 `libnetsnmp.so.40`） |
| `php-snmp-8.3.31-1.el10.x86_64.rpm` | 31 KB | PHP SNMP 扩展 |

## 文件路径说明

| 文件 | 安装路径 |
|------|---------|
| PHP SNMP 模块 | `/usr/lib64/php/modules/snmp.so` |
| SNMP 配置 | `/etc/php.d/50-snmp.ini` |
| SNMP 核心库 | `/usr/lib64/libnetsnmp.so.40` |
| SNMP Agent 库 | `/usr/lib64/libnetsnmpagent.so.40` |
| SNMP MIB 库 | `/usr/lib64/libnetsnmpmibs.so.40` |
| SNMP 工具 | `/usr/bin/snmpget`, `/usr/bin/snmpwalk` 等 |
| MIB 目录 | `/usr/share/snmp/mibs/` |
