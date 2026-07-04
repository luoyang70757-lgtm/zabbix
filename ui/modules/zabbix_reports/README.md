# Zabbix Reports 模块

[English](README_en.md)

生成每日、每周、每月报表，支持 PDF 导出和邮件推送。

## ✨ 版本兼容性

本模块兼容 Zabbix 6.0 / 7.0+ / 8.0+ 版本。

- ✅ Zabbix 6.0.x
- ✅ Zabbix 7.0.x
- ✅ Zabbix 7.4.x
- ✅ Zabbix 8.0.x

**兼容性说明**：模块内置智能版本检测机制，自动适配不同版本的 Zabbix API 和类库，无需手动配置。

## 菜单

| 菜单项 | 动作标识 | 说明 |
|--------|----------|------|
| **Reports → Zabbix Reports → 日报** | `reports.daily` | 日报表——当日报警和主机统计 |
| **Reports → Zabbix Reports → 周报** | `reports.weekly` | 周报表——当周聚合统计 |
| **Reports → Zabbix Reports → 月报** | `reports.monthly` | 月报表——当月聚合统计 |
| **Reports → Zabbix Reports → 自定义报表** | `reports.custom` | 自定义时间范围报表 |

## 功能特性

### 报表类型

| 类型 | 说明 | 导出/发送动作 |
|------|------|--------------|
| 日报 | 当日报警和主机统计 | `reports.daily.export`、`reports.daily.send` |
| 周报 | 当周聚合统计 | `reports.weekly.export`、`reports.weekly.send` |
| 月报 | 当月聚合统计 | `reports.monthly.export`、`reports.monthly.send` |
| 自定义 | 自定义日期范围 | `reports.custom.export` |

### 报表内容

- 报警数量和状态统计
- 报警最多的主机（前 10 名）
- CPU 使用率最高的主机（前 10 名）
- 内存使用率最高的主机（前 10 名）

### 功能

| 功能 | 说明 |
|------|------|
| **页面预览** | 在浏览器中直接查看报表 |
| **PDF 导出** | 支持 TCPDF / FPDF 库导出 PDF |
| **邮件推送** | 通过 Zabbix 邮件配置推送 HTML 格式报表 |
| **自定义日期** | 自定义报表的时间范围 |

## 项目结构

```
zabbix_reports/
├── Module.php                     # 模块入口——在 Reports 下注册菜单
├── manifest.json                  # 模块元数据与动作路由（15+ 个动作）
├── actions/
│   ├── DailyReport.php            # 日报页面
│   ├── WeeklyReport.php           # 周报页面
│   ├── MonthlyReport.php          # 月报页面
│   ├── CustomReport.php           # 自定义报表页面
│   ├── DailyReportExport.php      # 日报 PDF 导出
│   ├── WeeklyReportExport.php     # 周报 PDF 导出
│   ├── MonthlyReportExport.php    # 月报 PDF 导出
│   ├── CustomReportExport.php     # 自定义报表 PDF 导出
│   ├── DailyReportSend.php        # 日报邮件推送
│   ├── WeeklyReportSend.php       # 周报邮件推送
│   ├── MonthlyReportSend.php      # 月报邮件推送
│   ├── DailyReportDebug.php       # 调试工具
│   ├── DailyReportItemScan.php    # 监控项扫描工具
│   ├── DailyReportSimpleTest.php  # 简单测试
│   └── DailyReportKeyTest.php     # Key 测试
├── lib/
│   ├── ReportViewHelper.php       # 共享视图组件（页面和导出复用）
│   ├── PdfGenerator.php           # PDF/HTML 生成——支持 TCPDF、FPDF、HTML 回退
│   ├── ProblemFinder.php          # Zabbix API 报警查找
│   ├── ItemFinder.php             # Zabbix 监控项查找（CPU、内存）
│   ├── LanguageManager.php        # 国际化——简体中文和英文
│   ├── ViewRenderer.php           # 视图兼容层（Zabbix 6.0 / 7.0）
│   └── ZabbixVersion.php          # 版本检测与抽象层
├── views/
│   ├── reports.daily.php          # 日报视图
│   ├── reports.weekly.php         # 周报视图
│   ├── reports.monthly.php        # 月报视图
│   └── reports.custom.php         # 自定义报表视图
├── images/                        # 截图
└── README.md / README_en.md       # 文档
```

## 架构说明

```
┌─ 用户浏览器 ──────────────────────────────────────────────────┐
│                                                                │
│  reports.{daily|weekly|monthly|custom}.php                    │
│    ├── 统计卡片行：报警总数 / 活跃问题数 / 主机数               │
│    ├── 报警 Top 10 表格                                        │
│    ├── CPU Top 10 表格                                         │
│    ├── 内存 Top 10 表格                                        │
│    └── 操作按钮：导出 PDF / 发送邮件                            │
│                                                                │
│  数据来源：Zabbix API                                          │
│    ├── API.Problem.get()         → 活跃/已恢复报警              │
│    ├── API.Event.get()           → 报警事件历史                 │
│    ├── API.History.get()         → CPU/内存历史值               │
│    ├── API.Host.get()            → 主机信息                     │
│    └── API.HostGroup.get()       → 主机组                       │
│                                                                │
│  PdfGenerator.php                                              │
│    ├── TCPDF（优先）→ PDF 导出                                  │
│    ├── FPDF（备选） → PDF 导出                                  │
│    └── HTML 回退    → 浏览器预览                               │
│                                                                │
│  ItemFinder.php   （复用 CMDB 相同的查找逻辑）                   │
│  ProblemFinder.php（聚合报警统计）                               │
└────────────────────────────────────────────────────────────────┘
```

## 安装

```bash
# Zabbix 6.0 / 7.0
git clone https://github.com/X-Mars/zabbix_modules.git /usr/share/zabbix/modules/

# Zabbix 7.4 / 8.0
git clone https://github.com/X-Mars/zabbix_modules.git /usr/share/zabbix/ui/modules/
```

### ⚠️ 修改 manifest.json

```bash
# Zabbix 6.0 需修改 manifest_version
sed -i 's/"manifest_version": 2.0/"manifest_version": 1.0/' zabbix_reports/manifest.json
```

### 启用模块

1. **Administration → General → Modules** → **Scan directory**。
2. 找到 "Zabbix Reports" 模块，启用。
3. 菜单显示于 **Reports → Zabbix Reports**。

## PDF 导出

模块自动检测可用的 PDF 库：
- **TCPDF**（优先）——需要安装 `tecnickcom/tcpdf`
- **FPDF**（备选）——需要安装 `fpdf/fpdf`
- **HTML 回退**——无 PDF 库时使用 HTML 格式导出

## 注意事项

- **性能考虑**：大型环境建议适当限制查询范围。
- **邮件配置**：邮件推送功能依赖于 Zabbix 的邮件配置。
- **监控项依赖**：CPU 和内存统计依赖于相应的监控项配置。

## License

本项目遵循 Zabbix 的许可证。
