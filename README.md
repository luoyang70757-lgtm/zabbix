![Zabbix logo](misc/images/docs/zabbix_logo.svg?raw=true)

# Zabbix 7.0 定制化前端模块集

基于 Zabbix 7.0.28 构建的企业级监控平台，集成 10 个自研前端模块，覆盖 IP 地址管理、设备资产台账、网络专线管理、CMDB 配置管理、机柜可视化、报表系统、SNMP 工具、堡垒机集成等多个运维场景。

---

## 模块总览

| # | 模块 | 版本 | 类型 | 菜单路径 |
|:-|------|:----:|:----|---------|
| 1 | [IP 地址管理（IPAM）](ui/modules/zabbix_ipam/README.md) | v1.0.0 | EAV 数据模型+自定义表头 | Inventory → IP Address Management |
| 2 | [设备台账](ui/modules/zabbix_ledger/README.md) | v1.0.0 | EAV 数据模型+自定义表头 | Inventory → Device Ledger |
| 3 | [网络专线](ui/modules/zabbix_network_line/README.md) | v1.0.0 | EAV 数据模型+自定义表头 | Inventory → Network Dedicated Line |
| 4 | [CMDB 配置管理](ui/modules/zabbix_cmdb/README.md) | v1.1.0 | Zabbix API 只读查询 | Inventory → CMDB |
| 5 | [图表树](ui/modules/zabbix_graphtrees/README.md) | v1.0.0 | Zabbix API + SVG 可视化 | Monitoring → Graph Trees |
| 6 | [JumpServer 堡垒机集成](ui/modules/zabbix_jumpserver/README.md) | v1.0.0 | 外部 API 双向同步 | Inventory → JumpServer |
| 7 | [机柜管理](ui/modules/zabbix_rack/README.md) | v1.1.0 | 数据库存储+可视化 | Inventory → Rack Management |
| 8 | [报表系统](ui/modules/zabbix_reports/README.md) | v1.1.0 | Zabbix API + PDF 导出 | Reports → Zabbix Reports |
| 9 | [SNMP 助手](ui/modules/zabbix_snmp/README.md) | v1.0.0 | 本机命令+API 交互 | Data collection → SNMP Assistant |
| 10 | [LLDP/CDP 邻居发现](ui/modules/zabbix_discovery-neighbors/README.md) | v1.0.0 | SNMP 直接查询+SVG 拓扑 | 主机右键菜单 → Links |
| 11 | [网络拓扑](ui/modules/zabbix_network_topology/README.md) | v1.0.0 | SNMP 发现+SVG 拓扑+DB 缓存 | Inventory → Network Topology |

---

## 模块分类

### 一、EAV 数据模型模块（自定义动态表头）

这类模块使用实体-属性-值（EAV）存储模式，允许用户在运行时完全自定义表格列，无需修改数据库结构。

| 模块 | 数据库表 | 核心能力 |
|------|---------|---------|
| IP 地址管理（IPAM） | `ipam_{planning\|domain\|f5map}_*` | 三个子页面独立管理，支持 CSV/XLSX 导入导出，列宽拖动，审计日志 |
| 设备台账 | `ledger_*` | 设备资产全生命周期管理，批量操作，搜索分页 |
| 网络专线 | `netline_*` | 专线链路信息管理，支持带宽、运营商、接入点等字段 |

**共同特性：**
- 自定义字段类型：文本、数字、下拉选择、日期
- 批量导入：CSV / XLSX（零依赖纯 PHP 解析器），自动列映射，事务提交
- 导出：UTF-8 BOM（兼容 Excel），支持选中导出
- 审计日志：所有操作记录到共用 `audit_log` 表
- 数据库：MySQL / PostgreSQL 自动适配
- 界面：SPA 风格，模态 CRUD，内联编辑，键盘快捷键

### 二、Zabbix API 只读模块

这类模块通过 Zabbix API 读取监控数据，不创建自定义数据库表。

| 模块 | 功能 |
|------|------|
| **CMDB** | 主机信息集中查看，自动查找 CPU/内存/内核/OS 等多类监控项值 |
| **图表树** | 树形导航+SVG 折线图，短范围用 History、长范围用 Trend 自动切换 |
| **报表系统** | 日报/周报/月报/自定义报表，PDF 导出（TCPDF→FPDF→HTML 三层回退），邮件推送 |

### 三、外部系统集成模块

| 模块 | 对接系统 | 认证方式 | 功能 |
|------|---------|---------|------|
| **JumpServer** | JumpServer 堡垒机 | HTTP Signature (hmac-sha256) | 双向同步主机和资产 ID，一键连接 |
| **LLDP/CDP 邻居发现** | 网络设备（SNMP） | SNMP v1/v2c，宏解析 | 实时拓扑发现，SVG 可视化，递归发现 |

### 四、可视化+数据持久化模块

| 模块 | 存储方式 | 特色 |
|------|---------|------|
| **机柜管理** | `rack_room` / `rack_rack` 表（Zabbix DB API） | 机柜正面视图，告警颜色联动（六色），U 位冲突检测，概览卡片 |

---

## 快速开始

### 环境要求

- Zabbix 6.0.x / 7.0.x / 7.4.x
- PHP 8.0+
- MySQL 或 PostgreSQL
- Web 服务器：Apache / Nginx

### 部署模块

```bash
# 1. 克隆项目到 Zabbix 模块目录
# Zabbix 6.0 / 7.0 路径
cp -r ui/modules/* /usr/share/zabbix/modules/

# Zabbix 7.4 / 8.0 路径
cp -r ui/modules/* /usr/share/zabbix/ui/modules/

# 2. 在 Zabbix 前端启用模块
# Administration → General → Modules → Scan directory → 逐个启用
```

> ⚠️ 若使用 Zabbix 6.0，需将各模块 `manifest.json` 中的 `"manifest_version": 2.0` 改为 `"manifest_version": 1.0`

### 访问入口

| 模块 | 直达链接 |
|------|---------|
| IPAM | `zabbix.php?action=ipam.planning` |
| 设备台账 | `zabbix.php?action=ledger.view` |
| 网络专线 | `zabbix.php?action=netlin.view` |
| CMDB | `zabbix.php?action=cmdb` |
| 图表树 | `zabbix.php?action=graphtrees` |
| JumpServer | `zabbix.php?action=jumpserver` |
| 机柜视图 | `zabbix.php?action=rack.view` |
| 日报表 | `zabbix.php?action=reports.daily` |
| MIB 浏览 | `zabbix.php?action=snmp` |
| SNMP Walk | `zabbix.php?action=snmp.walk` |

### 表头管理入口链接

EAV 模块（IPAM / 设备台账 / 网络专线）默认锁定表头并隐藏「管理表头」按钮，在页面链接后追加 `&fields=1` 才会显示表头编辑入口：

| 模块 | 表头管理链接 |
|------|-------------|
| 设备台账 | `zabbix.php?action=ledger.view&fields=1` |
| IPAM - IP 总体规划 | `zabbix.php?action=ipam.planning&fields=1` |
| IPAM - IP 域名管理 | `zabbix.php?action=ipam.domain&fields=1` |
| IPAM - IP-F5 映射 | `zabbix.php?action=ipam.f5map&fields=1` |
| 网络专线 | `zabbix.php?action=netlin.view&fields=1` |

- `&fields=1` 只负责显示「管理表头」按钮，弹窗内仍需点「解锁表头」才能增删改字段。
- 也可直接调用配置开关解锁/锁定：

```text
zabbix.php?action=ledger.config.toggle&key=fields_locked&value=0   # 解锁
zabbix.php?action=ledger.config.toggle&key=fields_locked&value=1   # 重新锁定
```

IPAM 对应 `ipam.config.toggle`，网络专线对应 `netlin.config.toggle`。

- 带 `&fields=1` 进入后，搜索、排序、翻页链接会自动保留该参数。

---

## 模块开发规范

所有模块遵循统一的开发规范：

- **版本兼容**：通过 `lib/ZabbixVersion.php` 自动检测 Zabbix 6.x / 7.x 并适配基类和 CSRF 方法
- **视图兼容**：通过 `lib/ViewRenderer.php` 兼容 `CHtmlPage`（7.x）和原生 HTML（6.x）
- **国际化**：通过 `lib/LanguageManager.php` 实现简体中文和英文双语，自动检测用户偏好
- **权限控制**：统一使用 `USER_TYPE_ZABBIX_USER` 作为基准权限

### 公共库文件

以下库文件在多个模块间复用：
- `AuditLog.php` — IPAM / 设备台账 / 网络专线 共用审计日志表
- `XlsxReader.php` — 纯 PHP XLSX 解析，零外部依赖
- `ItemFinder.php` — CMDB / 报表 共用监控项查找逻辑

---

## License

本项目基于 Zabbix 发行版，遵循 [AGPL-3.0-only](COPYING) 协议。

所有自研模块代码遵循与 Zabbix 相同的许可证。
