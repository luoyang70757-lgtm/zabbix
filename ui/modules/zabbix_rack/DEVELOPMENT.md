# Zabbix Rack 模块 — 开发说明文档

> 写给零 PHP 基础的新手：本文解释 Rack 模块的工作原理、每个文件的作用、以及如何修改它。
>
> **配套文档**：想了解 Zabbix 7.0 前端架构、启动流程、路由机制、MVC 基类，请先阅读 `../../CODE_READING_GUIDE.md`。

---

## 目录

1. [这个模块能做什么](#1-这个模块能做什么)
2. [你需要知道的几个概念](#2-你需要知道的几个概念)
3. [文件结构一览](#3-文件结构一览)
4. [请求是怎么处理的](#4-请求是怎么处理的)
5. [CController 生命周期](#5-ccontroller-生命周期)
6. [数据存储设计](#6-数据存储设计)
7. [核心类详解](#7-核心类详解)
8. [前端是怎么工作的](#8-前端是怎么工作的)
9. [如何修改这个模块](#9-如何修改这个模块)
10. [常见问题排查](#10-常见问题排查)

---

## 1. 这个模块能做什么

Rack 模块在 Zabbix 的 **Inventory** 菜单下提供数据中心机柜可视化和管理功能。

**核心功能：**
- **机房管理** — 创建/编辑/删除机房（Room）和机柜（Rack）
- **机柜可视化** — 垂直 42U 机柜视图，每 U 一个槽位
- **主机上架** — 将 Zabbix 主机分配到机柜的 U 位（支持多 U 跨度）
- **告警着色** — 槽位颜色根据活跃告警级别变化（红/橙/黄/蓝/灰）
- **双模式** — 概览模式（机柜卡片网格）+ 详情模式（单机柜垂直视图）
- **自动刷新** — 每 30 秒自动刷新告警状态
- **搜索过滤** — 按机柜名/主机名搜索，按机房过滤

---

## 2. 你需要知道的几个概念

### 2.1 两种存储方式

这个模块使用**混合存储**：
- **机房和机柜的元数据** → 存在 `data/config.json`（JSON 文件）
- **主机和机柜的关联** → 存在 Zabbix host tag（4 个标签）

这样做的好处：不需要数据库迁移，部署即用。

### 2.2 四个主机标签

主机上架后，会在 Zabbix 主机上写入 4 个 tag：

| Tag 名 | 值 | 示例 |
|--------|-----|------|
| `rack_room` | 机房名 | "A01" |
| `rack_name` | 机柜名 | "Rack-01" |
| `rack_u_start` | 起始 U 位 | "10" |
| `rack_u_end` | 结束 U 位 | "12" |

> U 位从 1 到 42（可配置高度），顶部是 U42，底部是 U1。

---

## 3. 文件结构一览

```
zabbix_rack/
├── manifest.json              # 模块注册声明（10 个 action）
├── Module.php                 # 菜单注册（"Inventory → Rack Module"）
├── README.md / README_en.md
├── data/config.json           # 机房/机柜元数据持久化
├── images/                    # 截图
│
├── actions/                   # 控制器（11 个）
│   ├── RackView.php          # 机柜可视化页面
│   ├── RackManage.php        # 机房/机柜管理页面
│   ├── RoomSave.php          # 保存机房（POST JSON）
│   ├── RoomDelete.php        # 删除机房（POST JSON）
│   ├── RackSave.php          # 保存机柜（POST JSON）
│   ├── RackDelete.php        # 删除机柜（POST JSON）
│   ├── HostAssign.php        # 分配主机到机柜（POST JSON）
│   ├── HostRemove.php        # 移除主机（POST JSON）
│   ├── HostsGet.php          # 获取可分配主机（GET JSON）
│   ├── HostProblems.php      # 获取单主机问题（POST JSON）
│   └── RackProblemsRefresh.php # 批量刷新告警（GET JSON）
│
├── views/
│   ├── rack.view.php         # 机柜可视化视图
│   └── rack.manage.php       # 机柜/机房管理视图
│
└── lib/
    ├── RackConfig.php         # JSON 文件读写（机房/机柜 CRUD）
    ├── HostRackManager.php    # 主机-机柜关联（通过 host tag）
    ├── LanguageManager.php    # 中英文翻译
    ├── ViewRenderer.php       # 页面渲染器
    └── ZabbixVersion.php      # Zabbix 6/7 版本检测
```

**类的继承关系**：

```
Zabbix 框架                      本模块
─────────                      ────────
CModule
 └─ Module ───────────────────── 菜单注册

CController
 ├─ RackView         (rack.view)          机柜查看
 ├─ RackManage       (rack.manage)        机柜管理
 ├─ RoomSave         (room.save)          机房保存 [JSON]
 ├─ RoomDelete       (room.delete)        机房删除 [JSON]
 ├─ RackSave         (rack.save)          机柜保存 [JSON]
 ├─ RackDelete       (rack.delete)        机柜删除 [JSON]
 ├─ HostAssign       (host.assign)        主机上架 [JSON]
 ├─ HostRemove       (host.remove)        主机下架 [JSON]
 ├─ HostsGet         (hosts.get)          可用主机 [JSON]
 ├─ HostProblems     (host.problems)      主机告警 [JSON]
 └─ RackProblemsRefresh 刷新告警 [JSON]
```

---

## 4. 请求是怎么处理的

### 4.1 机柜管理页（rack.manage）

```
1. 用户访问 zabbix.php?action=rack.manage
2. RackManage::doAction() → 从 config.json 读取所有机房和机柜
3. 视图渲染两个表格（机房 + 机柜）+ 编辑弹窗
4. CRUD 操作通过 fetch() POST 到对应 action，返回 JSON
```

### 4.2 机柜可视化页（rack.view）

```
1. 用户访问 zabbix.php?action=rack.view
2. RackView::doAction() 执行：
   a. RackConfig::getRooms() → 所有机房
   b. 如果选中了 rack → HostRackManager::getHostsInRack() → 槽位数据
   c. 查询活跃告警
3. 视图渲染垂直机柜 + 主机槽位
```

### 4.3 主机上架（host.assign）

```
1. 用户点击空槽位 → 弹出分配窗口
2. JS fetch hosts.get → 加载可用主机列表
3. 用户选择主机 + U 位范围 → 确认
4. JS POST host.assign { hostid, room_id, rack_id, u_start, u_end }
5. HostAssign 后端：
   a. 检查 U 位不重叠
   b. 移除旧 tag（如果重新分配）
   c. 写入 4 个 rack tag → API::Host()->update()
   d. 返回 JSON
```

---

## 5. CController 生命周期

所有 11 个 controller 遵循相同模式：

| 步骤 | 实现 |
|------|------|
| `init()` | `disableCsrfValidation()` |
| `checkInput()` | 验证各自的输入参数 |
| `checkPermissions()` | `>= USER_TYPE_ZABIX_USER` |
| `doAction()` | 各自的业务逻辑 |
| 响应 | View 的用 `CControllerResponseData`；CRUD 的直接 JSON |

> 管理员权限要求：查看/管理页面 `USER`，上架/下架 `USER`（任何可访问主机的用户），没有单独的 ADMIN 限制。

---

## 6. 数据存储设计

### 6.1 config.json（机房和机柜）

```json
{
    "rooms": [
        {
            "id": "674f9d7e8a1b2",
            "name": "数据中心 A",
            "description": "一楼机房",
            "created_at": "2024-12-03 10:00:00",
            "updated_at": "2024-12-03 12:00:00"
        }
    ],
    "racks": [
        {
            "id": "674f9d7e9c3d4",
            "name": "A-01",
            "room_id": "674f9d7e8a1b2",
            "height": 42,
            "description": "核心交换机柜",
            "created_at": "2024-12-03 10:05:00",
            "updated_at": "2024-12-03 12:05:00"
        }
    ]
}
```

ID 通过 `uniqid('', true)` 生成。删除机房时级联删除其下所有机柜。

### 6.2 Zabbix Host Tag（主机-机柜关联）

主机的机柜位置通过 4 个 host tag 存储（见第 2.2 节），由 `HostRackManager` 通过 Zabbix API 读写。

---

## 7. 核心类详解

### 7.1 RackConfig（lib/RackConfig.php）

JSON 文件存储管理。关键方法：

- `load()` — 读取 config.json，缓存到内存
- `save()` — 写入 config.json
- `saveRoom($room)` — 新增或更新机房（有 ID 则更新，无则创建）
- `deleteRoom($id)` — 删除机房 + 其下所有机柜（级联删除）
- `saveRack($rack)` — 新增或更新机柜（默认高度 42U）
- `searchRacks($keyword)` — 按名称搜索机柜

### 7.2 HostRackManager（lib/HostRackManager.php）

主机-机柜关联管理。关键方法：

- `getHostsInRack($roomName, $rackName)` — 通过 tag 过滤获取机柜内所有主机，按 U 位降序排列
- `assignHost($hostId, $room, $rack, $uStart, $uEnd)` — 写入 4 个 tag
- `removeHost($hostId)` — 清除 4 个 tag（不删除主机）
- `isPositionAvailable(...)` — 检查 U 位是否被占用（重叠检测）
- `getAvailableHosts($groupId, $search)` — 获取可上架的主机列表（上限 100）
- `getHostProblems($hostIds)` — 批量获取活跃告警

---

## 8. 前端是怎么工作的

### 概览模式

```
┌─ 工具栏：搜索 | 机房选择 | 机柜选择 ──────┐
├─ 机柜卡片网格 ────────────────────────────┤
│  ┌──────┐ ┌──────┐ ┌──────┐ ┌──────┐    │
│  │Rack-1│ │Rack-2│ │Rack-3│ │Rack-4│    │
│  │▉▉▉▉▉▉│ │▉▉▉░░░│ │░░░░░░│ │▉▉░▉▉░│    │
│  │12/42 │ │ 8/42 │ │ 0/42 │ │15/42 │    │
│  │🟡High│ │🟢OK  │ │🟢OK  │ │🔴Dis │    │
│  └──────┘ └──────┘ └──────┘ └──────┘    │
└───────────────────────────────────────────┘
```

### 详情模式（选中机柜）

```
┌─ 垂直机柜视图 ──┬─ 侧栏主机列表 ──────────┐
│                 │                        │
│  U42 ────────   │  host-web-01 🟡       │
│  U41 ────────   │  host-web-02 🟢       │
│  U40 [web-01]   │  host-db-01  🔴       │
│  ...            │  host-db-02  🟢       │
│  U12 [db-01 ]   │                        │
│  U11 [db-01 ]   │  [未分配的主机...]      │
│  U10 ────────   │                        │
│  ...            │                        │
│  U1  ────────   │                        │
└─────────────────┴────────────────────────┘
```

- **告警自动刷新**：每 30 秒 fetch `rack.problems.refresh`，更新槽位颜色
- **脉冲动画**：Disaster/High 级别槽位有呼吸灯效果

---

## 9. 如何修改这个模块

### 修改默认机柜高度

在 `RackConfig.php` 的 `saveRack()` 中修改默认高度（当前 42U）。

### 增加设备面/背面区分

需要在 host tag 中新增一个 tag（如 `rack_side`），修改：
1. `HostRackManager` 的 `assignHost()` 添加新 tag
2. `rack.view.php` 中根据 side 显示不同颜色

### 修改告警刷新频率

在 `rack.view.php` 的 JavaScript 中修改 `setInterval` 的时间（当前 30000ms）。

---

## 10. 常见问题排查

### Q1：保存机房/机柜失败

1. 检查 `data/` 目录是否存在且可写（权限 755）
2. 检查 `data/config.json` 是否可写

### Q2：主机上架后槽位不显示

1. 检查主机是否已添加 `rack_room` 和 `rack_name` tag
2. 确认 tag 的 room name 和 rack name 与 config.json 中一致

### Q3：U 位重叠检测不生效

`HostRackManager::isPositionAvailable()` 会在上架前检查重叠。如果出现重叠，说明有主机被直接修改了 tag 但没有经过模块。

### Q4：告警颜色不更新

确认浏览器没有因为 CORS 阻止 30 秒轮询。检查浏览器控制台是否有错误。

---

## 附录：关键代码速查

| 功能 | 文件 | 关键方法 |
|------|------|----------|
| 机房/机柜 CRUD | RackConfig.php | `saveRoom()`, `saveRack()`, `deleteRoom()` |
| 主机上架 | HostRackManager.php | `assignHost()` |
| 主机下架 | HostRackManager.php | `removeHost()` |
| U 位重叠检测 | HostRackManager.php | `isPositionAvailable()` |
| 获取机柜内主机 | HostRackManager.php | `getHostsInRack()` |
| 告警聚合 | HostRackManager.php | `getHostProblems()` |
| 机柜可视化 | rack.view.php | JS DeviceManager, 30s 轮询 |
| 管理界面 | rack.manage.php | JS RackManager, 编辑弹窗 |
