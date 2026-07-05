# Zabbix SNMP 模块 (zabbix_snmp)

SNMP 辅助助手——浏览 MIB 文件、执行 SNMP Walk、解析 OID，并一键创建监控项或批量生成 SNMP 模板。

---

## MVC 架构概览

本模块不操作数据库，数据来源是**文件系统（MIB 文件）+ 系统命令（snmpwalk/snmptranslate）+ Zabbix API**。

```
请求 → zabbix.php?action=snmp
                │
        ┌───────┴───────┐
        │   路由器查     │
        │ manifest.json │
        └───────┬───────┘
                │
         ┌──────▼─────── Controller ─────────────────────────┐
         │  actions/Snmp.php  (MIB 浏览)                     │
         │  actions/SnmpWalk.php  (SNMP Walk)                │
         │  actions/SnmpSource.php  (MIB 源码 AJAX)           │
         │  actions/SnmpItemCreate.php  (创建监控项 AJAX)     │
         │  actions/SnmpTemplateCreate.php  (创建模板 AJAX)   │
         └──────────────────────┬────────────────────────────┘
                               │
          ┌────────────────────┼────────────────────┐
          ▼                    ▼                    ▼
   ┌─── Model ─────────┐ ┌─ Zabbix API ─┐  ┌─── 系统命令 ──┐
   │  MibRepository.php│ │ API.Item     │  │ snmpwalk      │
   │  ─ 读 MIB 文件    │ │ API.Host     │  │ snmpget       │
   │  ─ 解析 OID       │ │ API.UserMacro│  │ snmptranslate │
   │  ─ 格式化结果     │ │ API.Template │  │               │
   └───────────────────┘ └──────────────┘  └───────────────┘
                               │
                               ▼
          ┌────────────────────┴────────────────────────────┐
          │  View                                            │
          │  views/snmp.php          — MIB 浏览页面          │
          │  views/snmp.walk.php     — SNMP Walk 页面        │
          └─────────────────────────────────────────────────┘
```

---

## 功能特性

### MIB 浏览（Zabbix Mibs）— `action=snmp`

| 功能 | 说明 | 背后实现 |
|------|------|---------|
| 自动扫描 MIB 目录 | 自动检测 20+ 个标准路径，优先读 `MIBDIRS` 环境变量 | `MibRepository::getCandidateDirectories()` |
| Homebrew 兼容 | 自动展开 `/usr/local/Cellar/net-snmp/*/share/snmp/mibs` | MIB 目录扫描器 |
| 目录与文件下拉 | 下拉框切换目录和文件 | 实时扫描文件系统 |
| 对象表格展示 | 解析 MIB 定义：名称、OID、语法、权限、状态、描述 | `MibRepository::parseSnmpObjects()` |
| 查看源码 | 按 MIB 对象定位到文件中的定义行，高亮显示 | `MibRepository::buildSourceView()` |
| 复制 snmpget 命令 | 选中 OID 一键复制 | 前端拼接命令 |
| 连接测试 | 从 Zabbix 主机读取 SNMP 参数或手动填写，实时测试 | `MibRepository::testOid()` → 系统 `snmpget` |
| 宏解析 | 自动解析 `{$SNMP_COMMUNITY}` 等 Zabbix 宏为实际值 | `resolveMacros()` → `API::UserMacro()->get()` |

### SNMP Walk（Zabbix Walk）— `action=snmp.walk`

| 功能 | 说明 | 背后实现 |
|------|------|---------|
| 主机选择 | 按分组筛选，自动识别有 SNMP 接口的主机 | `API::HostInterface()->get()` 过滤 `type=2` |
| SNMP 参数自动读取 | v1/v2c/v3 全部支持，从主机接口配置继承 | `getHostSnmpConnection()` |
| 结果表格化 | 序号、OID、名称、MIB 文件、模块、数据类型、值 | `MibRepository::walkOid()` → 系统 `snmpwalk` |
| 客户端分页 | 大数据量结果 50/100/200 条分页渲染 | 前端纯 JS 分页 |
| 创建监控项 | 选中单条结果，一键创建 | `SnmpItemCreate::doAction()` → `API::Item()->create()` |
| 批量创建模板 | 勾选多条，自动生成模板+监控项 | `SnmpTemplateCreate::doAction()` → `API::Template()->create()` |

### 通用

| 特性 | 说明 |
|------|------|
| 国际化 | 简体中文 + 英文，自动检测用户语言 |
| 权限分层 | `USER` 可浏览和 Walk，`ADMIN` 才能创建监控项/模板 |
| 响应式设计 | 适配不同屏幕尺寸 |

---

## 项目结构

```
zabbix_snmp/
├── Module.php                     # 模块入口——注册菜单
│                                  # Data collection → SNMP Assistant
│                                  #   ├── Zabbix Mibs  (action=snmp)
│                                  #   └── Zabbix Walk  (action=snmp.walk)
│
├── manifest.json                  # 路由注册（5 个 actions）
│
├── actions/                       # C（控制器）— 5 个控制器
│   ├── Snmp.php                   # MIB 浏览页面控制器
│   │                              # 职责：扫目录→解析MIB→查主机→解析宏→渲染
│   │                              # 权限：USER
│   │
│   ├── SnmpWalk.php               # SNMP Walk 页面控制器
│   │                              # 职责：选择主机→获取连接参数→执行walk→渲染
│   │                              # 权限：USER
│   │
│   ├── SnmpSource.php             # MIB 源码 AJAX 接口
│   │                              # 职责：读取 MIB 文件原始内容，定位到指定行
│   │                              # 权限：USER | 返回 JSON
│   │
│   ├── SnmpItemCreate.php         # 创建监控项 AJAX 接口
│   │                              # 职责：校验参数→OID解析→key去重→API::Item()->create()
│   │                              # 权限：ADMIN ⚠️ | 返回 JSON
│   │
│   └── SnmpTemplateCreate.php     # 批量创建模板 AJAX 接口
│                                  # 职责：校验模板名→建模板→批量建监控项→失败回滚
│                                  # 权限：ADMIN ⚠️ | 返回 JSON
│
├── lib/                           # M（模型）+ 工具层
│   ├── MibRepository.php          # 核心模型（~1000 行）
│   │                              # ─ 文件系统：扫描目录、读文件、解析 MIB
│   │                              # ─ 系统命令：snmpwalk、snmpget、snmptranslate
│   │                              # ─ 数据映射：SNMP 类型 → Zabbix 值类型
│   │
│   ├── LanguageManager.php        # 国际化——简体中文 + 英文
│   ├── ViewRenderer.php           # 视图兼容层（Zabbix 6.0 / 7.0）
│   └── ZabbixVersion.php          # 版本检测与抽象层
│
├── views/                         # V（视图）— 2 个视图模板
│   ├── snmp.php                   # MIB 浏览页面
│   │                              # 包含：目录选择、文件选择、对象表格、
│   │                              #       源码查看、连接测试面板
│   │
│   └── snmp.walk.php              # SNMP Walk 页面
│                                  # 包含：主机选择、Walk 执行、结果表格、
│                                  #       创建监控项/模板入口
│
├── images/                        # 截图
└── README.md                      # 本文档
```

---

## 控制器详解（C）

### 通用模式

所有控制器继承 `CController`，三个标准步骤：

```php
// 第一步：关闭 CSRF 保护（AJAX 接口需要）
public function init(): void {
    if (method_exists($this, 'disableCsrfValidation'))
        $this->disableCsrfValidation();
    elseif (method_exists($this, 'disableSIDvalidation'))
        $this->disableSIDvalidation();
}

// 第二步：验证输入参数
protected function checkInput(): bool {
    return $this->validateInput(['hostid' => 'string', ...]);
}

// 第三步：检查权限
protected function checkPermissions(): bool {
    return $this->getUserType() >= USER_TYPE_ZABBIX_USER; // 或 _ADMIN
}
```

### 权限分层

| 权限级别 | 允许的操作 | 对应的控制器 |
|---------|-----------|-------------|
| `USER`（普通用户） | 浏览 MIB、执行 Walk、查看源码 | `Snmp`、`SnmpWalk`、`SnmpSource` |
| `ADMIN`（管理员） | 创建监控项、创建模板 | `SnmpItemCreate`、`SnmpTemplateCreate` |

### Snmp.php — MIB 浏览控制器的数据流

```
Snmp::doAction()
  │
  ├─ 文件系统操作（调 MibRepository）
  │   ├─ MibRepository::getDirectories($search)
  │   │     └─ 扫描 20+ 标准 MIB 目录 → 返回 [{path, file_count, files}]
  │   │
  │   ├─ MibRepository::resolveSelectedDirectory($dir, $dirs)
  │   │     └─ 选中有 MIB 文件的目录
  │   │
  │   ├─ MibRepository::getFilesInDirectory($dir, $dirs)
  │   │     └─ 返回目录下所有 .mib/.txt 文件列表
  │   │
  │   └─ MibRepository::getFileDetails($file, $files, $source, $symbol)
  │         ├─ 读取文件内容 → 解析所有 SNMP 对象
  │         ├─ 按需截取前 500 行预览
  │         ├─ 按需查找指定符号的源码位置
  │         └─ 返回 {name, path, snmp_objects[], preview, source_view}
  │
  ├─ Zabbix API 操作（控制器直接调用）
  │   ├─ API::HostGroup()->get()          → 获取所有主机组
  │   ├─ API::Host()->get()               → 获取指定组的主机
  │   ├─ API::HostInterface()->get()      → 筛选有 SNMP 接口的主机
  │   ├─ API::Host()->get(selectInterfaces) → 读取 SNMP 连接参数
  │   └─ API::UserMacro()->get()          → 解析宏 {XXXX}
  │
  └─ 系统命令测试（调 MibRepository）
      └─ 如果点击了"测试"按钮
          MibRepository::testOid($oid, $connection)
            └─ 系统: snmpget -v 2c -c public $address $oid
```

### SnmpItemCreate.php — 创建监控项的关键逻辑

```php
// 1. 模型帮忙解析 OID
$numericOid = MibRepository::translateOidToNumeric($oid);
if ($numericOid !== null) $oid = $numericOid;

// 2. 自动生成不重复的 key
$key = "snmp.get[" . $oid . "]";  // 如果已存在 → 加序号
       // snmp.get[1.3.6.1.2.1.1.5.0]   ← 首次
       // snmp.get[1.3.6.1.2.1.1.5.0,2] ← 重名自动递增

// 3. 模型映射数据类型
$item['value_type'] = MibRepository::mapSnmpTypeToZabbixValueType($dataType, $value);
//    Integer     → 3 (数字)
//    OctetString → 1 (字符)
//    Gauge32     → 3 (数字)
//    ...

// 4. 通过 Zabbix API 创建
$result = API::Item()->create($item);
```

### SnmpTemplateCreate.php — 批量创建的事务处理

```php
// 关键设计：如果模板创建成功但监控项失败，自动回滚
try {
    $created = API::Template()->create([...]);  // 第一步：创建模板
    $result  = API::Item()->create($items);      // 第二步：创建监控项
    
    if (empty($result['itemids'])) {
        $this->deleteTemplate($templateid);      // 失败 → 删模板回滚
    }
} catch (\Throwable $e) {
    $this->deleteTemplate($templateid);          // 异常 → 删模板回滚  
}
```

---

## 模型详解（M）— MibRepository.php

这是模块的核心引擎，约 1000 行。不同于 EAV 模块的数据库模型，它操作的是**文件系统**和**系统命令**。

### 目录扫描系统

```
MibRepository::getCandidateDirectories()
  │
  ├─ 1. 读取环境变量 MIBDIRS（用户自定义路径）
  │      例: /usr/share/snmp/mibs:/opt/mycompany/mibs
  │
  ├─ 2. 合并 20+ 个常见路径（跨平台）
  │      Linux:   /usr/share/snmp/mibs, /usr/share/mibs, ...
  │      macOS:   /usr/local/share/snmp/mibs
  │      Homebrew: /usr/local/Cellar/net-snmp/*/share/snmp/mibs
  │      Windows: C:\usr\share\snmp\mibs, C:\Program Files\Net-SNMP\...
  │
  ├─ 3. 展开 Homebrew Cellar 版本目录
  │      /usr/local/Cellar/net-snmp/         ← 扫描子目录
  │        ├── 5.9.4/share/snmp/mibs/        ← 加入列表
  │        └── 5.9.5.2/share/snmp/mibs/      ← 加入列表
  │
  └─ 4. 去重后返回
```

### MIB 解析引擎

```php
parseSnmpObjects($lines): array
  // 逐行扫描 MIB 文件
  // 匹配两类定义：

  // ① 块定义：OBJECT-TYPE, MODULE-IDENTITY, NOTIFICATION-TYPE
  //    匹配 /^\s*([A-Za-z][A-Za-z0-9-]*)\s+(OBJECT-TYPE|...)\b/
  //    提取 SYNTAX、MAX-ACCESS、STATUS、DESCRIPTION
  
  // ② OID 定义：OBJECT IDENTIFIER ::= { parent }
  //    匹配 /^\s*([A-Za-z-]+)\s+OBJECT\s+IDENTIFIER\s+::=\s*\{([^}]+)\}/

  // 返回 [{name, kind, oid, syntax, access, status, description, start_line}]
```

### SNMP 命令执行

```php
// 执行 snmpwalk（遍历 OID 树）
walkOid($oid, $connection): ?array
  // 构造命令:
  // snmpwalk -v 2c -c public -On -OUe -Ot 192.168.1.1 1.3.6.1.2.1
  // 解析返回:
  // "1.3.6.1.2.1.1.5.0 = STRING: 'my-server'"
  // → [{oid, name, type, value}]
  // 关键细节: 使用 -On 输出数字 OID 方便后续处理

// 测试 snmpget（单 OID 查询）
testOid($oid, $connection): array
  // snmpget -v 2c -c public -Ot 192.168.1.1 1.3.6.1.2.1.1.5.0
  // → {ok, name, value, timing}

// OID 数字→名称 转换
translateOidToNumeric($oid): ?string
  // snmptranslate -On -IR IF-MIB::ifDescr
  // → 1.3.6.1.2.1.2.2.1.2
```

### SNMP 类型 → Zabbix 值类型映射

```php
mapSnmpTypeToZabbixValueType($type, $value): int

// SNMP 数据类型         → Zabbix value_type
// Integer / Gauge / Counter → 3 (数字)
// OctetString / DisplayString → 1 (字符)
// NULL / ""                 → 0 (浮动/自动)
// 含 . 的数字              → 0 (浮动/自动)
// 纯数字                   → 3 (数字)
```

---

## 视图层（V）

### snmp.php — MIB 浏览页面

页面像文件管理器 + OID 浏览器：

```
┌──────────────────────────────────────────────────────────┐
│ [mibs ▼]  [IF-MIB.txt ▼]  [🔍 搜索...]  [筛选]          │ ← 顶部操作栏
│ 📊 8 个目录 · 245 个 MIB 文件 · 当前目录 32 个文件       │ ← 统计信息
├──────────────────────────────────────────────────────────┤
│ ┌─ MIB 对象表格 ───────────────────────────────────────┐ │
│ │  名称        │ OID              │ 语法   │ 权限│ 描述 │ │
│ │  ifDescr     │ 1.3.6.1.2.1.2.2.1.2│ STRING │ RO  │ 接口名│ │
│ │  ifSpeed     │ 1.3.6.1.2.1.2.2.1.5│ Gauge  │ RO  │ 带宽  │ │
│ │  ifAdminStatus│1.3.6.1.2.1.2.2.1.7│ INTEGER│ RW  │ 管理   │ │
│ │  ...                                                      │ │
│ └────────────────────────────────────────────────────────┘ │
│ [查看源码]  [复制 snmpget]  [测试 √]                       │
├──────────────────────────────────────────────────────────┤ │
│ ┌─ 测试面板 ────────────────────────────────────────────┐│
│ │  ◎ 自动(从主机)  主机: [web01 ▼]                      ││
│ │  OID: 1.3.6.1.2.1.2.2.1.2          [测试]           ││
│ │  结果: ifDescr.0 = "eth0"  (12ms)                    ││
│ └──────────────────────────────────────────────────────┘│
└──────────────────────────────────────────────────────────┘
```

**视图中的数据传递：** 控制器把所有数据打包到 `CControllerResponseData`，视图直接使用：

```php
// 控制器中
$response = new CControllerResponseData([
    'directories' => $directories,  // 目录列表
    'files'       => $files,        // 文件列表
    'selected_file' => $selectedFile, // 当前选中的文件（含解析后的 SNMP 对象）
    'host_groups' => $hostGroups,    // 主机组
    'hosts'       => $hosts,         // 主机
    'test_result' => $testResult,    // 测试结果
]);
```

### snmp.walk.php — SNMP Walk 页面

```
┌──────────────────────────────────────────────────────────┐
│  主机组: [All ▼]  主机: [sw01 ▼]                        │
│  OID: 1.3.6.1.2.1                       [执行 Walk]     │
├──────────────────────────────────────────────────────────┤
│  ☑ ☐  #  │ OID              │ MIB  │ 类型  │ 值       │
│  ☑ ☐  1  │ .1.3.6.1.2.1.1.1 │ SNMPv2│ STRING│ Linux 3.10│
│  ☑ ☐  2  │ .1.3.6.1.2.1.1.5 │ SNMPv2│ STRING│ sw01     │
│  ☐ ☐  3  │ .1.3.6.1.2.1.2.2.1.2│ IF-MIB│ STRING│ Gig1/0/1│
│  ...（每页 50/100/200 条，客户端分页）                     │
├──────────────────────────────────────────────────────────┤
│  ☑ 已选 2 条  [创建监控项]  [批量创建模板]                │
└──────────────────────────────────────────────────────────┘
```

---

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
sed -i 's/"manifest_version": 2.0/"manifest_version": 1.0/' zabbix_snmp/manifest.json
```

### 启用模块

1. **Administration → General → Modules** → **Scan directory**。
2. 找到 "Zabbix SNMP" 模块，启用。
3. 菜单显示于 **Data collection → SNMP Assistant**。

---

## 系统依赖

| 命令 | 用途 | 安装方式 |
|------|------|---------|
| `snmpwalk` | 执行 SNMP 遍历，获取 OID 树 | Debian: `apt install snmp` / macOS: `brew install net-snmp` |
| `snmpget` | 单 OID 查询，用于测试面板 | 同上 |
| `snmptranslate` | OID 数字↔名称互转 | 同上 |

### MIB 文件

模块自动扫描的目录（详见 `MibRepository::COMMON_DIRS`）：

```
Linux:   /usr/share/snmp/mibs, /usr/share/mibs, /usr/local/share/snmp/mibs
macOS:   /usr/local/share/snmp/mibs（Homebrew 路径自动展开）
Windows: C:\usr\share\snmp\mibs, C:\Program Files\Net-SNMP\...
环境变量: $MIBDIRS
```

> 推荐安装 `snmp-mibs-downloader` 获取完整标准 MIB：
> ```bash
> apt install snmp-mibs-downloader
> echo "mibs +ALL" > /etc/snmp/snmp.conf
> ```

---

## 权限说明

| 操作 | 所需权限 | 说明 |
|------|---------|------|
| 浏览 MIB 目录和文件 | `USER` | 查看 MIB 定义和源码 |
| 执行 SNMP Walk | `USER` | 对选中主机执行 snmpwalk |
| 查看 MIB 源码 | `USER` | AJAX 读取文件内容 |
| **创建监控项** | **`ADMIN`** | 在主机上创建 SNMP 监控项 |
| **批量创建模板** | **`ADMIN`** | 创建模板并批量添加监控项 |

---

## 架构要点

1. **无自定义数据库表**：数据来源为文件系统 + 系统命令 + Zabbix API，不需要 PDO 或自定义表。
2. **纯前端分页**：SNMP Walk 结果可能很大（数千条），采用客户端分页（50/100/200 条/页）保证响应速度。
3. **失败回滚**：SnmpTemplateCreate 在监控项创建失败时自动删除已创建的模板，保持数据一致。
4. **宏解析**：自动解析 `{$SNMP_COMMUNITY}`、`{$SNMP_SECURITYNAME}` 等 Zabbix 宏，用户无需手动填写凭据。
5. **Homebrew 兼容**：macOS 下自动展开 `/usr/local/Cellar/net-snmp/*/share/snmp/mibs` 版本目录。

## License

本项目遵循 Zabbix 的许可证。
