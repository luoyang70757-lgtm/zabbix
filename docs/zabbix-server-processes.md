# Zabbix Server 7.0.28 进程架构说明

> 基于 `zabbix/zabbix-server-pgsql:7.0.28-centos` 容器（CentOS Stream 10）
> 生成时间：2026-07-08

---

## 目录

1. [环境概览](#1-环境概览)
2. [进程总览](#2-进程总览)
3. [进程分类详解](#3-进程分类详解)
   - 3.1 [核心管理进程](#31-核心管理进程)
   - 3.2 [配置管理](#32-配置管理)
   - 3.3 [数据采集 — Poller 体系](#33-数据采集--poller-体系)
   - 3.4 [数据处理](#34-数据处理)
   - 3.5 [告警系统](#35-告警系统)
   - 3.6 [自动发现](#36-自动发现)
   - 3.7 [运维维护](#37-运维维护)
   - 3.8 [高可用与扩展](#38-高可用与扩展)
   - 3.9 [ICMP 探测](#39-icmp-探测)
4. [进程架构图](#4-进程架构图)
5. [端口与网络](#5-端口与网络)
6. [配置参考](#6-配置参考)

---

## 1. 环境概览

| 项目 | 内容 |
|---|---|
| 容器镜像 | `zabbix/zabbix-server-pgsql:7.0.28-centos` |
| 操作系统 | CentOS Stream 10 (Coughlan) |
| 运行用户 | `zabbix` (UID 1997) |
| 监听端口 | TCP **10051** |
| 后端数据库 | PostgreSQL，库名 `zabbix` |
| 配置文件 | `/etc/zabbix/zabbix_server.conf` |
| Socket 目录 | `/tmp/` |
| 报警脚本 | `/usr/lib/zabbix/alertscripts` |
| 外部脚本 | `/usr/lib/zabbix/externalscripts` |

---

## 2. 进程总览

容器以 `zabbix_server --foreground` 作为 PID 1 入口进程，采用 **主进程 + 多工作进程 + 线程池** 的混合架构。各模块以独立进程运行，内部通过多线程并行处理，避免单模块瓶颈阻塞全局。

| 指标 | 数据 |
|---|---|
| 主进程 | `zabbix_server` (PID 1) |
| 子进程数 | ~55 个 |
| 总 RSS 内存 | ~400 MB |
| 进程模型 | 多进程 + 多线程（每个关键模块独立进程，进程内线程池） |

---

## 3. 进程分类详解

### 3.1 核心管理进程

| 命令 | PID | 说明 |
|---|---|---|
| `zabbix_server --foreground -c /etc/zabbix/zabbix_server.conf` | 1 | 容器入口进程，加载配置，初始化缓存，派生所有工作子进程 |

### 3.2 配置管理

| 进程 | PID | 数量 | 说明 |
|---|---|---|---|
| **configuration syncer** | 308 | 1 | 定期从 PostgreSQL 同步模板、监控项、触发器、主机等配置到共享内存缓存（`CacheSize=256M`）。同步间隔由 `ConfigFrequency` 控制，默认 10 秒 |
| **configuration syncer worker** | 356 | 1 | 配置同步的辅助进程，负责更新监控项名称等元数据 |
| **service manager** | 307 | 1 | 服务树状态管理，处理服务间的依赖关系和状态传播，计算服务 SLA |

### 3.3 数据采集 — Poller 体系

数据采集是 Zabbix Server 最核心的部分，分为多种采集器以支持不同的监控协议。

#### 主动轮询类

| 进程 | PID | 数量 | 说明 |
|---|---|---|---|
| **poller** (#1~#5) | 330-334 | 5 | **通用轮询器** — 执行 Zabbix agent 被动检查（`agent.ping`, `system.cpu.load` 等），由 `StartPollers` 控制数量 |
| **unreachable poller** (#1) | 335 | 1 | **不可达轮询器** — 专门重试上次连接失败的 agent。不占用常规 poller 的轮询槽位 |
| **agent poller** (#1) | 354 | 1 | **Agent 主动轮询器** — 处理 Zabbix agent **active** 模式（`ServerActive`）的连接请求；内部有独立线程池 |
| **snmp poller** (#1) | 355 | 1 | **SNMP 轮询器** — 执行 SNMP v1/v2c/v3 的 GET / WALK 请求，内部有独立线程池 |
| **http agent poller** (#1) | 353 | 1 | **HTTP agent 轮询器** — 执行 HTTP 类型监控项（`http://...` 请求），支持自定义 Header/Body |
| **http poller** (#1) | 319 | 1 | **传统 HTTP 轮询器** — 执行 Web 场景监控（`Web scenario`），如页面下载时间、正则匹配 |
| **browser poller** (#1) | 320 | 1 | **浏览器轮询器** — 基于 WebDriver 的浏览器场景模拟监控（Zabbix 7.0+ 特性），模拟真实用户操作 |
| **odbc poller** (#1) | 352 | 1 | **ODBC 轮询器** — 通过 ODBC 接口连接数据库执行 SQL 查询式监控 |
| **history poller** (#1~#5) | 343-348 | 5 | **历史数据轮询器** — 从 Zabbix proxy 或有缓存需求的 agent 拉取历史批量数据 |

#### 被动接收类

| 进程 | PID | 数量 | 说明 |
|---|---|---|---|
| **trapper** (#1~#5) | 336-340 | 5 | **陷阱接收器** — 监听 **TCP 10051**，接收 agent (active 模式) 和 proxy 主动推送的监控数据，每个 trapper 独立处理一个连接。由 `StartTrappers` 控制数量 |
| **proxy poller** (#1) | 327 | 1 | **Proxy 轮询器** — 按配置轮询 Zabbix proxy，拉取其缓冲的历史监控数据和事件 |

### 3.4 数据处理

| 进程 | PID | 数量 | 说明 |
|---|---|---|---|
| **preprocessing manager** (#1) | 313 | 1 | **预处理管理器** — 对采集的原始数据执行 **预处理步骤**（JSONPath / XML XPath / 正则提取 / JavaScript 计算 / 单位换算等），内部创建 17 个工作线程 |
| **history syncer** (#1~#4) | 322-325 | 4 | **历史数据同步器** — 将内存缓冲区中的监控数据批量 flush 写入 PostgreSQL。每隔 1 秒写一批。由 `StartHistorySyncers` 控制数量 |

### 3.5 告警系统

| 进程 | PID | 数量 | 说明 |
|---|---|---|---|
| **alert manager** (#1) | 309 | 1 | **告警管理器** — 从告警队列中分发告警，记录发送状态，跟踪重试 |
| **alerter** (#1~#3) | 310-312 | 3 | **告警发送器** — 实际执行告警发送介质（Email / SMS / Webhook / 自定义脚本 / Jabber），3 个并行工作。由 `StartAlerters` 控制数量 |
| **alert syncer** | 342 | 1 | **告警同步器** — 将告警队列状态实时刷新到数据库 |
| **escalator** (#1) | 326 | 1 | **告警升级器** — 执行告警升级规则（如：5 分钟内未确认 → 通知上级主管 → 30 分钟仍未处理 → 通知部门经理） |

#### 邮件发送链路

告警的邮件发送由 **alerter** 进程（PID 310-312）具体执行，流程如下：

```
触发器产生事件 (Event)
     ↓
Action 匹配 → 生成告警 (Alert)
     ↓
alert manager (#1, PID 309) ── 从告警队列出队，分发给空闲的 alerter
     ↓
alerter (#1~#3, PID 310-312) ── 根据告警介质类型执行发送
     ├── Email       → 直连 SMTP 服务器发送邮件
     ├── Webhook     → HTTP POST 请求到指定 URL
     ├── SMS         → 调用短信网关脚本
     └── 自定义脚本   → 执行 /usr/lib/zabbix/alertscripts/ 下的脚本
```

> **说明：** 邮件发送具体走哪条路径，取决于 Zabbix Web 前台 **Administration → Media types** 中配置的告警媒介类型。如果是内置的 Email 类型，alerter 进程会直接建立 SMTP 连接发信；如果是"脚本"类型，则会调用 `AlertScriptsPath`（`/usr/lib/zabbix/alertscripts/`）下的脚本处理。<EFBFBD>|

### 3.6 自动发现

| 进程 | PID | 数量 | 说明 |
|---|---|---|---|
| **discovery manager** (#1) | 321 | 1 | **网络发现管理器** — 执行网络发现规则（IP 段扫描、服务探测、Zabbix agent 发现等），自动添加/删除主机。内部创建 5 个工作线程 |
| **lld manager** (#1) | 314 | 1 | **低级别发现管理器** — Low-Level Discovery，根据发现的实体（磁盘分区、网络接口、CPU 核、文件系统等）自动创建监控项和触发器 |
| **lld worker** (#1~#2) | 315-316 | 2 | **LLD 发现工作进程** — 具体执行发现规则，2 个并行 worker |

### 3.7 运维维护

| 进程 | PID | 数量 | 说明 |
|---|---|---|---|
| **housekeeper** | 317 | 1 | **数据清理器** — 按保留策略（History / Trends 存储时间）删除过期数据。执行间隔由 `HousekeepingFrequency` 控制，默认每小时运行一次 |
| **trigger housekeeper** | 350 | 1 | **触发器问题清理器** — 清理已恢复（PROBLEM → OK）的问题事件记录，每 60 秒运行一次 |
| **timer** (#1) | 318 | 1 | **定时器** — 处理维护周期（Maintenance Period）的启用/禁用、触发依赖计算、自动升级、周期性动作等定时任务 |
| **self-monitoring** | 328 | 1 | **自监控进程** — 收集 Zabbix Server 自身的性能指标（如：队列中等待的值数量、进程繁忙百分比、缓存使用率等），这些数据可通过 `zabbix[xxx]` 内部监控项查看 |
| **task manager** | 329 | 1 | **任务管理器** — 执行由 Action 触发的远程命令（Remote Command），包括 agent 远程执行脚本和全局脚本 |

### 3.8 高可用与扩展

| 进程 | PID | 数量 | 说明 |
|---|---|---|---|
| **ha manager** | 306 | 1 | **HA 管理器** — 高可用集群管理。当 Zabbix Server 配置 HA 集群时，负责节点间心跳检测、角色切换（Active/Standby）。当前节点为 Active |
| **proxy group manager** (#1) | 361 | 1 | **Proxy 组管理器** — 管理 Proxy 组的负载均衡与故障切换（Zabbix 6.4+ 特性） |
| **availability manager** (#1) | 349 | 1 | **可用性管理器** — 计算主机/接口的可用性百分比并更新到数据库 |

### 3.9 ICMP 探测

```
icmp pinger (#1)
  └─ sh -c "/usr/sbin/fping -C3 -i0 ..."
      └─ /usr/sbin/fping -C3 -i0
```

| 进程 | PID | 说明 |
|---|---|---|
| **icmp pinger** (#1) | 341 | **ICMP Ping 进程管理器** — 管理 fping 子进程执行 Ping 探测。`-C3` 表示每个目标发 3 个包，`-i0` 为最小间隔 |

> **注意：** ICMP 监控需要容器具有 `NET_RAW`  capability。实际执行 ICMP 请求的是 `fping` 二进制，而非 `ping` 命令。

---

## 4. 进程架构图

```
┌─────────────────────────────────────────────────────────────────┐
│                     zabbix_server (PID 1)                        │
│                     ──── 入口进程 ────                            │
│              --foreground -c /etc/zabbix/zabbix_server.conf      │
└────────────────┬────────────────┬────────────────┬───────────────┘
                 │                │                │
     ┌───────────┴───┐     ┌─────┴──────┐      ┌──┴──────────┐
     │   配置管理层    │     │  数据采集层  │      │  数据处理层   │
     ├───────────────┤     ├────────────┤      ├─────────────┤
     │ configuration │     │  poller #1~5  │      │ preprocessing│
     │   syncer      │     │  agent pol. │      │   manager   │
     │ service mgr   │     │  snmp pol.  │      │ (17 threads) │
     │ config worker │     │  http agent │      ├─────────────┤
     └───────────────┘     │  http pol.  │      │ history     │
                           │  browser pol│      │ syncer #1~4 │
        ┌───────────┐      │  odbc pol.  │      └─────────────┘
        │  被动接收   │      │  hist pol.  │
        ├───────────┤      │  unreach pol│
        │ trapper#1~5│      └──────┬───────┘        ┌───────────┐
        │ proxy pol.│             │                │  告警系统   │
        └───────────┘             │                ├───────────┤
                                  │                │ alert mgr │
        ┌───────────┐      ┌──────┴───────┐      │ alerter#1~3│
        │ 自动发现   │      │  ICMP 探测    │      │ alert sync│
        ├───────────┤      ├────────────┤      │ escalator  │
        │ discovery │      │ icmp pinger │      └───────────┘
        │  manager  │      │    → fping  │
        │ lld mgr   │      └────────────┘        ┌───────────┐
        │ lld wrk#1~2│                            │  维护层    │
        └───────────┘                            ├───────────┤
                                                 │ housekeeper│
        ┌───────────┐      ┌────────────┐      │ trig.house│
        │  高可用    │      │ 自监控/任务  │      │ timer     │
        ├───────────┤      ├────────────┤      │ task mgr  │
        │ ha mgr    │      │ self-monit │      └───────────┘
        │ proxy grp │      │ task mgr   │
        │ avail mgr │      └────────────┘
        └───────────┘
```

---

## 5. 端口与网络

| 端口 | 协议 | 绑定地址 | 进程 | 用途 |
|---|---|---|---|---|
| **10051** | TCP | `0.0.0.0:10051` (IPv4) / `[::]:10051` (IPv6) | `zabbix_server` | Zabbix trapper — 接收 agent/proxy 主动推送的数据 |
| 5432 | TCP | postgres 容器 | — | 连接 PostgreSQL 数据库（客户端连接，非监听端口） |

### 网络拓扑

```
Browser/Client          Zabbix Agent (Active)       Zabbix Proxy
      │                        │                        │
      │  HTTP:8080              │  TCP:10051              │  TCP:10051
      ▼                        ▼                        ▼
┌──────────┐           ┌──────────────┐         ┌──────────────┐
│  zabbix  │           │  zabbix-server  │◄──────┤  PostgreSQL  │
│   web    │           │   TCP:10051      │       │    DB        │
│  nginx   │           │   +              │──────►│              │
│  php-fpm │           │   采集/处理进程    │       │  zabbix 库   │
└──────────┘           └────────────────┘       └──────────────┘

Zabbix Agent (Passive)       Zabbix Web Service
      │                             │
      │  zabbix_server poller       │  HTTP:10053/report
      ▼                             ▼
┌──────────────┐           ┌────────────────┐
│  zabbix      │           │  zabbix-web-    │
│  agent       │           │  service        │
│  TCP:10050   │           │  (浏览器渲染)     │
└──────────────┘           └────────────────┘
```

---

## 6. 配置参考

| 配置项 | 当前值 | 说明 | 关联进程 |
|---|---|---|---|
| `CacheSize` | 256M | 共享内存缓存大小 | configuration syncer, poller 等 |
| `StartPollers` | 5 (默认) | 普通轮询器数量 | poller #1~#5 |
| `StartTrappers` | 5 (默认) | Trapper 进程数 | trapper #1~#5 |
| `StartHistorySyncers` | 4 (默认) | 历史数据同步器数量 | history syncer #1~#4 |
| `StartAlerters` | 3 (默认) | 告警发送器数量 | alerter #1~#3 |
| `ConfigFrequency` | 10 (默认) | 配置同步间隔（秒） | configuration syncer |
| `HousekeepingFrequency` | 1 (默认) | 数据清理执行频率（小时） | housekeeper |

> 以上默认值适用于未显式覆盖的场景。实际配置可通过 `docker exec zabbix-server grep '^[A-Z]' /etc/zabbix/zabbix_server.conf` 查看。

---

## 附录：查看命令速查

```bash
# 查看所有 Zabbix 进程
ps -eo user,pid,ppid,%cpu,%mem,rss,vsz,stat,start,args --sort=pid | grep zabbix

# 查看进程树
pstree -p -a zabbix

# 查看监听端口
netstat -tnlp

# 查看配置文件
grep '^[A-Z]' /etc/zabbix/zabbix_server.conf

# 查看 Zabbix server 内部监控
# （需通过 Zabbix Web → 监控项 → zabbix[xxx] 系列键值查看）

# 实时查看进程 CPU/内存
top -u zabbix

# 查看各进程的线程数
ps -eLf | grep zabbix | wc -l
```
