# Zabbix 7.0.x UI 代码阅读指南

## 总览

Zabbix 7.0 前端是一个 **PHP 8.0+** MVC 框架，前端入口为 `/ui/` 目录。架构分为三层：**框架核心** → **内置应用** → **第三方模块**。

```
ui/
├── index.php / zabbix.php       # HTTP 入口点
├── include/                     # 框架核心 + 全局函数库
│   ├── config.inc.php           # 引导文件（初始化 APP）
│   ├── classes/core/            # APP/ZBase 框架主体
│   ├── classes/mvc/             # 路由、控制器、视图基类
│   ├── classes/routing/         # URL 路由规则表
│   ├── classes/db/              # 数据库抽象层
│   ├── classes/api/             # API 客户端封装
│   ├── classes/html/            # HTML 组件（CForm, CTable, CDiv...）
│   ├── classes/helpers/         # 认证、会话、菜单等辅助类
│   ├── classes/graph/           # 图表引擎
│   ├── includes/*.inc.php       # 函数库
│   └── views/                   # 通用视图模板（header/footer/error）
├── app/
│   ├── controllers/             # 230+ 内置控制器
│   ├── views/                   # 内置视图
│   └── partials/                # 可复用局部视图
├── modules/                     # 第三方模块（你的代码在这里）
│   ├── zabbix_ledger/           # 示例模块
│   ├── zabbix_cmdb/
│   └── ...
├── js/                          # JavaScript
├── locale/                      # 国际化翻译
├── widgets/                     # 仪表盘小部件
└── vendor/                      # Composer 依赖
```

---

## 推荐阅读顺序

### 第 1 步：入口点（了解请求如何进来）

| 文件 | 用途 |
|------|------|
| `index.php` | 登录页面。验证 CSRF、处理表单登录、HTTP 认证跳转、SAML 跳转 |
| `zabbix.php` | 主应用入口。一行代码：`require include/config.inc.php` |
| `include/config.inc.php` | 引导文件。核心逻辑只有 `APP::getInstance()->run(APP::EXEC_MODE_DEFAULT)` |

**要点**：所有请求最终都通过 `APP::getInstance()->run()` 执行。

---

### 第 2 步：框架核心（理解 APP 启动流程）

| 优先级 | 文件 | 用途 |
|--------|------|------|
| ⭐ | `include/classes/core/APP.php` | APP 类，继承 ZBase，本身为空——框架扩展点 |
| ⭐⭐ | `include/classes/core/ZBase.php` | **核心启动类**。`run()` 方法执行整个请求生命周期 |
| ⭐ | `include/classes/core/CAutoloader.php` | PSR 风格自动加载器 |
| | `include/classes/core/CComponentRegistry.php` | 服务容器，管理 menu、auth 等共享组件 |
| | `include/classes/core/CModuleManager.php` | **模块管理器**。加载 `modules/` 下所有第三方模块 |

**ZBase::run() 的执行顺序**（核心流程）：

```
1. init()              → 初始化配置、数据库连接、会话、认证
2. loadModules()       → CModuleManager 扫描 modules/*/manifest.json
3. runModules()        → 调用每个 Module::init() 注册菜单
4. processRequest()    → 路由匹配 → 实例化 CController → 执行 doAction()
5. router.match()      → 根据 URL action 参数匹配控制器
6. controller.init()   → CSRF 校验
7. controller.checkInput() → 参数验证
8. controller.checkPermissions() → 权限检查
9. controller.doAction() → 业务逻辑 → setResponse()
10. processResponse()  → 渲染视图，输出 HTML/JSON
```

---

### 第 3 步：路由系统（理解 URL 如何映射到代码）

| 文件 | 用途 |
|------|------|
| `include/classes/mvc/CRouter.php` | 路由匹配器，将 `?action=xxx` 映射到控制器类 |
| `include/classes/routing/CUrlFactory.php` | 为每个 action 生成 URL 规则 |
| `include/classes/core/CHttpRequest.php` | HTTP 请求封装，获取参数 |

**路由规则**：
- URL `zabbix.php?action=ledger.view` → 在 `manifest.json` 的 `actions` 中查找
- `actions.ledger.view.class` → `Modules\ZabbixLedger\Actions\LedgerView`
- `actions.ledger.view.view` → `modules/zabbix_ledger/views/ledger.view.php`

---

### 第 4 步：MVC 基类（理解控制器和视图机制）

| 文件 | 用途 |
|------|------|
| `include/classes/mvc/CController.php` | 控制器基类。定义 5 步生命周期 |
| `include/classes/mvc/CControllerResponse.php` | 响应基类 |
| `include/classes/mvc/CControllerResponseData.php` | 数据响应（渲染视图） |
| `include/classes/mvc/CControllerResponseRedirect.php` | 重定向响应 |
| `include/classes/mvc/CView.php` | 视图渲染器，包含布局和模板 |

---

### 第 5 步：模块系统（理解第三方模块如何工作）

一个标准模块的目录结构：

```
modules/<module_name>/
├── manifest.json          # 模块声明文件（第 1 个读）
├── Module.php             # 模块入口类 （第 2 个读）
├── actions/               # 控制器类      （第 3 个读）
│   └── XxxAction.php
├── views/                 # 视图模板      （第 4 个读）
│   └── xxx.view.php
└── lib/                   # 工具类/业务逻辑（第 5 个读）
    └── XxxHelper.php
```

**对应文件阅读顺序**（以 `zabbix_ledger` 为例）：

| 顺序 | 文件 | 关键内容 |
|------|------|----------|
| 1 | `manifest.json` | `id`、`namespace`、`actions` 映射表 |
| 2 | `Module.php` | `Module::init()` — 注册菜单项，调用 `APP::Component()->get('menu.main')` |
| 3 | `actions/LedgerView.php` | 控制器。继承 `CController`，实现 `checkInput()` + `checkPermissions()` + `doAction()` |
| 4 | `views/ledger.view.php` | 视图模板。接收 `$data` 数组，使用 `CTag`/`CTable`/`CForm` 等组件渲染 HTML |
| 5 | `lib/LedgerDb.php` | 数据访问层。独立 PDO 连接（或复用 Zabbix 全局 `$DB`），使用 PostgreSQL EAV 模式 |

**所有 7 个模块清单**：`zabbix_cmdb`、`zabbix_graphtrees`、`zabbix_jumpserver`、`zabbix_ledger`、`zabbix_rack`、`zabbix_reports`、`zabbix_snmp`

---

### 第 6 步：HTML 组件库

| 文件 | 用途 |
|------|------|
| `include/classes/html/` | 所有 UI 组件的类定义 |
| 常用类 | `CDiv`、`CTag`、`CTable`、`CForm`、`CInput`、`CButton`、`CLink`、`CSelect`、`CComboBox`、`CJsScript` |

这些是视图模板的构建块，所有视图都由这些组件拼接而成。

---

### 第 7 步：数据库层

| 文件 | 用途 |
|------|------|
| `include/db.inc.php` | 全局数据库函数 |
| `include/classes/db/DB.php` | 数据库连接管理（可能存储在 vault 中） |
| `include/classes/db/DbBackend.php` | 查询构建器 |

模块可以复用 Zabbix 全局 `$DB` 配置（在 `conf/zabbix.conf.php` 中定义），也可以建立自己独立的 PDO 连接。

---

### 第 8 步：API 层

| 文件 | 用途 |
|------|------|
| `include/classes/api/` | Zabbix API 客户端 |
| `include/classes/api/services/` | 各类 API 服务封装（CHost, CTrigger, CItem 等） |

---

### 第 9 步：辅助系统

| 文件 | 用途 |
|------|------|
| `include/classes/helpers/CMenuHelper.php` | 左侧导航菜单 |
| `include/classes/user/CWebUser.php` | 用户会话、登录状态 |
| `include/classes/helpers/CSessionHelper.php` | Session 管理 |
| `include/perm.inc.php` | 权限常量（USER_TYPE_SUPER_ADMIN 等） |
| `include/defines.inc.php` | 全局常量 |

---

## 快速导航技巧

### 按 URL 追踪请求

```
zabbix.php?action=ledger.view
                  │
                  ▼
manifest.json → actions.ledger.view { class: "LedgerView", view: "ledger.view" }
                  │
        ┌─────────┴─────────┐
        ▼                   ▼
actions/LedgerView.php   views/ledger.view.php
(CController 子类)       (接收 $data 的 PHP 模板)
```

### 找特定功能的代码

| 我想找... | 去哪里 |
|-----------|--------|
| 路由如何匹配 | `include/classes/mvc/CRouter.php` |
| 菜单如何注册 | `modules/*/Module.php` 中的 `findOrAdd('Inventory')` |
| 模块如何加载 | `include/classes/core/CModuleManager.php` |
| 某个页面渲染了什么 | `app/controllers/CController*.php` → `app/views/` |
| 某个 API 调用 | `include/classes/api/services/C*.php` |
| 权限检查常量 | `include/perm.inc.php` |
| HTML 组件怎么用 | `include/classes/html/` |

### 模块开发记忆

- **manifest.json** 是模块的声明，框架通过它发现 action 映射和命名空间
- **Module.php** 只做一件事：在 `init()` 中注册菜单，其余逻辑放到 actions
- **actions/** 放控制器，每个 action 一个类，必须继承 `CController`
- **views/** 放视图 PHP 文件，接收 `$data` 数组
- **lib/** 放内部工具类，不属于框架接口
- 访问 Zabbix 数据库可通过全局 `$DB` 或独立 PDO 连接
