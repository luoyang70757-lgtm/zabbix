# Zabbix IP 地址管理 (zabbix_ipam)

IP 地址管理模块，提供三个子页面：**IP 总体规划**、**IP 域名管理** 和 **IP-F5 映射配置**。

## 功能特性

| 功能 | 说明 |
|------|------|
| **自定义字段** | 完全动态的表头设计——运行时增删改文本/数字/下拉选择/日期字段 |
| **EAV 数据模型** | 实体-属性-值存储模式，每条记录可持有任意字段值，无需变更数据库结构 |
| **批量导入** | 支持 CSV 和 XLSX 文件上传，自动按列名匹配字段，导入前可预览 |
| **CSV 导出** | 导出全部或选中记录为 UTF-8 BOM 格式 CSV（兼容 Excel） |
| **批量操作** | 支持批量删除、编辑、导出多条记录 |
| **搜索与分页** | 跨所有字段的全文搜索，支持 50/100/500 条每页切换 |
| **列宽拖动** | 拖拽列边框即可调整表格列宽 |
| **审计日志** | 所有增删改查导入操作自动记录到 `audit_log` 表 |
| **多数据库支持** | 自动检测 MySQL 和 PostgreSQL（从 Zabbix 全局 `$DB` 配置读取） |
| **双语界面** | 简体中文和英文，根据用户语言偏好自动切换 |
| **Zabbix 兼容** | 兼容 Zabbix 6.0 和 7.x 版本（自动检测） |

## 项目结构

```
zabbix_ipam/
├── Module.php                     # 模块入口——注册菜单到 Inventory 下
├── manifest.json                  # 模块元数据与动作路由（13 个动作）
├── actions/
│   ├── IpamView.php               # 主页面控制器（规划/域名/F5 映射三种模式）
│   ├── IpamSave.php               # 创建/更新记录（AJAX）
│   ├── IpamDelete.php             # 删除单条记录（AJAX）
│   ├── IpamBatchDelete.php        # 批量删除记录（AJAX）
│   ├── IpamExport.php             # CSV 导出——全部或指定 ID
│   ├── IpamImport.php             # CSV/XLSX 导入——自动映射+列匹配
│   ├── IpamTemplate.php           # 下载 CSV 导入模板
│   ├── IpamFieldSave.php          # 保存自定义字段定义（AJAX）
│   ├── IpamFieldDelete.php        # 删除自定义字段（AJAX）
│   ├── IpamFieldBatch.php         # 批量创建自定义字段（AJAX）
│   └── IpamFieldBatchDelete.php   # 批量删除自定义字段（AJAX）
├── lib/
│   ├── IpamDb.php                 # 数据库层——PDO、自动建表、EAV 增删改查
│   ├── LanguageManager.php        # 国际化——简体中文和英文
│   ├── AuditLog.php               # 审计日志——IPAM/设备台账/网络专线共用
│   ├── XlsxReader.php             # 纯 PHP XLSX 解析器——零外部依赖
│   ├── ViewRenderer.php           # 视图兼容层（Zabbix 6.0 / 7.0）
│   └── ZabbixVersion.php          # 版本检测与抽象层
├── views/
│   └── ipam.view.php              # SPA 风格视图——表格、弹窗、JS 逻辑（约 800 行）
└── README.md                      # 本文档
```

## 子模块

模块在 **Inventory → IP Address Management** 下注册三个子页面：

| 页面 | 动作标识 | 用途 |
|------|----------|------|
| **IP 总体规划** | `ipam.planning` | 规划管理 IP 地址分配、子网和指派 |
| **IP 域名管理** | `ipam.domain` | 管理域名及其 IP 关联 |
| **IP-F5 映射配置** | `ipam.f5map` | 配置 F5 负载均衡器 IP 映射 |

每个子模块使用各自独立的数据表（`ipam_planning_*`、`ipam_domain_*`、`ipam_f5map_*`），拥有相同的表结构，可独立定制。

## 数据库结构

首次访问时自动创建三组表（幂等 `CREATE TABLE IF NOT EXISTS`）：

```
ipam_{planning|domain|f5map}_fields    — 自定义字段定义
  field_id     BIGINT 主键（AUTO_INCREMENT / BIGSERIAL）
  name         VARCHAR(128) NOT NULL
  field_type   VARCHAR(16) NOT NULL DEFAULT 'text'   — text | number | select | date
  sort_order   INTEGER NOT NULL DEFAULT 0
  options      TEXT DEFAULT NULL                      — select 类型的 JSON 选项数组
  required     INTEGER NOT NULL DEFAULT 0
  created_at   TIMESTAMP NOT NULL DEFAULT NOW()

ipam_{planning|domain|f5map}_items     — IP 记录
  item_id      BIGINT 主键
  created_at   TIMESTAMP NOT NULL DEFAULT NOW()
  updated_at   TIMESTAMP NOT NULL DEFAULT NOW()

ipam_{planning|domain|f5map}_values    — EAV 字段值（级联删除）
  value_id     BIGINT 主键
  item_id      BIGINT NOT NULL REFERENCES items(item_id) ON DELETE CASCADE
  field_id     BIGINT NOT NULL REFERENCES fields(field_id) ON DELETE CASCADE
  value        TEXT DEFAULT ''
  UNIQUE (item_id, field_id)

audit_log                              — 统一审计日志（三个模块共用）
  log_id       BIGINT 主键
  module       VARCHAR(32) NOT NULL     — 'ipam' | 'ledger' | 'netlin'
  userid       BIGINT NOT NULL
  username     VARCHAR(100) NOT NULL
  action       VARCHAR(32) NOT NULL     — create | update | delete | import | field_*
  entity_type  VARCHAR(32) NOT NULL     — 'record' | 'field'
  details      TEXT
  ip_address   VARCHAR(45)
  created_at   TIMESTAMP
```

所有表同时支持 MySQL（`BIGINT AUTO_INCREMENT`）和 PostgreSQL（`BIGSERIAL`）语法，外键级联删除。PostgreSQL 使用 `INSERT...RETURNING`，MySQL 使用 `lastInsertId()` 加单独 SELECT。

## 自定义字段类型

| 类型 | 说明 | 配置方式 |
|------|------|----------|
| `text` | 单行文本输入 | — |
| `number` | 数字输入（HTML5 number） | — |
| `select` | 下拉选择器 | JSON 选项数组，如 `["选项A","选项B"]` |
| `date` | 日期选择（HTML5 date） | — |

## 安装

1. 将 `zabbix_ipam` 目录复制到 Zabbix 的 `ui/modules/` 目录。
2. 在 Zabbix 前端启用模块：**Administration → General → Modules → Scan directory → Add module**。
3. 首次访问任意子页面时自动创建数据表。

> **说明**：模块直接使用 Zabbix 全局 `$DB` 配置中的凭据建立 PDO 连接 Zabbix 数据库，无需额外数据库配置。

## 权限

所有操作至少需要 `USER_TYPE_ZABBIX_USER`（已认证的 Zabbix 用户）权限。

## 导入流程

1. 点击 **Import** 打开导入弹窗。
2. 上传带表头的 CSV（`.csv`）或 Excel（`.xlsx`）文件。
3. 模块解析文件并显示**预览**（前 5 行）。
4. **自动映射**：与现有自定义字段同名的列自动关联。
5. 未匹配的列显示下拉框供手动映射到字段。
6. 可选择点击 **Create Unmatched Fields** 从 CSV 表头自动创建字段。
7. 点击 **Confirm Import** 执行导入——整个导入过程在事务中完成，保证原子性。

## 导出

- 勾选记录后点击 **Export Selected** 导出选中记录。
- 在导入弹窗中点击 **Download Template** 下载带当前字段表头的 CSV 模板。
- 导出文件使用 UTF-8 BOM 编码以兼容 Excel。

## 审计日志

所有用户操作（创建/更新/删除/导入/字段管理）自动记录到 `audit_log` 表，包含：

- 模块标识（`ipam`）
- 用户 ID 和用户名（来自 `$_SESSION` / `CWebUser`）
- 操作类型和对象类型
- 自由文本详情
- IP 地址（`$_SERVER['REMOTE_ADDR']`）
- 时间戳

审计日志失败不会阻塞主流程（在 try/catch 中执行）。

## 本地化

语言根据 Zabbix 用户偏好自动检测（会话 → 数据库 → 默认 `zh_CN`）。可在 `lib/LanguageManager.php` 的 `$translations` 数组中添加翻译。

## 架构说明

- **EAV（实体-属性-值）模式**：字段值存储在独立的值表中，`UNIQUE(item_id, field_id)` 约束保证每条记录每个字段只有一个值，实现完全动态的列定义。
- **跨数据库兼容**：所有 SQL 采用双语法风格，`dbType()` 方法从 `$DB['TYPE']` 检测 MySQL 还是 PostgreSQL，切换 SQL 生成逻辑。
- **跨版本 Zabbix 支持**：`ZabbixVersion` 类自动检测版本（6.x vs 7.x），选择正确的基类和 CSRF 禁用方法。
- **SPA 风格界面**：视图模板（`ipam.view.php`）将所有 CSS 和 JavaScript 内联，无需外部资源。功能包括模态对话框、客户端 CSV 解析、拖拽调整列宽、内联字段编辑、键盘快捷键（ESC 关闭、双击编辑）。
- **零外部依赖**：内置的 `XlsxReader.php` 仅使用 PHP 的 `gzinflate`（ZIP 解压）和 `SimpleXML`（XML 解析）即可解析 `.xlsx` 文件。

## 作者

Major
