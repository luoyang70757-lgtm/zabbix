# Zabbix JumpServer 模块 — 开发说明文档

> 写给零 PHP 基础的新手：本文解释 JumpServer 模块的工作原理、每个文件的作用、以及如何修改它。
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

JumpServer 模块是 Zabbix 和 JumpServer（堡垒机）之间的**双向同步桥梁**。

**核心功能：**
- **推送主机组** — 将 Zabbix 主机组同步为 JumpServer 的资产节点
- **推送主机** — 将 Zabbix 主机推送到 JumpServer 作为资产，自动识别 Linux/Windows
- **反向同步** — 从 JumpServer 拉取资产 ID，回写到 Zabbix 主机标签
- **告警看板** — 显示每台主机的活跃问题数（按严重级别分色）
- **一键连接** — 已推送的主机可直接打开 JumpServer Web 终端（Luna）

---

## 2. 你需要知道的几个概念

### 2.1 JumpServer API 认证

JumpServer 使用 **HTTP Signature（hmac-sha256）** 认证。每次 API 请求需要：
1. 生成 `Date` 头（GMT 时间）
2. 构造签名串：`(request-target) + accept + date`
3. 用 AccessKey Secret 对签名串做 HMAC-SHA256 签名
4. 放入 `Authorization: Signature keyId=...,signature=...` 头

### 2.2 主机标签（Host Tag）

模块不创建自己的数据表，而是用 Zabbix 原生的 **host tag** 来存储 JumpServer 资产 ID：
- Tag 名：`jumpserver_asset_id`
- Tag 值：JumpServer 的 asset UUID

这样不需要修改数据库结构，直接用 `API::Host()->update()` 读写。

### 2.3 三种推送模式

- `all_groups` — 将所有 Zabbix 主机组推为 JumpServer 节点
- `all_hosts` — 将所有 Zabbix 主机推为 JumpServer 资产
- `selected` — 仅推送指定的主机 ID 列表

---

## 3. 文件结构一览

```
zabbix_jumpserver/
├── manifest.json              # 模块注册声明
├── Module.php                 # 菜单注册（"Inventory → JumpServer"）
├── README.md / README_en.md
├── data/config.json           # JumpServer 连接配置（URL, AccessKey 等）
├── images/                    # 截图
│
├── actions/                   # 控制器（3 个）
│   ├── Jumpserver.php        # 主页面控制器
│   ├── JumpserverPush.php    # 推送控制器（JSON）
│   └── JumpserverFetchIds.php # 反向同步控制器（JSON）
│
├── views/
│   └── jumpserver.php        # 唯一视图（~930 行 HTML + CSS + JS）
│
└── lib/
    ├── ConfigManager.php      # 读取/验证 data/config.json
    ├── JumpserverClient.php   # JumpServer REST API 客户端（HTTP Signature 认证）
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
 ├─ Jumpserver       (jumpserver)        主页面
 ├─ JumpserverPush   (jumpserver.push)   推送（POST → JSON）
 └─ JumpserverFetchIds (jumpserver.fetchids) 反向同步（GET → JSON）
```

---

## 4. 请求是怎么处理的

### 4.1 主页面加载

```
1. 用户访问 zabbix.php?action=jumpserver
2. Jumpserver::doAction() 执行：
   a. 加载主机组
   b. 加载主机（可按组/搜索/严重级别过滤）
   c. getHostProblems() → 聚合每台主机的活跃问题
   d. 读取 jumpServer_asset_id tag → 判断是否已推送
   e. 传给视图渲染
```

### 4.2 推送流程

```
1. 用户点击 "Push all hosts"
2. JS POST: zabbix.php?action=jumpserver.push&mode=all_hosts
3. JumpserverPush::doAction() 执行：
   a. 预加载 JumpServer 缓存（nodes, platforms, assets）
   b. 对每个 Zabbix 主机：
      - 读取主 IP
      - 通过 "Operating system" item 判断平台
      - 确保 JumpServer 节点存在
      - 如果已存在：PATCH 更新
      - 如果不存在：POST 创建（带账户模板）
      - 将 JumpServer asset ID 写回 Zabbix host tag
   c. 返回 JSON: {ok, message, summary}
```

### 4.3 反向同步

```
1. 用户点击 "Fetch JumpServer asset IDs"
2. JS GET: zabbix.php?action=jumpserver.fetchids
3. JumpserverFetchIds::doAction() 执行：
   a. 从 JumpServer 获取所有资产
   b. 按 IP 建立映射表
   c. 遍历 Zabbix 主机，匹配 IP
   d. 将匹配到的 asset ID 写回 host tag
```

---

## 5. CController 生命周期

| 步骤 | Jumpserver | JumpserverPush | JumpserverFetchIds |
|------|-----------|----------------|-------------------|
| `init()` | `disableCsrfValidation()` | `disableCsrfValidation()` | `disableCsrfValidation()` |
| `checkInput()` | 验证 `groupid`, `hostid`, `severity`, `search` | 验证 `mode`, `hostids` | - |
| `checkPermissions()` | `>= USER` | `>= ADMIN` | `>= ADMIN` |
| `doAction()` | 查询主机+问题 | 推送逻辑 | 反向同步逻辑 |
| 响应 | `CControllerResponseData` | JSON | JSON |

> 推送和反向同步需要管理员权限（`USER_TYPE_ZABBIX_ADMIN`），查看页面只需要普通用户权限。

---

## 6. 数据库设计

**这个模块没有任何自己的数据库表。** 数据存储方式：

| 数据 | 存储位置 | 读写方式 |
|------|---------|---------|
| JumpServer 连接配置 | `data/config.json` | `ConfigManager::load()` / 手动编辑 |
| 资产关联 | Zabbix host tag `jumpserver_asset_id` | `API::Host()->get()` / `API::Host()->update()` |
| 主机/主机组 | Zabbix 标准表 | `API::Host()->get()` / `API::HostGroup()->get()` |
| 告警数据 | Zabbix triggers/events 表 | `API::Trigger()->get()` / `API::Problem()->get()` |

---

## 7. 核心类详解

### 7.1 ConfigManager（lib/ConfigManager.php）

读取和验证 `data/config.json`。

```json
{
    "jumpserver_url": "https://jumpserver.example.com",
    "access_key_id": "...",
    "access_key_secret": "...",
    "org_id": "00000000-0000-0000-0000-000000000002",
    "connect_url_template": "{base_url}/luna/?asset_id={asset_id}",
    "account_template_id": "...",
    "ssl_verify": false
}
```

关键方法：
- `isConfigured()` — 检查三个必填项是否都已填写
- `buildConnectUrl($assetId)` — 生成 JumpServer Web 终端链接

### 7.2 JumpserverClient（lib/JumpserverClient.php）

完整的 JumpServer REST API 客户端。

**核心方法 `request($method, $path, $body)`**：
1. 生成 GMT Date 头
2. 构建签名串 `(request-target): post /api/v1/assets/hosts/\naccept: application/json\ndate: ...`
3. `hash_hmac('sha256', 签名串, secret)` → Base64
4. 发送带 `Authorization: Signature ...` 头的请求
5. 优先使用 cURL，回退到 PHP stream context

**API 端点映射**：

| 方法 | JumpServer API | 用途 |
|------|---------------|------|
| `getNodes()` | `GET /api/v1/assets/nodes/` | 获取节点列表 |
| `createNode($name)` | `POST /api/v1/assets/nodes/` | 创建节点 |
| `getPlatforms()` | `GET /api/v1/assets/platforms/` | 获取平台列表 |
| `getHosts()` | `GET /api/v1/assets/hosts/` | 获取所有资产 |
| `createHost($data)` | `POST /api/v1/assets/hosts/` | 创建资产 |
| `updateHost($id, $data)` | `PATCH /api/v1/assets/hosts/{id}/` | 更新资产 |

---

## 8. 前端是怎么工作的

### 视图结构（views/jumpserver.php）

```
┌─ 配置检查（未配置时显示黄色警告）─────────────┐
├─ 工具栏 ────────────────────────────────────┤
│  主机组 ▼ | 主机 ▼ | 严重级别 ▼ | 搜索框     │
│  [Push All Groups] [Push All Hosts] [Fetch IDs] │
├─ 统计卡片 ──────────────────────────────────┤
│  Total Hosts | Host Groups | Pushed Hosts    │
├─ 主机表格 ──────────────────────────────────┤
│  # | 主机名 | IP | 主机组 | 告警状态 | JS状态 | 操作 │
│  ───────────────────────────────────────────│
│  ▶ | host1 | 10.0.0.1 | [Web] | 🟡High 2 | Pushed | Connect │
│  ▶ | host2 | 10.0.0.2 | [DB]  | 🟢OK      | [Push] | -       │
├─ 展开行（隐藏） ────────────────────────────┤
│  活跃问题详情：🔴 Disaster: mysql down        │
└────────────────────────────────────────────┘
```

### JavaScript 核心逻辑

- **按钮事件**：所有按钮点击触发 `fetch()` 调用后端 API
- **推送确认**：推送前弹出确认对话框，显示将要推送的数量
- **展开/折叠**：点击 ▶ 图标展开该主机的活跃问题详情
- **单主机推送**：点击已推送的绿色徽章可 re-push

---

## 9. 如何修改这个模块

### 增加新的 JumpServer API 端点

**步骤 1**：在 `JumpserverClient.php` 添加方法：
```php
public function getAssetDetails($assetId) {
    return $this->request('GET', "/api/v1/assets/hosts/{$assetId}/");
}
```

**步骤 2**：在对应的 controller 中调用。

### 修改账户模板逻辑

在 `JumpserverPush.php` 的 `pushHosts()` 中，创建资产时自动关联的账户模板 ID 是从 `config.json` 读取的。只有新建资产时才关联，更新时不覆盖。

### 添加新的过滤条件

在 `Jumpserver.php` 的 `checkInput()` 中添加参数，在 `doAction()` 的过滤逻辑中添加条件，在视图的工具栏中添加控件。

---

## 10. 常见问题排查

### Q1：推送失败，提示认证错误

1. 检查 `data/config.json` 中的 `access_key_id` 和 `access_key_secret` 是否正确
2. 确认 JumpServer 开启了 HTTP Signature 认证
3. 检查服务器时间是否同步（签名依赖 Date 头）

### Q2：主机推送后看不到"Connect"按钮

确认 JumpServer 的资产确实创建成功，并且 `jumpserver_asset_id` tag 已写入 Zabbix 主机。在 Zabbix 主机配置页面检查标签。

### Q3：反向同步没有匹配到主机

反向同步通过 IP 地址匹配。确认：
1. Zabbix 主机接口 IP 与 JumpServer 资产 IP 一致
2. JumpServer 资产有 address 字段

### Q4：模块不联网时页面白屏

如果 `config.json` 的 URL 不可达，页面仍会加载（显示过滤栏+表格），但推送按钮会失败。检查 `is_configured` 标志。

---

## 附录：关键代码速查

| 功能 | 文件 | 关键方法 |
|------|------|----------|
| HTTP 签名认证 | JumpserverClient.php | `request()` |
| 推送主机 | JumpserverPush.php | `pushHosts()`, `pushGroups()` |
| 反向同步 | JumpserverFetchIds.php | `doAction()` |
| 告警聚合 | Jumpserver.php | `getHostProblems()` |
| 配置读取 | ConfigManager.php | `load()`, `isConfigured()` |
| 连接 URL | ConfigManager.php | `buildConnectUrl()` |
| 前端推送 | jumpserver.php | JS `pushGroups()`, `pushHosts()` |
