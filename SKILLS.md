# 项目模块概览

> 更新日期：2026-07-04 | 本机：macOS (Darwin 24.6.0)

---

## 一、Zabbix 前端模块（11 个）

位置：`ui/modules/` | 访问：`http://127.0.0.1:8080` → Administration → General → Modules → Scan directory

### 1. Zabbix IP Address Management（IP 地址管理）`v1.0.0`

- **ID**：`zabbix-ipam`
- **目录**：`zabbix_ipam/`
- **功能**：IP 地址规划管理。三个子页面：IP 总体规划、IP 域名管理、IP-F5 映射配置。完全自定义表头，EAV 数据模型，CSV/XLSX 导入导出，列宽拖动，审计日志，多数据库支持（MySQL/PostgreSQL）
- **菜单路径**：Inventory → IP Address Management
- **路由**：
  - 页面：`ipam.planning` / `ipam.domain` / `ipam.f5map`
  - CRUD：`ipam.save` / `ipam.delete` / `ipam.batchdelete`
  - 字段管理：`ipam.field.save` / `ipam.field.delete` / `ipam.field.batch` / `ipam.field.batchdelete`
  - 导入导出：`ipam.import` / `ipam.export` / `ipam.template`
- **数据库表**：`ipam_planning_fields/items/values`、`ipam_domain_*`、`ipam_f5map_*`、`audit_log`
- **依赖**：无（纯 PHP + PDO，自带 XLSX 解析器）

---

### 2. Zabbix Device Ledger（设备台账）`v1.0.0`

- **ID**：`zabbix-ledger`
- **目录**：`zabbix_ledger/`
- **功能**：设备资产台账管理。完全自定义表头，EAV 数据模型，CSV/XLSX 导入导出，批量操作，搜索分页，审计日志
- **菜单路径**：Inventory → Device Ledger
- **路由**：
  - 页面：`ledger.view`
  - CRUD：`ledger.save` / `ledger.delete` / `ledger.batchdelete`
  - 字段管理：`ledger.field.save` / `ledger.field.delete` / `ledger.field.batch` / `ledger.field.batchdelete`
  - 导入导出：`ledger.import` / `ledger.export` / `ledger.template`
- **数据库表**：`ledger_fields`、`ledger_devices`、`ledger_field_values`、`audit_log`
- **依赖**：无

---

### 3. Zabbix Network Dedicated Line（网络专线）`v1.0.0`

- **ID**：`zabbix-network-line`
- **目录**：`zabbix_network_line/`
- **功能**：网络专线链路信息管理。完全自定义表头，EAV 数据模型，CSV/XLSX 导入导出，列宽拖动，审计日志，多数据库支持
- **菜单路径**：Inventory → Network Dedicated Line
- **路由**：
  - 页面：`netlin.view`
  - CRUD：`netlin.save` / `netlin.delete` / `netlin.batchdelete`
  - 字段管理：`netlin.field.save` / `netlin.field.delete` / `netlin.field.batch` / `netlin.field.batchdelete`
  - 导入导出：`netlin.import` / `netlin.export` / `netlin.template`
- **数据库表**：`netline_fields`、`netline_items`、`netline_values`、`audit_log`
- **依赖**：无

---

### 4. Zabbix CMDB（配置管理数据库）`v1.1.0`

- **ID**：`zabbix-cmdb`
- **目录**：`zabbix_cmdb/`
- **功能**：主机信息集中查看。支持按名称/IP 搜索，按分组筛选。自动查找 CPU 数量、内存总量、CPU 使用率、操作系统、内核版本等多类监控项
- **菜单路径**：Inventory → CMDB → 主机列表 / 主机分组
- **路由**：`cmdb` / `cmdb.groups` / `cmdb.debug`
- **数据库表**：无（通过 Zabbix API 读取）
- **依赖**：无

---

### 5. Zabbix Graph Trees（图表树）`v1.0.0`

- **ID**：`zabbix-graphtrees`
- **目录**：`zabbix_graphtrees/`
- **功能**：树形结构浏览主机分组和监控项，SVG 折线图实时展示，多图表 tooltip 同步，自动刷新（5-60 秒），多种时间范围（1 小时至 30 天），短范围 < 7 天用 History、长范围用 Trend 自动切换
- **菜单路径**：Monitoring → Graph Trees
- **路由**：`graphtrees` / `graphtrees.data`
- **数据库表**：无（通过 Zabbix API 读取）
- **依赖**：无

---

### 6. Zabbix JumpServer（堡垒机集成）`v1.0.0`

- **ID**：`zabbix-jumpserver`
- **目录**：`zabbix_jumpserver/`
- **功能**：同步 Zabbix 主机和分组到 JumpServer 堡垒机。一键推送所有主机/分组，自动识别平台（Linux/Windows），告警状态显示，一键连接 JumpServer 资产。资产 ID 以主机标签（`jumpserver_asset_id`）持久化。支持 HTTP Signature（hmac-sha256）认证
- **菜单路径**：Inventory → JumpServer
- **路由**：`jumpserver` / `jumpserver.push` / `jumpserver.fetchids`
- **配置**：`data/config.json`（JumpServer 地址、AccessKey、组织 ID）
- **数据库表**：无（通过 Zabbix API + JumpServer REST API 交互）
- **依赖**：Zabbix Web 服务器需能访问 JumpServer

---

### 7. Zabbix Rack（机柜管理）`v1.1.0`

- **ID**：`zabbix-rack`
- **目录**：`zabbix_rack/`
- **功能**：数据中心机柜可视化管理。机房/机柜 CRUD，U 位分配与冲突检测，告警状态联动着色（六色标准），30 秒自动刷新告警，概览卡片模式，主机悬停提示。数据存储在数据库（`rack_room` / `rack_rack` 表），旧版 `config.json` 自动迁移
- **菜单路径**：Inventory → Rack Management → 机柜视图 / 机柜配置
- **路由**：
  - 页面：`rack.view` / `rack.manage`
  - CRUD：`room.save` / `room.delete` / `rack.save` / `rack.delete`
  - 主机：`host.assign` / `host.remove` / `hosts.get` / `host.problems`
  - 告警：`rack.problems.refresh`
- **数据库表**：`rack_room`、`rack_rack`（通过 Zabbix DB API）
- **依赖**：无（纯 PHP + Zabbix API）

---

### 8. Zabbix Reports（报表系统）`v1.1.0`

- **ID**：`zabbix-reports`
- **目录**：`zabbix_reports/`
- **功能**：日报/周报/月报/自定义报表生成。报警统计、CPU 使用率 Top 10、内存使用率 Top 10。支持 TCPDF/FPDF/HTML 三层回退 PDF 导出，邮件推送（HTML 格式）
- **菜单路径**：Reports → Zabbix Reports → 日报 / 周报 / 月报 / 自定义报表
- **路由**：
  - 页面：`reports.daily` / `reports.weekly` / `reports.monthly` / `reports.custom`
  - 导出：`reports.daily.export` / `reports.weekly.export` / `reports.monthly.export` / `reports.custom.export`
  - 邮件：`reports.daily.send` / `reports.weekly.send` / `reports.monthly.send`
  - 工具：`reports.debug` / `reports.scan` / `reports.test` / `reports.keytest`
- **数据库表**：无（通过 Zabbix API 读取）
- **依赖**：可选 TCPDF / FPDF（无则使用 HTML 回退）

---

### 9. Zabbix SNMP（SNMP 助手）`v1.0.0`

- **ID**：`zabbix-snmp`
- **目录**：`zabbix_snmp/`
- **功能**：MIB 浏览器（自动扫描系统 MIB 目录、解析 OID）、SNMP Walk（自动获取主机 SNMP 参数、结果表格化、客户端分页）、一键创建监控项、批量创建 SNMP 模板。支持宏解析（`{$SNMP_COMMUNITY}`）
- **菜单路径**：Data collection → SNMP Assistant → Zabbix Mibs / Zabbix Walk
- **路由**：`snmp` / `snmp.walk` / `snmp.source` / `snmp.item.create` / `snmp.template.create`
- **默认 MIB 目录**：`/usr/share/snmp/mibs`、`/usr/local/share/snmp/mibs`、`/usr/local/Cellar/net-snmp/*/share/snmp/mibs` 等（全平台自动检测）
- **数据库表**：无（通过 Zabbix API + net-snmp 命令行工具）
- **依赖**：`net-snmp` 工具集（`snmpwalk`、`snmpget`、`snmptranslate`）、`php-snmp` 扩展

---

### 10. Discovery Neighbors Popup（LLDP/CDP 邻居发现）`v1.0.0`

- **ID**：`discovery_neighbors_popup`
- **目录**：`zabbix_discovery-neighbors/`
- **类型**：SNMP 实时查询 + 纯客户端 SVG 拓扑
- **入口**：**主机右键菜单** → Links → View Neighbors (LLDP/CDP)（非页面菜单）
- **控制器**：
  - `menupopup` — `MenuPopupExtended`：扩展主机右键菜单，仅对 **有 SNMP 接口** 的主机显示菜单项
  - `discovery.popup` — `DiscoveryPopup`：主控制器，协调发现流程
- **服务层（M 模型）**：
  - `SnmpDiscoveryService` — SNMP Walk 封装、LLDP/CDP/EDP 三种协议发现、Hex-STRING 解码、分发设备识别
  - `ZabbixApiResolver` — 邻居名称/IP → Zabbix 已注册主机匹配（按名称→按 IP 双策略）
  - `MacroResolverService` — 解析 `{$SNMP_COMMUNITY}` 等 Zabbix 宏为实际值
- **视图**：`popup.view.php` — JSON → Zabbix Overlay 弹窗（非独立页面）
  - SVG 径向拓扑图（Vanilla JS，零外部库依赖）
  - 协议颜色编码：LLDP=紫、CDP=橙、EDP=红
  - 悬停高亮、全屏、递归点击导航
- **路由**：`menu.popup`（菜单扩展）/ `discovery.popup`（弹窗内容）
- **数据库表**：无
- **权限**：Zabbix 角色权限集成（需 `Monitoring → Hosts` 或 `Problems` 读权限）
- **依赖**：`php-snmp` 扩展、目标设备需开启 SNMP v1/v2c 及 LLDP/CDP/EDP
- **特点**：实时查询无缓存、从前端服务器直接发 SNMP（非 Server/Proxy）、不支持 SNMPv3
- **作者**：[Peterson Basso](https://github.com/petersonbasso)（外部贡献，MIT 协议）

---

### 11. Zabbix Network Topology（网络拓扑）`v1.0.0`

- **ID**：`zabbix-network-topology`
- **目录**：`zabbix_network_topology/`
- **类型**：SNMP 实时发现 + SVG 拓扑可视化 + 数据库缓存
- **入口**：**全页面** → Inventory → Network Topology
- **功能**：自动遍历所有有 SNMP 接口的 Zabbix 主机，执行 LLDP/CDP/EDP 发现，将结果缓存到数据库，以交互式 SVG 拓扑图展示全网设备关系。支持节点拖拽、悬停高亮、滚轮缩放、全屏模式
- **路由**：
  - 页面：`nettopo.view`
  - AJAX：`nettopo.discover` / `nettopo.refresh`
- **数据库表**：`net_topo_nodes`、`net_topo_edges`（自动建表，MySQL/PostgreSQL）
- **依赖**：`php-snmp` 扩展、目标设备需开启 SNMP v1/v2c 及 LLDP/CDP/EDP
- **数据流**：Zabbix API 获取 SNMP 主机 → SNMP Walk 发现邻居 → 写入 DB 缓存 → SVG 渲染

---

## 二、快速参考

### 通用管理入口

```bash
# Zabbix 前端
open http://127.0.0.1:8080          # Admin / zabbix

# 模块管理
http://127.0.0.1:8080/zabbix.php?action=module.list
```

### 模块功能入口

| 模块 | 入口页面 | 动作标识 |
|------|---------|----------|
| IP 地址管理 | Inventory → IP Address Management | `ipam.planning` |
| 设备台账 | Inventory → Device Ledger | `ledger.view` |
| 网络专线 | Inventory → Network Dedicated Line | `netlin.view` |
| CMDB | Inventory → CMDB → 主机列表 | `cmdb` |
| CMDB 分组 | Inventory → CMDB → 主机分组 | `cmdb.groups` |
| 图表树 | Monitoring → Graph Trees | `graphtrees` |
| JumpServer | Inventory → JumpServer | `jumpserver` |
| 机柜视图 | Inventory → Rack Management → 机柜视图 | `rack.view` |
| 机柜配置 | Inventory → Rack Management → 机柜配置 | `rack.manage` |
| 日报表 | Reports → Zabbix Reports → 日报 | `reports.daily` |
| 周报表 | Reports → Zabbix Reports → 周报 | `reports.weekly` |
| 月报表 | Reports → Zabbix Reports → 月报 | `reports.monthly` |
| 自定义报表 | Reports → Zabbix Reports → 自定义报表 | `reports.custom` |
| MIB 浏览 | Data collection → SNMP Assistant → Zabbix Mibs | `snmp` |
| SNMP Walk | Data collection → SNMP Assistant → Zabbix Walk | `snmp.walk` |
| 邻居发现 | 主机右键菜单 → Links → Ver Vizinhos | `discovery.popup` |

### 一键直达

```bash
# CMDB
open http://127.0.0.1:8080/zabbix.php?action=cmdb

# SNMP 助手
open http://127.0.0.1:8080/zabbix.php?action=snmp
open http://127.0.0.1:8080/zabbix.php?action=snmp.walk

# IPAM
open http://127.0.0.1:8080/zabbix.php?action=ipam.planning

# 设备台账
open http://127.0.0.1:8080/zabbix.php?action=ledger.view

# 网络专线
open http://127.0.0.1:8080/zabbix.php?action=netlin.view

# 机柜管理
open http://127.0.0.1:8080/zabbix.php?action=rack.view

# 报表
open http://127.0.0.1:8080/zabbix.php?action=reports.daily
```

---

## 三、Claude Code 可用 Skills

使用时输入 `/<skill-name>` 即可调用：

| Skill | 用途 |
|-------|------|
| `/zabbix` | Zabbix 项目专用 skill |
| `/brainstorming` | 创意设计前先探索需求 |
| `/test-driven-development` | TDD 模式开发 |
| `/systematic-debugging` | 系统化调试 |
| `/code-review` | 代码审查 |
| `/simplify` | 代码简化 |
| `/writing-plans` | 编写实现计划 |
| `/executing-plans` | 执行计划 |
| `/finishing-a-development-branch` | 完成开发分支 |
| `/ssh` | SSH 连接管理 |
| `/web-access` | Web 访问 |
| `/deep-research` | 深度研究 |
| `/loop` | 循环执行 |
| `/run` | 启动项目 |
| `/dataviz` | 数据可视化 |
| `/security-review` | 安全审查 |
| `/verify` | 验证代码变更 |
| `/update-config` | 配置文件管理 |

---

## 四、模块架构速览

### EAV 模式模块（自定义表头）

```
zabbix_ipam / zabbix_ledger / zabbix_network_line
  └── CRUD (AJAX) + 自定义字段管理 + 导入导出
  └── 数据表：{prefix}_fields / {prefix}_items(devices) / {prefix}_values
  └── 审计日志：audit_log（三个模块共用）
  └── 数据库：MySQL / PostgreSQL 自动适配
  └── 导入：CSV / XLSX（零依赖解析），自动列映射，预览后事务提交
```

### Zabbix API 只读模块

```
zabbix_cmdb / zabbix_graphtrees / zabbix_reports
  └── 通过 Zabbix API 读取数据，无自定义数据库表
  └── ItemFinder / ProblemFinder 查找监控项和报警
  └── PdfGenerator：TCPDF → FPDF → HTML 三层回退
```

### 外部系统集成模块

```
zabbix_jumpserver
  └── Zabbix API 读主机/标签 + JumpServer REST API 推送资产
  └── HTTP Signature (hmac-sha256) 认证，凭据存 data/config.json

zabbix_discovery-neighbors
  └── 右键菜单触发 → Overlay 弹窗（非独立页面）
  └── php-snmp 直接查询设备（LLDP→CDP→EDP 自动降级）
  └── MacroResolverService 解析 {$SNMP_COMMUNITY} 宏
  └── ZabbixApiResolver 按名称/IP 匹配已注册主机
  └── SnmpDiscoveryService: Hex-STRING解码、分发设备识别、ifName端口映射
  └── SVG 径向拓扑图（Vanilla JS，零外部库）+ 递归点击导航
```

### 可视化+数据持久化模块

```
zabbix_rack
  └── 数据库表：rack_room / rack_rack（通过 Zabbix DB API）
  └── 主机关联：Zabbix Tags 机制（rack_room, rack_name, rack_u_start, u_end）
  └── 告警颜色联动、30 秒自动刷新、概览卡片
```
