# Zabbix 网络专线 (zabbix_network_line)

网络专线管理模块，用于管理专线链路信息，表头完全可自定义。位于 **Inventory → Network Dedicated Line** 菜单下。

## 功能特性

| 功能 | 说明 |
|------|------|
| **自定义字段** | 完全动态的表头设计——运行时增删改文本/数字/下拉选择/日期字段 |
| **列头拖拽排序** | 拖拽表头列即可交换顺序，松开自动保存到数据库 |
| **列宽拖动** | 拖拽列边框即可调整表格列宽 |
| **空数据表头** | 即使无数据记录，表头仍然显示 |
| **字段重名校验** | 新增字段时自动检查名称是否已存在，拒绝重复 |
| **字段删除保护** | 有非空数据的字段不可删除，防止误操作 |
| **EAV 数据模型** | 实体-属性-值存储模式，无需变更数据库结构 |
| **批量导入** | 支持 CSV 和 XLSX 文件上传，自动按列名匹配字段，导入前可预览 |
| **CSV 导出** | 导出全部或选中记录为 UTF-8 BOM 格式 CSV，文件名带时间戳 |
| **CSV 模板下载** | 下载带当前表头的导入模板 |
| **批量操作** | 支持批量删除或导出多条记录 |
| **搜索与分页** | 跨所有字段值的全文搜索，支持 50/100/500 条每页切换 |
| **自动建表** | 首次访问自动创建数据表（幂等、零运维） |
| **孤儿数据清理** | 自动清理无对应记录的值数据 |
| **事务隔离** | 导入使用 SAVEPOINT 逐行隔离 |
| **审计日志** | 所有增删改查导入操作自动记录到 `audit_log` 表 |
| **多数据库支持** | 自动检测 MySQL 和 PostgreSQL |
| **双语界面** | 简体中文和英文，根据用户语言偏好自动切换 |
| **Zabbix 兼容** | 兼容 Zabbix 6.0 和 7.x 版本（自动检测） |

## 项目结构

```
zabbix_network_line/
├── Module.php                     # 模块入口——注册菜单到 Inventory 下
├── manifest.json                  # 模块元数据与动作路由（13 个动作）
├── actions/
│   ├── NetlinView.php             # 主页面控制器——渲染数据表格
│   ├── NetlinSave.php             # 创建/更新记录（AJAX）
│   ├── NetlinDelete.php           # 删除单条记录（AJAX）
│   ├── NetlinBatchDelete.php      # 批量删除记录（AJAX）
│   ├── NetlinExport.php           # CSV 导出——全部或指定 ID，文件名带时间戳
│   ├── NetlinImport.php           # CSV/XLSX 导入——自动映射+列匹配
│   ├── NetlinTemplate.php         # 下载 CSV 导入模板
│   ├── NetlinFieldSave.php        # 保存自定义字段定义（AJAX）
│   ├── NetlinFieldDelete.php      # 删除自定义字段（AJAX，有数据保护）
│   ├── NetlinFieldBatch.php       # 批量创建自定义字段（AJAX）
│   ├── NetlinFieldBatchDelete.php # 批量删除自定义字段（AJAX，过滤有数据字段）
│   └── NetlinFieldReorder.php     # 字段排序保存（AJAX）
├── lib/
│   ├── NetlinDb.php               # 数据库层——PDO、自动建表、EAV 增删改查
│   ├── LanguageManager.php        # 国际化——简体中文和英文
│   ├── AuditLog.php               # 审计日志——IPAM/设备台账/网络专线共用
│   ├── XlsxReader.php             # 纯 PHP XLSX 解析器——零外部依赖
│   ├── ViewRenderer.php           # 视图兼容层（Zabbix 6.0 / 7.0）
│   └── ZabbixVersion.php          # 版本检测与抽象层
├── views/
│   └── netlin.view.php            # SPA 风格视图——表格、弹窗、JS 逻辑
└── README.md                      # 本文档
```

## 数据库结构

首次访问时自动创建三张表（幂等 `CREATE TABLE IF NOT EXISTS`）：

```
netline_fields         — 自定义字段定义
  field_id     BIGINT 主键（AUTO_INCREMENT / BIGSERIAL）
  name         VARCHAR(128) NOT NULL
  field_type   VARCHAR(16) NOT NULL DEFAULT 'text'
  sort_order   INTEGER NOT NULL DEFAULT 0   — 用于拖动排序
  options      TEXT DEFAULT NULL
  required     INTEGER NOT NULL DEFAULT 0
  created_at   TIMESTAMP NOT NULL DEFAULT NOW()

netline_items          — 记录条目
  item_id      BIGINT 主键
  created_at   TIMESTAMP NOT NULL DEFAULT NOW()
  updated_at   TIMESTAMP NOT NULL DEFAULT NOW()

netline_values         — EAV 字段值（级联删除）
  value_id     BIGINT 主键
  item_id      BIGINT NOT NULL REFERENCES items(item_id) ON DELETE CASCADE
  field_id     BIGINT NOT NULL REFERENCES fields(field_id) ON DELETE CASCADE
  value        TEXT DEFAULT ''
  UNIQUE (item_id, field_id)

audit_log              — 统一审计日志（IPAM/设备台账/网络专线共用）
```

所有表同时支持 MySQL 和 PostgreSQL 语法。

## 安装

1. 将 `zabbix_network_line` 目录复制到 Zabbix 的 `ui/modules/` 目录。
2. 启用模块：**Administration → General → Modules → Scan directory → Add module**。
3. 首次访问时自动创建数据表。

> **说明**：模块直接使用 Zabbix 全局 `$DB` 配置中的凭据建立 PDO 连接。

## 使用方法

- **定义自定义字段**：点击 **管理表头** → 输入字段名 → 选择类型 → 批量创建
- **添加记录**：点击 **+ 添加记录** → 填写自定义字段 → 保存
- **导入**：点击 **批量导入** → 选择 CSV/XLSX 文件 → 预览自动映射的列 → 确认导入
- **导出**：勾选记录后点击 **导出选中**
- **下载模板**：在导入弹窗中点击 **下载模板**

## 表头管理入口

「管理表头」按钮默认隐藏，需要在页面链接后追加 `&fields=1` 才会显示表头编辑入口：

```text
zabbix.php?action=netlin.view&fields=1
```

- 默认锁定表头，打开弹窗后需点「解锁表头」才能增删改字段。
- 也可直接调用配置开关：`zabbix.php?action=netlin.config.toggle&key=fields_locked&value=0`（`value=1` 重新锁定）。
- 带 `&fields=1` 进入后，搜索、排序、翻页链接会自动保留该参数。

## 权限

所有操作至少需要 `USER_TYPE_ZABBIX_USER`（已认证的 Zabbix 用户）权限。

## 本地化

语言根据 Zabbix 用户偏好自动检测（会话 → 数据库 → 默认 `zh_CN`）。

## 架构说明

- **EAV（实体-属性-值）模式**：字段值存储在独立的 `netline_values` 表中，`UNIQUE(item_id, field_id)` 约束保证每条记录每个字段只有一个值。
- **跨数据库兼容**：所有 SQL 根据 `$DB['TYPE']` 自动适配 MySQL 或 PostgreSQL。
- **零外部依赖**：内置的 `XlsxReader.php` 仅使用 PHP 内置的 `gzinflate` 和 `SimpleXML` 即可解析 `.xlsx` 文件。

## License

本项目遵循 Zabbix 的许可证。
