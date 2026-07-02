# Zabbix PHP 插件（前端模块）开发分析

> 分析日期：2026-06-27  
> 项目：`/Users/major/Desktop/zabbix7028`（Zabbix 7.0.28 源码）

---

## 1. 项目概况

这是一个 **Zabbix 7.0.28 源码工程**，前端入口在 `ui/` 目录下，核心代码位于 `ui/include/`、`ui/app/` 和 `ui/modules/`。

当前已开发的 **7 个 PHP 前端模块**（插件）位于 `ui/modules/`：

| 模块目录 | 菜单路径 | 功能 |
|----------|----------|------|
| `zabbix_cmdb` | Inventory → CMDB | 主机资产配置总览、搜索、分组统计 |
| `zabbix_graphtrees` | Monitoring → Graph Trees | 树形资源导航 + SVG 实时图表 |
| `zabbix_jumpserver` | 资产记录 → JumpServer | Zabbix 主机同步到 JumpServer 堡垒机 |
| `zabbix_rack` | Inventory → Rack Module | 机房/机柜可视化、U 位分配 |
| `zabbix_reports` | Reports → Zabbix Reports | 日报/周报/月报、PDF 导出、邮件推送 |
| `zabbix_snmp` | Data collection → SNMP Assistant | MIB 浏览、SNMP Walk、一键创建监控项/模板 |
| `zabbix_ledger` | Inventory → Device Ledger | 自定义字段设备台账、CSV 导入导出 |

> 另有一个本仓库外的 `zabbix_discovery-neighbors` 模块被直接嵌入，用于上下文菜单扩展。

---

## 2. Zabbix PHP 插件的本质

Zabbix 前端的扩展点叫做 **Module（模块）**，不是传统意义上的 "插件" 或 "Add-on"。一个模块就是 `ui/modules/<module_name>/` 下的一个目录，至少包含：

- `manifest.json`：模块声明（ID、命名空间、路由映射）
- `Module.php`：模块入口，用于注册菜单、初始化逻辑
- `actions/`：控制器（继承 `CController`）
- `views/`：视图模板（接收 `$this->data`）
- `lib/`：业务/工具类（可选但推荐）

模块一旦被扫描并启用，就可以通过 `zabbix.php?action=<action>` 访问。

---

## 3. 请求生命周期（从 URL 到代码）

```
1. 用户访问 zabbix.php?action=ledger.view
2. ZBase::run() 初始化
3. CModuleManager 扫描 ui/modules/*/manifest.json
4. 调用每个 Module::init() 注册菜单
5. CRouter 根据 action 参数找到 manifest.json 中的 actions 配置
6. 实例化 actions/ 中对应的控制器类
7. 控制器执行：init → checkInput → checkPermissions → doAction
8. doAction 中 setResponse(new CControllerResponseData([...]))
9. 渲染对应 views/ 下的 PHP 模板
```

---

## 4. 最小开发骨架（manifest.json）

```json
{
    "manifest_version": 2.0,
    "id": "your-module-id",
    "name": "Your Module",
    "version": "1.0.0",
    "namespace": "YourNamespace",
    "author": "Major",
    "description": "...",
    "actions": {
        "your.action": {
            "class": "YourController",
            "view": "your.view"
        }
    }
}
```

- `manifest_version`: 2.0 对应 Zabbix 7.0+；6.0 需要降级为 1.0。
- `namespace`: 用于自动加载。控制器类名 `class` 会自动前加上该 namespace，例如 `Modules\YourNamespace\Actions\YourController`。
- `action`: 通过 URL 访问的 key，推荐用 `模块名.动作` 形式，如 `cmdb.groups`。

---

## 5. 跨版本兼容（Zabbix 6/7）

所有现有模块都使用了一套兼容层：

```php
if (class_exists('Zabbix\Core\CModule')) {
    class ModuleBase extends \Zabbix\Core\CModule {}
} elseif (class_exists('Core\CModule')) {
    class ModuleBase extends \Core\CModule {}
} else {
    class ModuleBase { public function init(): void {} }
}

class Module extends ModuleBase {
    public function init(): void {
        // 注册菜单
    }
}
```

同时要注意：
- Zabbix 7 使用 `disableCsrfValidation()` 关闭 CSRF 校验
- Zabbix 6 使用 `disableSIDvalidation()` 关闭 CSRF 校验

---

## 6. 控制器（Controller）标准写法

```php
namespace Modules\YourNamespace\Actions;

use CController, CControllerResponseData, API;

class YourController extends CController {

    public function init(): void {
        if (method_exists($this, 'disableCsrfValidation')) {
            $this->disableCsrfValidation();
        } elseif (method_exists($this, 'disableSIDvalidation')) {
            $this->disableSIDvalidation();
        }
    }

    protected function checkInput(): bool {
        return $this->validateInput([
            'id' => 'int32',
        ]);
    }

    protected function checkPermissions(): bool {
        return $this->getUserType() >= USER_TYPE_ZABBIX_USER;
    }

    protected function doAction(): void {
        $data = [...]; // 通过 API::Host()->get() 等获取数据

        $response = new CControllerResponseData($data);
        $response->setTitle('Page Title');
        $this->setResponse($response);
    }
}
```

---

## 7. 数据获取方式

**优先使用 Zabbix 内部 API**，不要直接写 SQL：

```php
API::Host()->get([
    'output'    => ['hostid', 'host', 'name', 'status'],
    'groupids'  => [123],
]);

API::Item()->get([
    'hostids' => [1, 2, 3],
    'filter'  => ['key_' => 'system.cpu.util'],
]);

API::HostGroup()->get(['output' => ['groupid', 'name']]);
```

需要直接访问数据库时，可以复用 Zabbix 全局 `$DB` 配置。

---

## 8. 菜单注册

Zabbix 7 的菜单通过 `APP::Component()->get('menu.main')` 注册。示例（把菜单加到 Monitoring 下）：

```php
\APP::Component()->get('menu.main')
    ->findOrAdd(_('Monitoring'))
    ->getSubmenu()
    ->add((new CMenuItem('Hello Demo'))->setAction('hello.demo'));
```

已有模块中，`_('Inventory')` 会替换到中文菜单"资产记录"，`_('Monitoring')` 对应"监控"。

---

## 9. 示例模块：zabbix_demo_hello

已在 `ui/modules/zabbix_demo_hello/` 创建了一个最小可运行模块，包含：

```
zabbix_demo_hello/
├── manifest.json              # 声明 action: hello.demo
├── Module.php                 # 在 Monitoring 下注册 "Hello Demo" 菜单
├── actions/
│   └── Hello.php              # 控制器：读取主机组和主机
├── views/
│   └── hello.php              # 视图：渲染表单 + 主机表格
└── lib/
    ├── ZabbixVersion.php      # 版本检测工具
    ├── LanguageManager.php    # 中/英文翻译
    └── ViewRenderer.php       # 视图渲染辅助
```

访问地址：

```
http://127.0.0.1:8080/zabbix.php?action=hello.demo
```

安装方式：
1. 进入 Zabbix Web → Administration → General → Modules
2. 点击 **Scan directory** 扫描目录
3. 找到 `Zabbix Demo Hello`，点击 **Enable**
4. 在左侧菜单 Monitoring → Hello Demo 中查看

---

## 10. 开发工作流

1. 在 `ui/modules/` 下创建目录，如 `zabbix_your_feature/`。
2. 编写 `manifest.json` 和 `Module.php`。
3. 编写 `actions/YourAction.php` 控制器，用 `CControllerResponseData` 返回数据。
4. 编写 `views/your.view.php` 渲染 HTML。
5. 在 Zabbix 后台模块管理页面扫描并启用模块。
6. 调试：修改代码后重启 Web 容器（或清 OPcache），查看 `error_log`。

---

## 11. 调试与常见问题

| 问题 | 排查方法 |
|------|----------|
| 修改代码不生效 | PHP OPcache 缓存，重启 Web 服务或刷新 PHP-FPM |
| 模块扫描不到 | 检查 `manifest.json` 语法；确认 `id` 唯一；确认目录权限 |
| 页面空白 | 查看 `error_log`；检查控制器 `doAction()` 是否抛异常 |
| 菜单没出现 | 检查 `Module::init()` 是否在 `APP::Component()->get('menu.main')` 注册成功 |
| 权限不足 | 确认 `checkPermissions()` 返回正确的用户类型 |
| AJAX 请求失败 | 无 view 的 action 需要设置 `layout` 或使用 `CControllerResponseJson` |

---

## 12. 推荐的开发模式

- 每个模块独立目录，业务逻辑封装在 `lib/` 中。
- 使用 `LanguageManager` 做中英双语。
- 使用 `ZabbixVersion` 做版本兼容判断。
- 使用 `ViewRenderer` 统一渲染入口。
- 数据优先走 `API::Xxx()->get()`，避免直接 SQL。
- 模块名使用 `zabbix_xxx` 前缀，action 使用 `xxx.yyy` 命名空间风格。

---

## 13. 后续可开发的方向

基于现有项目，你可以继续开发：

1. **网络拓扑/链路可视化模块**（类似 discovery-neighbors 的扩展）
2. **自定义仪表盘小部件（Widget）**（放在 `ui/widgets/`）
3. **告警降噪/抑制策略模块**
4. **自定义 SLA 报表模块**
5. **与第三方系统（钉钉/企业微信/飞书）集成的通知模块**
6. **自动化运维动作模块**（调用 Zabbix API 执行脚本、重启服务等）

---

## 14. 关键文件索引

| 文件/目录 | 用途 |
|-----------|------|
| `ui/zabbix.php` | 前端主入口 |
| `ui/include/config.inc.php` | 引导文件，初始化 APP |
| `ui/include/classes/core/ZBase.php` | 核心启动类 |
| `ui/include/classes/core/CModuleManager.php` | 模块扫描与管理 |
| `ui/include/classes/core/CModule.php` | 模块基类 |
| `ui/include/classes/mvc/CRouter.php` | 路由匹配器 |
| `ui/include/classes/mvc/CController.php` | 控制器基类 |
| `ui/include/classes/html/` | HTML 组件库（CTable、CForm、CDiv 等）|
| `ui/modules/` | 你的模块目录 |
| `ui/modules/zabbix_demo_hello/` | 本示例模块 |
| `SKILLS.md` | 已安装 Zabbix 模块清单与快捷入口 |
| `ui/CODE_READING_GUIDE.md` | Zabbix 前端架构与代码阅读指南 |
| `ui/modules/说明文档.md` | 7 个模块的功能说明与索引 |

---

> 总结：Zabbix 的 PHP 插件开发就是 **在 `ui/modules/` 下按照 `manifest.json + Module.php + actions + views + lib` 的 MVC 结构编写模块**。你可以直接复制并修改 `zabbix_demo_hello` 作为新插件的起点。
