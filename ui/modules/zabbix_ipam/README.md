# Zabbix IP 地址管理 (zabbix_ipam)

IP 地址管理模块，提供三个子页面：**IP 总体规划**、**IP 域名管理** 和 **IP-F5 映射配置**。

## 功能特性

| 功能 | 说明 |
|------|------|
| **自定义字段** | 完全动态的表头设计——运行时增删改文本/数字/下拉选择/日期字段 |
| **列头拖拽排序** | 拖拽表头列即可交换顺序，松开自动保存到数据库 |
| **列宽拖动** | 拖拽列边框即可调整表格列宽 |
| **空数据表头** | 即使无数据记录，表头仍然显示，方便查看字段结构 |
| **字段重名校验** | 新增字段时自动检查名称是否已存在，拒绝重复 |
| **字段删除保护** | 有非空数据的字段不可删除，防止误操作 |
| **EAV 数据模型** | 实体-属性-值存储模式，每条记录可持有任意字段值，无需变更数据库结构 |
| **批量导入** | 支持 CSV 和 XLSX 文件上传，自动按列名匹配字段，导入前可预览 |
| **CSV 导出** | 导出全部或选中记录为 UTF-8 BOM 格式 CSV（兼容 Excel），文件名带时间戳 |
| **CSV 模板下载** | 下载带当前表头的导入模板，文件名根据子页面自动区分 |
| **批量操作** | 支持批量删除、编辑、导出多条记录 |
| **搜索与分页** | 跨所有字段的全文搜索，支持 50/100/500 条每页切换 |
| **自动建表** | 首次访问自动创建数据表（幂等、零运维） |
| **孤儿数据清理** | 自动清理无对应记录的值数据，修复数据不一致 |
| **事务隔离** | 导入使用 SAVEPOINT 逐行隔离，单行失败不影响其他行 |
| **审计日志** | 所有增删改查导入操作自动记录到 `audit_log` 表 |
| **多数据库支持** | 自动检测 MySQL 和 PostgreSQL（从 Zabbix 全局 `$DB` 配置读取） |
| **双语界面** | 简体中文和英文，根据用户语言偏好自动切换 |
| **Zabbix 兼容** | 兼容 Zabbix 6.0 和 7.x 版本（自动检测） |

## 项目结构

```
zabbix_ipam/
├── Module.php                     # 模块入口——注册菜单到 Inventory 下
├── manifest.json                  # 模块元数据与动作路由（15 个动作）
├── actions/
│   ├── IpamView.php               # 主页面控制器（规划/域名/F5 映射三种模式）
│   ├── IpamSave.php               # 创建/更新记录（AJAX）
│   ├── IpamDelete.php             # 删除单条记录（AJAX）
│   ├── IpamBatchDelete.php        # 批量删除记录（AJAX）
│   ├── IpamExport.php             # CSV 导出——全部或指定 ID
│   ├── IpamImport.php             # CSV/XLSX 导入——自动映射+列匹配
│   ├── IpamTemplate.php           # 下载 CSV 导入模板
│   ├── IpamFieldSave.php          # 保存自定义字段定义（AJAX）
│   ├── IpamFieldDelete.php        # 删除自定义字段（AJAX，有数据保护）
│   ├── IpamFieldBatch.php         # 批量创建自定义字段（AJAX）
│   ├── IpamFieldBatchDelete.php   # 批量删除自定义字段（AJAX，过滤有数据字段）
│   └── IpamFieldReorder.php       # 字段排序保存（AJAX）
├── lib/
│   ├── IpamDb.php                 # 数据库层——PDO、自动建表、EAV 增删改查
│   ├── LanguageManager.php        # 国际化——简体中文和英文
│   ├── AuditLog.php               # 审计日志——IPAM/设备台账/网络专线共用
│   ├── XlsxReader.php             # 纯 PHP XLSX 解析器——零外部依赖
│   ├── ViewRenderer.php           # 视图兼容层（Zabbix 6.0 / 7.0）
│   └── ZabbixVersion.php          # 版本检测与抽象层
├── views/
│   └── ipam.view.php              # SPA 风格视图——表格、弹窗、JS 逻辑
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
  sort_order   INTEGER NOT NULL DEFAULT 0            — 用于拖动排序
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

## 自定义字段类型

| 类型 | 说明 | 配置方式 |
|------|------|----------|
| `text` | 单行文本输入 | — |
| `number` | 数字输入（HTML5 number） | — |
| `select` | 下拉选择器 | JSON 选项数组，如 `["选项A","选项B"]` |
| `date` | 日期选择（HTML5 date） | — |

## 列头拖拽排序

1. 鼠标拖拽表头字段列到目标位置
2. 松开鼠标自动保存新顺序到数据库
3. 刷新页面后顺序保持

**实现方式**：mousedown/mousemove/mouseup 事件模拟拖拽，同步 XHR 保存到后端。

## 表头管理入口

「管理表头」按钮默认隐藏，需要在页面链接后追加 `&fields=1` 才会显示表头编辑入口：

```text
zabbix.php?action=ipam.planning&fields=1      # IP 总体规划
zabbix.php?action=ipam.domain&fields=1        # IP 域名管理
zabbix.php?action=ipam.f5map&fields=1         # IP-F5 映射
```

- 默认锁定表头，打开弹窗后需点「解锁表头」才能增删改字段。
- 也可直接调用配置开关：`zabbix.php?action=ipam.config.toggle&key=fields_locked&value=0`（`value=1` 重新锁定）。
- 带 `&fields=1` 进入后，搜索、排序、翻页链接会自动保留该参数。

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
6. 点击 **Confirm Import** 执行导入——SAVEPOINT 逐行隔离，保证原子性。

## 导出

- 勾选记录后点击 **Export Selected** 导出选中记录（文件名含时间戳）。
- 在导入弹窗中点击 **Download Template** 下载带当前字段表头的 CSV 模板。
- 导出文件使用 UTF-8 BOM 编码以兼容 Excel。

## 审计日志

所有用户操作（创建/更新/删除/导入/字段管理）自动记录到 `audit_log` 表。

## 架构说明

- **EAV（实体-属性-值）模式**：字段值存储在独立的值表中，`UNIQUE(item_id, field_id)` 约束保证每条记录每个字段只有一个值。
- **跨数据库兼容**：所有 SQL 采用双语法风格，自动检测 MySQL/PostgreSQL。
- **跨版本 Zabbix 支持**：自动检测 6.x vs 7.x，选择正确的基类和 CSRF 禁用方法。
- **SPA 风格界面**：视图模板将所有 CSS 和 JavaScript 内联，无需外部资源。
- **零外部依赖**：内置的 `XlsxReader.php` 仅使用 PHP 的 `gzinflate` 和 `SimpleXML` 解析 `.xlsx` 文件。

## 作者

Major
