# Zabbix Reports 模块 — 开发说明

> 面向零 PHP 基础的新手：解释大屏的数据怎么来、页面怎么拼、样式和交互怎么改。
>
> 当前版本 **v1.3.0**：只保留按月数据；自定义报表、日报、周报均已移除；页面重写为 Operations Dashboard（月度运行态势）。

---

## 目录

1. [这个模块现在做什么](#1-这个模块现在做什么)
2. [先认识几个词](#2-先认识几个词)
3. [文件结构](#3-文件结构)
4. [一次页面请求的完整流程](#4-一次页面请求的完整流程)
5. [控制器生命周期](#5-控制器生命周期)
6. [数据契约：视图能拿到什么](#6-数据契约视图能拿到什么)
7. [ProblemFinder 的查询策略](#7-problemfinder-的查询策略)
8. [大屏视图的结构](#8-大屏视图的结构)
9. [样式与交互怎么改](#9-样式与交互怎么改)
10. [导出是怎么工作的](#10-导出是怎么工作的)
11. [常见问题排查](#11-常见问题排查)
12. [安全与性能注意事项](#12-安全与性能注意事项)

---

## 1. 这个模块现在做什么

模块只在 Zabbix 的 **Reports** 菜单下注册一个入口：

```
Reports → 月度运行态势
             action = reports.monthly
```

打开后直接显示当前年月的运行态势，不再有表单页、也没有自定义日期范围。

一屏包含：

- 顶部健康状态、实时时钟、数据周期；
- 5 个 KPI 指标卡：告警事件、已恢复（含恢复率）、未恢复、监控主机、高危告警（High+Disaster）；
- 0–5 级告警环形图，底部附高危告警占比；
- 主机组告警分布（含占比，最多 8 组）；
- 问题最多主机 Top 8（附主机组标签）；
- 本月新增告警表（最近 10 条，含恢复时间与状态）；
- 年月 / 主机组筛选、全屏、刷新、导出、返回控制台。

页面不出现旧版报表标题；所有文案走 `LanguageManager` 的中英文词条。

---

## 2. 先认识几个词

| 词 | 在本模块里的含义 |
|----|------------------|
| **module** | `manifest.json` + `Module.php`，告诉 Zabbix “我是谁、菜单放哪、有哪些 action” |
| **action** | URL 里的 `zabbix.php?action=reports.monthly`，一个 action 对应一个控制器类 |
| **controller** | `actions/*.php`，负责读参数、查数据、把数据交给视图 |
| **view** | `views/*.php`，负责把数据变成 HTML；本模块的视图还内联了 CSS 和 JS |
| **lib** | 可复用的工具类：查告警、查监控项、翻译、生成 PDF |
| **layout** | Zabbix 的页面外壳。普通页面用默认布局；导出 / 邮件用 `layout.json`，不套页面 |

---

## 3. 文件结构

```
zabbix_reports/
├── manifest.json                  # 模块元数据 + 3 个 action 路由
├── Module.php                     # 注册 Reports 菜单
├── README.md / README_en.md
├── DEVELOPMENT.md                 # 本文件
├── images/                        # 历史截图
│
├── actions/                       # 控制器（3 个）
│   ├── MonthlyReport.php          # 大屏数据准备 + 渲染
│   ├── MonthlyReportExport.php    # 导出真实 PDF（不再回退 HTML）
│   └── MonthlyReportSend.php      # 邮件发送（页面无按钮）
│
├── views/                         # 视图（1 个）
│   └── reports.monthly.php        # 大屏：数据整理 + CSS + HTML + JS
│
└── lib/                           # 工具库
    ├── ItemFinder.php             # CPU / 内存监控项查询（PDF 导出使用）
    ├── ProblemFinder.php          # 告警事件查询与聚合
    ├── PdfGenerator.php           # PDF 生成（TCPDF 子类 + 双字体 HTML）
    ├── ReportViewHelper.php       # 旧版 HTML 报表组件（PDF 不再依赖）
    ├── LanguageManager.php        # 中英文词条
    ├── ZabbixVersion.php          # Zabbix 6 / 7 版本检测
    └── tcpdf/                     # 内置 TCPDF 6.11.4 + DroidSansFallback 字体
```

### 类的关系

```
Zabbix 框架                         本模块
─────────                        ────────
CModule
 └─ Module ─────────────────────── 菜单注册

CController
 ├─ MonthlyReport        (reports.monthly)          页面
 ├─ MonthlyReportExport  (reports.monthly.export)   导出 [layout.json]
 └─ MonthlyReportSend    (reports.monthly.send)     邮件 [layout.json]
```

`manifest.json` 里只有这 3 个 action。`reports.monthly` 这个 id **故意没有改名**：菜单名可以换，但路由 id 一改，旧书签、外部链接和已注册模块都可能失效。

---

## 4. 一次页面请求的完整流程

```
1. 浏览器访问：
   zabbix.php?action=reports.monthly&year=2026&month=7&groupid=2

2. Zabbix 根据 manifest.json 找到 MonthlyReport 类。

3. MonthlyReport::doAction()：
   a. 读 year / month，钳制到“今年或去年”、1–12 月
   b. 算出月初 00:00:00 和月末 23:59:59 的时间戳
   c. API::Host()->get() 取主机（可按 groupid 过滤）
   d. ProblemFinder::getProblemsInPeriod() 取周期内告警
   e. ProblemFinder::buildAlertInfo() 组装表格要用的告警数组
   f. 按主机组整理 hosts_by_group（一次 HostGroup.get 带回成员，不再逐组查主机）
   g. 组装成 $data，交给 CControllerResponseData

   注意：CPU / 内存不在页面请求里查询；PDF 导出是独立请求，由 MonthlyReportExport + ItemFinder 采集。

4. views/reports.monthly.php：
   a. 从 $data 取字段、做类型保护、算派生指标
   b. 生成 KPI、环形图、排行、告警表格的 HTML 片段
   c. 输出内联 <style>
   d. 输出 .ops-screen 大屏结构
   e. 输出一小段 JS：时钟、全屏、锁定背景滚动

5. 浏览器显示大屏；点“导出”再发一次独立请求给 reports.monthly.export。
```

### 为什么页面是内容区覆盖层（保留左侧菜单）

`views/reports.monthly.php` 的第一段 CSS：

```css
.ops-screen {
    position: absolute;
    inset: 0;
    z-index: 997;
}
```

大屏的父元素是 Zabbix 的 `.wrapper`，它已经扣掉了左侧菜单宽度（展开 175px、收起 48px）。`position: absolute; inset: 0` 因此只会铺满菜单右侧的内容区，左侧菜单仍然可见、可点击。

好处是：

- 不依赖 Zabbix 主题和布局，投屏时就是整块深色界面；
- 菜单收起/展开时 `.wrapper` 自动变宽，大屏跟着变宽，不需要写死 175px；
- 不用改 Zabbix 核心模板；
- “返回控制台”只是一个普通链接，离开页面即可。

`z-index: 997` 低于侧栏的 998，菜单和二级菜单浮层始终在大屏之上。只有点“全屏”时，`.ops-screen` 才会脱离 `.wrapper` 占满整块屏幕，这是全屏按钮的预期行为。

---

## 5. 控制器生命周期

三个控制器都遵循同一套 Zabbix 控制器模式：

| 步骤 | 作用 |
|------|------|
| `init()` | 关闭 CSRF / SID 校验，兼容 Zabbix 7 的 `disableCsrfValidation()` 与 Zabbix 6 的 `disableSIDvalidation()` |
| `checkInput()` | 校验参数；页面只接受 `year`、`month`、`groupid` |
| `checkPermissions()` | 要求至少 `USER_TYPE_ZABBIX_USER`，普通用户不能看 |
| `doAction()` | 页面：查数据 → 返回 `CControllerResponseData`；导出：查数据 → 输出文件；邮件：查数据 → 调邮件 API |

### 参数钳制

`MonthlyReport::doAction()` 里对年月做了保护：

```php
$year  = max($currentYear - 1, min($currentYear, (int) $year));
$month = max(1, min(12, (int) $month));
```

所以 URL 里写 `year=1999` 或 `month=13` 不会报错，而是退回当前年 / 当前月附近。这是“前端参数不可信”的基本做法。

### 主机组过滤

`groupid` 为空表示全部主机组；不为空时：

1. `API::HostGroup()->get(['groupids' => $groupId])` 取组名；
2. `API::Host()->get(['groupids' => $groupId, ...])` 只取该组主机；
3. 传给 `ProblemFinder::getProblemsInPeriod()` 的主机 id 列表也随之收窄。

因此 KPI、主机组分布、问题主机和告警表格会一起变化，不只是表格过滤；导出 PDF 仍包含 CPU / 内存数据。

---

## 6. 数据契约：视图能拿到什么

控制器最后把 `$data` 放进响应。视图里可以直接读这些键（都有默认值保护）：

| 键 | 类型 | 含义 |
|----|------|------|
| `filter_year` / `filter_month` | int | 当前选择的年、月 |
| `report_period` | string | 展示用周期，例如 `2026年7月` 或 `2026-07` |
| `filter_groupid` | string | 当前主机组 id，空字符串表示全部 |
| `filter_group_name` | string | 当前主机组名称 |
| `all_groups` | array | 主机组列表，每项含 `groupid`、`name` |
| `problem_count` | int | 周期内告警总数 |
| `resolved_count` | int | 其中已恢复数量 |
| `alert_info` | array | 告警明细，见下表 |
| `hosts_by_group` | array | `组名 => 主机数组` |
| `top_problem_hosts` | array | `主机名 => 告警数`，已倒序，取前 10 |
| `top_cpu_hosts` | array | 兼容字段，当前页面固定为空数组；PDF 导出自行采集 |
| `top_mem_hosts` | array | 兼容字段，当前页面固定为空数组；PDF 导出自行采集 |
| `cpu_total` | array | 兼容字段，当前页面固定为空数组；PDF 导出自行采集 |
| `mem_total` | array | 兼容字段，当前页面固定为空数组；PDF 导出自行采集 |

### `alert_info` 每一项

| 字段 | 含义 |
|------|------|
| `host` | 主机名 |
| `alert` | 告警描述 |
| `severity` | 0–5，对应未分类 / 信息 / 警告 / 一般严重 / 严重 / 灾难 |
| `time` | 告警时间，`Y-m-d H:i:s` |
| `recovery_time` | 恢复时间；为空表示未恢复 |
| `trigger_disabled` | 触发器是否已禁用 / 删除 |

视图用 `recovery_time` 是否为空判断“已恢复 / 未恢复”；用 `trigger_disabled` 在描述后面加一个小标签。

### 视图里做的派生计算

控制器给的是“原料”，视图还会算：

- `activeCount = problem_count - resolved_count`；
- 恢复率 = `resolved_count / problem_count`；
- 告警等级计数：`severityCounts[0..5]`；
- 高危占比 = `(severityCounts[4] + severityCounts[5]) / severityTotal`；
- 环形图 `conic-gradient` 的颜色区间；
- 主机组告警数：通过 `hosts_by_group` 建立“主机名 → 组名”的映射；组占比 = 该组告警数 / 总告警数；
- 表格按时间倒序只取**当月发生**的最近 10 条；
- `alert_info` 仍包含跨月未恢复问题（用于 KPI、等级分布等统计），只在“最新告警”表格按 `time` 的年月前缀过滤，历史未恢复问题不会混入该表。

这些都不写数据库，只做展示层计算，所以改样式不会影响数据。

---

## 7. ProblemFinder 的查询策略

告警查询不是简单的一条 SQL，而是 **6 步算法**，目的是不遗漏跨周期的问题：

1. 查周期内创建的事件；
2. 查周期前创建、但周期内才恢复的事件；
3. 查周期前创建、到周期结束仍未恢复的事件；
4. 合并去重；
5. 批量查恢复时间、触发器状态；
6. 解析主机名，组装 `alert_info`。

关键参数：

```php
ProblemFinder::getProblemsInPeriod($from, $till, 500, $hostIds);
```

- `$from` / `$till`：月初 / 月末时间戳；
- `500`：单次最多返回 500 条问题事件，防止大环境拖慢页面；
- `$hostIds`：主机组过滤后的主机 id 列表；为空表示不限制。

如果环境告警很多，优先用页面上的主机组筛选，而不是把 500 改大。

---

## 8. 大屏视图的结构

`views/reports.monthly.php` 可以分成 5 段：

```
1. PHP 数据准备（文件开头到 <style> 之前）
2. <style> 大屏 CSS
3. <div class="ops-screen"> 页面结构
4. <script> 时钟 / 全屏 / 背景滚动锁定
```

### 8.1 数据准备段

- `$t()`：翻译快捷函数；
- `$e()`：HTML 转义，所有主机名、告警描述、组名都必须过它；
- 对 `$data` 的每个数组字段做 `is_array()` 保护；
- 计算 `hostCount`、`groupCount`、`hostGroupMap`；
- 计算健康状态：无告警 = 平稳；有未恢复 = 告警；全部恢复 = 平稳；
- 生成 `$legendRows`、`$donutGradient`、`$groupRows`、`$problemHostRows`、`$alertRows`，以及 `$severityTotal`、`$highSeverityCount`、`$highSeverityRate`；
- 生成年 / 月 / 主机组下拉选项；
- 拼导出 URL。

### 8.2 CSS 段

整体是“蓝灰底 + 青色高亮”，所有类名以 `.ops-` 开头，避免污染 Zabbix 原生样式。大屏只覆盖菜单右侧内容区。

主要分区：

| 区块 | 关键类 | 作用 |
|------|--------|------|
| 全屏容器 | `.ops-screen` | absolute 覆盖内容区、蓝灰渐变背景、网格纹理 |
| 顶部 | `.ops-header`、`.ops-brand`、`.ops-health`、`.ops-clock` | 标题、健康状态、时钟 |
| 工具条 | `.ops-toolbar`、`.ops-select`、`.ops-btn` | 年月 / 组筛选、导出、全屏 |
| KPI | `.ops-kpis`、`.ops-kpi` | 5 张指标卡 |
| 主网格 | `.ops-grid` | 3 列 2 行：等级 / 组分布 / 问题主机 + 告警通栏 |
| 面板 | `.ops-panel`、`.ops-panel-title` | 每个区块的边框、标题、角标 |
| 环形图 | `.ops-donut`、`.ops-legend`、`.ops-severity-foot` | `conic-gradient` + 图例 + 高危占比条 |
| 主机组 / 主机排行 | `.ops-group-row`、`.ops-host-row` | 告警数量条、占比、主机组标签 |
| 告警表 | `.ops-table`、`.ops-sev`、`.ops-state` | 表格、等级胶囊、状态胶囊 |

### 8.3 页面结构段

```
.ops-screen
├── header          标题 + 健康状态 + 时钟
├── .ops-toolbar    周期 + 下拉 + 导出 / 全屏 / 刷新 / 返回
├── .ops-kpis       5 张 KPI 卡
├── .ops-grid
│   ├── 等级环形图（含高危占比）
│   ├── 主机组告警
│   ├── 问题最多主机
│   └── 本月新增告警表（通栏 3 列）
└── footer          数据来源 + 生成时间
```

### 8.4 JS 段

只有三件事：

1. **时钟**：每秒更新 `#ops-clock` 和 `#ops-date`；
2. **全屏**：`opsToggleFullscreen()` 调 `requestFullscreen()` / `exitFullscreen()`，并切换按钮文字；
3. **锁定背景滚动**：给 `<body>` 加 `ops-locked`，CSS 里 `overflow: hidden`。

没有引入 jQuery、React 或构建工具，和模块原有风格一致。

---

## 9. 样式与交互怎么改

### 9.1 改主标题

在视图的 HTML 段找到：

```html
<h1>基础设施<span>运行态势</span></h1>
```

直接改文字即可。注意这是硬编码中文；如果要中英双语，应该像其他文案一样走 `LanguageManager` 词条。

### 9.2 改主题色

CSS 顶部有一组变量：

```css
.ops-screen {
    --ops-cyan: #22d3ee;
    --ops-blue: #38bdf8;
    --ops-green: #34d399;
    --ops-amber: #fbbf24;
    --ops-red: #fb7185;
    --ops-purple: #a78bfa;
}
```

改这里会影响按钮、边框、KPI 装饰、标题竖线等。**但**以下位置是写死的渐变色，需要一起改：

- `.ops-severity-meter i`（高危占比条，红→紫）；
- `.ops-kpi-meter i`（恢复率条，绿）；
- `.ops-group-bar span`（组分布，橙）；
- `.ops-host-bar span`（主机条，红）；
- `.ops-sev.s0`–`.ops-sev.s5`（告警等级胶囊）；
- PHP 里的 `$severityDefs` 颜色数组。

等级颜色是“数据驱动”的：环形图用 `$severityDefs` 生成 `conic-gradient`，图例和表格胶囊也用它。改等级颜色时改 `$severityDefs` 一处，再同步 `.ops-sev.s*` 的 CSS 颜色即可。

### 9.3 改 KPI 卡

KPI 在 `.ops-kpis` 里，每张卡结构是：

```html
<div class="ops-kpi is-cyan">
    <div class="ops-kpi-label">告警事件</div>
    <div class="ops-kpi-value">184<small>起</small></div>
    <div class="ops-kpi-foot">本周期累计</div>
</div>
```

增删卡片时：

1. 改 `.ops-kpis` 的 `grid-template-columns: repeat(5, ...)`；
2. 复制一个 `.ops-kpi`，换 `is-cyan / is-green / is-red / is-blue / is-purple`；
3. 数字用 `number_format()`，别直接输出未格式化的大数；
4. 新增文案加进 `LanguageManager`。

### 9.4 改表格列

表头在 `.ops-alerts` 的 `<thead>`，表体在 PHP 的 `$alertRows` 循环里。

- 改列顺序：两边一起改；
- 加列：`<th>` 加一个，`$alertRows` 每行加对应 `<td>`；
- 列宽：`.ops-table th:nth-child(n)` 和 `td:nth-child(n)` 成对改；
- 表格只显示 10 条：改 `array_slice($alerts, 0, 10, true)`。

### 9.5 改自动刷新

当前只有手动“刷新”按钮。要自动刷新，可以在 JS 末尾加：

```js
window.setInterval(function () {
    location.reload();
}, 5 * 60 * 1000);
```

注意：刷新会重新查一遍 Zabbix 数据，大环境不要设得太频繁。

### 9.6 加一个“发送邮件”按钮

`reports.monthly.send` 路由仍然存在，但页面没有按钮。若要加：

```html
<a class="ops-btn" href="zabbix.php?action=reports.monthly.send&year=...&month=...">发送</a>
```

先在 `MonthlyReportSend.php` 里确认收件人和邮件配置，不要直接暴露给普通用户。该动作统计的是**当前月**，不读取 `year` / `month` 参数；没有 sendmail 时 `mail()` 返回 `false`，接口返回 JSON 状态而不是 500。

### 9.7 改背景与隔离 Zabbix 主题

`.ops-screen` 使用单一底色，与左侧 Zabbix 菜单栏（blue-theme `.sidebar`）一致：

```css
--ops-bg: #0a466a;
background: var(--ops-bg);
```

不要再叠 radial-gradient、linear-gradient、网格伪元素或大范围内阴影；叠加后即使主色相同，视觉上也会偏离菜单栏。图表、面板、KPI 卡的配色与这个页面底色是两个独立层次，改底色时不要动 `--ops-cyan`、`--ops-red` 以及各图表的 inline 颜色。

**不要删除**这段重置：

```css
.ops-screen :where(header, main, footer, section, article, nav, aside) {
    min-width: 0;
    margin: 0;
    padding: 0;
    border: 0;
    background: transparent;
    box-shadow: none;
}
```

Zabbix 全局主题会给 `header` 加 `height:45px; background:#fff` 和 `min-width:1200px`，给 `section` 加边框，给 `section:not(:last-child)` 加 `margin-bottom:10px`。这些规则会穿透到大屏，导致白条、灰色边框和多余纵向间距；`min-width` 还会让 1366×768 下的 header 撑出横向滚动条。上面用 `:where()` 降低优先级，只清掉容器自身的默认样式，不会盖掉 `.ops-*` 组件的颜色。以后在 `.ops-screen` 里新增 `article`、`aside` 等标签，也要把它们加进这个选择器。

### 9.8 不同分辨率的纵向适配

基础样式按 1920×1080 设计，宽度和高度分别有兜底断点。

高度：

- `@media (max-height: 1060px)`：缩小 header、toolbar、KPI 卡、网格间距、面板内边距和表格行高，覆盖 1600×900、1440×900、1536×864；
- `@media (max-height: 900px)`：再压主机榜 / 主机组榜的行高，覆盖 16:10 缩放的 1536×864；
- `@media (max-height: 820px)`：最紧凑一档，保证 8 行组分布、8 行主机 + 10 行告警表完整落在面板内，覆盖 1366×768；
- `@media (max-height: 740px)`：极矮窗口（如 1366×700）放弃塞进一屏，`.ops-screen` 改为整页纵向滚动，面板给 `min-height`，宁可滚动也不裁切；
- 2560×1440、1920×1200 等高于 1060 的屏幕沿用基础样式。

宽度：

- `@media (max-width: 1700px)`：图例改单列、环图缩小到 142px，避免三列变窄后名称与数值互挤；
- `@media (max-width: 1500px)`：进一步缩小标题、数字字号和面板内边距；
- `@media (max-width: 1200px)`：网格改两列（等级 + 组 / 主机 / 告警），KPI 三列，整页允许滚动；
- `@media (max-width: 820px)`：单列手机布局。

改完布局后，至少用 1920×1080、1600×900、1440×900、1366×768、1536×864、2560×1440 六档检查（中英文各一遍）：

- `.ops-screen` 的 `x` 必须等于 `.sidebar` 的 `right`，不能压住菜单；
- `.ops-panel` 的 `scrollHeight` 不应超过 `clientHeight`；
- `.ops-footer` 必须落在视口内；
- `.wrapper` 不能出现横向滚动条。1366×768 下 Zabbix 全局 `header` / `footer` 的 `min-width: 1200px` 会撑宽内容区，必须靠 `.ops-screen :where(...)` 的 `min-width: 0` 和 `body.ops-locked .wrapper { overflow: hidden }` 兜住。

---

## 10. 导出是怎么工作的

导出是**独立请求**，不会复用页面内存里的数据：

```
reports.monthly.export
  → MonthlyReportExport::doAction()
  → 重新查一遍同周期数据
  → new PdfGenerator($title)
  → generate()
      └─ 内置 TCPDF → PDF 二进制
```

`generate()` 只接受 TCPDF。内置库缺失时直接抛 `TCPDF library is not available.`，不会回退 HTML/FPDF。导出端还会检查返回内容是否以 `%PDF` 开头；失败时返回错误并记录日志。

版式不依赖 `ReportViewHelper` 的 `.rpt-*` 样式，而是 `PdfGenerator` 内生成的横向 A4 报表：

1. **第 1 页汇总**：KPI 四卡、告警等级分布、主机组问题分布、问题最多主机、CPU/内存 TOP5；
2. **第 2 页告警明细**：最多 500 条，按时间倒序；每行禁止跨页拆分；
3. **第 3 页起主机明细**：最多 100 台，TCPDF 自动分页并重复 `<thead>`。

文件名固定为：

```
operations_report_<YYYY-MM>.pdf
```

中文和拉丁字符走两套字体（见 `PdfGenerator::htmlText()`）：ASCII 片段用 `helvetica`，非 ASCII 用 `droidsansfallback`。不要删掉 `lib/tcpdf/fonts/droidsansfallback.*`，否则中文会整段丢失。大屏的环形图在 PDF 中改为等级/占比表格；大屏和导出现在是两套展示层，改大屏不会自动改 PDF。

---

## 11. 常见问题排查

### 页面 404 / “网页未找到”

1. 确认 `manifest.json` 里还有 `reports.monthly`；
2. 到 **Administration → General → Modules** 重新 **Scan directory**；
3. 确认模块是启用状态；
4. 清 Zabbix 前端缓存 / 换浏览器无痕窗口。

### 菜单出现了，但点进去空白

1. 看 Zabbix 日志 `/var/log/zabbix/` 或容器日志；
2. 浏览器开发者工具 → Console 看 JS 报错；
3. 临时在 `MonthlyReport::doAction()` 里 `error_log()` 打印数据键；
4. 确认 `views/reports.monthly.php` 有读权限。

### 大屏底部被裁掉

1. 确认浏览器窗口高度至少 900px；
2. 看 `.ops-screen` 的 `overflow: hidden`；正常 1920×1080 下内容会自适应；
3. 如果在 1366×768 笔记本上，`@media (max-width: 1200px)` 会让页面改为可滚动；
4. 投屏时按“全屏”，不要用浏览器缩放。

### 告警数是 0

1. 看当前年月是否选对；
2. 看主机组过滤是否选了一个没有主机的组；
3. `ProblemFinder` 默认只取 500 条，超大环境可能截断；
4. 确认 Zabbix 当前用户有权限看这些主机和触发器。

### 大屏上没有 CPU / 内存排行

资源使用排行已从月度大屏移除，为告警信息腾出空间。页面请求也不再逐主机查 CPU / 内存（这是以前刷新要 6–10 秒的主要原因）；PDF 导出是独立请求，仍由 `MonthlyReportExport` 通过 `ItemFinder` 采集 `top_cpu_hosts` / `top_mem_hosts`。如果导出的 PDF 里也为空，见下一节。

### 导出 PDF 里 CPU / 内存为空

1. 主机上要有 `system.cpu.util`、`vm.memory.size[...]` 等监控项；
2. 监控项要有历史数据；
3. `ItemFinder` 找不到监控项时会返回空，不会报错；
4. 某些主机只有 CPU 没有内存，或反过来，导出的两个列会独立为空。

### 导出报 `TCPDF library is not available`

检查 `lib/tcpdf/tcpdf.php` 是否存在、Web 进程是否有读权限。模块不依赖容器里的系统 TCPDF；整个 `lib/tcpdf/` 目录必须随模块一起部署。

### PDF 里中文变成空白/方块

检查 `lib/tcpdf/fonts/droidsansfallback.ctg.z`、`.php`、`.z` 三个文件是否齐全。缺少字体时 `SetFont('droidsansfallback')` 会失败，中文不会渲染；不要只复制 `tcpdf.php`。

### 中文乱码

1. 文件必须是 UTF-8；
2. `LanguageManager` 返回的字符串不要二次 `htmlspecialchars`；
3. 数据库连接字符集由 Zabbix 自己管理，模块不直接连库。

---

## 12. 安全与性能注意事项

### 权限

三个控制器都要求：

```php
if ($userType < USER_TYPE_ZABBIX_USER) {
    return false;
}
```

普通用户只能看到自己权限范围内的主机。主机组过滤只是展示层收窄，不是权限提升。

### 输出转义

视图里所有动态文本都走：

```php
$e = static function ($value): string {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
};
```

新增字段时不要直接 `echo $hostName`，否则主机名 / 告警描述里的特殊字符会破坏 HTML。

### 性能

- 页面请求只查告警、主机和主机组；主机组映射用一次 `HostGroup.get(selectHosts)` 完成，正常 211 台主机约 0.3–1.3 秒（首次冷缓存约 1.3 秒，后续多在 0.4–0.8 秒）。
- 不要在大屏控制器里恢复逐主机 CPU / 内存查询：211 台主机会产生 800+ 次串行 API 请求，实测页面 TTFB 6–10 秒。
- `ProblemFinder` 单次最多 500 条；大屏默认查当前月，不要用自动刷新把周期设得太短；大环境优先用主机组过滤。
- PDF 导出仍在独立请求中逐主机查 CPU / 内存，因此比页面慢（约 10–15 秒），不影响页面刷新。

### 兼容性

- Zabbix 6 与 7 的 CSRF 方法不同，`init()` 里做了兼容；
- 视图直接 `echo` HTML，不依赖 `CHtmlPage` 的版本差异；
- `ZabbixVersion` 用于 API / 类库差异检测；
- 导出依赖内置 TCPDF 6.11.4；升级 Zabbix 后重点回归 `reports.monthly.export` 的 PDF 头、分页和中文字体。

---

## 附：新手阅读顺序

1. 先读 `manifest.json`，知道有 3 个 action；
2. 再读 `Module.php`，知道菜单怎么注册；
3. 读 `actions/MonthlyReport.php`，跟着 `doAction()` 看数据从哪来；
4. 读 `views/reports.monthly.php` 的前 200 行，看数据怎么被整理成 HTML 片段；
5. 再看 `<style>` 和 `.ops-screen` 结构，理解大屏布局；
6. 最后读 `lib/ProblemFinder.php` 和 `lib/ItemFinder.php`，理解查询细节；
7. 想改导出时再看 `MonthlyReportExport.php` + `PdfGenerator.php`；`ReportViewHelper.php` 是旧版 HTML 报表，当前 PDF 不再调用。

遇到不确定的字段，先在视图里 `error_log(json_encode(array_keys($data)))`，比猜快。
