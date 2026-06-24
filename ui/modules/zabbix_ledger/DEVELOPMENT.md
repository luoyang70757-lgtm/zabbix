# 设备台账模块 — 开发说明文档

> 写给零 PHP 基础的新手：本文将用通俗的语言解释这个模块是怎么工作的、每个文件是干什么的、如果你想修改它应该从哪里入手。
>
> **配套文档**：想了解整个 Zabbix 7.0 前端的架构、启动流程、路由机制、MVC 基类，请先阅读 `../../CODE_READING_GUIDE.md`。

---

## 目录

1. [这个模块能做什么](#1-这个模块能做什么)
2. [你需要知道的几个概念](#2-你需要知道的几个概念)
3. [文件结构一览](#3-文件结构一览)
4. [模块是怎么跑起来的](#4-模块是怎么跑起来的)
5. [CController 生命周期](#5-ccontroller-生命周期)
6. [数据库是怎么设计的](#6-数据库是怎么设计的)
7. [前端页面是怎么渲染的](#7-前端页面是怎么渲染的)
8. [JavaScript 是怎么和 PHP 配合的](#8-javascript-是怎么和-php-配合的)
9. [导入功能是怎么实现的](#9-导入功能是怎么实现的)
10. [如何修改这个模块](#10-如何修改这个模块)
11. [常见问题排查](#11-常见问题排查)

---

## 1. 这个模块能做什么

设备台账是一个 Zabbix 插件模块，让你可以在 Zabbix 里管理任意设备的资产信息。

**核心功能：**
- **自定义表头** — 你想记录什么字段，就创建什么字段（比如"设备名称"、"IP地址"、"负责人"）
- **增删改查** — 添加设备、编辑设备、删除设备
- **批量导入** — 用 Excel/CSV 文件一次性导入大量设备
- **批量导出** — 把设备数据导出为 CSV 文件
- **搜索分页** — 搜索设备、翻页浏览

**和普通表格软件的区别：**
普通的 Excel 表格改了表头，历史数据就对不齐了。而这个模块把"字段定义"和"数据"分开存储，所以随时改表头，旧数据不受影响。

---

## 2. 你需要知道的几个概念

### 2.1 Zabbix 模块是什么

Zabbix 是一个开源的监控系统。它允许你安装"模块"来扩展功能。模块就是放在 `ui/modules/` 目录下的一个文件夹，Zabbix 会自动发现并加载它。

### 2.2 PHP 是什么

PHP 是跑在服务器端的编程语言。浏览器请求一个页面 → PHP 处理请求 → 返回 HTML 给浏览器。本模块所有的后端逻辑都是 PHP 写的。

### 2.3 JavaScript 是什么

JavaScript（JS）是跑在浏览器端的编程语言。页面上的按钮点击、弹窗、表单提交等交互效果都是 JS 写的。PHP 负责"拿数据"，JS 负责"让页面动起来"。

### 2.4 数据库是什么

数据库是用来永久存储数据的地方。本模块使用 PostgreSQL（一个数据库软件）来存储字段定义和设备数据。即使服务器重启，数据也不会丢失。

### 2.5 JSON 是什么

JSON 是一种数据交换格式。你可以理解为"把数据写成人类能看懂的文本"。本模块大量使用 JSON 在 PHP 和 JS 之间传递数据。

```json
{
  "name": "服务器01",
  "ip": "192.168.1.1"
}
```

### 2.6 API（接口）是什么

API 就是"程序之间的对话方式"。本模块的"添加设备"按钮 → 浏览器发一个请求给 PHP → PHP 操作数据库 → 返回结果。这个请求和响应的约定就是 API。

---

## 3. 文件结构一览

```
zabbix_ledger/
│
├── manifest.json          # 模块身份证：告诉 Zabbix "我有哪些功能"
├── Module.php             # 模块入口：在 Zabbix 菜单里注册 "设备台账"
├── README.md              # 用户使用说明（安装、使用、迁移）
├── DEVELOPMENT.md         # 本文档：开发说明
│
├── actions/               # 控制器目录（处理各种请求）
│   ├── LedgerView.php         # 主页面：显示设备表格
│   ├── LedgerSave.php         # 保存设备（新增/编辑）
│   ├── LedgerDelete.php       # 删除单个设备
│   ├── LedgerBatchDelete.php  # 批量删除设备
│   ├── LedgerExport.php       # 导出 CSV
│   ├── LedgerTemplate.php     # 下载导入模板
│   ├── LedgerImport.php       # 批量导入（CSV / Excel）
│   ├── LedgerFieldSave.php    # 编辑字段（改名/改类型）
│   ├── LedgerFieldDelete.php  # 删除单个字段
│   ├── LedgerFieldBatch.php   # 批量创建字段
│   └── LedgerFieldBatchDelete.php  # 批量删除字段
│
├── lib/                   # 工具库目录
│   ├── LedgerDb.php           # 数据库操作（最核心的文件）
│   ├── XlsxReader.php         # Excel 文件读取器
│   ├── LanguageManager.php    # 中英文翻译
│   ├── ViewRenderer.php       # 页面渲染器
│   └── ZabbixVersion.php      # Zabbix 版本检测
│
└── views/                 # 视图目录（页面模板）
    └── ledger.view.php        # 唯一的主页面（HTML + CSS + JS）
```

**类的继承关系（理解模块如何融入 Zabbix 框架）**：

```
Zabbix 框架                          本模块
─────────                          ────────
ZBase
 └─ APP
     └─ CModuleManager ──────────→ 加载 Module.php
                                       │
CController                             │
 ├─ LedgerView        (ledger.view)     │
 ├─ LedgerSave        (ledger.save)     │  ← manifest.json
 ├─ LedgerDelete      (ledger.delete)   │    的 actions 映射
 ├─ LedgerBatchDelete                    │
 ├─ LedgerExport                         │
 ├─ LedgerTemplate                       │
 ├─ LedgerImport                         │
 ├─ LedgerFieldSave                      │
 ├─ LedgerFieldDelete                    │
 └─ LedgerFieldBatch                     │
                                       │
CModule                                  │
 └─ Module ──────────────────────────────┘
```

> 每个 action 类都继承 `CController`（位置：`include/classes/mvc/CController.php`），必须实现 `init()`、`checkInput()`、`checkPermissions()`、`doAction()` 四个方法。

**一个形象的比喻：**
- `manifest.json` = 菜单（告诉餐厅老板"我们有这些菜"）
- `actions/` = 厨师（客人点什么，厨房做什么）
- `lib/` = 厨房工具箱（刀、锅、调料）
- `views/` = 摆盘（把做好的菜漂亮地端给客人）

---

## 4. 模块是怎么跑起来的

### 4.1 Zabbix 启动时：模块注册

```
Zabbix 启动（任何请求到达时）
    ↓
ZBase::run() → loadModules()
    ↓
CModuleManager 扫描 modules/ 目录
    ↓
找到 zabbix_ledger/manifest.json → 解析 JSON
    ↓
require Module.php → new Module() → Module::init()
    ↓
init() 调用 APP::Component()->get('menu.main')
    → findOrAdd('Inventory') → add(CMenuItem('Device Ledger'))
    注册到 Zabbix 左侧菜单
    ↓
模块就绪：菜单多了一个 "设备台账" 入口
```

> **关键文件**：`include/classes/core/CModuleManager.php` — 负责加载所有模块的 `Module.php`，校验 manifest 版本号、ID、namespace 冲突。

### 4.2 访问主页面（`zabbix.php?action=ledger.view`）

```
1. 浏览器请求 zabbix.php?action=ledger.view
2. ZBase::processRequest() 启动
3. CModuleManager 已从 manifest.json 知道：
   "ledger.view" → { class: "LedgerView", view: "ledger.view" }
4. CRouter 匹配 action → 定位到 Modules\ZabbixLedger\Actions\LedgerView
5. 实例化 LedgerView 控制器（继承 CController）
6. 执行 CController 5 步生命周期（见第 5 章）
7. LedgerView::doAction() 调用 LedgerDb 查询数据库
8. setResponse(CControllerResponseData([...])) 打包数据
9. ZBase::processResponse() 渲染 views/ledger.view.php
10. 视图输出 HTML → 浏览器渲染
```

### 4.3 点击"添加设备"的完整过程（AJAX POST）

```
1. 你点击 "添加设备" 按钮
2. JS 弹出一个表单弹窗
3. 你填写信息，点击 "保存"
4. JS 把表单数据打包成 FormData
5. JS 用 fetch() 发送 POST 请求到 zabbix.php（表单内带 action=ledger.save）
6. CRouter 匹配 → Modules\ZabbixLedger\Actions\LedgerSave
7. LedgerSave::init() → CSRF 校验（7.x 用 disableCsrfValidation，6.x 用 disableSIDvalidation）
8. LedgerSave::checkInput() → 验证参数
9. LedgerSave::checkPermissions() → 检查用户权限
10. LedgerSave::doAction() → 调用 LedgerDb::saveDevice() 写入数据库
11. 返回 JSON: {"success": true}
12. JS 收到成功消息，刷新页面
```

---

## 5. CController 生命周期

每个 action 类（LedgerView、LedgerSave 等）都继承 Zabbix 的 `CController` 基类（`include/classes/mvc/CController.php`）。CController 有严格的 5 步执行顺序：

```
1. init()
      ↓
2. checkInput()
      ↓
3. checkPermissions()
      ↓
4. doAction()
      ↓
5. 框架调用 setResponse() 的结果 → 渲染视图或返回 JSON
```

**每一步的作用（以 LedgerView 为例）**：

| 步骤 | 方法 | LedgerView 的实现 | 说明 |
|------|------|------------------|------|
| 1 | `init()` | `disableCsrfValidation()` | 预处理。模块通常在此禁用 CSRF 校验（兼容 6/7） |
| 2 | `checkInput()` | `validateInput(['search'=>'string','page'=>'int32'])` | 验证输入参数类型。返回 false 则终止 |
| 3 | `checkPermissions()` | `getUserType() >= USER_TYPE_ZABIX_USER` | 权限检查。任何登录用户可访问 |
| 4 | `doAction()` | 查询数据库、构建响应数据 | 核心业务逻辑 |
| 5 | `setResponse()` | `CControllerResponseData([...])` | 传递数据到视图 |

**两种响应模式**：

| 响应类型 | 类 | 用途 | 使用场景 |
|----------|-----|------|----------|
| 数据响应 | `CControllerResponseData` | 渲染 PHP 视图 | LedgerView（主页面） |
| JSON 响应 | `CControllerResponseData` + AJAX | 返回 JSON | LedgerSave、LedgerDelete 等 |

> LedgerSave/LedgerDelete 等 POST action 也是用 `CControllerResponseData`，但由于是通过 `fetch()` AJAX 调用，实际返回的是 JSON。框架会根据 `checkInput()` 里的 `validateInput` 自动返回 JSON 错误。

---

## 6. 数据库是怎么设计的

### 6.1 为什么要三张表

传统做法是"一张表存所有数据"，但那样的话，每次加一个自定义字段就要修改表结构（加一列）。我们的方案用了"EAV 模式"（Entity-Attribute-Value），把"字段是什么"和"字段的值是多少"分开存。

### 6.2 三张表详解

**表1：ledger_fields（字段定义表）**

| 列名 | 类型 | 说明 | 举例 |
|------|------|------|------|
| field_id | 数字 | 唯一编号（自动增长） | 1 |
| name | 文本 | 字段显示名 | "设备名称" |
| field_type | 文本 | 字段类型 | "text" / "number" / "select" / "date" |
| sort_order | 数字 | 排序顺序 | 0（排第一列） |
| options | 文本(JSON) | 下拉选项 | ["选项A","选项B"] |
| required | 数字 | 是否必填 | 0=否, 1=是 |

**表2：ledger_devices（设备记录表）**

| 列名 | 类型 | 说明 |
|------|------|------|
| device_id | 数字 | 唯一编号（自动增长） |
| hostid | 数字 | 关联的 Zabbix 主机 ID（可为空） |
| created_at | 时间 | 创建时间 |
| updated_at | 时间 | 最后修改时间 |

> 注意：这张表只有 ID 和时间戳！所有业务数据都存在第三张表里。

**表3：ledger_field_values（字段值表，EAV 核心）**

| 列名 | 类型 | 说明 |
|------|------|------|
| device_id | 数字 | 属于哪个设备 |
| field_id | 数字 | 属于哪个字段 |
| value | 文本 | 字段的值 |

**举个例子：**

假设你定义了两个字段："设备名称"（field_id=1）和 "IP地址"（field_id=2），然后添加了一台设备。

ledger_fields 表：
```
field_id=1, name="设备名称"
field_id=2, name="IP地址"
```

ledger_devices 表：
```
device_id=100
```

ledger_field_values 表：
```
device_id=100, field_id=1, value="Web服务器01"
device_id=100, field_id=2, value="192.168.1.100"
```

这样，你想加第三个字段"负责人"，只需要在 ledger_fields 里加一行就行，不需要改表结构。已有设备自动就有"负责人"这个空字段。

### 6.3 级联删除

当删除一个字段时，所有设备的该字段值自动删除（外键 ON DELETE CASCADE）。
当删除一个设备时，该设备的所有字段值自动删除。

---

## 7. 前端页面是怎么渲染的

### 7.1 页面结构

整个 `ledger.view.php` 可以分为五个部分：

```
┌─────────────────────────────────┐
│ CSS 样式（页面长什么样）         │
├─────────────────────────────────┤
│ HTML 结构                       │
│  ├── 顶部标题 + 按钮            │
│  ├── 统计卡片                   │
│  ├── 搜索框                     │
│  ├── 设备表格（动态列）         │
│  ├── 分页栏                     │
│  ├── 设备编辑弹窗（隐藏）       │
│  ├── 字段管理弹窗（隐藏）       │
│  ├── 确认删除弹窗（隐藏）       │
│  └── 批量导入弹窗（隐藏）       │
├─────────────────────────────────┤
│ PHP 变量定义（传给 JS 的数据）   │
├─────────────────────────────────┤
│ JavaScript 代码                  │
│  ├── DeviceManager  设备增删改   │
│  ├── FieldManager   字段管理     │
│  ├── ImportManager  批量导入     │
│  └── Common         确认弹窗     │
└─────────────────────────────────┘
```

### 7.2 动态表格是怎么生成的

```
PHP 查询数据库 → 得到 $fields（字段列表）和 $devices（设备列表）
    ↓
PHP 在 HTML 中遍历 $fields，生成 <th>设备名称</th><th>IP地址</th>...
    ↓
PHP 在 HTML 中遍历 $devices，生成 <tr><td>服务器01</td><td>192.168.1.1</td></tr>...
    ↓
浏览器渲染出完整的表格
```

### 7.3 弹窗是怎么工作的

弹窗默认是隐藏的（CSS `display: none`）。点击按钮时 JS 给弹窗加上 `active` 类名，弹窗就显示了。点击关闭按钮或按 ESC 键时移除 `active` 类名。

```javascript
// 显示弹窗
document.getElementById('device-modal').classList.add('active');

// 隐藏弹窗
document.getElementById('device-modal').classList.remove('active');
```

---

## 8. JavaScript 是怎么和 PHP 配合的

### 8.1 数据流向

```
PHP（服务器端）                JavaScript（浏览器端）
     │                              │
     │  查询数据库                   │
     │  $fields = [...]             │
     │  json_encode($fields)        │
     │         ↓                    │
     │  输出到 HTML：               │
     │  var fieldsData = {...};  ──→│  接收 fieldsData
     │                              │  用 fieldsData 渲染动态表单
     │                              │
     │                              │  用户填写表单，点击保存
     │                              │  fetch() 发送 POST
     │  ←──────────────────────────│
     │  接收 $_POST 参数             │
     │  写入数据库                   │
     │  返回 {"success": true}      │
     │         ↓                    │
     │                              │  收到响应，刷新页面
```

### 8.2 一个具体的 AJAX 调用示例

```javascript
// JavaScript 端：发送保存请求
var formData = new FormData();                    // 创建一个表单数据对象
formData.append('action', 'ledger.save');          // 告诉 PHP 要执行哪个操作
formData.append('field_1', '服务器01');            // 字段ID=1 的值
formData.append('field_2', '192.168.1.1');        // 字段ID=2 的值

fetch('zabbix.php', {                              // 发送请求
    method: 'POST',
    body: formData
})
.then(function(response) { return response.json(); })  // 解析 JSON 响应
.then(function(data) {
    if (data.success) {
        location.reload();                         // 成功就刷新页面
    } else {
        alert(data.error);                         // 失败就弹错误提示
    }
});
```

```php
// PHP 端：接收并处理请求
$fieldValues = [];
foreach ($_POST as $key => $value) {
    if (strpos($key, 'field_') === 0) {           // 如果是 field_ 开头的参数
        $fieldId = (int)substr($key, 6);           // 提取字段ID
        $fieldValues[$fieldId] = $value;           // 存入数组
    }
}
LedgerDb::saveDevice(['field_values' => $fieldValues]);  // 写入数据库
```

---

## 9. 导入功能是怎么实现的

### 9.1 CSV 导入流程

```
1. 用户选择 CSV 文件
2. JS 用 FileReader 读取文件内容
3. JS 按换行分割 → 按逗号分割 → 得到行列数据
4. JS 渲染预览表格 + 自动匹配字段
5. 用户点击 "确认导入"
6. JS 把文件 + 字段映射发送给 PHP
7. PHP 用 fgetcsv 解析 CSV
8. PHP 调用 LedgerDb::importDevices() 批量写入
```

### 9.2 Excel (.xlsx) 导入流程

```
1. 用户选择 .xlsx 文件
2. JS 检测到是 Excel 文件（扩展名 .xlsx）
3. JS 先把文件上传给 PHP 做预览
4. PHP 的 XlsxReader 解析文件：
   a. 把 .xlsx 当作 ZIP 解压（XLSX 本质是 ZIP 压缩包）
   b. 读取 xl/sharedStrings.xml（共享字符串表）
   c. 读取 xl/worksheets/sheet1.xml（第一个工作表）
   d. 把共享字符串索引替换为实际文本
   e. 返回行列数据
5. PHP 返回预览数据给 JS
6. JS 渲染预览 + 字段映射
7. 用户确认 → 再次上传 → PHP 批量写入
```

### 9.3 XLSX 为什么不需要安装任何库

.xlsx 文件本质是一个 ZIP 压缩包，里面装的是 XML 文件。PHP 自带的功能就够用了：
- `gzinflate()` — 解压 ZIP 里的 DEFLATE 压缩数据（PHP 内置）
- `simplexml_load_string()` — 解析 XML（PHP 内置）
- 手动读 ZIP 的二进制结构 — 几十行代码就能找到文件列表

所以我们不需要安装 PhpSpreadsheet 等第三方库。

---

## 10. 如何修改这个模块

### 10.1 增加一个新按钮

假设你要在页面上加一个"导出 PDF"按钮。

**步骤1：** 在 `ledger.view.php` 的 header 区域添加按钮 HTML：
```php
->addItem(
    (new CTag('button', true, '导出PDF'))
        ->setAttribute('onclick', 'DeviceManager.exportPdf()')
        ->addClass('ledger-btn ledger-btn-primary')
        ->setAttribute('style', 'margin-left:8px')
)
```

**步骤2：** 在 JS 的 DeviceManager 对象里添加方法：
```javascript
exportPdf: function() {
    alert('PDF 导出功能开发中...');
    // TODO: 实现 PDF 导出
}
```

### 10.2 增加一个新字段类型

假设你要增加一个"邮箱"类型。

**步骤1：** 在 `ledger.view.php` 的 DeviceManager.renderCustomFields 里添加：
```javascript
} else if (field.field_type === 'email') {
    input = document.createElement('input');
    input.type = 'email';
    input.className = 'ledger-form-control';
    input.value = val;
}
```

**步骤2：** 在 FieldManager 中确保"批量创建"的下拉框包含 email 选项。

**步骤3：** 在 LanguageManager 里添加翻译 `'email' => '邮箱'`。

### 10.3 修改默认每页行数

打开 `actions/LedgerView.php`，修改：
```php
private const PAGE_SIZE_DEFAULT = 10;  // 改成你想要的行数
```

---

## 11. 常见问题排查

### Q1：页面打不开，显示空白

1. 检查 Zabbix 是否识别了模块：`管理 → 常规 → 模块`，看有没有 "Zabbix Device Ledger"
2. 如果没有，点击"扫描目录"
3. 如果有但显示灰色，点击"启用"

### Q2：点击按钮没反应

1. 按 F12 打开浏览器开发者工具
2. 点击 Console（控制台）标签
3. 看有没有红色的错误信息
4. 常见错误：`XXX is not defined` 表示 JS 函数找不到，通常是因为容器缓存了旧文件，需要重启 zabbix-web 容器

### Q3：修改了代码但没生效

PHP 有 OPcache 缓存机制。修改代码后需要重启 PHP 进程：
```bash
docker restart zabbix-web
```

### Q4：导入 Excel 失败

1. 确保文件是 .xlsx 格式（不是 .xls 老格式）
2. 确保文件只有一个工作表
3. 确保第一行是表头
4. 如果字段名不匹配，先点击"从 CSV 表头创建字段"

### Q5：数据显示乱码

确保 CSV/Excel 文件是 UTF-8 编码。用记事本打开 CSV，另存为时选择 UTF-8。

### Q6：数据库表没有被创建

访问一次 `zabbix.php?action=ledger.view`，表会自动创建。如果没创建：
1. 检查 Zabbix 的 `conf/zabbix.conf.php` 里数据库密码是否正确
2. 检查 PostgreSQL 是否在运行

---

## 附录：关键代码速查表

| 功能 | 文件 | 关键方法 |
|------|------|----------|
| 显示设备列表 | LedgerView.php | `doAction()` |
| 保存设备 | LedgerSave.php | `doAction()` |
| 删除设备 | LedgerDelete.php | `doAction()` |
| 批量删除设备 | LedgerBatchDelete.php | `doAction()` |
| 批量导入 | LedgerImport.php | `doAction()` |
| 导出 CSV | LedgerExport.php | `doAction()` |
| 下载模板 | LedgerTemplate.php | `doAction()` |
| 编辑字段 | LedgerFieldSave.php | `doAction()` |
| 批量创建字段 | LedgerFieldBatch.php | `doAction()` |
| 数据库查询 | LedgerDb.php | `getDevices()`, `saveDevice()`, `getFields()` |
| Excel 解析 | XlsxReader.php | `read()`, `parseZip()` |
| 中文翻译 | LanguageManager.php | `t('key')` |
| 页面渲染 | ledger.view.php | DeviceManager, FieldManager, ImportManager |
