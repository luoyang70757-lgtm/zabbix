# Zabbix SNMP 模块 — 开发说明文档

> 写给零 PHP 基础的新手：本文解释 SNMP 模块的工作原理、每个文件的作用、以及如何修改它。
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
8. [前端是怎么工作的](#8-前端是怎么工作的)
9. [如何修改这个模块](#9-如何修改这个模块)
10. [常见问题排查](#10-常见问题排查)

---

## 1. 这个模块能做什么

SNMP 模块在 Zabbix 的 **Data collection** 菜单下提供 SNMP 辅助工具。

**核心功能：**
- **MIB 浏览器** — 扫描系统和 Homebrew 的 MIB 目录，解析 SNMP 对象定义（OID、语法、访问权限、描述）
- **MIB 源码查看** — 在弹窗中查看 MIB 文件原始内容
- **OID 测试** — 选择 Zabbix 主机，对 MIB 对象执行 `snmpget` 测试（支持 v1/v2c/v3）
- **SNMP Walk** — 对主机执行 `snmpwalk`，解析结果，生成可交互表格
- **创建监控项** — 从 walk 结果中一键创建单个 Zabbix SNMP 监控项
- **创建模板** — 多选 walk 结果，批量创建 Zabbix 模板和其中所有 items
- **OID 翻译** — 自动将符号 OID 转为数字 OID（通过 `snmptranslate`）

---

## 2. 你需要知道的几个概念

### 2.1 MIB 是什么

MIB（Management Information Base）是 SNMP 的"数据字典"，定义了可以通过 SNMP 查询的对象。MIB 文件用 ASN.1 语法描述，通常位于：
- Linux: `/usr/share/snmp/mibs/`
- macOS Homebrew: `/opt/homebrew/Cellar/net-snmp/*/share/snmp/mibs/`
- Windows: `C:\usr\share\snmp\mibs\`

### 2.2 OID 和 SNMP Key

- **OID**（Object Identifier）：用数字标识的 SNMP 对象，如 `.1.3.6.1.2.1.1.3.0`
- **符号 OID**：用名称表示，如 `SNMPv2-MIB::sysUpTime.0`
- **Zabbix SNMP Key**：Zabbix 使用 `snmp.get[oid]` 格式创建 SNMP 监控项

### 2.3 SNMP Walk vs SNMP Get

- `snmpget` — 获取单个 OID 的当前值
- `snmpwalk` — 遍历 OID 子树，返回该节点下所有子 OID 的值

---

## 3. 文件结构一览

```
zabbix_snmp/
├── manifest.json              # 模块注册声明（5 个 action）
├── Module.php                 # 菜单注册（"Data collection → SNMP Assistant"）
├── README.md / README_en.md
├── images/                    # 截图
│
├── actions/                   # 控制器（5 个）
│   ├── Snmp.php              # MIB 浏览器页面
│   ├── SnmpWalk.php          # SNMP Walk 页面
│   ├── SnmpSource.php        # MIB 文件源码查看（AJAX JSON）
│   ├── SnmpItemCreate.php    # 创建单个监控项（AJAX JSON）
│   └── SnmpTemplateCreate.php # 批量创建模板+items（AJAX JSON）
│
├── views/                     # 视图（2 个）
│   ├── snmp.php              # MIB 浏览器页面
│   └── snmp.walk.php         # SNMP Walk 页面
│
└── lib/                       # 工具库（4 个）
    ├── MibRepository.php      # 核心引擎：MIB 解析 + SNMP 命令执行（~1276 行）
    ├── LanguageManager.php    # 中英文翻译
    ├── ViewRenderer.php       # 页面渲染器
    └── ZabbixVersion.php      # Zabbix 6/7 版本检测
```

**类的继承关系**：

```
Zabbix 框架                      本模块
─────────                      ────────
CModule
 └─ Module ───────────────────── 菜单注册

CController
 ├─ Snmp               (snmp)                MIB 浏览器
 ├─ SnmpWalk           (snmp.walk)           SNMP Walk
 ├─ SnmpSource         (snmp.source)         源码查看 [JSON]
 ├─ SnmpItemCreate     (snmp.item.create)    创建 item [JSON]
 └─ SnmpTemplateCreate (snmp.template.create) 创建模板 [JSON]
```

---

## 4. 请求是怎么处理的

### 4.1 MIB 浏览器（action=snmp）

```
1. 用户访问 zabbix.php?action=snmp
2. Snmp::doAction() 执行：
   a. MibRepository::getDirectories() → 扫描所有 MIB 目录
   b. MibRepository::scanDirectory() → 列出 MIB 文件
   c. MibRepository::getFileDetails() → 解析选中文件的 SNMP 对象
   d. 加载 Zabbix 主机组 → 过滤有 SNMP 接口（type=2）的主机
   e. 读取主机的 SNMP 接口信息（IP、版本、community 等）
   f. 解析用户宏（{$MACRO}）
   g. 如果点击 "Test"：MibRepository::testOid() → snmpget 查询
3. 视图渲染 MIB 对象表格 + OID 测试面板
```

### 4.2 SNMP Walk（action=snmp.walk）

```
1. 用户选择主机 → 输入 OID → 点击 "Run"
2. SnmpWalk::doAction() 执行：
   a. 加载主机 SNMP 连接信息
   b. MibRepository::walkOid() 执行：
      - 构建 snmpwalk 命令（v1/v2c/v3）
      - 通过 shell_exec() 执行
      - 解析输出行 → 结构化数据
      - 通过 MIB 文件反查 MIB 模块名
   c. 返回 walk 结果
3. 视图渲染 walk 结果表格 + 操作按钮
```

### 4.3 创建模板（snmp.template.create）

```
1. 用户在 Walk 结果页面多选 items → 点击 "Create Template"
2. 输入模板名（仅允许 a-zA-Z0-9._-）和模板组名
3. JS POST: snmp.template.create { name, group, items: [{oid, name, value, data_type}] }
4. SnmpTemplateCreate::doAction() 执行：
   a. 翻译符号 OID → 数字 OID
   b. 为每个 item 生成唯一 key: snmp.get[oid]
   c. 检查模板名是否已存在
   d. 创建/查找模板组
   e. API::Template()->create() → 创建模板
   f. API::Item()->create() → 批量创建 items
   g. 如果 item 创建失败 → 回滚删除模板
```

---

## 5. CController 生命周期

| 步骤 | Snmp / SnmpWalk | SnmpItemCreate / SnmpTemplateCreate |
|------|----------------|-------------------------------------|
| `init()` | `disableCsrfValidation()` | `disableCsrfValidation()` |
| `checkInput()` | 验证各参数 | 验证必填项 |
| `checkPermissions()` | `>= USER_TYPE_ZABBIX_USER` | `>= USER_TYPE_ZABBIX_ADMIN` |
| `doAction()` | 查询+渲染 | 创建操作 |
| 响应 | `CControllerResponseData` | JSON |

> 创建监控项和模板需要管理员权限（`USER_TYPE_ZABBIX_ADMIN`）。查看 MIB / Walk 只需要普通用户。

---

## 6. 数据库设计

**这个模块没有任何自己的数据库表。** 它是完全无状态的：

| 操作 | 存储位置 | 说明 |
|------|---------|------|
| MIB 文件扫描 | 文件系统 | 仅读操作 |
| OID 测试/Walk | 无持久存储 | 结果在页面展示，不保存 |
| 创建监控项 | Zabbix items 表 | `API::Item()->create()` |
| 创建模板 | Zabbix templates 表 | `API::Template()->create()` |
| SNMP 连接信息 | Zabbix host interfaces 表 | 读取用户配置的 SNMP 接口参数 |

---

## 7. 核心类详解

### 7.1 MibRepository（lib/MibRepository.php）

最核心的引擎类（~1276 行），全部是静态方法。

**目录扫描**：
- `getDirectories($search)` — 遍历硬编码的 16 个常见 MIB 目录路径 + `MIBDIRS` 环境变量
- `scanDirectory($directory, $search)` — 递归遍历目录，按扩展名过滤（`.mib`, `.txt`, `.my`, `.defs`）

**MIB 对象解析**：
- `parseSnmpObjects($lines)` — 解析两种模式：
  1. 块定义：`OBJECT-TYPE`、`MODULE-IDENTITY` 等，提取 OID、SYNTAX、MAX-ACCESS、STATUS、DESCRIPTION
  2. 单行赋值：`name OBJECT IDENTIFIER ::= { ... }`
- `resolveParsedObjectOids($objects)` — 将符号 OID `{ enterprises 123 }` 解析为数字 OID

**SNMP 命令执行**：
- `testOid($oid, $connection)` — 三种策略：
  1. PHP SNMP 扩展（`snmp2_get` 等）
  2. `snmpget` shell 命令
  3. `snmpwalk` 回退（针对非标量 OID）
- `walkOid($oid, $connection)` — 通过 shell_exec 执行 `snmpwalk`
- `walkOidViaCommand(...)` — 构建 SNMP v1/v2c/v3 完整命令（支持 V3 auth/priv）
- `translateOidToNumeric($oid)` — 通过 `snmptranslate -On` 翻译

**类型映射**（SNMP → Zabbix value_type）：

| SNMP Type | Zabbix 类型 |
|-----------|-----------|
| INTEGER, COUNTER32, COUNTER64, GAUGE32, TIMETICKS | 3 (numeric unsigned) |
| FLOAT, DOUBLE | 0 (numeric float) |
| OCTET STRING, STRING, IPADDRESS, OID | 4 (text) |

### 7.2 SnmpTemplateCreate（actions/SnmpTemplateCreate.php）

批量创建模板的关键逻辑：

1. **OID 翻译**：符号 OID → 数字 OID（`snmptranslate -On`）
2. **Key 去重**：`snmp.get[oid]` → 如果已存在，追加 `,2`, `,3` ... 最多 1000
3. **模板名检查**：正则 `^[a-zA-Z0-9._-]+$`（不允许中文）
4. **模板组**：先查 `API::TemplateGroup()`（Zabbix 7），回退 `API::HostGroup()`（Zabbix 6），不存在则创建
5. **事务性**：item 创建失败 → 回滚删除模板

### 7.3 SnmpItemCreate（actions/SnmpItemCreate.php）

创建单个监控项。核心逻辑：
- 找到主机的 SNMP 接口 ID（type=2，优先 main）
- 生成唯一 key（最多试 1000 次）
- 映射数据类型
- `API::Item()->create()` — `type=20`（SNMP agent），`delay=1m`

---

## 8. 前端是怎么工作的

### MIB 浏览器（views/snmp.php）

```
┌─ 控制栏 ────────────────────────────────────┐
│  MIB 目录 ▼ | MIB 文件 ▼ | 主机组 ▼ | 主机 ▼ │
│  [View Source]                               │
├─ 主机 SNMP 连接信息 ──────────────────────────┤
│  Address:port | Version | Community          │
├─ SNMP 对象表格 ──────────────────────────────┤
│  Name | Kind | OID | Syntax | Access | ...   │
│  ───────────────────────────────────────────│
│  sysUpTime | OBJECT-TYPE | .1.3.6.1.2.1.1.3 │
│   [Copy] [Test]                              │
├─ 测试结果卡片 ────────────────────────────────┤
│  OID: .1.3.6.1.2.1.1.3.0                     │
│  Value: "42 days, 12:34:56"                  │
└───────────────────────────────────────────────┘
```

### SNMP Walk 页面（views/snmp.walk.php）

```
┌─ 过滤栏 ────────────────────────────────────┐
│  主机组 ▼ | 主机 ▼                          │
├─ SNMP 连接信息 ───────────────────────────┤
├─ Walk 执行 ───────────────────────────────┤
│  OID: [sysUpTime          ] [Run]          │
├─ Walk 结果表格 ───────────────────────────┤
│  ☑ | # | OID | MIB File | DataType | Value │
│  ──────────────────────────────────────────│
│  ☑ | 1 | sysUpTime | SNMPv2-MIB | Timeticks│
│  [Copy] [Copy OID] [Create Item]            │
├─ 工具栏 ─────────────────────────────────┤
│  已选 3 | [Create Template] [分页]          │
└────────────────────────────────────────────┘
```

- **客户端分页**：所有 walk 结果在前端分页（50/100/200 每页），不重新请求
- **位置感知弹窗**：创建 item 的输入框根据鼠标位置弹出，不遮挡内容

---

## 9. 如何修改这个模块

### 添加新的 MIB 扫描目录

在 `MibRepository.php` 的 `getDirectories()` 中添加路径：
```php
'/usr/local/share/snmp/mibs',
'/your/custom/mib/path',
```

### 支持更多的 SNMP 数据类型映射

在 `MibRepository.php` 的 `mapSnmpTypeToZabbixValueType()` 中添加映射。

### 修改 Walk 结果每页默认行数

在 `views/snmp.walk.php` 的 JS 分页逻辑中修改默认值。

### 增加新的 SNMP 模板参数

在 `SnmpTemplateCreate.php` 中添加新的输入验证和模板创建参数。

---

## 10. 常见问题排查

### Q1：MIB 目录为空

1. 确保系统安装了 Net-SNMP 包
2. macOS Homebrew 用户：`brew install net-snmp`
3. 检查 `MibRepository::getDirectories()` 中的路径是否存在

### Q2：SNMP Walk 失败

1. 确保主机有 SNMP 接口（type=2）
2. 检查 community 字符串或 V3 认证参数是否正确
3. 确认 `snmpwalk` 命令在服务器上可用且 `shell_exec` 未被禁用
4. 先在命令行手动测试：`snmpwalk -v 2c -c public host_IP oid`

### Q3：OID 测试返回 "No Such Object"

1. OID 可能是符号的，需要先翻译：`snmptranslate -On SNMPv2-MIB::sysUpTime.0`
2. 确认目标设备确实支持该 OID
3. 尝试使用完整的数字 OID 而非符号形式

### Q4：创建模板失败

1. 模板名只允许 `a-zA-Z0-9._-`（不含中文）
2. 确认模板组名不为空
3. 检查是否有权限创建模板（需要 ADMIN 权限）
4. 模板名已存在时会报错

### Q5：模板中的 item key 冲突

模块自动处理 key 冲突（追加 `,2`, `,3`...），最多尝试 1000 次。如果超过 1000 次仍冲突，说明该主机有大量同名 key，需要手动清理。

---

## 附录：关键代码速查

| 功能 | 文件 | 关键方法 |
|------|------|----------|
| MIB 目录扫描 | MibRepository.php | `getDirectories()`, `scanDirectory()` |
| MIB 对象解析 | MibRepository.php | `parseSnmpObjects()` |
| OID 解析 | MibRepository.php | `resolveParsedObjectOids()` |
| SNMP Get 测试 | MibRepository.php | `testOid()` |
| SNMP Walk | MibRepository.php | `walkOid()`, `walkOidViaCommand()` |
| Walk 行解析 | MibRepository.php | `parseWalkLine()`, `enrichWalkEntries()` |
| OID 翻译 | MibRepository.php | `translateOidToNumeric()` |
| 类型映射 | MibRepository.php | `mapSnmpTypeToZabbixValueType()` |
| 创建监控项 | SnmpItemCreate.php | `doAction()` |
| 创建模板 | SnmpTemplateCreate.php | `doAction()` |
| 主机 SNMP 连接 | Snmp.php | `getHostSnmpConnection()`, `resolveMacros()` |
| 翻译 | LanguageManager.php | `t('key')` (~165 翻译键) |
