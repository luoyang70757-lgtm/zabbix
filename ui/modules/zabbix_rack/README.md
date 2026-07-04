# Zabbix Rack Plugin — 机柜管理插件说明文档

> 适用于 Zabbix 6.x / 7.x
> 模块路径: `ui/modules/zabbix_rack/`
> 数据存储: `rack_room` + `rack_rack` 数据库表 (通过 Zabbix DB API)
> 最后更新: 2026-07-04

---

## 目录

1. [概述](#1-概述)
2. [功能特性](#2-功能特性)
3. [文件结构](#3-文件结构)
4. [数据流架构](#4-数据流架构)
5. [核心模块详解](#5-核心模块详解)
6. [数据库](#6-数据库)
7. [视图与交互设计](#7-视图与交互设计)
8. [API 接口清单](#8-api-接口清单)
9. [安装要求](#9-安装要求)
10. [注意事项](#10-注意事项)

---

## 1. 概述

Zabbix Rack 是一个 Zabbix 前端模块，提供 **数据中心机柜可视化管理** 功能。通过该插件，运维人员可以：

- 管理机房（Room）和机柜（Rack）的配置信息（数据库存储）
- 将 Zabbix 监控的主机分配到机柜的指定 U 位
- 以图形化方式查看机柜正面视图，直观了解设备分布
- 实时查看主机的告警状态，按严重程度着色显示

插件利用 Zabbix 主机的 **标签（Tags）** 机制实现主机与机柜位置的关联，无需额外修改数据库表结构。

---

## 2. 功能特性

| 功能 | 说明 |
|------|------|
| **机房管理** | 添加、编辑、删除机房，支持名称和描述 |
| **机柜管理** | 添加、编辑、删除机柜，支持自定义高度（1–60U，默认 42U） |
| **主机分配** | 将 Zabbix 主机分配到指定机柜的 U 位位置，支持多 U 设备 |
| **U 位冲突检测** | 后端自动检测 U 位重叠，避免冲突分配 |
| **机柜可视化** | 深色背景的机柜正面视图，显示 U 位编号和设备名称 |
| **多 U 设备** | 占用多个 U 位的设备在起始位居中显示名称，中间位透明一体 |
| **概览模式** | 未选机柜时以卡片网格展示整个机房的所有机柜 |
| **迷你可视化** | 概览卡片中包含机柜占用情况的迷你条状图 |
| **告警联动** | U 位设备根据 Zabbix 告警严重程度实时着色（六色标准） |
| **告警自动刷新** | 前端每 30 秒轮询刷新告警状态，无需手动刷新页面 |
| **告警弹窗** | 点击 U 位设备的告警徽章可查看该主机的所有活跃告警详情 |
| **主机悬停提示** | 鼠标悬停在设备上显示主机名、IP、主机组、位置、状态 |
| **搜索筛选** | 支持按主机名搜索、按机房和机柜下拉筛选 |
| **多语言** | 支持简体中文（zh_CN）和英文（en_US） |
| **版本兼容** | 兼容 Zabbix 6.0 / 7.0+ / 7.4+ |
| **响应式布局** | 适配大屏、中屏、平板、手机等多种屏幕尺寸 |

---

## 3. 文件结构

```
ui/modules/zabbix_rack/
├── Module.php                              # 模块入口，注册菜单 + 自动建表/迁移
│
├── actions/                                # 控制器层（MVC-C）
│   ├── RackView.php                        # 机柜视图控制器
│   ├── RackManage.php                      # 机柜配置管理控制器
│   ├── RackSave.php                        # 机柜保存（JSON API）
│   ├── RackDelete.php                      # 机柜删除（JSON API）
│   ├── RackProblemsRefresh.php             # 告警批量刷新（JSON API）
│   ├── RoomSave.php                        # 机房保存（JSON API）
│   ├── RoomDelete.php                      # 机房删除（JSON API）
│   ├── HostAssign.php                      # 主机分配到机柜（JSON API）
│   ├── HostRemove.php                      # 从机柜移除主机（JSON API）
│   ├── HostProblems.php                    # 单主机告警详情（JSON API）
│   └── HostsGet.php                        # 获取可分配主机列表（JSON API）
│
├── lib/                                    # 核心逻辑层
│   ├── RackConfig.php                      # 机房/机柜配置 CRUD（数据库版，通过 Zabbix DB API）
│   ├── HostRackManager.php                 # 主机-机柜关联管理（通过 Zabbix Tags）
│   ├── DbSetup.php                         # 自动建表 + config.json 数据迁移
│   ├── LanguageManager.php                 # 国际化翻译管理器
│   ├── ViewRenderer.php                    # 视图渲染器（兼容 Zabbix 6/7）
│   └── ZabbixVersion.php                   # Zabbix 版本检测工具类
│
├── views/                                  # 视图层（PHP 模板）
│   ├── rack.view.php                       # 机柜可视化视图页面（含内联 CSS + JS）
│   └── rack.manage.php                     # 机柜配置管理页面（含内联 CSS + JS）
│
├── data/                                   # 已废弃（旧版 config.json 用做迁移源）
│   └── config.json                         # 旧版数据，首次访问自动迁移后不再使用
│
└── README.md                               # 本文档
```

---

## 4. 数据流架构

```
┌─ 用户浏览器 ─────────────────────────────────────────────────┐
│                                                              │
│  rack.view.php  ←────────  GET rack.view  ──── RackView.php  │
│  rack.manage.php ←───────  GET rack.manage ─── RackManage.php │
│       │                                                      │
│       │  AJAX (Fetch API)                                    │
│       ├── POST room.save        → RoomSave.php        → JSON │
│       ├── POST room.delete      → RoomDelete.php      → JSON │
│       ├── POST rack.save        → RackSave.php        → JSON │
│       ├── POST rack.delete      → RackDelete.php      → JSON │
│       ├── POST host.assign      → HostAssign.php      → JSON │
│       ├── POST host.remove      → HostRemove.php      → JSON │
│       ├── POST host.problems    → HostProblems.php    → JSON │
│       ├── GET  hosts.get        → HostsGet.php        → JSON │
│       └── GET  rack.problems.refresh → ProblemsRefresh → JSON │
│                                                              │
└──────────────────────────────────────────────────────────────┘
         │
         ▼
┌─ 后端核心逻辑 ──────────────────────────────────────────────┐
│                                                             │
│  RackConfig.php (数据库版 — 通过 Zabbix DB API)              │
│    ├── rack_room 表  ←── 机房 CRUD                          │
│    └── rack_rack 表  ←── 机柜 CRUD (FK → rack_room)        │
│                                                             │
│  DbSetup.php (自动建表 + 首次迁移)                           │
│    ├── checkTables()  → 自动创建 rack_room / rack_rack      │
│    └── autoMigrate()  → 从旧 data/config.json 导入数据       │
│                                                             │
│  HostRackManager.php (Zabbix API 操作)                      │
│    ├── API::Host()->get()            读取主机 + 标签         │
│    ├── API::Host()->update()         写入机柜标签            │
│    ├── API::Problem()->get()         读取活跃告警           │
│    ├── API::Trigger()->get()         过滤禁用触发器          │
│    ├── API::HostGroup()->get()       读取主机组              │
│    └── 标签: rack_room / rack_name / rack_u_start / u_end    │
│                                                             │
│  ZabbixVersion.php → 检测 6.0 / 7.0+ 差异                   │
│  LanguageManager.php → 多语言翻译                           │
│  ViewRenderer.php → 兼容渲染                                │
│                                                             │
└──────────────────────────────────────────────────────────────┘
```

### Action 映射表

| URL | 方法 | Action | 用途 |
|-----|------|--------|------|
| `zabbix.php?action=rack.view` | GET | RackView | 显示机柜可视化页面 |
| `zabbix.php?action=rack.manage` | GET | RackManage | 显示机房/机柜管理页面 |
| `zabbix.php?action=rack.problems.refresh&hostids=...` | GET | RackProblemsRefresh | 批量刷新主机告警状态 |
| `zabbix.php?action=hosts.get[&groupid=][&search=]` | GET | HostsGet | 获取可分配主机列表 |
| `zabbix.php` (action=room.save) | POST | RoomSave | 新增/更新机房 |
| `zabbix.php` (action=room.delete) | POST | RoomDelete | 删除机房 |
| `zabbix.php` (action=rack.save) | POST | RackSave | 新增/更新机柜 |
| `zabbix.php` (action=rack.delete) | POST | RackDelete | 删除机柜 |
| `zabbix.php` (action=host.assign) | POST | HostAssign | 分配主机到 U 位 |
| `zabbix.php` (action=host.remove) | POST | HostRemove | 从机柜移除主机 |
| `zabbix.php` (action=host.problems) | POST | HostProblems | 获取单个主机的告警详情 |

---

## 5. 核心模块详解

### 5.1 数据存储 — RackConfig（数据库版）

机房和机柜配置存储在 Zabbix 数据库的 `rack_room` 和 `rack_rack` 表中（通过 Zabbix DB API `DBselect` / `DBexecute` / `get_dbid`）。

> **v1.1.0 迁移说明**：旧版使用 `data/config.json` 文件存储，新版自动在首次访问时建表并将 `config.json` 数据迁移到数据库。迁移后配置文件不再使用，可安全删除。

#### 核心方法

| 方法 | 功能 |
|------|------|
| `getRooms()` | 获取所有机房列表 |
| `getRoom(roomId)` | 获取单个机房信息 |
| `saveRoom(room)` | 新增/更新机房（无 `id` → 新增，有 `id` → 更新） |
| `deleteRoom(roomId)` | 删除机房（级联删除所属机柜） |
| `getRacks(roomId?)` | 获取机柜列表（可选按机房过滤） |
| `getRack(rackId)` | 获取单个机柜信息 |
| `saveRack(rack)` | 新增/更新机柜（默认高度 42U） |
| `deleteRack(rackId)` | 删除机柜 |
| `searchRacks(keyword)` | 按名称或机房名搜索机柜 |

### 5.2 主机关联 — HostRackManager

主机与机柜的关联通过 **Zabbix 主机标签（Tags）** 实现，无需额外数据库表。

#### 标签约定

| 标签名 | 类型 | 说明 | 示例 |
|--------|------|------|------|
| `rack_room` | string | 机房名称（与 `rack_room.name` 对应） | `"数据中心A"` |
| `rack_name` | string | 机柜名称 | `"R01"` |
| `rack_u_start` | string (数字) | 设备起始 U 位 | `"1"` |
| `rack_u_end` | string (数字) | 设备结束 U 位 | `"4"` |

#### 核心方法

| 方法 | 功能 |
|------|------|
| `getHostsInRack(roomName, rackName)` | 获取机柜内所有主机，按 U 位降序排列 |
| `assignHost(hostId, roomName, rackName, uStart, uEnd)` | 分配主机到指定 U 位位置 |
| `removeHost(hostId)` | 移除主机的所有机柜相关标签 |
| `getAvailableHosts(groupId?, search?)` | 获取可分配主机列表（含已分配标记） |
| `getHostGroups()` | 获取所有主机组 |
| `isPositionAvailable(roomName, rackName, uStart, uEnd, excludeHostId?)` | 检查 U 位范围是否可用 |
| `searchAssignedHosts(search)` | 搜索已分配到机柜的主机 |
| `getHostProblems(hostIds)` | 批量获取主机的活跃告警数量与最高严重程度 |
| `getHostProblemDetails(hostId)` | 获取单个主机的完整告警详情列表 |

### 5.3 版本兼容 — ZabbixVersion

自动检测 Zabbix 运行环境的版本差异。

| 检测方式 | 6.0 | 7.0+ |
|----------|-----|------|
| 命名空间 class_exists | `Core\CModule` | `Zabbix\Core\CModule` |
| CSRF 禁用方法 | `disableSIDvalidation()` | `disableCsrfValidation()` |
| 主机组字段 | `selectGroups` → `groups` | `selectHostGroups` → `hostgroups` |

### 5.4 国际化 — LanguageManager

- 支持语言：简体中文（`zh_CN`，~180 条目）、英文（`en_US`，~180 条目）
- 语言检测：用户语言 → 系统默认 → `en_US` 回退

### 5.5 数据库安装 — DbSetup

首次访问 Module::init() 时自动调用：
1. `checkTables()` — 检测并创建 `rack_room` / `rack_rack` 表（MySQL + PostgreSQL）
2. 如已有旧表，检查并补充缺失字段（升级兼容）
3. `autoMigrate()` — 当 `rack_room` 为空且旧 `data/config.json` 存在时，自动迁移数据

---

## 6. 数据库

> **v1.1.0 变更**：从 `data/config.json` 文件存储迁移到 Zabbix 数据库表 `rack_room` 和 `rack_rack`。

### rack_room

| 字段 | 类型 | 说明 |
|------|------|------|
| `roomid` | BIGINT PK | 机房 ID（通过 `get_dbid` 生成） |
| `name` | VARCHAR(100) | 机房名称 |
| `description` | TEXT | 描述 |
| `created_at` | TIMESTAMP | 创建时间 |
| `updated_at` | TIMESTAMP | 更新时间 |

### rack_rack

| 字段 | 类型 | 说明 |
|------|------|------|
| `rackid` | BIGINT PK | 机柜 ID |
| `roomid` | BIGINT FK → rack_room | 所属机房（CASCADE DELETE） |
| `name` | VARCHAR(100) | 机柜名称 |
| `height` | INTEGER DEFAULT 42 | U 位高度（1-60） |
| `description` | TEXT | 描述 |
| `created_at` | TIMESTAMP | 创建时间 |
| `updated_at` | TIMESTAMP | 更新时间 |

### 数据迁移

首次访问时 `DbSetup::autoMigrate()` 自动执行：
1. 检测 `rack_room` 表是否已有数据
2. 如无数据且 `data/config.json` 存在，读取并解析 JSON
3. 将旧数据插入 `rack_room` / `rack_rack` 表（重建 ID 映射）
4. 迁移完成后 `config.json` 不再被读取，可安全删除

---

## 7. 视图与交互设计

### 7.1 机柜视图页面（rack.view.php）

```
┌──────────────────────────────────────────────────────┐
│  [🔍 搜索...]  [🏢 机房▼]  [🗄️ 机柜▼]  [🔎 筛选]   │  ← 顶部筛选栏
├──────────────┬───────────────────────────────────────┤
│              │  统计数据卡片                           │  ← 统计卡片行
│              │  🖥️ 主机数  📊 空间使用  📈 使用率     │
│              ├───────────────────────────────────────┤
│  侧边栏       │                                       │
│  ┌────────┐  │  机柜正面可视化                         │  ← 主区域
│  │搜索结果 │  │  ┌─────────────────────────┐          │
│  ├────────┤  │  │  🗄️ R01 (42U)            │          │
│  │机柜主机 │  │  │  ┌───┬─────────────────┐ │          │
│  │列表     │  │  │U42│   │ (空)           │ │          │
│  │         │  │  │U41│   │ (空)           │ │          │
│  │         │  │  │U40│ ■ │  WebServer-01  │ │ ← 告警色 │
│  │         │  │  │...│   │                │ │          │
│  │         │  │  │U1 │ ■ │  DB-Server     │ │          │
│  │         │  │  └───┴─────────────────┘ │          │
│  └────────┘  │  └─────────────────────────┘          │
├──────────────┴───────────────────────────────────────┤
│  概览模式（未选机柜时）：卡片网格                       │
│  ┌──────┐ ┌──────┐ ┌──────┐                         │
│  │ R01  │ │ R02  │ │ R03  │                         │
│  │ 8/42U│ │12/42U│ │ 4/42U│                         │
│  │ █████│ │██░░░│ │█░░░░│                         │
│  │ 2告警 │ │ 0告警│ │ 5告警│                         │
│  └──────┘ └──────┘ └──────┘                         │
└──────────────────────────────────────────────────────┘
```

#### U 位状态着色规则

| 状态 | 颜色 | CSS 类 |
|------|------|--------|
| 空闲 | 深色背景 | 默认 |
| 已占用无告警 | 绿色 | `no-problem` |
| 已占用主机禁用 | 红色 | `status-disabled` |
| 告警-灾难(5) | 深红（脉冲） | `severity-disaster` |
| 告警-严重(4) | 浅红 | `severity-high` |
| 告警-一般(3) | 橙色 | `severity-average` |
| 告警-警告(2) | 黄色 | `severity-warning` |
| 告警-信息(1) | 蓝色 | `severity-info` |
| 告警-未分类(0) | 灰色 | `severity-not-classified` |

### 7.2 管理页面（rack.manage.php）

- 机房管理：名称、描述、机柜数量、创建时间、操作
- 机柜管理：名称、所属机房、高度、已使用/U 位使用率、描述、创建时间、操作
- 使用率颜色：🟢 < 70% / 🟡 70-89% / 🔴 ≥ 90%

---

## 8. API 接口清单

### 8.1 页面接口

| Action | 方法 | 参数 | 返回 |
|--------|------|------|------|
| `rack.view` | GET | `room_id`, `rack_id`, `search` | HTML 页面 |
| `rack.manage` | GET | 无 | HTML 页面 |

### 8.2 JSON 数据接口

| Action | 方法 | 参数 | 返回字段 |
|--------|------|------|----------|
| `room.save` | POST | `id`(选), `name`, `description` | `success`, `message` |
| `room.delete` | POST | `id` | `success`, `message` |
| `rack.save` | POST | `id`(选), `name`, `room_id`, `height`, `description` | `success`, `message` |
| `rack.delete` | POST | `id` | `success`, `message` |
| `host.assign` | POST | `hostid`, `room_id`, `rack_id`, `u_start`, `u_end` | `success`, `message` |
| `host.remove` | POST | `hostid` | `success`, `message` |
| `host.problems` | POST | `hostid` | `success`, `problems[]` |
| `hosts.get` | GET | `groupid`(选), `search`(选) | `success`, `hosts[]` |
| `rack.problems.refresh` | GET | `hostids`(逗号分隔) | `success`, `data{hostid:{count,severity}}` |

---

## 9. 安装要求

| 项目 | 要求 |
|------|------|
| Zabbix 版本 | 6.0.x / 7.0.x / 7.4.x |
| PHP 版本 | 与对应 Zabbix 版本要求一致 |
| Web 服务器 | Apache / Nginx |
| 数据库 | 使用 Zabbix 现有数据库（自动创建 `rack_room` / `rack_rack` 表） |
| 主机标签 | 通过 Zabbix Tags 机制关联，无需额外表结构 |
| 额外依赖 | 无（纯 PHP + Zabbix API） |

### 安装步骤

```bash
# 1. 将插件目录复制到 Zabbix 前端 modules 目录
cp -r ui/modules/zabbix_rack /usr/share/zabbix/ui/modules/

# 2. 在 Zabbix 前端后台启用模块：
#    Administration → General → Modules → 扫描 → 启用 "Zabbix Rack Module"
```

> 表结构自动创建，旧版 `data/config.json` 数据自动迁移。

---

## 10. 注意事项

### 局限性与边界

1. **单前端节点**：数据存储在 Zabbix 数据库（`rack_room` / `rack_rack`），多前端节点无额外同步需求。
2. **告警刷新频率**：固定 30 秒轮询，超大规模环境（>500 主机）建议调整为 60 秒。
3. **无审计日志**：主机分配/移除操作不记录操作日志。
4. **标签污染风险**：`rack_room` / `rack_name` / `rack_u_start` / `rack_u_end` 标签由插件管理，手动修改可能导致数据不一致。
5. **无批量操作**：暂不支持批量导入/导出机房和机柜配置。

### 常见问题

| 问题 | 原因 | 解决 |
|------|------|------|
| 机柜不显示主机 | 主机未打 `rack_*` 标签 | 通过插件界面分配主机 |
| U 位冲突 | 设备分配到重叠 U 位范围 | 后端自动检查，选其他 U 位 |
| 菜单不显示 | 模块未启用 | Administration → Modules → 启用 |
| 告警颜色不更新 | JS 轮询因错误中断 | 检查浏览器控制台错误 |
| 升级后旧数据丢失 | 旧版 config.json 未迁移 | 保留 `data/config.json` 重新访问，`DbSetup::autoMigrate()` 自动处理 |

### 备份与恢复

```bash
# 数据库方式
pg_dump -t rack_room -t rack_rack > rack_backup.sql    # PostgreSQL
mysqldump zabbix rack_room rack_rack > rack_backup.sql  # MySQL

# 全量备份插件
cp -r ui/modules/zabbix_rack zabbix_rack_backup/
```

---

## License

本项目遵循 Zabbix 的许可证。
