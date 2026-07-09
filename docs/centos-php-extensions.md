# Zabbix CentOS 容器 — PHP 扩展包文件清单

> 基于 `zabbix/zabbix-web-nginx-pgsql:7.0.28-centos` (CentOS Stream 10)
> PHP 版本: 8.3.31

---

## 一、PHP SNMP 扩展（手动安装）
> `microdnf install php-snmp`

| 文件 | 路径 | 说明 |
|------|------|------|
| `php-snmp-8.3.31-1.el10.x86_64` | | |
| 扩展 `.so` | `/usr/lib64/php/modules/snmp.so` | PHP SNMP 模块 |
| 配置文件 | `/etc/php.d/50-snmp.ini` | 启用 `extension=snmp.so` |
| **依赖: net-snmp-5.9.4** | | |
| 主库 | `/usr/lib64/libnetsnmp.so.40` | SNMP 核心库 |
| 代理库 | `/usr/lib64/libnetsnmpagent.so.40` | SNMP Agent 库 |
| MIB 库 | `/usr/lib64/libnetsnmpmibs.so.40` | SNMP MIB 库 |
| 帮助库 | `/usr/lib64/libnetsnmphelpers.so.40` | SNMP Helper 库 |
| Trap 库 | `/usr/lib64/libnetsnmptrapd.so.40` | SNMP Trap 库 |
| 配置文件 | `/etc/snmp/snmp.conf` | SNMP 配置 |
| MIB 目录 | `/usr/share/snmp/mibs/` | MIB 文件存放目录 |
| 命令行工具 | `/usr/bin/snmpget`, `/usr/bin/snmpwalk`, `/usr/bin/snmptranslate` 等 | SNMP 工具 |
| **依赖: net-snmp-libs-5.9.4** | | |
| 核心库 | `/usr/lib64/libnetsnmp.so.40` | SNMP 核心库 |
| **依赖: net-snmp-agent-libs-5.9.4** | | |
| Agent 库 | `/usr/lib64/libnetsnmpagent.so.40` | SNMP Agent 库 |
| MIB 库 | `/usr/lib64/libnetsnmpmibs.so.40` | SNMP MIB 库 |

---

## 二、PHP 基础扩展（镜像自带）

### php-common-8.3.31

| 文件 | 路径 | 说明 |
|------|------|------|
| PHP 核心配置 | `/etc/php.ini` | PHP 主配置 |
| 模块目录 | `/usr/lib64/php/modules/` | PHP 扩展 `.so` 存放目录 |
| PHP 二进制 | `/usr/bin/php-cgi` | PHP CGI |
| Session 清理 | `/usr/lib/systemd/system/php-session-dirty.service` | |

### php-fpm-8.3.31

| 文件 | 路径 | 说明 |
|------|------|------|
| FPM 二进制 | `/usr/sbin/php-fpm` | PHP-FPM 主程序 |
| FPM 配置 | `/etc/php-fpm.conf` | PHP-FPM 配置 |
| FPM 服务 | `/usr/lib/systemd/system/php-fpm.service` | Systemd 服务 |
| 运行目录 | `/run/php-fpm/` | PID 和 Socket 目录 |

### php-pdo-8.3.31

| 文件 | 路径 | 说明 |
|------|------|------|
| PDO 模块 | `/usr/lib64/php/modules/pdo.so` | PDO 核心 |
| 配置 | `/etc/php.d/30-pdo.ini` | 启用 `extension=pdo.so` |

### php-pgsql-8.3.31

| 文件 | 路径 | 说明 |
|------|------|------|
| PgSQL 模块 | `/usr/lib64/php/modules/pgsql.so` | PostgreSQL 扩展 |
| PDO_PgSQL 模块 | `/usr/lib64/php/modules/pdo_pgsql.so` | PDO PostgreSQL 驱动 |
| 配置 | `/etc/php.d/30-pgsql.ini` | |

### php-bcmath-8.3.31

| 文件 | 路径 | 说明 |
|------|------|------|
| BCMath 模块 | `/usr/lib64/php/modules/bcmath.so` | 任意精度数学 |
| 配置 | `/etc/php.d/40-bcmath.ini` | |

### php-gd-8.3.31

| 文件 | 路径 | 说明 |
|------|------|------|
| GD 模块 | `/usr/lib64/php/modules/gd.so` | 图像处理 |
| 配置 | `/etc/php.d/20-gd.ini` | |

### php-ldap-8.3.31

| 文件 | 路径 | 说明 |
|------|------|------|
| LDAP 模块 | `/usr/lib64/php/modules/ldap.so` | LDAP 扩展 |
| 配置 | `/etc/php.d/30-ldap.ini` | |

### php-mbstring-8.3.31

| 文件 | 路径 | 说明 |
|------|------|------|
| Mbstring 模块 | `/usr/lib64/php/modules/mbstring.so` | 多字节字符串 |
| 配置 | `/etc/php.d/20-mbstring.ini` | |

### php-xml-8.3.31

| 文件 | 路径 | 说明 |
|------|------|------|
| XML 模块 | `/usr/lib64/php/modpaces/xml.so` | XML 解析 |
| DOM 模块 | `/usr/lib64/php/modules/dom.so` | DOM 操作 |
| SimpleXML 模块 | `/usr/lib64/php/modules/simplexml.so` | SimpleXML |
| XMLWriter 模块 | `/usr/lib64/php/modpaces/xmlwriter.so` | XML 写入 |
| XMLReader 模块 | `/usr/lib64/php/modules/xmlreader.so` | XML 读取 |
| 配置 | `/etc/php.d/20-xml.ini` | |

---

## 三、离线安装说明

### 方式一：用 RPM 包安装

在同架构 CentOS Stream 10 机器上下载待装包：

```bash
# 下载 php-snmp 及其依赖
dnf download --resolve php-snmp
```

将 `.rpm` 文件拷贝到离线服务器，然后：

```bash
docker cp ./php-snmp-*.rpm zabbix-web:/tmp/
docker exec -u root zabbix-web rpm -ivh /tmp/php-snmp-*.rpm /tmp/net-snmp-*.rpm
docker exec -u root zabbix-web killall -USR2 php-fpm
```

### 方式二：直接拷贝 `.so` 文件

仅拷贝 PHP 模块文件和对应的 `.ini` 配置文件：

```bash
# 源机器上打包
tar czf php-snmp.tar.gz \
  /usr/lib64/php/modules/snmp.so \
  /etc/php.d/50-snmp.ini \
  /usr/lib64/libnetsnmp.so.40 \
  /usr/lib64/libnetsnmpagent.so.40 \
  /usr/lib64/libnetsnmpmibs.so.40 \
  /usr/lib64/libnetsnmphelpers.so.40 \
  /usr/lib64/libnetsnmptrapd.so.40

# 拷贝到目标机器容器
docker cp php-snmp.tar.gz zabbix-web:/tmp/
docker exec -u root zabbix-web tar xzf /tmp/php-snmp.tar.gz -C /
docker exec -u root zabbix-web killall -USR2 php-fpm
```
