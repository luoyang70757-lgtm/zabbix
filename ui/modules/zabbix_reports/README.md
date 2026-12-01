# Zabbix Reports 模块

[English](README_en.md)

把 Zabbix 按月汇总的基础设施运行数据，做成一块适合投屏给管理层查看的 **Monthly Operations Overview（月度运行态势）**。

模块只有一个页面入口，打开后直接展示当前年月的运行数据；页面不提供自定义报表，也不出现旧版报表标题。

> **v1.3.0 改造说明**：移除自定义报表的页面、导出、路由和菜单；只保留按月数据，并改造成深色大屏。大屏保留左侧 Zabbix 菜单，只覆盖菜单右侧的内容区。日报、周报已在 v1.2.0 移除。

## ✨ 版本兼容性

本模块兼容 Zabbix 6.0 / 7.0+ / 8.0+ 版本。

- ✅ Zabbix 6.0.x
- ✅ Zabbix 7.0.x
- ✅ Zabbix 7.4.x
- ✅ Zabbix 8.0.x

模块内置版本检测，会自动适配不同版本的 Zabbix API 和类库。

## 菜单

| 菜单项 | 动作标识 | 说明 |
|--------|----------|------|
| **Reports → 月度运行态势** | `reports.monthly` | 默认展示当前年月的运行态势，可切换年月和主机组 |

路由标识保留 `reports.monthly`，避免已有书签、外部链接和模块注册失效；菜单、页面标题和导出标题统一为“月度运行态势”语义。菜单已从原来的两级结构改为单个入口。

## 大屏内容

一屏内包含以下区域：

| 区域 | 内容 |
|------|------|
| **顶部状态** | 当前数据周期、主机组过滤、健康状态、实时时钟 |
| **KPI 指标卡** | 告警事件、已恢复（含恢复率进度）、未恢复告警、监控主机、高危告警（High+Disaster） |
| **告警等级分布** | 0–5 级告警的环形图与数量/占比图例，底部汇总高危告警占比 |
| **主机组告警分布** | 按主机组统计告警数量与占比，最多展示 8 组 |
| **问题最多主机** | 告警数量最多的主机 Top 8，附主机组标签 |
| **本月新增告警** | 当月发生的最近 10 条告警的时间、等级、主机、描述、恢复时间与状态；此前月份仍未恢复的历史问题不在此表重复展示 |

### 交互

| 功能 | 说明 |
|------|------|
| **年月切换** | 选择年份和月份后自动刷新数据 |
| **主机组过滤** | 只统计指定主机组的告警与主机 |
| **全屏模式** | 一键进入浏览器全屏，适合会议室投屏 |
| **导出报告** | 复用原有导出动作，固定生成 PDF（内置 TCPDF，无 HTML 回退） |
| **返回控制台** | 退出大屏，回到 Zabbix 默认仪表板 |

## 数据来源

```
Zabbix API
├── Problem.get()       → 周期内的告警事件、恢复时间、严重等级
├── Event.get()         → 告警事件历史
├── Host.get()          → 主机、主机组、启用状态
└── HostGroup.get()     → 主机组列表（含组内主机，一次取回）
```

控制器在 `actions/MonthlyReport.php` 中完成数据准备，视图只负责展示。页面只查告警、主机和主机组；CPU / 内存只在导出 PDF 时由 `ItemFinder` 查询，不再拖慢页面刷新。

## 项目结构

```
zabbix_reports/
├── Module.php                     # 模块入口：在 Reports 下注册“月度运行态势”
├── manifest.json                  # 模块元数据与动作路由（3 个动作）
├── actions/
│   ├── MonthlyReport.php          # 大屏数据准备与页面渲染
│   ├── MonthlyReportExport.php    # 导出 PDF（固定 application/pdf）
│   └── MonthlyReportSend.php      # 保留的邮件发送动作
├── lib/
│   ├── ReportViewHelper.php       # 旧版 HTML 报表组件（PDF 当前不依赖）
│   ├── PdfGenerator.php           # PDF 生成（内置 TCPDF + 中英文字体）
│   ├── tcpdf/                     # 内置 TCPDF 6.11.4 与 DroidSansFallback 字体
│   ├── ProblemFinder.php          # 告警查找与聚合
│   ├── ItemFinder.php             # CPU / 内存监控项查找（仅 PDF 导出使用）
│   ├── LanguageManager.php        # 中英文词条
│   └── ZabbixVersion.php          # 版本检测与兼容层
├── views/
│   └── reports.monthly.php        # 大屏视图（内联 CSS + 原生 JS）
├── images/                        # 历史截图（保留）
├── README.md / README_en.md       # 用户文档
└── DEVELOPMENT.md                 # 开发说明
```

`manifest.json` 中的 3 个动作：

| 动作 | 类 | 布局 |
|------|----|------|
| `reports.monthly` | `MonthlyReport` | 页面布局 |
| `reports.monthly.export` | `MonthlyReportExport` | `layout.json` |
| `reports.monthly.send` | `MonthlyReportSend` | `layout.json` |

## 安装

```bash
# Zabbix 6.0 / 7.0
git clone https://github.com/X-Mars/zabbix_modules.git /usr/share/zabbix/modules/

# Zabbix 7.4 / 8.0
git clone https://github.com/X-Mars/zabbix_modules.git /usr/share/zabbix/ui/modules/
```

### ⚠️ 修改 manifest.json（仅 Zabbix 6.0）

```bash
# Zabbix 6.0 需把 manifest_version 改为 1.0
sed -i 's/"manifest_version": 2.0/"manifest_version": 1.0/' zabbix_reports/manifest.json
```

### 启用模块

1. **Administration → General → Modules** → **Scan directory**。
2. 找到 “Zabbix Reports” 模块，启用。
3. 菜单显示于 **Reports → 月度运行态势**。

> 从旧版本升级时，修改 `manifest.json` 或删除动作文件后，务必重新 **Scan directory** 并重新启用模块，让 Zabbix 刷新动作路由缓存。

## PDF 导出

导出动作固定输出 PDF，不再回退 HTML，也不依赖 Zabbix 容器里是否装有 Composer 包：

- **TCPDF 6.11.4** 已内置在 `lib/tcpdf/`，部署模块即可用；
- **双字体渲染**：中文/日文/韩文用 `DroidSansFallback`，英文、数字和主机名用 TCPDF 自带的 `Helvetica`；
- 横向 A4，三页式结构：第 1 页汇总 KPI、告警等级、主机组分布、问题主机、CPU/内存 TOP5；第 2 页告警明细（最多 500 条）；第 3 页起为主机明细（最多 100 台，自动分页并重复表头）。PDF 是打印版，大屏的环形图在 PDF 中以等级/占比表格呈现。

导出文件名为 `operations_report_<YYYY-MM>.pdf`，响应头为 `Content-Type: application/pdf`。生成失败会抛错并记录日志，不会把 HTML 文件改名成 `.pdf` 发给用户。

字体来源与许可见 `lib/tcpdf/fonts/DroidSansFallback-NOTICE.txt`。

## 注意事项

- **性能考虑**：页面请求只查告警、主机和主机组，正常环境约 1 秒内完成；单次最多取 500 条问题事件，大型环境建议配合主机组过滤。
- **监控项依赖**：PDF 里的 CPU / 内存统计依赖主机上的 `system.cpu.util`、`vm.memory.size[...]` 等监控项；没有数据时 PDF 中显示 `N/A`，不影响页面刷新。
- **邮件发送**：`reports.monthly.send` 路由保留，但大屏页面没有“发送邮件”按钮；需要时可从外部调用。该动作固定统计当前月，容器未安装 sendmail 时返回 `{"success":false,"message":"Mail transport is not configured"}`，不会再出现 HTTP 500。
- **语言**：大屏文案走 `LanguageManager` 中英文词条；中文环境显示中文，英文环境显示英文。
- **浏览器**：普通窗口下大屏只覆盖左侧菜单右侧的内容区，菜单仍可展开/折叠；点“全屏”后才会占满整块屏幕，退出按钮可回到控制台。

## 变更记录

### v1.4.0

- 导出链路改为真实 PDF：内置 TCPDF 6.11.4，移除 FPDF 与 HTML 回退。
- 中文使用 DroidSansFallback、拉丁字符使用 Helvetica；PDF 固定为横向 A4 三页式报表。
- 导出响应固定 `Content-Type: application/pdf`，文件名 `operations_report_<YYYY-MM>.pdf`；生成失败不再降级为 HTML。
- 告警表格与主机表格跨页时重复表头，并禁止单行被分页截断。
- 月度运行态势页背景与左侧 Zabbix 菜单统一为 `#0a466a`。
- 页面请求移除逐主机 CPU / 内存查询；211 台主机时刷新耗时从 6–10 秒降到 0.3–1.3 秒。
- “本月新增告警”表只展示所选月份内发生的最近 10 条，不再混入此前月份仍未恢复的历史告警。

### v1.3.0

- 移除自定义报表页面、导出、路由、菜单和语言词条。
- 只保留按月数据，页面默认展示当前年月。
- 视图重写为深色 Operations Dashboard：KPI、等级环形图（含高危占比）、主机组分布、问题主机、最新告警。
- 移除“资源使用排行”，KPI 第 5 卡改为高危告警；告警表扩为最近 10 条（含恢复时间与状态）。
- 菜单合并为单个“月度运行态势”入口，移除旧的两级名称和子项。
- 背景改为更亮的蓝灰渐变 + 网格光晕，并隔离 Zabbix 主题对 `header` / `main` / `section` / `footer` 的白底、最小宽度和默认间距。
- 大屏改为定位在 `.wrapper` 内，保留左侧 Zabbix 菜单；菜单收起时大屏自动变宽。
- 高度自适应细分为 1060 / 900 / 820 三档，并在 ≤740px 极矮窗口改为整屏滚动：1600×900、1440×900、1366×768 下所有面板不裁切。
- 修复 `reports.monthly.send` 的命名空间类名错误，返回 JSON 发送状态。
- 页面标题、导出标题、邮件标题改为“基础设施运行报告”语义。
- 导出文件改为 `operations_report_*`。
- `manifest.json` 动作从 5 个精简为 3 个。

### v1.2.0

- 移除日报、周报页面、导出、邮件发送和调试动作。
- 保留按月数据与旧版自定义报表（已在 v1.3.0 移除）。

### v1.1.0

- 支持日报、周报、按月数据和自定义报表。

## License

本项目遵循 Zabbix 的许可证。
