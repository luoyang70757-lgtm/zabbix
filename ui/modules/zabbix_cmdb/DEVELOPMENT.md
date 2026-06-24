# Zabbix CMDB 模块 — 开发说明文档

> 写给零 PHP 基础的新手：本文解释 CMDB 模块的工作原理、每个文件的作用、以及如何修改它。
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
8. [视图是怎么渲染的](#8-视图是怎么渲染的)
9. [如何修改这个模块](#9-如何修改这个模块)
10. [常见问题排查](#10-常见问题排查)

---

## 1. 这个模块能做什么

CMDB（Configuration Management Database）是一个 **只读** 的 Zabbix 模块，提供资产配置信息的统一浏览面板。

**核心功能：**
- **主机列表** — 展示所有监控主机的 CPU、内存、OS、架构等硬件信息
- **主机组汇总** — 按主机组聚合，显示每组的 CPU 总数、内存总数
- **全局统计** — 顶部卡片显示 CPU 总核数、总内存、主机数、组数
- **多维度过滤** — 按主机组、接口类型、关键字搜索
- **多列排序** — 支持按 CPU 使用率、内存使用率、OS 等字段排序
- **颜色编码** — 告警级别用不同颜色标识，CPU/内存使用率带进度条

---

## 2. 你需要知道的几个概念

### 2.1 什么是 Item Key

Zabbix 通过 `item key` 来标识一个监控项。比如 `system.cpu.util` 表示 CPU 使用率，`vm.memory.size[total]` 表示总内存。CMDB 模块就是通过匹配这些 key 来找到对应数据的。

### 2.2 什么是 Zabbix API

Zabbix 提供了内部的 PHP API（`API::Host()->get()` 等方法），模块通过这些 API 查询数据，不直接操作数据库。

### 2.3 什么是 batchGet

传统的做法是每个主机发一次 API 请求。`batchGetHostItems()` 用一次 API 请求查所有主机的所有 item，大幅减少请求次数。

---

## 3. 文件结构一览

```
zabbix_cmdb/
├── manifest.json              # 模块注册声明
├── Module.php                 # 菜单注册（"Inventory → CMDB"）
├── README.md / README_en.md
├── images/                    # 截图
│
├── actions/                   # 控制器（2 个页面）
│   ├── Cmdb.php              # 主机列表控制器
│   └── CmdbGroups.php        # 主机组汇总控制器
│
├── views/                     # 视图模板
│   ├── cmdb.php              # 主机列表页面（HTML + CSS + JS）
│   └── cmdb.groups.php       # 主机组汇总页面
│
└── lib/                       # 工具库
    ├── ItemFinder.php         # 核心：匹配和批量获取监控项数据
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
 ├─ Cmdb         (cmdb)  ────── 主机列表
 └─ CmdbGroups   (cmdb.groups)  主机组汇总
```

---

## 4. 请求是怎么处理的

### 4.1 模块注册

```
ZBase::run() → loadModules()
    ↓
CModuleManager 读取 manifest.json
    ↓
Module::init() 被调用
    ↓
注册菜单：Inventory → CMDB
    ├── 主机列表 → action=cmdb
    └── 主机组 → action=cmdb.groups
```

### 4.2 主机列表页（action=cmdb）

```
1. 用户访问 zabbix.php?action=cmdb
2. CRouter 匹配 → Modules\ZabbixCmdb\Actions\Cmdb
3. Cmdb::doAction() 执行：
   a. getHostGroups() → 加载主机组（4 级回退策略）
   b. getFilteredHostIds() → 按搜索/组/接口类型筛选主机
   c. computeGlobalStats() → 2 次 API 调用获取全局统计
   d. 分页计算 → 截取当前页的主机 ID
   e. getHostDetails() → 1 次 API 调用获取详情
   f. ItemFinder::batchGetHostItems() → 批量获取 8 类监控项
   g. 合并数据 → 传给 views/cmdb.php
4. 视图渲染表格
```

**API 调用次数：最优约 7 次**（主页面已优化），主机组页面未优化（每个主机单次查询）。

---

## 5. CController 生命周期

每个 controller 都继承 `CController`，遵循 5 步生命周期：

| 步骤 | Cmdb 的实现 | 说明 |
|------|------------|------|
| `init()` | `disableCsrfValidation()` | 关闭 CSRF 校验 |
| `checkInput()` | 验证 8 个 GET 参数 | search, groupid, sort, page 等 |
| `checkPermissions()` | `>= USER_TYPE_ZABBIX_USER` | 任何登录用户可访问 |
| `doAction()` | 查询主机数据 → 构建响应 | 核心业务逻辑 |
| `setResponse()` | `CControllerResponseData([...])` | 传递数据到视图 |

---

## 6. 数据库设计

**这个模块没有任何自己的数据库表。** 它是纯读操作，所有数据通过 Zabbix API 查询：

| Zabbix 表 | 用到的字段 | API 方法 |
|-----------|-----------|---------|
| `hosts` | hostid, host, name, status | `API::Host()->get()` |
| `hstgrp` | groupid, name | `API::HostGroup()->get()` |
| `interface` | ip, type, available | `API::HostInterface()->get()` |
| `items` | key_, lastvalue, value_type | `API::Item()->get()` |
| `history*` | value, clock | `API::History()->get()` |

**唯一的直接数据库访问**：`LanguageManager` 通过 PDO 查询 `users.lang` 和 `settings.default_lang`。

---

## 7. 核心类详解

### 7.1 ItemFinder（lib/ItemFinder.php）

最核心的工具类，负责匹配已知的 item key 模式并获取值。

**单主机方法**（用于主机组页面）：
- `findCpuCount($hostid)` — 匹配 `system.cpu.num`、`system.hw.cpu.num`
- `findMemoryTotal($hostid)` — 匹配 `vm.memory.size[total]`、`vm.memory.total`
- `findCpuUsage($hostid)` — 匹配 `system.cpu.util`
- `findMemoryUsage($hostid)` — 匹配 `vm.memory.util`
- `findKernelVersion($hostid)` — 匹配 `system.uname`
- `findOperatingSystem($hostid)` — 匹配 `system.sw.os`

**批量方法**（用于主机列表页面，性能优化）：
- `batchGetHostItems($hostIds)` — 三阶段管道：
  - **Phase 1**：一次 API 调用查询所有已知 key（最快路径）
  - **Phase 2**：对未匹配的主机做模糊搜索（回落策略）
  - **Phase 3**：填充 lastvalue 为空的历史数据

### 7.2 LanguageManager（lib/LanguageManager.php）

多层级语言检测：
1. `CWebUser::get('lang')` → 2. `$GLOBALS['USER_DETAILS']` → 3. `$_SESSION` → 4. 数据库直查 `users.lang` → 5. 系统默认语言 → 6. 回退 `en_US`

支持 `zh_CN` 和 `en_US`，约 68 个翻译键。

---

## 8. 视图是怎么渲染的

### 主机列表页（views/cmdb.php）

```
┌─ CSS（内联样式，约 530 行）──────┐
├─ 搜索表单（带 500ms 防抖）───────┤
├─ 统计卡片（4 个数字卡片）────────┤
├─ 分页栏（上）───────────────────┤
├─ 主机表格（12 列）──────────────┤
│   # | 主机名 | 系统名 | IP | 架构 │
│   接口类型 | CPU核 | CPU% | 内存总量│
│   内存% | OS | 主机组             │
├─ 分页栏（下）───────────────────┤
├─ JavaScript（表单自动提交等）────┤
└────────────────────────────────┘
```

使用 `ViewRenderer::render()` 包装 Zabbix 的 `CHtmlPage`。

---

## 9. 如何修改这个模块

### 增加一个新的监控指标

以添加"磁盘使用率"为例：

**步骤 1**：在 `ItemFinder.php` 添加查找方法：
```php
public static function findDiskUsage($hostid) {
    return self::findItemByPatterns($hostid, [
        'vfs.fs.size[/,pused]',
        'vfs.fs.size[%,pused]',
        'vfs.fs.pused[/]',
    ], 'disk');
}
```

**步骤 2**：在 `Cmdb.php` 的 `doAction()` 中调用，加入响应数据。

**步骤 3**：在 `cmdb.php` 表格中增加一列，显示磁盘使用率。

### 修改默认每页行数

打开 `actions/Cmdb.php`，修改常量：
```php
private const PAGE_SIZE_DEFAULT = 50; // 改成你要的值
```

---

## 10. 常见问题排查

### Q1：页面显示"无数据"

1. 确保有被监控的主机（status=0）
2. 确保主机上有 `system.cpu.util` 等标准 item
3. 查看 `诊断 → 调试` 页面检查 item key 匹配情况

### Q2：统计卡片数字不对

统计数据通过 `API::Item()->get()` 聚合，如果某个主机的 item key 不标准，
可能会漏算。可以用 ItemFinder 的 `batchGetHostItems` 调试。

### Q3：修改代码后没生效

```bash
docker restart zabbix-web
```
PHP OPcache 会缓存旧文件。

---

## 附录：关键代码速查

| 功能 | 文件 | 关键方法 |
|------|------|----------|
| 主机列表 | Cmdb.php | `doAction()`, `getFilteredHostIds()` |
| 主机组汇总 | CmdbGroups.php | `doAction()` |
| 批量获取 items | ItemFinder.php | `batchGetHostItems()` |
| CPU 信息 | ItemFinder.php | `findCpuCount()`, `findCpuUsage()` |
| 内存信息 | ItemFinder.php | `findMemoryTotal()`, `findMemoryUsage()` |
| 语言检测 | LanguageManager.php | `t('key')`, `detectLanguage()` |
| 页面渲染 | cmdb.php | 表格+搜索+统计卡片 |
