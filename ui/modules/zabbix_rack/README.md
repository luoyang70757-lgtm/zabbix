# Zabbix Rack Plugin — 机柜管理插件说明文档

> 适用于 Zabbix 6.x / 7.x  
> 模块路径: `ui/modules/zabbix_rack/`  
> 最后更新: 2026-06-20

---

## 目录

1. [概述](#1-概述)
2. [功能特性](#2-功能特性)
3. [文件结构](#3-文件结构)
4. [数据流架构](#4-数据流架构)
5. [核心模块详解](#5-核心模块详解)
   - 5.1 数据存储 — RackConfig
   - 5.2 主机关联 — HostRackManager
   - 5.3 版本兼容 — ZabbixVersion
   - 5.4 国际化 — LanguageManager
   - 5.5 视图渲染 — ViewRenderer
   - 5.6 模块入口 — Module
6. [视图与交互设计](#6-视图与交互设计)
7. [使用流程](#7-使用流程)
8. [API 接口清单](#8-api-接口清单)
9. [安装要求](#9-安装要求)
10. [注意事项](#10-注意事项)

---

## 1. 概述

Zabbix Rack 是一个 Zabbix 前端模块，提供 **数据中心机柜可视化管理** 功能。通过该插件，运维人员可以：

- 管理机房（Room）和机柜（Rack）的配置信息
- 将 Zabbix 监控的主机分配到机柜的指定 U 位
- 以图形化方式查看机柜正面视图，直观了解设备分布
- 实时查看主机的告警状态，按严重程度着色显示

插件利用 Zabbix 主机的 **标签（Tags）** 机制实现主机与机柜位置的关联，无需修改数据库表结构。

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
├── Module.php                              # 模块入口，注册菜单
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
│   ├── RackConfig.php                      # 机房/机柜配置 CRUD（JSON 文件存储）
│   ├── HostRackManager.php                 # 主机-机柜关联管理（通过 Zabbix Tags）
│   ├── LanguageManager.php                 # 国际化翻译管理器
│   ├── ViewRenderer.php                    # 视图渲染器（兼容 Zabbix 6/7）
│   └── ZabbixVersion.php                   # Zabbix 版本检测工具类
│
├── views/                                  # 视图层（PHP 模板）
│   ├── rack.view.php                       # 机柜可视化视图页面（含内联 CSS + JS）
│   └── rack.manage.php                     # 机柜配置管理页面（含内联 CSS + JS）
│
└── data/                                   # 运行期自动创建
    └── config.json                         # 机房/机柜配置数据（JSON 格式）
```

---

## 4. 数据流架构

```
┌─ 用户浏览器 ─────────────────────────────────────────────────┐
│                                                              │
│  rack.view.php  ←────────  GET rack.view  ──── RackView.php  │
│  rack.manage.php ←───────  GET rack.manage ─── RackManage.php│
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
│  ┌─ 页面交互 ──────────────────────────────────────────┐     │
│  │ 每 30s → refreshProblems() → 批量刷新告警状态        │     │
│  │ 鼠标悬停 → host-tooltip 显示主机信息                 │     │
│  │ 点击空U位 → openAssignModal() 分配主机               │     │
│  │ 点击设备 → openEditModal() 编辑位置/移除             │     │
│  │ 点击告警徽章 → showProblems() 查看告警详情           │     │
│  └────────────────────────────────────────────────────┘     │
└──────────────────────────────────────────────────────────────┘
         │
         ▼
┌─ 后端核心逻辑 ──────────────────────────────────────────────┐
│                                                             │
│  RackConfig.php (JSON 文件读写)                             │
│    ├── data/config.json ◄── 机房 + 机柜配置                   │
│    └── 权限检查: isDataDirWritable()                        │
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
│  ViewRenderer.php → 兼容渲染 CHtmlPage / 原生 HTML          │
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

### 5.1 数据存储 — RackConfig

机房和机柜配置以 **JSON 文件** 形式存储在 `data/config.json`，无需依赖额外数据库。

#### 数据模型

```json
{
  "rooms": [
    {
      "id": "6745a3b1c2d3e4",
      "name": "数据中心A",
      "description": "主数据中心机房",
      "created_at": "2026-06-01 10:00:00"
    }
  ],
  "racks": [
    {
      "id": "6745a3b1c2d3e5",
      "name": "R01",
      "room_id": "6745a3b1c2d3e4",
      "height": 42,
      "description": "核心网络设备机柜",
      "created_at": "2026-06-01 10:05:00"
    }
  ]
}
```

#### 核心方法

| 方法 | 功能 |
|------|------|
| `load()` | 加载配置文件，缓存至静态变量 |
| `save(config)` | 保存全部配置到 JSON 文件 |
| `getRooms()` | 获取所有机房列表 |
| `getRoom(roomId)` | 获取单个机房信息 |
| `saveRoom(room)` | 新增/更新机房（无 `id`→新增，有 `id`→更新） |
| `deleteRoom(roomId)` | 删除机房及所属所有机柜 |
| `getRacks(roomId?)` | 获取机柜列表（可选按机房过滤） |
| `getRack(rackId)` | 获取单个机柜信息 |
| `saveRack(rack)` | 新增/更新机柜（默认高度 42U） |
| `deleteRack(rackId)` | 删除机柜 |
| `searchRacks(keyword)` | 按名称或机房名搜索机柜 |
| `isDataDirWritable()` | 检查数据目录是否可写 |
| `getDataDir()` | 获取数据目录路径 |

#### 数据安全

- 写入时使用 `JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE` 格式化
- 保存失败时提供目录权限修复提示
- 配置文件读取失败时返回默认空配置，不抛异常

---

### 5.2 主机关联 — HostRackManager

主机与机柜的关联通过 **Zabbix 主机标签（Tags）** 实现，**无需修改数据库表结构**。

#### 标签约定

| 标签名 | 类型 | 说明 | 示例 |
|--------|------|------|------|
| `rack_room` | string | 机房名称（与 config.json 中的 name 对应） | `"数据中心A"` |
| `rack_name` | string | 机柜名称 | `"R01"` |
| `rack_u_start` | string (数字) | 设备起始 U 位 | `"1"` |
| `rack_u_end` | string (数字) | 设备结束 U 位 | `"4"` |

#### 核心方法

| 方法 | 功能 |
|------|------|
| `getHostsInRack(roomName, rackName)` | 获取机柜内所有主机，按 U 位降序排列（U42→U1） |
| `assignHost(hostId, roomName, rackName, uStart, uEnd)` | 分配主机到指定 U 位位置 |
| `removeHost(hostId)` | 移除主机的所有机柜相关标签 |
| `getAvailableHosts(groupId?, search?)` | 获取可分配主机列表（含已分配标记） |
| `getHostGroups()` | 获取所有主机组 |
| `isPositionAvailable(roomName, rackName, uStart, uEnd, excludeHostId?)` | 检查指定 U 位范围是否可用 |
| `searchAssignedHosts(search)` | 搜索已分配到机柜的主机 |
| `getHostProblems(hostIds)` | 批量获取主机的活跃告警数量与最高严重程度 |
| `getHostProblemDetails(hostId)` | 获取单个主机的完整告警详情列表 |

#### 告警查询逻辑

```mermaid
graph TD
    A[输入 hostIds] --> B[Problem API 获取活跃告警]
    B --> C[按 severity 降序、clock 降序排序]
    C --> D[提取所有 triggerId]
    D --> E[Trigger API 过滤 status=ENABLED]
    E --> F[建立 triggerId→hostid 映射]
    F --> G[统计每个主机的告警数+详情]
    G --> H[返回结果]
```

> **设计细节**：不使用 `recent=true` 参数，避免已恢复告警在 30 分钟内仍被返回。

---

### 5.3 版本兼容 — ZabbixVersion

自动检测 Zabbix 运行环境的版本差异，提供统一的接口。

#### 检测方法

| 优先级 | 检测方式 | 6.0 | 7.0+ |
|--------|----------|-----|------|
| 1 | 命名空间 class_exists | `Core\CModule` | `Zabbix\Core\CModule` |
| 2 | `ZABBIX_VERSION` 常量 | `< 7.0` | `>= 7.0` |
| 3 | 默认假设 | 6.0 | — |

#### 版本差异对照

| 差异点 | Zabbix 6.0 | Zabbix 7.0+ |
|--------|------------|-------------|
| 模块基类 | `Core\CModule` | `Zabbix\Core\CModule` |
| CSRF 禁用方法 | `disableSIDvalidation()` | `disableCsrfValidation()` |
| 主机组字段 | `selectGroups` → `groups` | `selectHostGroups` → `hostgroups` |
| 页面渲染 | 手动 HTML | `CHtmlPage` |
| 菜单注册 | `APP::Component()` | `APP::Component()`（相同） |

#### 提供的工具方法

| 方法 | 返回值 |
|------|--------|
| `isVersion6()` | boolean |
| `isVersion7()` | boolean |
| `getVersion()` | `"6.0"` / `"7.0"` |
| `getMajorVersion()` | `6` / `7` |
| `getModuleBaseClass()` | 完整的类名字符串 |
| `getDisableCsrfMethod()` | 对应版本的方法名 |

---

### 5.4 国际化 — LanguageManager

#### 语言检测优先级

1. **用户语言** — 通过 `CWebUser::get('lang')` / Session / 数据库查询
2. **系统默认语言** — `settings.default_lang` 配置
3. **回退** — `en_US`

#### 支持语言

| 代码 | 语言 | 翻译条目数 |
|------|------|-----------|
| `zh_CN` | 简体中文 | ~180 |
| `en_US` | 英文 | ~180 |

#### 使用方法

```php
// 在 PHP 中
echo LanguageManager::t('rack_view');        // "机柜视图" / "Rack View"
echo LanguageManager::t('no_racks');          // "暂无机柜" / "No racks"
echo LanguageManager::t('assign_host');       // "分配主机" / "Assign Host"

// 在 JavaScript 中（通过前端注入）
// i18n.save_success, i18n.operation_failed, 等
```

#### 翻译键命名规范

- 页面标题/菜单：下划线命名（`rack_view`, `rack_manage`）
- 菜单显示：原始英文名（`'Rack Module' => '机柜管理'`）
- 通用词：简短英文（`search`, `save`, `delete`）
- 错误消息：动词_名词（`save_permission_hint`, `position_occupied`）

---

### 5.5 视图渲染 — ViewRenderer

兼容层，负责将构建好的页面组件渲染输出。

| 环境 | 渲染方式 |
|------|----------|
| Zabbix 7.0+ | 使用 `CHtmlPage` 对象 |
| Zabbix 6.0 | 直接输出 `html` 标签 + `toString()` |

```php
ViewRenderer::render($pageTitle, $styleTag, $content, $headScript = null);
```

---

### 5.6 模块入口 — Module

在 Zabbix 菜单 **Inventory（资源清单）** 下注册两个子菜单项：

```
Inventory
  └── Rack Management (机柜管理)
       ├── Rack View     (机柜视图) → rack.view
       └── Rack Config   (机柜配置) → rack.manage
```

---

## 6. 视图与交互设计

### 6.1 机柜视图页面（rack.view.php）

#### 页面布局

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

| 状态 | 颜色 | CSS 类 | 说明 |
|------|------|--------|------|
| 空闲 | 深色背景 | 默认 | 可点击分配主机 |
| 已占用无告警 | 绿色 | `no-problem` | 设备正常运行 |
| 已占用主机禁用 | 红色 | `status-disabled` | 主机被禁用 |
| 告警-灾难(5) | 深红（脉冲） | `severity-disaster` | 最严重级别 |
| 告警-严重(4) | 浅红 | `severity-high` | |
| 告警-一般(3) | 橙色 | `severity-average` | |
| 告警-警告(2) | 黄色 | `severity-warning` | |
| 告警-信息(1) | 蓝色 | `severity-info` | |
| 告警-未分类(0) | 灰色 | `severity-not-classified` | |

#### 前端交互功能

| 交互 | 触发方式 | 行为 |
|------|----------|------|
| 悬停提示 | `mouseenter` U 位设备 | 浮窗显示主机名、IP、主机组、位置、状态 |
| 分配主机 | 点击空闲 U 位 | 弹出分配弹窗，选择主机并输入 U 位范围 |
| 编辑位置 | 点击已占用 U 位 | 弹窗显示当前主机信息，可修改 U 位或移除 |
| 查看告警 | 点击告警徽章 | 弹窗列出该主机的所有活跃告警（含级别和时间） |
| 移除主机 | 侧边栏列表的 🗑️ 按钮 | 确认后清除主机关联标签 |
| 机房切换 | 下拉框 onChange | 自动跳转刷新页面 |
| 机柜切换 | 下拉框 onChange | 自动跳转刷新页面 |
| 概览详情 | 点击机柜卡片 | 弹窗显示该机柜的完整可视化视图 |
| 告警刷新 | 自动（30 秒） | 无感更新 U 位颜色和徽章数字 |
| 关闭弹窗 | ESC 键 / 点击外部 | 关闭当前弹窗 |

### 6.2 管理页面（rack.manage.php）

#### 机房管理

- 表格列：名称、描述、机柜数量、创建时间、操作
- 操作：编辑按钮（✏️）+ 删除按钮（🗑️）
- 删除确认弹窗：含机房下有 N 个机柜的警告

#### 机柜管理

- 表格列：名称、所属机房、高度、已使用/U 位使用率、描述、创建时间、操作
- 使用率颜色标记：
  - 🟢 绿色：使用率 < 70%
  - 🟡 黄色：使用率 70%–89%
  - 🔴 红色：使用率 ≥ 90%

#### 表单验证

- 名称：必填，最大 100 字符
- 机房选择：必填（CSelect 下拉）
- 高度：数字，1–60U，默认 42U
- 描述：可选，最大 500 字符
- 实时错误提示：输入时自动清除错误状态

---

## 7. 使用流程

### 7.1 初始配置

```
1. 安装模块 → 复制 ui/modules/zabbix_rack/ 到 Zabbix 前端目录
2. 进入 Inventory → Rack Config（机柜配置）
3. 点击 "添加机房" → 输入名称（如 "数据中心A"）
4. 点击 "添加机柜" → 选择机房、输入名称和高度（默认 42U）
5. 确认 data/config.json 已自动生成
```

### 7.2 分配主机到机柜

**方法一：通过机柜视图分配**
```
1. 进入 Inventory → Rack View（机柜视图）
2. 选择机房 → 选择机柜
3. 点击任意空闲 U 位（深色槽位）
4. 弹窗：
   a. 选择主机组（可选过滤）
   b. 搜索/选择主机
   c. 输入起始U位和结束U位
   d. 点击确认
5. 页面自动刷新，U 位显示设备名称
```

**方法二：直接给主机打标签**（批量操作时）
```
在主机配置中添加标签：
  rack_room: "数据中心A"
  rack_name: "R01"
  rack_u_start: "1"
  rack_u_end: "4"
```

### 7.3 监控告警

```
1. 进入机柜视图
2. 观察 U 位颜色变化：
   - 🟢 绿色 = 无告警
   - 🟡 黄色/橙色/🔴 红色 = 有告警
3. 点击设备右上角的告警徽章（红色数字气泡）
4. 弹窗显示该主机的所有活跃告警：
   - 严重程度指示点（颜色圆点）
   - 告警名称
   - 触发时间
   - 严重程度文字
5. 告警数量自动每 30 秒刷新
```

### 7.4 移除主机

```
方式一：在机柜视图中点击设备 → 弹窗 → 点击"移除"
方式二：在机柜视图侧边栏主机列表中点击 🗑️
方式三：直接删除主机的 rack_* 标签
```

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

### 8.3 JSON 响应格式

**成功响应：**
```json
{
  "success": true,
  "message": "保存成功",
  "data": { ... }       // 仅部分接口
}
```

**错误响应：**
```json
{
  "success": false,
  "error": "输入参数无效",
  "message": "保存失败"  // 部分接口用 message
}
```

---

## 9. 安装要求

| 项目 | 要求 |
|------|------|
| Zabbix 版本 | 6.0.x / 7.0.x / 7.4.x |
| PHP 版本 | 与对应 Zabbix 版本要求一致 |
| Web 服务器 | Apache / Nginx（需写权限） |
| 数据目录权限 | `data/` 目录需 Web 服务器用户读写权限 |
| 数据库 | 使用 Zabbix 现有数据库（仅读取用户语言设置） |
| 主机标签 | 通过 Zabbix Tags 机制关联，无需额外表结构 |
| 额外依赖 | 无（纯 PHP + Zabbix API） |

### 安装步骤

```bash
# 1. 将插件目录复制到 Zabbix 前端 modules 目录
cp -r ui/modules/zabbix_rack /usr/share/zabbix/ui/modules/

# 2. 确保数据目录可写
chown -R apache:apache /usr/share/zabbix/ui/modules/zabbix_rack/data/
# 或
chmod -R 777 /usr/share/zabbix/ui/modules/zabbix_rack/data/

# 3. 在 Zabbix 前端后台启用模块：
#    Administration → General → Modules → 扫描 → 启用 "Zabbix Rack Module"
```

---

## 10. 注意事项

### 局限性与边界

1. **单机文件存储**：`data/config.json` 为本地文件存储，多 Zabbix 前端节点部署时需借助共享存储（NFS/GlusterFS）或定期同步
2. **告警刷新频率**：固定 30 秒轮询，不适用于超大规模监控环境（建议 >500 主机时调整为 60 秒）
3. **无审计日志**：主机分配/移除操作不记录操作日志
4. **标签污染风险**：Zabbix 主机上的 `rack_room`、`rack_name`、`rack_u_start`、`rack_u_end` 标签由插件管理，手动修改可能导致数据不一致
5. **多 U 设备视觉限制**：U 位高度 ≤ 60U（输入限制），> 60U 虽可保存但前端显示可能异常
6. **无批量操作**：暂不支持批量导入/导出机房和机柜配置

### 常见问题

| 问题 | 原因 | 解决 |
|------|------|------|
| "保存失败" | `data/` 目录不可写 | 执行 `chmod -R 777 data/` |
| 机柜不显示主机 | 主机未打 `rack_room` 和 `rack_name` 标签 | 通过插件界面分配主机 |
| U 位冲突 | 多个设备分配到重叠 U 位范围 | 后端自动检查，选其他 U 位 |
| 菜单不显示 | 模块未在 Zabbix 后台启用 | Administration → Modules → 启用 |
| 告警颜色不更新 | 前端 JS 轮询因错误中断 | 打开浏览器控制台查看错误，检查 `rack.problems.refresh` 接口 |
| 版本兼容错误 | 自定义页面类不存在 | `ZabbixVersion::detect()` 自动处理，极少出现 |

### 备份与恢复

```bash
# 备份配置
cp ui/modules/zabbix_rack/data/config.json config_backup.json

# 恢复配置
cp config_backup.json ui/modules/zabbix_rack/data/config.json

# 全量备份插件
cp -r ui/modules/zabbix_rack zabbix_rack_backup/
```
