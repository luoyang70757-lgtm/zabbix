# Zabbix Reports 模块 — 开发说明文档

> 写给零 PHP 基础的新手：本文解释 Reports 模块的工作原理、每个文件的作用、以及如何修改它。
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

Reports 模块在 Zabbix 的 **Reports** 菜单下提供多周期基础设施报告。

**核心功能：**
- **四种报告** — 日报、周报、月报、自定义日期范围报告
- **告警汇总** — 按主机组汇总问题事件（数量、严重级别分布）
- **资源排行** — CPU 使用率 Top 5 / 内存使用率 Top 5
- **图表可视化** — 严重级别雷达图 + 主机组问题分布饼图（SVG）
- **PDF 导出** — 导出 PDF 或 HTML 文件（支持 TCPDF/FPDF 自动检测）
- **邮件发送** — 报告邮件（开发中，使用 PHP mail() 功能）
- **调试工具** — 4 个诊断页面用于排查 item key 匹配问题

---

## 2. 你需要知道的几个概念

### 2.1 报告的计算方式

每个报告都需要两个关键数据源：
1. **问题事件** — 通过 `ProblemFinder` 从 Zabbix events 表查询指定时间范围内的事件
2. **资源指标** — 通过 `ItemFinder` 从 Zabbix history 表查询 CPU/内存趋势数据

### 2.2 ProblemFinder 的查询策略

问题查询采用 **6 步算法** 确保不遗漏：
1. 查询时间范围内创建的事件
2. 查询时间范围前创建但持续到范围内的事件（未恢复的 + 恢复时间在范围内的）
3. 合并去重
4. 检查触发器状态（标记已禁用的但不排除）
5. 批量获取恢复时间
6. 解析主机名

---

## 3. 文件结构一览

```
zabbix_reports/
├── manifest.json              # 模块注册声明（15 个 action）
├── Module.php                 # 菜单注册（"Reports → Zabbix Reports"）
├── README.md / README_en.md
├── images/                    # 截图
│
├── actions/                   # 控制器（15 个）
│   ├── DailyReport.php       # 日报页面
│   ├── DailyReportExport.php # 日报 PDF/HTML 导出
│   ├── DailyReportSend.php   # 日报邮件发送
│   ├── DailyReportDebug.php       # 调试：dump 主机 items
│   ├── DailyReportItemScan.php    # 调试：按类别扫描 items
│   ├── DailyReportKeyTest.php     # 调试：测试特定 item key
│   ├── DailyReportSimpleTest.php  # 调试：关键词/通配符搜索
│   ├── WeeklyReport.php / WeeklyReportExport.php / WeeklyReportSend.php
│   ├── MonthlyReport.php / MonthlyReportExport.php / MonthlyReportSend.php
│   └── CustomReport.php / CustomReportExport.php
│
├── views/                     # 视图（4 个）
│   ├── reports.daily.php
│   ├── reports.weekly.php
│   ├── reports.monthly.php
│   └── reports.custom.php
│
└── lib/                       # 工具库（7 个）
    ├── ItemFinder.php         # CPU/内存 item 查找
    ├── ProblemFinder.php      # 问题事件查询引擎
    ├── PdfGenerator.php       # PDF/HTML 导出
    ├── ReportViewHelper.php   # 视图组件工厂（~1694 行）
    ├── ViewRenderer.php       # 页面渲染器
    ├── LanguageManager.php    # 中英文翻译
    └── ZabbixVersion.php      # Zabbix 6/7 版本检测
```

**类的继承关系**：

```
Zabbix 框架                      本模块
─────────                      ────────
CModule
 └─ Module ───────────────────── 菜单注册

CController
 ├─ DailyReport      (reports.daily)      日报页面
 ├─ WeeklyReport     (reports.weekly)     周报页面
 ├─ MonthlyReport    (reports.monthly)    月报页面
 ├─ CustomReport     (reports.custom)     自定义报告
 ├─ *Export          (reports.*.export)   导出 [JSON layout]
 ├─ *Send            (reports.*.send)     邮件 [JSON layout]
 └─ *Debug/*Scan/*Test                   调试工具 [text/plain]
```

---

## 4. 请求是怎么处理的

### 4.1 日报页面（reports.daily）

```
1. 用户访问 zabbix.php?action=reports.daily&year=2025&month=6&day=12
2. DailyReport::doAction() 执行：
   a. 计算当天 00:00 ~ 23:59 的时间戳
   b. API::Host()->get() → 所有被监控主机
   c. ProblemFinder::getProblemsInPeriod() → 当天所有问题事件
   d. ProblemFinder::buildAlertInfo() → 结构化告警数据
   e. 遍历主机，ItemFinder 查询 CPU/内存指标
   f. 组装数据 → CControllerResponseData
3. views/reports.daily.php 渲染（通过 ReportViewHelper 构建）
```

### 4.2 PDF 导出（reports.daily.export）

```
1. DailyReportExport::doAction() → 复用日报的数据查询逻辑
2. 创建 PdfGenerator → 传入数据
3. PdfGenerator::generate()：
   a. 检测 TCPDF → 有则生成 PDF
   b. 检测 FPDF → 有则生成 PDF
   c. 都没有 → 生成 HTML 文件下载
```

---

## 5. CController 生命周期

所有 15 个 controller 遵循统一模式：

| 步骤 | 实现 |
|------|------|
| `init()` | `disableCsrfValidation()` |
| `checkInput()` | 验证各自的参数（year, month, day, week, from_date, to_date 等） |
| `checkPermissions()` | `>= USER_TYPE_ZABBIX_USER` |
| `doAction()` | Report 类：查询数据 → 构建响应；Export 类：查询 → 生成 PDF；Send 类：查询 → mail() |

---

## 6. 数据库设计

**这个模块没有任何自己的数据库表。** 所有数据来自 Zabbix API：

| Zabbix 表 | 用途 | API |
|-----------|------|-----|
| `events` | 问题事件和恢复事件 | `API::Event()->get()`, `API::Problem()->get()` |
| `triggers` | 触发器定义和状态 | `API::Trigger()->get()` |
| `hosts` | 被监控主机 | `API::Host()->get()` |
| `items` | 监控项 key 和值 | `API::Item()->get()` |
| `history*` | 历史数据（CPU/内存趋势） | `API::History()->get()` |
| `users` | 用户语言偏好 | PDO 直接查询 |

---

## 7. 核心类详解

### 7.1 ProblemFinder（lib/ProblemFinder.php）

最重要的问题查询引擎，两个核心方法：

**`getProblemsInPeriod($from, $till, $limit, $hostids)`** — 6 步算法：
1. 查询时间范围内创建的事件（`value=1`）
2. 查询时间范围前创建但仍活跃的事件（未恢复 + 恢复时间在范围内）
3. 合并去重（按 eventid）
4. 检查触发器状态（enabled/disabled/deleted）
5. 批量获取恢复时间
6. 解析主机名

**`buildAlertInfo()`** — 将原始事件转为结构化告警数据，包含：
- 主机名、严重级别、创建/恢复时间
- 触发器是否已禁用标记
- 每个主机的告警计数
- Top-N 问题主机排行

### 7.2 ReportViewHelper（lib/ReportViewHelper.php）

视图组件工厂（1694 行），所有方法都是静态的。关键 builder：

| 方法 | 输出 |
|------|------|
| `getStyleTag()` | 内联 CSS（~700 行） |
| `getScriptTag()` | JS：表格排序、搜索过滤、SVG 图表渲染 |
| `buildStatsGrid($data)` | 4 个统计卡片 |
| `buildTopResourceSection($data)` | 双列：Top 5 CPU + Top 5 内存表格 |
| `buildChartsRow($alerts, $hostsByGroup)` | 双列：雷达图 + 饼图 |
| `buildTopProblemHosts($topHosts)` | 问题主机标签云 |
| `buildAlertSection($alerts, $limit)` | 可搜索排序的告警表格 |
| `buildHostGroupSection($hostsByGroup, $limit)` | 按组的主机详情表格 |
| `buildHeader(...)` | 页面标题 + 日期选择器 + 导出按钮 |

图表（雷达图和饼图）是客户端 SVG：数据通过 `data-chart` 属性嵌入 HTML，JS 解析后绘制多边形、圆形、文本。

### 7.3 PdfGenerator（lib/PdfGenerator.php）

PDF 生成器：优先 TCPDF → 回退 FPDF → 回退 HTML 下载。

**`generate()` 流程**：
1. 检测 TCPDF/FPDF
2. 如果都没有 → `generateHTML()` 产生下载
3. HTML 生成会**复用** `ReportViewHelper` 的 builder，确保导出样式与屏幕一致

---

## 8. 视图是怎么渲染的

### 报告页面结构

```
┌─ 页面标题 + 日期选择器 + 导出按钮 ────────┐
├─ 统计卡片（4 个） ────────────────────────┤
│  [问题数] [恢复数] [主机组数] [主机总数]     │
├─ Top CPU / Top 内存（双列） ──────────────┤
│  rank | host | CPU% [████░░] 85%         │
├─ 图表区（双列） ──────────────────────────┤
│  雷达图（严重级别分布） | 饼图（主机组分布）  │
├─ 问题主机标签云 ──────────────────────────┤
├─ 告警表格（可搜索排序） ────────────────────┤
│  # | Host | Severity | Problem | Time     │
├─ 主机组表格（可搜索排序） ──────────────────┤
│  # | Group | Host | CPU% | Mem% | ...    │
└──────────────────────────────────────────┘
```

四个视图（daily/weekly/monthly/custom）结构完全相同，只有标题和日期参数不同。

---

## 9. 如何修改这个模块

### 新增报告类型（如"季度报告"）

**步骤 1**：在 `manifest.json` 添加 action `reports.quarterly`
**步骤 2**：创建 `actions/QuarterlyReport.php`（参考 DailyReport 的代码结构）
**步骤 3**：创建 `views/reports.quarterly.php`（直接复用 ReportViewHelper 的 builder）
**步骤 4**：在 `Module.php` 菜单中添加入口

### 修改 PDF 导出样式

在 `PdfGenerator.php` 的 `generateHTML()` 中修改 HTML 结构。样式定义在 `ReportViewHelper::getStyleTag()` 中。

### 增加新的图表类型

在 `ReportViewHelper::getScriptTag()` 的 JS 中添加新的 SVG 绘制函数，在 `buildChartsRow()` 中添加新的图表容器。

---

## 10. 常见问题排查

### Q1：报告数据为空

1. 确保时间范围内有活跃的问题事件
2. 确保主机上有 CPU/内存相关的 item key（`system.cpu.util`, `vm.memory.size[total]` 等）
3. 使用调试工具（`reports.debug`, `reports.scan`, `reports.test`）排查

### Q2：PDF 导出失败

1. 如果安装了 TCPDF/FPDF，检查类是否能正常加载
2. 如果都没有，模块会自动回退到 HTML 下载
3. 检查 `include/` 目录下是否有 PDF 库

### Q3：CPU/内存数据不准确

ItemFinder 通过匹配 item key 查找数据。如果主机使用非标准的 key（如 Agent 自定义 key），可能找不到。使用 `reports.keytest` 测试特定 key。

### Q4：图表不显示

雷达图和饼图是客户端 SVG 渲染。检查浏览器控制台是否有 JS 错误，确认 `data-chart` 属性中有有效 JSON。

---

## 附录：关键代码速查

| 功能 | 文件 | 关键方法 |
|------|------|----------|
| 日报数据查询 | DailyReport.php | `doAction()` |
| 问题查询 | ProblemFinder.php | `getProblemsInPeriod()`, `buildAlertInfo()` |
| CPU 查找 | ItemFinder.php | `findCpuUtilization()`, `findCpuCount()` |
| 内存查找 | ItemFinder.php | `findMemoryUtilization()`, `findMemoryTotal()` |
| PDF 导出 | PdfGenerator.php | `generate()`, `generateHTML()` |
| 统计卡片 | ReportViewHelper.php | `buildStatsGrid()` |
| 告警表格 | ReportViewHelper.php | `buildAlertSection()` |
| 图表渲染 | ReportViewHelper.php | `getScriptTag()` (JS SVG) |
| 翻译 | LanguageManager.php | `t('key')` |
