# DNS 解析功能测试 — Zabbix 模板与脚本包（一期骨架）

> 对应需求文档：`../DNS解析功能测试-Zabbix插件-需求文档.md`
>
> 形态：Zabbix 模板（壳）+ UserParameter / 外部脚本（芯）。**不是**前端 PHP module，也**不是** agent2 Go loadable plugin。

## 一期实现范围

| 需求 | 状态 | 落点 |
|---|---|---|
| FR-01 正向解析正确性 | ✅ | `dns-check.sh check` 双向集合比对 |
| FR-02 负向用例 | ✅ | `RTYPE=NX`，断言 NXDOMAIN |
| FR-03 RCODE 可见性 | ✅ | `dns.check.rcode` 原样上报 |
| FR-04 权威间一致性 | ✅（简化） | `dns.consistency` 聚合 item |
| FR-05 NS 自动发现 | ✅ | LLD `dns.discover` / `dns.discover.domain` |
| FR-06 委派链指纹 | ✅ | `dns-trace.sh` + trapper item + baseline |
| FR-07 缓存免疫与 TTL | ✅ | 直连权威 + `norecurse`；TTL 随答案输出 |
| FR-08 递归侧探针 | ✅ | `dns.recursive` |
| FR-09 基线状态机 | ✅ | `dns-trace.sh trace --accept-baseline` |
| FR-10 告警分层/抑制 | ✅（部分） | trigger dependency；Remote Command 未启用 |
| FR-11 DNSSEC | ⬜ 二期 | — |

## 目录结构

```
dns_resolve/
├── template_dns_resolve.yaml      # 模板：item / LLD / trigger prototype / dependency
├── scripts/
│   ├── dns-check.sh               # 核心：selfcheck / discover / check / consistency / recursive
│   └── dns-trace.sh               # 委派链指纹 + baseline + zabbix_sender 推送
├── zabbix_agent2.d/dns.conf       # UserParameter 定义
├── etc/
│   ├── dns-expect.yaml            # 真值表示例（安装后复制到 /etc/zabbix/）
│   └── dns-trace.env.example      # 低频任务环境变量示例
├── systemd/
│   ├── zabbix-dns-trace.service
│   └── zabbix-dns-trace.timer
├── install.sh                     # 探测机安装/预检
└── README.md
```

## 部署

### 0. 前提

- 探测机：Linux，Zabbix Agent 2（≥ 6.0），安装 `dig`（`bind-utils` / `dnsutils`）与 `zabbix_sender`（`zabbix-sender` 包）
- 53 端口出站可达（至少能访问要探测的权威 IP）
- Zabbix Server ≥ 7.0（模板用到 item 级 Timeout；6.0 需删除该字段）

### 1. 探测机安装

```bash
sudo ./install.sh
```

安装脚本会：
- 落位 `dns-check.sh` / `dns-trace.sh` 到 `/usr/local/bin`
- 落位 `dns.conf` 到 `/etc/zabbix/zabbix_agent2.d/`
- 创建 `/var/lib/zabbix/dns-baseline`、`/var/lib/zabbix/dns-resolve`
- 安装并启用 `zabbix-dns-trace.timer`
- 跑一次 `dns-check.sh selfcheck` 预检，然后重启 agent

### 2. 维护真值表

编辑 `/etc/zabbix/dns-expect.yaml`：

```yaml
example.com:
  A: [192.0.2.10, 192.0.2.11]
  AAAA: [2001:db8::10]
  CNAME: [www.example.com]
  MX: [10 mail.example.com]
  TXT: ["v=spf1 -all"]
  negative: [should-not-exist.example.com]
```

规则：
- 顶级键不缩进，必须是**权威区本身的域名**（不是 CNAME 后的目标）
- 记录类型键缩进 2 空格
- 值逗号分隔，`[]` 与引号可省略
- `negative` 为必须返回 `NXDOMAIN` 的名字

一期限制：值按逗号切分，含逗号的 TXT（如部分 SPF 记录）暂不支持；行内 `#` 会被当注释截断。

### 3. 配置低频任务

编辑 `/etc/zabbix/dns-trace.env`：

```bash
ZBX_SERVER=127.0.0.1
ZBX_HOST=zabbix-dns-probe-01   # 必须与 Zabbix 中的 Host name 一致
```

### 4. 导入模板并关联主机

1. Zabbix → **Data collection → Templates → Import**，选择 `template_dns_resolve.yaml`
2. 把 `DNS Resolve Test` 链接到探测机主机
3. 等待 LLD（默认 1h）生成原型项；可手动执行 **Execute now** 加速
4. 检查 `dns.discover` / `dns.discover.domain` 的返回值是否为合法 JSON

## Item / Trigger 说明

| Item | 说明 |
|---|---|
| `dns.selfcheck` | dig / 53 出站 / 期望文件自检（JSON） |
| `dns.selfcheck.ok` | 0/1，失败触发 `DNS probe environment unavailable` |
| `dns.check[{#DOMAIN},{#RTYPE},{#NSIP}]` | 直连权威的判定（JSON） |
| `dns.check.ok` / `.rcode` / `.detail` / `.answers` | 判定、RCODE、差异明细、实际答案集 |
| `dns.consistency[{#DOMAIN},{#RTYPE}]` | 各权威答案集合是否一致 |
| `dns.recursive[{#DOMAIN},{#RTYPE}]` | 递归侧用户视角探针 |
| `dns.trace[{#DOMAIN}]` | Zabbix trapper：由 `dns-trace.sh push` 推送的指纹 JSON |
| `dns.trace.changed` / `.detail` | 指纹是否变化、每跳 NS 集合与新/旧指纹 |

触发器：
- `DNS resolve mismatch` — CRITICAL，内容不符/缺失/多出/负向失败/RCODE 非预期
- `DNS rcode abnormal` — CRITICAL，`SERVFAIL` / `REFUSED` / `FORMERR` / `NOTIMP` / 无响应
- `DNS authority inconsistency` — HIGH，权威间数据分叉
- `DNS delegation chain changed` — HIGH，委派链指纹变化
- `DNS recursive resolve failed` — WARNING，用户视角不可解析
- `DNS probe environment unavailable` — WARNING，抑制上面五条（trigger dependency）

## 手工验证

```bash
export DNS_EXPECT_FILE=/etc/zabbix/dns-expect.yaml

# 探测环境
/usr/local/bin/dns-check.sh selfcheck

# LLD 输出
/usr/local/bin/dns-check.sh discover | jq .
/usr/local/bin/dns-check.sh discover-domain | jq .

# 单目标判定（ok=1 表示与期望一致）
/usr/local/bin/dns-check.sh check example.com A 108.162.195.228

# 负向用例
/usr/local/bin/dns-check.sh check should-not-exist.example.com NX 108.162.195.228

# 权威间一致性
/usr/local/bin/dns-check.sh consistency example.com A

# 委派链指纹（首跑写 baseline，不告警）
/usr/local/bin/dns-trace.sh trace example.com
# 确认无误后接受新基线
/usr/local/bin/dns-trace.sh trace example.com --accept-baseline
```

## 验收用例对应关系

| 用例 | 一期覆盖方式 |
|---|---|
| TC-01 记录少一个 IP | `dns.check.detail` 含 `missing=<IP>`，`ok=0` |
| TC-02 记录多一个 IP | `detail` 含 `unexpected=<IP>`，`ok=0` |
| TC-03 SERVFAIL | `rcode=SERVFAIL`，`DNS rcode abnormal` |
| TC-04 REFUSED | `rcode=REFUSED`，文案含具体 RCODE |
| TC-05 两权威答案不同 | `dns.consistency.ok=0` |
| TC-06 首跑无基线 | `dns-trace.sh` 只写 baseline，`changed=0` |
| TC-07 负向被通配符破坏 | `check ... NX` 返回 `ok=0` |
| TC-08 53 出站被拦 | `selfcheck.ok=0`，仅环境告警（dependency 抑制业务告警） |
| TC-09 权威新增记录立即可见 | 直连权威 + `norecurse`，下个周期即可见 |
| TC-10 TTL 恒定 | `dns.check` JSON 的 `ttl` 字段 |
| TC-11 委派链改动 | `dns-trace.sh` 指纹变化 → `dns.trace.changed=1` → HIGH 告警 |
| TC-12 本地解析器故障 | `check` 使用 `dig @IP`，不依赖本地解析器 |

## 已知限制与二期 TODO

1. **委派链推送依赖 `zabbix_sender` 与 `ZBX_HOST`**：`dns-trace.env` 中的 Host name 必须与 Zabbix 主机名一致，否则 trapper item 收不到数据；`--accept-baseline` 的审批责任人需在评审时明确。
2. **Anycast / GeoDNS**：同一 NS 名在不同 PoP 可能故意返回不同答案，FR-04 会误报。被监控域名若使用分地域解析，应关闭该域的一致性检查，或按地域定义期望。
3. **TTL 判据**：目前只上报 TTL，未做「TTL 与原始值不符」告警。动态记录 TTL 会合法变化，需按域名白名单再启用。
4. **IPv6 NS IP**：探测机若无 IPv6 路由，IPv6 权威 IP 的 `check` 会 `no response`；`dns.consistency` 已忽略不可达权威。可在 `ns_name_ips()` 中按需跳过 AAAA。
5. **TXT 含逗号**：YAML 子集解析器按逗号切分值；含逗号的 TXT 记录需要换真正的 YAML 解析器（二期）。
6. **Remote Command 未启用**：按 NFR-08 保持 `UnsafeUserParameters=0`，未启用 `system.run`。链路快照改为由 systemd timer 主动抓取/归档（二期）。

## 后台执行器（关掉浏览器也执行）

Web 页面的定时任务可以完全脱离浏览器运行：

- 执行器：`scripts/runner.php`（host PHP CLI）
- 启动脚本：`scripts/runner-start.sh`
- 日志：`~/Library/Logs/zabbix-dns-runner.log`
- PID：`/tmp/zabbix-dns-runner.pid`

前提：`compose.zabbix-modules820.yml` 把 Postgres 映射到本机 `127.0.0.1:5433`，并且 host PHP 有 `pdo_pgsql`。

```bash
# 启动（默认 3 秒调度）
./scripts/runner-start.sh

# 停止
kill "$(cat /tmp/zabbix-dns-runner.pid)"
```

页面会读取 `runner_heartbeat`：执行器在线时显示「后台执行器运行中」，页面只刷新状态、不再自己执行；手动「立即执行」仍可用。

告警策略：

- 邮件 SMTP 参数直接取 **Zabbix 媒介类型（Email, type=0）**，模块不再单独维护 SMTP 配置
- 优先使用“已启用且配置了用户名/密码”的 Email 媒体类型，否则取第一个启用的 Email 类型
- 收件人：任务里的告警邮箱；留空时取 Zabbix 用户媒介中第一个启用的 Email 地址
- 任务连续 **2 个周期**失败才发邮件（单次 UDP 丢包不告警）
- 同一任务 **10 分钟**冷却
- 页面与后台执行器用数据库原子 claim，避免重复发信

注意：模块直接使用媒体类型的 SMTP 参数发信，不经过 Zabbix 的 Action/告警记录；如果 Zabbix 用的是 Script 媒体类型（如 `send_163mail.sh`）或 OAuth provider（Gmail/Office365），本模块不会执行它，需要改成普通 SMTP 用户名/密码。

重启 Mac 后执行器不会自动启动；需要开机自启时，把 `runner-start.sh` 配成 launchd / cron 即可。

## 安全

- 脚本以 `zabbix` 用户运行，所有外部命令使用绝对路径
- agent 保持 `UnsafeUserParameters=0`；域名/IP 参数均在安全字符集内
- 不启用 `system.run[*]` / `EnableRemoteCommands`
- 期望值与 baseline 不含凭据；权限 644/755
