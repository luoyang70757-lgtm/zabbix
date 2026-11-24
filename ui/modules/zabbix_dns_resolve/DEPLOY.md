# 部署到其他 Zabbix 项目

本功能由三部分组成：

1. **Zabbix 前端模块**：`zabbix_dns_resolve`（页面、任务、历史、邮件设置读取）
2. **后台执行器**：host PHP CLI `scripts/runner.php`（关浏览器也跑）
3. **数据库表**：首次访问自动创建

不需要导入模板，也不需要 agent。

---

## 1. 环境要求

| 项 | 要求 |
|---|---|
| Zabbix | 7.0.x 已验证；6.0 需要把 `manifest.json` 的 `manifest_version` 改为 `1.0`；7.4/8.0 使用 `ui/modules` 路径 |
| PHP（Web） | 随 Zabbix Web 镜像即可 |
| PHP（Runner） | CLI ≥ 8.0，扩展 `pdo`、`pdo_pgsql`（Postgres）或 `pdo_mysql`（MySQL）、`openssl` |
| 数据库 | 与目标 Zabbix 相同的 PostgreSQL 或 MySQL |
| 网络 | Runner 能访问 Zabbix 数据库；Web 容器能出站 DNS 53 端口 |

---

## 2. 复制模块

### 裸机 / 传统部署

```bash
# Zabbix 6.0 / 7.0
cp -r zabbix_dns_resolve /usr/share/zabbix/modules/

# Zabbix 7.4 / 8.0
cp -r zabbix_dns_resolve /usr/share/zabbix/ui/modules/
```

权限：目录和文件可被 Web 用户（通常是 `zabbix` 或 `apache`/`nginx`）读取。

### Docker

把模块目录挂进 Web 容器：

```yaml
web:
  volumes:
    - /path/to/zabbix_dns_resolve:/usr/share/zabbix/modules/zabbix_dns_resolve:ro
```

---

## 3. 启用模块

前端：**Administration → General → Modules → Scan directory**，找到 `DNS Resolve Test`，点击 **Enable**。

或 API：

```json
{
  "method": "module.create",
  "params": [{
    "id": "zabbix-dns-resolve",
    "relative_path": "modules/zabbix_dns_resolve",
    "status": 1,
    "config": {}
  }]
}
```

启用后左侧出现 **监测 → DNS Resolve Test**。

---

## 4. 数据库

模块会在首次访问页面/执行任务时自动创建：

- `dns_resolve_tasks`
- `dns_resolve_config`
- `dns_resolve_history`

需要 Zabbix 数据库账号有建表/读写权限（Zabbix 默认账号通常满足）。

迁移已有任务（可选）：

```bash
# 源库导出
pg_dump -U zabbix -t dns_resolve_tasks zabbix > dns_tasks.sql
# 目标库导入
psql -U zabbix zabbix < dns_tasks.sql
```

---

## 5. 邮件配置（使用 Zabbix 自带邮箱）

模块不保存 SMTP 密码，直接读取：

```
media_type.type = 0 (Email)
media_type.status = 0 (启用)
```

在目标 Zabbix 中配置：

1. **Administration → Media types → Email**
   - SMTP server / port
   - SSL / STARTTLS
   - Username / Password（163 需要客户端授权码，不是登录密码）
   - From（与账号一致）
   - 状态改为 **Enabled**
2. 收件人：在任务里填「告警邮箱」；或给 Zabbix 用户配置 Email 媒介地址（模块会自动取第一个启用的地址）；都为空时回退到媒体类型的 From。

模块优先选择“已启用且配置了用户名/密码”的 Email 媒体类型。

---

## 6. 后台执行器

### 前提

Runner 需要能直连 Zabbix 数据库。Docker 部署时通常把数据库端口映射到本机：

```yaml
postgres:
  ports:
    - "127.0.0.1:5433:5432"
```

或让 runner 运行在数据库可达的内网主机上。

### 环境变量

| 变量 | 说明 | 默认 |
|---|---|---|
| `DNS_DB_TYPE` | `POSTGRESQL` / `MYSQL` | POSTGRESQL |
| `DNS_DB_HOST` | 数据库地址 | 127.0.0.1 |
| `DNS_DB_PORT` | 端口 | 5433 |
| `DNS_DB_NAME` | 库名 | zabbix |
| `DNS_DB_USER` | 用户 | zabbix |
| `DNS_DB_PASSWORD` | 密码 | zabbix |
| `TZ` | 时区 | Asia/Shanghai |

### 启动

```bash
# 修改/覆盖默认环境变量后
./scripts/runner-start.sh 3
```

日志默认 `~/Library/Logs/zabbix-dns-runner.log`（macOS）；Linux 可设 `DNS_RUNNER_LOG=/var/log/zabbix-dns-runner.log`。

### systemd 常驻（Linux 推荐）

```ini
[Unit]
Description=Zabbix DNS task runner
After=network-online.target
Wants=network-online.target

[Service]
Type=simple
User=zabbix
Environment=DNS_DB_TYPE=POSTGRESQL
Environment=DNS_DB_HOST=127.0.0.1
Environment=DNS_DB_PORT=5432
Environment=DNS_DB_NAME=zabbix
Environment=DNS_DB_USER=zabbix
Environment=DNS_DB_PASSWORD=change-me
Environment=TZ=Asia/Shanghai
ExecStart=/usr/bin/php /opt/zabbix_dns_resolve/scripts/runner.php --interval=3
Restart=always
RestartSec=5

[Install]
WantedBy=multi-user.target
```

```bash
systemctl daemon-reload
systemctl enable --now zabbix-dns-runner
```

### macOS launchd

把 `runner-start.sh` 包成 LaunchAgent（`KeepAlive=true`），或手动执行后保持终端进程。

---

## 7. 验证清单

- [ ] 左侧出现 **监测 → DNS Resolve Test**
- [ ] 新建任务保存成功
- [ ] 页面或后台执行器在 3 秒内执行任务
- [ ] 状态、统计卡片、最近事件正常
- [ ] 「发送测试邮件」成功
- [ ] 停掉浏览器后，`last_check` 仍持续更新（runner 正常）
- [ ] 构造错误期望值，连续 2 个周期后收到告警邮件
- [ ] Web 容器日志无 PHP Fatal/错误

---

## 8. 常见问题

| 现象 | 排查 |
|---|---|
| 页面 404 / Page not found | 确认 action 是 `dnsresolve.view`（带 `.view`） |
| 模块列表找不到 | 检查目录名/`manifest.json`，重新 Scan directory |
| 页面空白 | 检查模块目录权限、PHP 错误日志；确认 Zabbix 版本与 manifest 版本 |
| 邮件发不出 | Zabbix Email 媒体类型是否 Enabled、SMTP 认证是否用授权码、收件人是否存在 |
| 后台执行器无心跳 | `DNS_DB_*` 配置、数据库端口是否可达、host PHP 是否有 pdo_pgsql/pdo_mysql |
| 任务重复执行/重复告警 | 确认页面出现「后台执行器运行中」；数据库 `last_alert` 冷却生效 |

---

## 9. 安全建议

- 数据库端口只映射到 `127.0.0.1`，不要暴露公网
- Runner 环境变量文件权限 600
- SMTP 密码存放在 Zabbix `media_type`（Zabbix 原生行为）
- 模块 action 需要已登录的 Zabbix 用户；如需按用户/角色隔离任务，需要二次开发
- 不要把 `runner-start.sh` 和含凭据的环境文件提交到公开仓库
