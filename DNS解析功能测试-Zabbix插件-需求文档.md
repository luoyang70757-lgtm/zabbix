# 需求文档：DNS 解析功能测试 Zabbix 插件

| 项 | 内容 |
|---|---|
| 文档名称 | DNS 解析功能测试插件（Zabbix）需求说明书 |
| 版本 | v0.1（需求基线，待评审） |
| 状态 | 待确认（见第 10 章 未决问题） |
| 关联材料 | 本目录 `hostlookuper   dig trace  .txt`（既有方案草稿） |

---

## 1. 背景

现有草稿方案（`hostlookuper` 高频探测 + `dig +trace` 低频基线比对）只解决了「权威 NS 是否存活、是否报错」：

- `hostlookuper` 源码中只解析 `TypeA`，且 `hostlookuper_dns_errors_total` **仅在传输层失败（`err != nil`）时自增**；服务端返回 `SERVFAIL` / `REFUSED` / 空答案 / `NXDOMAIN` 全部被视为「正常」；
- 草稿中负责「内容正确性」的 `dig +trace` 脚本**只有文字描述，没有代码**；
- 现网已有 Zabbix 体系，不希望为 DNS 拨测再引入 Prometheus/VM + 独立 exporter。

因此需要把「**DNS 解析功能测试**」这一能力以 Zabbix 可交付形态落地。

## 2. 目标

在 Zabbix 体系内提供一套**可导入即用**的插件包，持续验证「某域名在权威 DNS 上是否解析出**符合预期**的记录」，并在偏离预期时产生分层告警。

### 2.1 成功判定（Definition of Done）

1. 导入模板 + 执行安装脚本后，Zabbix 中自动出现该域名的探测项、权威发现规则与告警规则；
2. 能对 6 类故障给出**明确失败信号**（而非静默）：记录缺失、记录多出、RCODE 异常、权威间不一致、委派链变更、与期望值不符；
3. 探测链路**不经过任何缓存**，且可用 TTL 字段自证；
4. 人工注入一次故障（改一条测试记录）能在 ≤ 2 个采集周期内被检出并在回滚后自动恢复。

## 3. 术语定义

> 本章用于消除歧义：本需求中的「解析功能测试」**不等于**「DNS 服务活着」。

| 术语 | 定义 |
|---|---|
| **可用性探测** | 权威服务器是否应答、延迟是否正常。**不做内容判定** |
| **解析功能测试**（本需求对象） | 查询是否返回 `NOERROR`、返回的记录集合是否**等于人工确认的期望值**、各权威是否一致、委派链是否完好。**内容正确性是判据核心** |
| **漂移检测（基线比对）** | 「今天与昨天是否相同」。**仅为辅助手段，不能替代正确性判定**：若首次播种时数据已错，基线会把错误固化并长期绿灯 |
| **期望值（真值表）** | 人工确认过的记录白名单（来源：CMDB / IaC / 应用负责人确认），是 `FR-01`/`FR-02` 的唯一判据来源 |
| **负向用例** | 断言一个**不应存在**的名字必须返回 `NXDOMAIN`，用于发现通配符误配、zone 泄漏 |

## 4. 范围

### 4.1 范围内

- 域名解析正确性（A / AAAA / CNAME / MX / TXT / SOA）
- 权威 NS 逐 IP 交叉一致性
- 委派链（根 → TLD → 权威）指纹与变更检测
- 负向用例（NXDOMAIN 断言）
- 用户视角（递归侧）可用性探针
- 告警分层、抑制、变更窗口、故障时链路快照归档
- 交付物：Zabbix 模板 + 探测脚本 + 安装脚本 + 文档

### 4.2 范围外

- DNSSEC 链验证（列为二期可选，见 `FR-11`）
- 递归服务器缓存命中率、容量与性能趋势
- 内网自建 DNS 的配置审计、日志审计
- Web UI 页面（前端 module，二期可选）
- Zabbix agent 2 的 Go 原生 loadable plugin 形态（决策理由见 `NFR-07`）

## 5. 功能需求

### FR-01 正向解析正确性（核心）

对配置的每个 `(域名, 记录类型)`，直连每个权威 NS IP 执行 `+norecurse` 查询，将 ANSWER 段中该类型的记录值规范化（去 TTL、排序、去重）后与真值表做**双向集合比对**：

- 缺少任一期望值 → FAIL
- 出现任一期望之外的记录 → FAIL（劫持 / 脏记录 / 误配）
- 期望为空而实际非空（或反之）→ FAIL

输出：`0/1` 判定 + 差异明细（`missing=...` / `unexpected=...`）。

**验收**：期望 2 个 IP、实际返回 1 个 → FAIL 且明细含 `missing=<IP>`；实际返回 3 个 → FAIL 且明细含 `unexpected=<IP>`。

### FR-02 负向用例

对配置的「不应存在」名字断言 `NXDOMAIN`；返回 `NOERROR`（含空答案，可能因通配符或宽松匹配）即 FAIL。

**验收**：把某记录改为通配符 `*` 后，负向用例必须在下一个采集周期转 FAIL。

### FR-03 RCODE 可见性

逐查询上报 RCODE 字符串，`SERVFAIL` / `REFUSED` / `FORMERR` / `NOTIMP` 必须可告警；**不得压缩为「成功/失败」二值**。

**验收**：对权威注入一次 `REFUSED`（如临时 ACL）→ 告警文案中可见具体 RCODE。

### FR-04 权威间一致性

同一 `(域名, 类型)` 在所有已发现权威 IP 上的规范化答案集合必须完全相同；不一致 → 独立告警（优先级高于「解析失败」，因为它意味着权威侧数据分叉）。

### FR-05 权威 NS 自动发现

查询权威 NS 记录 → 解析各 NS 的 A/AAAA → 生成探测目标，通过 Zabbix LLD 自动建原型项；同时保存 NS 名与 IP 的映射，供「按 NS 名聚合」使用（Anycast 下单 NS 多 IP，见 `NFR-06`）。

**验收**：权威 IP 变更后 LLD 自动增删原型项，无需手工改模板。

### FR-06 委派链指纹与变更检测

自行迭代（根 → TLD → 权威）获取每跳 NS 集合，规范化后取哈希：

- **不得**包含交互服务器地址（实测同一域名连续 3 次 `+trace`，选中根服务器在 `d.`/`l.root-servers.net` 间跳变，会导致指纹抖动）；
- **不得**包含第 1 跳的本地递归响应（macOS 实测 `dig +trace` 首跳询问本地解析器 `1.1.1.1`，而非根服务器）。

指纹变化 → 告警并附新旧哈希。

### FR-07 缓存免疫与自证

- 所有正确性判定必须**直连权威 IP 且 RD=0**（`+norecurse` / 不加 `rdflag`）；禁止使用系统解析器、禁止用主机名作为探测目标（主机名会经本地解析器并命中本地缓存）；
- 每次查询采集 TTL；TTL 与期望原始值不符 → 输出「疑似命中缓存或视图漂移」告警（TTL 是「是否吃到缓存」的天然探针：直连权威每次返回原始 TTL，命中缓存则递减或偏小）。

**验收**：在权威新增记录后，**首个采集周期**（远小于 TTL）即可见；同一目标连续采集 TTL 恒定。

### FR-08 用户视角（递归侧）探针

独立一组目标走**真实递归**（保留缓存、不 flush、不穿透），回答「用户此刻能否解析」。该指标仅用于确认影响面与恢复判定，**不参与内容正确性判定**。

### FR-09 基线状态机（漂移检测，辅助）

- 首次运行只写入基线（指纹 + 答案集），不告警；
- 后续运行与基线比对，变化时告警并携带新旧值；
- 基线由脚本自管文件（`/var/lib/zabbix/dns-baseline.json`），**不得**依赖 Zabbix item 历史（历史保留期到期即失效）；
- 基线变更必须可人工确认（提供 `--accept-baseline`）。

### FR-10 告警分层、抑制与联动

| 分层 | 信号 | 处置 |
|---|---|---|
| 探测健康 | 脚本自检失败（`dig` 不可用 / 53 出站不通 / 超时） | warning，独立通道，**抑制**同源业务告警 |
| 权威可用性 | 传输失败 / 非 NOERROR RCODE 持续 | critical |
| 内容与链路 | 与期望值不符 / 权威不一致 / 指纹变化 / 负向用例失败 | critical，附链路快照 |

- 抑制：Zabbix **trigger dependency**（自检失败抑制权威层）+ **Maintenance**（变更窗口）。
- 联动：内容/可用性告警 firing 时，**Action Operation → Remote Command** 触发一次完整委派链抓取并归档。
- 变更窗口长度 = 受影响记录的 **TTL 最大值 + 采集间隔 + 余量**，不得使用固定时长。

### FR-11（二期可选）DNSSEC 校验

采集 `flags`（`AD` 位）与 `RRSIG` 存在性，做「签名缺失 / 过期」告警。不在一期范围。

## 6. 非功能需求

| 编号 | 要求 |
|---|---|
| **NFR-01 形态决策** | 交付形态为 **Zabbix 模板（壳）+ UserParameter/外部脚本（芯）** 的组合包；不采用 agent2 Go loadable plugin |
| **NFR-02 版本兼容** | 模板 YAML 导入需 Zabbix ≥ 6.0；使用 `net.dns.get` 需 agent 2 ≥ 6.0；item 级 Timeout Override 需 ≥ 7.0。目标版本须评审时锁定 |
| **NFR-03 超时** | agent 全局 `Timeout` 默认 3s。脚本须内部并发（≥4）且总耗时 < 3s；或对相关 item 使用 item 级 Timeout Override（1–600s）。**禁止**为省事放宽全局 Timeout |
| **NFR-04 采集频率与负载** | 高频探针 30–60s/目标；LLD 发现 1h；委派链抓取 5–15min（独立 systemd timer + `zabbix_sender` 推 trapper item，**不得**放入 agent 采集路径） |
| **NFR-05 探测机前提** | 需 53 端口出站 + `dig` 可用 + `zabbix` 用户可读写状态目录。启动做连通性预检，**预检失败时不得产生 DNS 业务告警**，只发「探测环境不可用」 |
| **NFR-06 多 vantage 与 Anycast** | 任一 NS 名可能对应多个 Anycast IP（实测 `hera.ns.cloudflare.com` → 3 个 IP）。「多目标同时失败」判定必须**按 NS 名/提供商聚合**，不得按 IP 计数（否则单 NS 故障会被误判为探测节点故障） |
| **NFR-07 不使用 Go 原生插件** | agent2 loadable plugin 为 Go 编译的共享库，与 agent2 构建版本绑定，Windows 仅支持预编译 MSI。本项目目标量为「几十到几百个探测目标」，fork 脚本完全够用；Go 插件只会带来升级期的重编成本 |
| **NFR-08 安全** | 脚本以 `zabbix` 用户运行，绝对路径，`UnsafeUserParameters` 保持 0；真值表与基线文件权限 644/755，不得包含凭据 |
| **NFR-09 可观测性** | 所有判定必须输出可读明细（缺失/多出记录、RCODE、TTL、缓存提示、失败跳次），便于 on-call 直接排障 |
| **NFR-10 可移植** | Linux 生产 + macOS 开发验证；统一用 `dig` 显式 `@IP`，不依赖平台解析器行为 |

## 7. 交付物清单

| # | 文件 | 说明 |
|---|---|---|
| 1 | `template_dns_resolve.yaml` | 模板：LLD + 探测项 + 9 条触发器 + 宏 + trigger dependency |
| 2 | `scripts/dns-check.sh` | 核心：双向比对、负向用例、逐 NS 交叉、委派链指纹、TTL 校验、并发、自检 |
| 3 | `scripts/dns-trace.sh` | 低频委派链抓取 + 指纹计算 + 归档 |
| 4 | `zabbix_agent2.d/dns.conf` | `UserParameter` 定义 |
| 5 | `etc/dns-expect.yaml` | 真值表（人工确认后生效） |
| 6 | `systemd/zabbix-dns-trace.{service,timer}` | 低频任务调度 |
| 7 | `install.sh` | 落位脚本/权限/agent 配置/预检 |
| 8 | `README.md` | 安装、验收、排障、已知限制 |

## 8. 验收测试用例

| 编号 | 场景 | 期望 |
|---|---|---|
| TC-01 | 记录少一个 IP | FAIL，明细 `missing=<IP>` |
| TC-02 | 记录多一个陌生 IP | FAIL，明细 `unexpected=<IP>` |
| TC-03 | 权威返回 SERVFAIL | critical，文案含 `SERVFAIL` |
| TC-04 | 权威拒绝查询（ACL） | critical，文案含 `REFUSED` |
| TC-05 | 两个权威答案不同 | 「权威间不一致」告警 |
| TC-06 | 首跑（无基线文件） | 只写基线，无告警 |
| TC-07 | 负向用例被通配符破坏 | FAIL |
| TC-08 | 探测机 53 出站被拦 | 只报「探测环境不可用」，**无** DNS 业务告警 |
| TC-09 | 权威新增记录后立即探测 | 首个周期即见（证明无缓存） |
| TC-10 | 同一目标连续采集 | TTL 恒定 = 原始值 |
| TC-11 | 委派链被改动 | 指纹告警并附新旧哈希 |
| TC-12 | 探测机本地解析器故障 | `dig @IP` 仍可执行（不依赖本地解析器） |

## 9. 风险与依赖

| 类型 | 描述 | 缓解 |
|---|---|---|
| 风险 | 单探测点 = 检测质量天花板；Anycast 下只测到本网络路由到的 PoP | 至少 2 个异地探测机；加一条公共递归作为阴性对照 |
| 风险 | 真值表维护成本高（无 CMDB 时） | 一期支持「由权威当前答案生成初稿」，但**必须人工确认**后生效 |
| 风险 | 告警 flapping 导致链路抓取风暴 | Remote Command 按 trigger fingerprint 去重（同一告警 10min 内只抓一次） |
| 风险 | 答案集文本项带来存储与展示开销 | 仅关键域名保留文本项，其余只留 0/1 判定 |
| 依赖 | 任一 NS 名对应多个 IP，不能写死 | 由 LLD 覆盖，IP 变更由 `FR-05` 自动跟进 |
| 依赖 | 权威侧 RRL 限流 | 实测 30s × 6 目标可忽略；单目标不加秒级频率 |

## 10. 未决问题（评审需给结论）

1. **被监控域名清单**及各类型期望值来源（CMDB / 人工确认 / 从权威当前答案起草后确认）。
2. **目标 Zabbix 版本**（6.0 / 7.0 / 7.4）→ 决定是否用 item 级 Timeout、`net.dns.get`、模板 YAML 格式。
3. **采集间隔基线**：30s 或 60s（影响告警 `for` 时长与误报率）。
4. **探测机数量与位置**（是否引入第二 vantage 与阴性对照目标）。
5. 是否需要二期 DNSSEC（`FR-11`）与前端 module 页面。
6. 变更窗口与基线的审批责任人（谁有权执行 `--accept-baseline`）。

## 11. 附录：已验证事实（决策依据）

以下结论来自源码核对、官方文档与本机实测，用于避免重复争论：

| # | 事实 | 来源 |
|---|---|---|
| 1 | `hostlookuper` 仅查询 `TypeA`；`errors_total` 仅在 `err != nil` 时自增，非 NOERROR RCODE 不计错 | `postfinance/hostlookuper` `main.go` |
| 2 | `hostlookuper` 默认延迟桶为 VictoriaMetrics `vmrange`，但存在 `-prom-histogram` 开关可输出原生 `le` 桶 | 同上 + `doc/example_metrics` |
| 3 | `categraf inputs/dns_query` 将非 NOERROR 记为 error 并导出 `dns_query_rcode_value`；延迟为单值 `dns_query_time_ms`（无直方图兼容问题） | `flashcatcloud/categraf` 源码 |
| 4 | 该插件实际指标名 `dns_query_result_code` 与官方集成包内置告警所用 `dns_query_result_value` 不一致（内置 2 条告警不生效）；`expect_query_ips` 只检测「多出的 IP」，检测不出「期望 IP 缺失」 | 同上 + `ccfos/nightingale` `integrations/Dns_Query` |
| 5 | Zabbix `net.dns[]` 仅返回 0/1，无法区分 SERVFAIL/REFUSED/无响应 | Zabbix 官方手册 |
| 6 | Zabbix `net.dns.perf[]` 在服务端返回错误码时返回**响应耗时**而非 0（看起来健康） | 同上 |
| 7 | Zabbix `net.dns.get[]`（agent 2）返回 JSON，含 `response_code` / `query_time` / `flags`(RD/AD) / `answer_section`(含 ttl) / `zbx_error_code`，并支持 `rdflag,edns0,dnssec` 等参数 | 同上 |
| 8 | Zabbix agent 全局 `Timeout` 默认 3s；item 级 Timeout Override 范围 1–600s | 同上 |
| 9 | Zabbix agent 2 loadable plugin 为 Go 编译的共享库、需独立安装，Windows 仅 MSI | 同上 |
| 10 | macOS `dig +trace` 首跳询问本地递归（实测 3/3 经 `1.1.1.1`），选中根服务器在 `d.`/`l.` 间跳变 → 指纹不可包含 server 地址 | 本机实测 |
| 11 | Cloudflare 每个 NS 名对应 3 个 Anycast IP（`hera`/`elliott` 共 6 个探测目标），直连 `+norecurse` 返回 `TTL=300` 原始值 | 本机实测 |
