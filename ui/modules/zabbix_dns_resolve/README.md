# DNS 定时任务（Zabbix 前端模块）

在 Zabbix 中提供「指定域名 + 记录类型」的定时解析检查：直连权威 DNS（RD=0），失败时通过 Zabbix 配置的邮箱发送告警。

## 入口

- 左侧菜单：**监测 → DNS Resolve Test**
- 直达链接：`zabbix.php?action=dnsresolve.view`
- 模块 id：`zabbix-dns-resolve`，目录 `modules/zabbix_dns_resolve`

## 功能

- 定时任务 CRUD（新建 / 编辑 / 删除 / 启用停用）
- 任务列表支持快速启用/停用，无需打开编辑弹窗
- 每个任务可配置：域名、记录类型、权威 DNS IP（留空自动发现 NS）、期望值、告警邮箱、执行间隔
- 支持负向用例（断言 NXDOMAIN）和 IPv6 权威（可选）
- 页面每 3 秒调度一次，只执行到期的任务
- 检查结果：RCODE、AA、TTL、答案集合、权威一致性、missing/unexpected 明细
- 状态卡片、搜索过滤、最近事件（状态变化与告警结果）、Toast 提示
- 邮件告警使用 **Zabbix Email 媒介类型**，模块不再单独维护 SMTP

## 调度模式

| 模式 | 条件 | 行为 |
|---|---|---|
| 后台执行器 | `runner_heartbeat` 15 秒内有心跳 | 页面显示「后台执行器运行中」，只刷新状态，不重复执行 |
| 页面调度 | 无心跳 | 页面每 3 秒执行到期任务；关掉页面即停止 |

## 数据库

| 表 | 用途 |
|---|---|
| `dns_resolve_tasks` | 任务定义、最后状态/明细、最后执行时间、告警冷却 |
| `dns_resolve_config` | 后台执行器心跳等键值配置 |
| `dns_resolve_history` | 状态变化与真实告警结果（最近事件） |

表在首次访问页面/执行任务时自动创建。

## 邮件

模块读取 Zabbix `media_type` 表中 **type=0（Email）且 status=0（启用）** 的配置：

```
smtp_server / smtp_port / smtp_security
smtp_authentication / username / passwd
smtp_email (From) / smtp_helo
```

- 优先选择已启用且配置了用户名/密码的 Email 媒体类型
- 收件人：任务里的告警邮箱；留空时取 Zabbix 用户媒介中第一个启用的 Email 地址；再回退到媒体类型的 From 地址
- 同一任务连续 **2 个周期**失败才发；**10 分钟**冷却；页面与 runner 用数据库原子 claim 防重复
- 只支持普通用户名/密码 SMTP；OAuth provider 与 Script 媒介类型不支持

## 后台执行器（关浏览器也执行）

前提：`compose.zabbix-modules820.yml` 将 Postgres 映射到 `127.0.0.1:5433`，host PHP 有 `pdo_pgsql`。

```bash
# 启动（默认 3 秒）
ui/modules/zabbix_dns_resolve/scripts/runner-start.sh

# 停止
kill "$(cat /tmp/zabbix-dns-runner.pid)"
```

- 日志：`~/Library/Logs/zabbix-dns-runner.log`
- 进程会脱离终端（PPID=1），关浏览器/终端继续运行
- 重启 Mac 后不会自动启动；需要时把 `runner-start.sh` 配成 launchd/cron

## 质量检查清单

- [x] 新建/编辑/删除任务，表单校验（域名、类型、IP、邮箱、间隔 1–3600）
- [x] 模态框保存后自动刷新，Toast 反馈
- [x] 页面调度与后台执行器互斥（心跳检测）
- [x] 任务间隔调度：未到期不重复执行
- [x] 直连权威 + UDP 失败回退 TCP；连续失败才告警
- [x] 权威应答超时不会立刻误报
- [x] 邮件测试按钮；发送成功/失败原因可见
- [x] 状态变化与告警写入 `dns_resolve_history`，页面可查
- [x] 页面搜索过滤、空状态、全宽响应式布局
- [x] 无 PHP 错误日志

## 已知限制

- 邮件是模块/runner 直接 SMTP 发信，不进入 Zabbix Action/告警历史
- 多个 Email 媒介类型时，目前自动选择第一个“已启用且配置认证”的类型；如有需要可加选择器
- 历史表自动保留最近 500 条，超出自动清理
- 任务没有多用户隔离，所有 Zabbix 登录用户都可管理任务
