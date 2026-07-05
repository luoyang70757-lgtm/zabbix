# Zabbix 前端目录 (ui/)

Zabbix 7.0.27 Web 前端目录，包含完整的前端 MVC 框架、REST API 入口、30+ 仪表盘小部件、以及 10 个自研功能扩展模块。

---

## 顶层入口文件

| 文件 | 用途 |
|------|------|
| `zabbix.php` | **主路由入口** — 接收 `action` 参数分发到对应控制器，所有模块页面均通过此文件访问 |
| `index.php` | 登录页面入口 |
| `index_http.php` | HTTP 认证登录入口 |
| `index_mfa.php` | 多因素认证（MFA）入口 |
| `index_sso.php` | 单点登录（SSO）入口 |
| `setup.php` | Zabbix 安装向导 |
| `api_jsonrpc.php` | JSON-RPC API 入口（供外部系统和 Zabbix API 调用） |
| `api_scim.php` | SCIM 协议 API 入口（用户/组自动同步） |
| `jsrpc.php` | JavaScript RPC 调用入口 |
| `jsLoader.php` | JavaScript 文件加载器 |
| `chart.php` ~ `chart7.php` | 图表生成（折线图/柱状图/饼图等 7 种图表类型） |
| `host_discovery.php` | 主机发现规则管理 |
| `host_prototypes.php` | 主机原型管理 |
| `httpconf.php` / `httpdetails.php` | Web 监控配置与详情 |
| `report2.php` / `report4.php` | Zabbix 内置报表 |
| `sysmap.php` / `sysmaps.php` | 网络拓扑图查看与编辑 |
| `tr_events.php` | 事件关联查看 |
| `image.php` / `imgstore.php` | 图片生成与存储 |
| `graphs.php` | 图形管理 |
| `history.php` | 历史数据查看 |
| `map.php` | 地图展示 |
| `browserwarning.php` | 浏览器兼容性警告 |
| `hostinventories.php` | 主机资产清单 |
| `hostinventoriesoverview.php` | 资产清单总览 |
| `favicon.ico` | 网站图标 |
| `robots.txt` | 爬虫规则文件 |
| `CODE_READING_GUIDE.md` | 源码阅读指南 |
| `composer.json` / `composer.lock` | PHP 依赖管理 |

---

## 目录详解

### `app/` — MVC 应用层

Zabbix 7.x 的 MVC 控制器/视图分离架构：

```
app/
├── controllers/          # 控制器类（355 个）
│   ├── CController*.php  # 按功能模块命名的控制器
│   └── API 相关的控制器
├── views/                # 视图模板（286 个，含子目录）
│   ├── *.php             # 对应每个控制器的展示模板
│   └── 目录按功能分组
└── partials/             # 可复用的视图片段
    ├── layout.*.php      # 页面布局（头部、底部、侧栏）
    ├── configuration.*.php # 配置表单片段
    └── hostmacros.*.php  # 主机宏片段
```

控制器命名规则：`CController{Module}{Action}.php`，如 `CControllerActionCreate.php`、`CControllerHostList.php`。

### `include/` — 核心框架库

Zabbix 前端的核心运行时库，按功能分 27 个类目：

| 目录/文件 | 说明 |
|-----------|------|
| `classes/api/` | Zabbix API 客户端封装（`CApiClient`、`CWebUser` 等） |
| `classes/core/` | 核心基础类（`CRouter`、`CController`、`CModule` 等） |
| `classes/db/` | 数据库抽象层（`DB`、`DBSelect`、`DBexecute` 等） |
| `classes/html/` | HTML 组件库 — **模块开发核心依赖** |
| `classes/mvc/` | MVC 框架基类（`CController`、`CControllerResponse` 等） |
| `classes/routing/` | 路由分发（将 action 映射到控制器类） |
| `classes/helpers/` | 工具类（时间、数字、字符串格式化） |
| `classes/validators/` | 输入验证器 |
| `classes/widgets/` | 仪表盘小部件基类 |
| `classes/graph/` / `graphdraw/` | 图形引擎 |
| `classes/export/` / `import/` | 导入导出（CSV/XML/JSON） |
| `classes/screens/` | 聚合屏幕管理 |
| `classes/services/` | 服务树/SLA 计算 |
| `classes/setup/` | 安装向导逻辑 |
| `classes/user/` | 用户认证与权限 |
| `classes/ldap/` | LDAP 认证 |
| `classes/macros/` | 宏解析引擎 |
| `classes/parsers/` | 表达式解析器 |
| `classes/server/` | Zabbix Server 通信 |
| `classes/scim/` | SCIM 协议支持 |
| `classes/vaults/` | 凭据库集成（CyberArk/HashiCorp 等） |
| `classes/debug/` | 调试分析工具 |
| `classes/data/` | CToken、CValueCache 等数据对象 |
| `classes/regexp/` | 正则表达式工具 |
| `classes/xml/` | XML 解析工具 |
| `defines.inc.php` | **全局常量定义**（权限级别、触发器严重度等） |
| `db.inc.php` | 数据库连接与查询函数 |
| `config.inc.php` | 配置加载 |

#### HTML 组件库（模块开发核心依赖）

位于 `include/classes/html/`，自研模块中大量使用：

| 类名 | 用途 |
|------|------|
| `CMenu` / `CMenuItem` | 菜单系统（模块通过此 API 注册菜单） |
| `CTag` | HTML 标签基类 |
| `CDiv` / `CSpan` | 块级/行内容器 |
| `CTable` / `CCol` / `CRow` | 表格组件 |
| `CForm` / `CInput` / `CButton` | 表单组件 |
| `CLink` | 超链接 |
| `CSelect` / `CSelectOption` | 下拉选择框 |
| `CTextBox` | 文本框 |
| `CJsScript` | JavaScript 脚本标签 |
| `CHtmlPage` | 页面对象（Zabbix 7.x 渲染入口） |
| `CUrl` | URL 构建器 |

### `conf/` — 配置文件

| 文件 | 说明 |
|------|------|
| `zabbix.conf.php` | 数据库连接配置（**首次安装需配置**） |
| `zabbix.conf.php.example` | 配置模板文件 |
| `maintenance.inc.php` | 维护模式配置（启用后前端仅管理员可访问） |

### `assets/` — 静态资源

Zabbix 前端样式表和字体文件：

```
assets/
├── styles/               # CSS 样式表
│   ├── themes/           # 主题（blue-theme、dark-orange-theme 等）
│   └── *.css             # 通用样式
└── fonts/                # Web 字体（Open Sans、FontAwesome）
```

### `js/` — JavaScript 库

Zabbix 前端 JavaScript 运行时，包含：

| 文件 | 用途 |
|------|------|
| `class.*.js` | 面向对象的 JS 组件（日历、Cookie、树导航、拓扑图等） |
| `browsers.js` | 浏览器检测 |
| `chkbxrange.js` | 复选框范围选择 |
| `main.js` | 主入口脚本 |
| `menu.js` | 菜单交互 |
| `servercheck.js` | 服务端心跳检查 |
| `sortable.js` | 拖拽排序 |
| `gagu.js` | 图形画廊交互 |
| `gtlc.js` | 甘特图组件 |
| `functions.js` | 通用工具函数 |

### `vendor/` — Composer 依赖

通过 Composer 管理的第三方 PHP 库：

| 包 | 用途 |
|----|------|
| `symfony/*` | Symfony 组件（依赖注入、HTTP 基础组件等） |
| `duosecurity/*` | Duo 双因素认证 |
| `onelogin/*` | SAML SSO 认证 |
| `pragmarx/*` | Google 验证器（2FA） |
| `paragonie/*` | 随机数生成、加密工具 |
| `robrichards/*` | XML 签名解析 |
| `firebase/*` | JWT 令牌解析 |

### `locale/` — 国际化

支持 **40 种语言**，每种语言一个子目录：

```
locale/
├── zh_CN/     # 简体中文
├── en_GB/     # 英式英语
├── en_US/     # 美式英语
├── ja/        # 日语
├── ko/        # 韩语
├── ...        # 共 42 种语言
├── add_new_language.sh   # 添加新语言脚本
├── update_po.sh          # 更新翻译文件
└── make_mo.sh            # 编译 MO 文件
```

### `widgets/` — 仪表盘小部件（30 个）

Zabbix 仪表盘支持 30 种内置小部件：

| 小部件 | 说明 |
|--------|------|
| `clock` | 时钟显示 |
| `graph` / `svggraph` | 折线图（经典 / SVG） |
| `piechart` | 饼图 |
| `gauge` | 仪表盘 |
| `honeycomb` | 蜂巢图 |
| `map` | 拓扑图 |
| `navtree` | 网络树 |
| `problemhosts` / `problems` | 告警主机 / 告警列表 |
| `problemsbysv` | 按严重度分组告警 |
| `tophosts` / `toptriggers` | Top N 主机 / 触发器 |
| `hostavail` | 主机可用性 |
| `hostnavigator` | 主机导航器 |
| `item` / `itemhistory` / `itemnavigator` | 监控项展示 |
| `dataover` | 数据总览 |
| `actionlog` | 动作日志 |
| `discovery` | 发现状态 |
| `favgraphs` / `favmaps` | 收藏图形/地图 |
| `geomap` | 地理地图 |
| `graphprototype` | 图形原型 |
| `slareport` | SLA 报表 |
| `systeminfo` | 系统信息 |
| `trigover` | 触发器总览 |
| `url` | 嵌入 URL |
| `web` | Web 监控 |

### `local/` — 本地化覆盖

用于在不修改核心文件的情况下覆盖样式或配置，目录初始为空。

### `audio/` — 告警音频

包含告警触发时的提示音效文件（WAV/MP3 格式）。

### `data/` — 数据目录

用于存放临时数据文件，Web 服务器用户需对此目录有写权限。

---

## 自定义模块 (modules/)

位于 `ui/modules/` 下，共 11 个自研功能模块。每个模块目录包含完整的 `manifest.json`（路由注册）、`Module.php`（菜单注册）、`actions/`（控制器）、`lib/`（库文件）和 `views/`（视图模板）。

### 模块一览

| # | 模块 | 版本 | 动作数 | 类型 | 菜单路径 |
|:-|------|:----:|:------:|:----|---------|
| 1 | **zabbix_ipam** — IP 地址管理 | v1.0.0 | 13 | EAV 数据模型 | Inventory → IP Address Management |
| 2 | **zabbix_ledger** — 设备台账 | v1.0.0 | 11 | EAV 数据模型 | Inventory → Device Ledger |
| 3 | **zabbix_network_line** — 网络专线 | v1.0.0 | 11 | EAV 数据模型 | Inventory → Network Dedicated Line |
| 4 | **zabbix_cmdb** — 配置管理数据库 | v1.1.0 | 3 | Zabbix API 查询 | Inventory → CMDB |
| 5 | **zabbix_graphtrees** — 图表树 | v1.0.0 | 2 | SVG 可视化 | Monitoring → Graph Trees |
| 6 | **zabbix_jumpserver** — 堡垒机集成 | v1.0.0 | 3 | 外部 API 同步 | Inventory → JumpServer |
| 7 | **zabbix_rack** — 机柜管理 | v1.1.0 | 11 | 数据库+可视化 | Inventory → Rack Management |
| 8 | **zabbix_reports** — 报表系统 | v1.1.0 | 15+ | API+PDF 导出 | Reports → Zabbix Reports |
| 9 | **zabbix_snmp** — SNMP 助手 | v1.0.0 | 5 | 本机命令+API | Data collection → SNMP Assistant |
| 10 | **zabbix_discovery-neighbors** — LLDP/CDP 邻居发现 | v1.0.0 | 2 | SNMP 实时查询+SVG 拓扑 | 主机右键菜单 → Links |
| 11 | **zabbix_network_topology** — 网络拓扑 | v1.0.0 | 3 | SNMP 发现+SVG 拓扑+DB 缓存 | Inventory → Network Topology |

### 模块分类详解

#### EAV 数据模型模块（IPAM / 设备台账 / 网络专线）

这类模块共享同一套架构模式，允许用户在运行时完全自定义表格列：

| 组件 | 说明 |
|------|------|
| **数据表** | `{prefix}_fields`（字段定义）+ `{prefix}_items`（记录）+ `{prefix}_values`（EAV 值） |
| **审计日志** | 三个模块共用 `audit_log` 表 |
| **字段类型** | text（文本）、number（数字）、select（下拉选择）、date（日期） |
| **导入** | CSV + XLSX（零依赖纯 PHP 解析器），自动列映射，事务提交 |
| **导出** | UTF-8 BOM（Excel 兼容），支持选中/全部导出 |
| **数据库** | MySQL + PostgreSQL 自动适配（SQL 语法双模式） |

#### Zabbix API 只读模块（CMDB / 图表树 / 报表）

通过 Zabbix API 读取监控数据，无需自定义数据库表：

| 模块 | 数据来源 | 核心功能 |
|------|---------|---------|
| CMDB | `Host.get`、`Item.get` | 自动查找 CPU/内存/OS/内核等监控项值 |
| 图表树 | `History.get`、`Trend.get` | < 7 天用 History、≥ 7 天用 Trend 自动切换 |
| 报表 | `Problem.get`、`Event.get`、`History.get` | 报警 + CPU + 内存 Top 10，PDF 导出三层回退 |

#### 外部系统集成模块

| 模块 | 协议/认证 | 架构特点 | 数据流 |
|------|----------|---------|--------|
| JumpServer | HTTP Signature (hmac-sha256) | Zabbix API + REST API 双向同步 | Zabbix 主机 ↔ JumpServer 资产 |
| Discovery-Neighbors | SNMP v1/v2c (`php-snmp`) | 右键菜单触发 → Overlay 弹窗渲染<br>无数据库表、无持久化、纯实时查询 | 设备 SNMP → PHP SNMP Walk → SVG 拓扑<br>LLDP/CDP/EDP 自动降级 + 宏解析 |

#### 可视化+数据持久化模块

| 模块 | 存储 | 特色 |
|------|------|------|
| 机柜管理 | `rack_room` / `rack_rack`（Zabbix DB API） | 机柜正面视图、告警颜色联动、U 位冲突检测 |
| 网络拓扑 | `net_topo_nodes` / `net_topo_edges`（PDO） | SVG 拓扑图、拖拽交互、LLDP/CDP/EDP 发现缓存 |

### 模块架构示意

```
┌─ 模块目录结构 ──────────────────────────────────┐
│  zabbix_xxx/                                     │
│  ├── manifest.json       # 路由注册 (actions)     │
│  ├── Module.php          # 菜单注入 Zabbix 侧栏   │
│  ├── actions/            # 控制器 (MVC-C)         │
│  ├── lib/                # 核心库                 │
│  │   ├── *Db.php         # 数据库层（EAV 模块）    │
│  │   ├── LanguageManager # 国际化                 │
│  │   ├── ViewRenderer    # 视图渲染兼容层          │
│  │   └── ZabbixVersion   # 版本检测               │
│  ├── views/              # 视图模板               │
│  └── README.md           # 模块文档              │
└─────────────────────────────────────────────────┘
```

---

## 环境要求

| 项目 | 要求 |
|------|------|
| Web 服务器 | Apache / Nginx + PHP 8.0+ |
| PHP 扩展 | PDO, bcmath, ctype, gd, json, mbstring, openssl, pcre, sockets, xml |
| 数据库 | MySQL 8.0+ 或 PostgreSQL 13+ |
| Zabbix 后端 | Zabbix Server 7.0.x 或兼容版本 |
| 浏览器 | Chrome 90+ / Firefox 90+ / Safari 14+ / Edge 90+ |

## 快速开始

```bash
# 1. 复制配置文件
cp conf/zabbix.conf.php.example conf/zabbix.conf.php

# 2. 编辑数据库连接配置
vi conf/zabbix.conf.php

# 3. 确保 data/ 目录可写
chmod 777 data/

# 4. 在浏览器中访问安装向导
open http://your-server/setup.php

# 5. 安装完成后访问前端
open http://your-server/zabbix.php
```

### 启用自定义模块

```
http://your-server/zabbix.php?action=module.list
```

或通过菜单：**Administration → General → Modules → Scan directory**

## 模块开发规范

所有自研模块遵循以下统一规范：

| 规范 | 实现 | 说明 |
|------|------|------|
| **版本兼容** | `lib/ZabbixVersion.php` | 自动检测 6.x / 7.x，选择正确的基类和 CSRF 方法 |
| **视图兼容** | `lib/ViewRenderer.php` | 7.x 用 `CHtmlPage`、6.x 用原生 HTML 回退 |
| **国际化** | `lib/LanguageManager.php` | 简体中文 + 英文，自动检测用户偏好 |
| **权限** | `getUserType() >= USER_TYPE_ZABBIX_USER` | 统一基准权限 |
| **数据层** | PDO 直接连接（EAV 模块）或 Zabbix DB API / Zabbix API |
| **前端** | SPA 风格，CSS + JS 内联，零外部依赖 |
