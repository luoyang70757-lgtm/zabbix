# Zabbix Graph Trees 模块 — 开发说明文档

> 写给零 PHP 基础的新手：本文解释 Graph Trees 模块的工作原理、每个文件的作用、以及如何修改它。
>
> **配套文档**：想了解 Zabbix 7.0 前端架构、启动流程、路由机制、MVC 基类，请先阅读 `../../CODE_READING_GUIDE.md`。

---

## 目录

1. [这个模块能做什么](#1-这个模块能做什么)
2. [你需要知道的几个概念](#2-你需要知道的几个概念)
3. [文件结构一览](#3-文件结构一览)
4. [请求是怎么处理的](#4-请求是怎么处理的)
5. [CController 生命周期](#5-ccontroller-生命周期)
6. [数据库设计](#6-数据库设计)
7. [核心类详解](#7-核心类详解)
8. [前端是怎么工作的](#8-前端是怎么工作的)
9. [如何修改这个模块](#9-如何修改这个模块)
10. [常见问题排查](#10-常见问题排查)

---

## 1. 这个模块能做什么

Graph Trees 在 Zabbix 左侧菜单的 **Monitoring** 下增加 "Graph Trees" 入口，提供一个**树形导航的图表浏览器**。

**核心功能：**
- **树形导航** — 左侧面板显示主机组 → 主机 → 分类的三级树结构
- **分类系统** — 基于 item tag 自动分类，替代 Zabbix 已废弃的 Applications
- **图表网格** — 右侧以可配置列数的网格展示预配置图表 + 自动生成的 adhoc 图表
- **缩放查看** — 点击图表卡片弹窗全屏查看
- **自动刷新** — 可配置刷新间隔，自动更新图表图片
- **时间范围** — 支持多种时间范围选择
- **搜索过滤** — 按主机名快速过滤树节点

---

## 2. 你需要知道的几个概念

### 2.1 什么是 Item Tag

Zabbix 7.0 用 tag 来组织 items。每个 item 可以有多个键值对标签，比如 `{component: cpu}`。Graph Trees 用 tag 的 **value** 作为图表的分类名。

### 2.2 什么是 Adhoc Graph

Adhoc 图表是**自动生成**的图表，不需要在 Zabbix 中预先创建。当 items 有数值但没有对应的预配置图表时，模块会自动把相同 units 的 items 分组（每组最多 8 个），用 `chart.php` 渲染成图表。

### 2.3 预配置图表 vs 自动图表

- **Pre-configured**（绿色徽章）：在 Zabbix 中手动创建的 Graph
- **Auto-generated**（黄色徽章）：模块自动生成的 adhoc 图表

---

## 3. 文件结构一览

```
zabbix_graphtrees/
├── manifest.json              # 模块注册声明
├── Module.php                 # 菜单注册（"Monitoring → Graph Trees"）
├── README.md / README_en.md
├── images/                    # 截图
│
├── actions/                   # 控制器（2 个）
│   ├── GraphTrees.php        # 主页面：加载主机组+主机树
│   └── GraphTreesData.php    # AJAX：返回分类列表和图表列表（JSON）
│
├── views/
│   └── graphtrees.php        # 唯一视图：完整 SPA（CSS + HTML + JS）
│
└── lib/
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
 ├─ GraphTrees      (graphtrees)      主页面
 └─ GraphTreesData  (graphtrees.data) AJAX 数据（返回 JSON）
```

---

## 4. 请求是怎么处理的

### 4.1 页面加载

```
1. 用户访问 zabbix.php?action=graphtrees
2. GraphTrees::doAction() 执行：
   a. API::HostGroup()->get() → 所有有监控主机的主机组
   b. API::Host()->get() → 过滤到仅受监控的主机
   c. 构建树形数据结构 → 传给 views/graphtrees.php
3. 视图渲染双栏布局（左侧树 + 右侧空面板）
```

### 4.2 点击主机（AJAX 加载分类）

```
1. 用户点击左侧树中的主机
2. JS fetch: ?action=graphtrees.data&type=categories&hostid=X
3. GraphTreesData::getCategories() 执行：
   a. 获取主机的所有活跃 items（含 tags）
   b. 获取所有预配置图表
   c. 按 tag.value 分组 items → 形成分类
   d. 计算每个分类的：items 数、图表数、adhoc 图表数
   e. 返回 JSON → JS 渲染分类列表
```

### 4.3 点击分类（AJAX 加载图表）

```
1. 用户点击某个分类
2. JS fetch: ?action=graphtrees.data&type=graphs&hostid=X&category=Y
3. GraphTreesData::getGraphs() 执行：
   a. 筛选该分类下的 items
   b. 找出匹配的预配置图表
   c. 找出孤立 items（无对应图表的数值型 items）
   d. mergeOrphanItems() → 按 units 分组，生成 adhoc 图表条目
   e. 返回 JSON → JS 渲染图表网格
```

---

## 5. CController 生命周期

所有 controller 继承 `CController`，5 步执行顺序：

| 步骤 | GraphTrees 实现 | GraphTreesData 实现 |
|------|----------------|-------------------|
| `init()` | `disableCsrfValidation()` | `disableCsrfValidation()` |
| `checkInput()` | 无参数验证 | 验证 `type`, `hostid`, `category` |
| `checkPermissions()` | `>= USER_TYPE_ZABBIX_USER` | `>= USER_TYPE_ZABBIX_USER` |
| `doAction()` | 加载树数据 | 分类/图表数据查询 |
| 响应 | `CControllerResponseData` | 直接 `echo json_encode` |

> GraphTreesData 不走视图，直接输出 JSON（包含 `Content-Type: application/json` header）。

---

## 6. 数据库设计

**这个模块没有任何自己的数据库表。** 纯读操作，所有数据来自 Zabbix API：

| Zabbix 表 | 用途 | API |
|-----------|------|-----|
| `hosts` | 主机名和状态 | `API::Host()->get()` |
| `groups` | 主机组名 | `API::HostGroup()->get()` |
| `items` | 监控项 key、value_type、units、tags | `API::Item()->get()` |
| `graphs` | 预配置图表及其包含的 items | `API::Graph()->get()` |
| `users` | 用户语言偏好 | 直接 PDO 查询 |

用户偏好（自动刷新间隔）存储在浏览器 `localStorage`。

---

## 7. 核心类详解

### 7.1 GraphTreesData（actions/GraphTreesData.php）

最核心的类，包含所有分类和图表逻辑。

**getCategories($hostid)** — 分类引擎：
1. 获取主机所有活跃 items（带 tags）
2. 获取所有预配置图表（带 items 列表）
3. 按 tag.value 分组 items → 每个 tag.value 成为一个"分类"
4. 无 tag 的 items 归入 `__other__`
5. 每个分类计算：
   - 预配置图表数（该分类的 items 属于哪些已有图表）
   - Adhoc 图表数（孤立 items 按 units 分组，每 8 个一组）

**getGraphs($hostid, $category)** — 图表列表：
1. 筛选属于该分类的 items
2. 找出匹配的预配置图表
3. `mergeOrphanItems()` → 按 units 分组，生成 adhoc 条目
4. 返回统一的图表数组

**mergeOrphanItems($items)** — Adhoc 合并逻辑：
1. 按 `units` 分组
2. 每组 ≤8 个 items → 1 个 adhoc 图表，名称取公共前缀
3. 每组 >8 个 → 分成多个，用 `#1`, `#2` 编号
4. 公共前缀 <3 个字符 → 用前 3 个 item 名拼接

---

## 8. 前端是怎么工作的

### 视图结构（views/graphtrees.php）

```
┌─ 左侧面板 280px ────────┬─ 右侧面板（flex）──────────┐
│                         │                            │
│  搜索输入框              │  工具栏                    │
│  展开/折叠按钮           │  ├── 时间范围选择          │
│                         │  ├── 列数选择              │
│  主机组 A               │  ├── 自动刷新间隔          │
│    ├── 主机 1           │  └── 刷新按钮              │
│    │   ├── 分类 CPU     │                            │
│    │   ├── 分类 Memory  │  图表网格（CSS Grid）      │
│    │   └── Other        │  ┌─────┐ ┌─────┐ ┌─────┐  │
│    └── 主机 2           │  │图表1│ │图表2│ │图表3│  │
│  主机组 B               │  └─────┘ └─────┘ └─────┘  │
│    └── ...              │  ┌─────┐ ┌─────┐          │
│                         │  │图表4│ │图表5│          │
│                         │  └─────┘ └─────┘          │
└─────────────────────────┴────────────────────────────┘
```

### JavaScript 核心对象

- **状态管理**：`selectedHostId`, `selectedCategory`, `timeFrom`/`timeTo`, `autoRefreshTimer`
- **树交互**：`toggleGroup()`, `selectHost()`, `selectCategory()`, `filterTree()`
- **AJAX 加载**：`loadCategories()`, `loadGraphs()` → fetch → 更新 DOM
- **图表渲染**：`renderGraphs()` → 创建 `<img>` 标签，src 指向 `chart2.php` 或 `chart.php`
- **缩放弹窗**：`openZoomModal()` → 显示 1800x500 大图

---

## 9. 如何修改这个模块

### 修改默认图表列数

在 `views/graphtrees.php` 中找到 columns 选择器的默认值。

### 调整 adhoc 图表每组最大 items 数

在 `actions/GraphTreesData.php` 的 `mergeOrphanItems()` 中，把 `8` 改成你想要的值。

### 增加新的时间范围选项

在视图的 toolbar 区域和 JS 的 `onTimeRangeChange()` 中添加新选项。

---

## 10. 常见问题排查

### Q1：点击主机后分类为空

1. 确保主机有活跃的 items
2. 确保 items 有 tags（无 tag 的会归入 "Other"）

### Q2：图表图片不显示

1. 检查 `chart2.php` / `chart.php` 是否能正常访问
2. 确认 time 参数在合法范围内

### Q3：自动刷新不工作

自动刷新间隔存储在 `localStorage`。打开浏览器开发者工具 → Application → Local Storage 检查。

---

## 附录：关键代码速查

| 功能 | 文件 | 关键方法 |
|------|------|----------|
| 分类引擎 | GraphTreesData.php | `getCategories()` |
| 图表列表 | GraphTreesData.php | `getGraphs()` |
| Adhoc 合并 | GraphTreesData.php | `mergeOrphanItems()` |
| 树数据加载 | GraphTrees.php | `doAction()` |
| 前端树交互 | graphtrees.php | `selectHost()`, `loadCategories()` |
| 图表渲染 | graphtrees.php | `renderGraphs()`, `buildGraphUrl()` |
