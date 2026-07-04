# Zabbix JumpServer 模块

[English](README_en.md)

将 Zabbix 中的主机和主机分组同步（推送）到 JumpServer 堡垒机，并支持从 Zabbix 页面一键跳转到 JumpServer 连接对应主机。

## ✨ 版本兼容性

本模块兼容 Zabbix 6.0 / 7.0+ / 8.0+ 版本。

- ✅ Zabbix 6.0.x
- ✅ Zabbix 7.0.x
- ✅ Zabbix 7.4.x
- ✅ Zabbix 8.0.x

**兼容性说明**：模块内置智能版本检测机制，自动适配不同版本的 Zabbix API 和类库，无需手动配置。

## 说明

将 Zabbix 主机和主机组推送到 JumpServer 堡垒机，从 Zabbix 一键连接资产。位于 **Inventory → JumpServer** 菜单下。

推送主机时自动完成：
- 在 JumpServer 中按 Zabbix 主机分组创建对应节点（不存在则自动创建）
- 通过 Zabbix "Operating system" 监控项检测主机平台（Linux / Windows）
- 创建或更新 JumpServer 资产，将资产 ID 写回 Zabbix 主机标签（`jumpserver_asset_id`）

## 项目结构

```
zabbix_jumpserver/
├── Module.php                     # 模块入口——在 Inventory 下注册菜单
├── manifest.json                  # 模块元数据与动作路由（3 个动作）
├── data/
│   └── config.json                # JumpServer 连接凭据
├── actions/
│   ├── Jumpserver.php             # 主页面——主机列表、筛选、告警展示
│   ├── JumpserverPush.php         # 推送主机/分组并回写资产 ID
│   └── JumpserverFetchIds.php     # 从 JumpServer 拉取资产，按 IP 匹配
├── lib/
│   ├── JumpserverClient.php       # JumpServer API 客户端（HTTP Signature 认证）
│   ├── ConfigManager.php          # 读取 data/config.json 凭据
│   ├── LanguageManager.php        # 国际化——简体中文和英文
│   ├── ViewRenderer.php           # 视图兼容层（Zabbix 6.0 / 7.0）
│   └── ZabbixVersion.php          # 版本检测与抽象层
├── views/
│   └── jumpserver.php             # 主视图——带告警状态的主机表格
├── images/                        # 截图
└── README.md / README_en.md       # 文档
```

## 架构说明

```
┌─ 用户浏览器 ──────────────────────────────────────────────────┐
│                                                                │
│  jumpserver.php                                                 │
│    ├── 分组/主机下拉筛选                                        │
│    ├── 告警状态筛选（按严重度过滤）                               │
│    ├── IP/主机名搜索                                            │
│    ├── 主机表格：名称/IP/平台/告警状态/资产ID/连接按钮            │
│    └── 告警明细展开：点击查看该主机所有活跃告警                   │
│                                                                │
│  动作接口：                                                     │
│    POST jumpserver.push     → JumpserverPush                    │
│    POST jumpserver.fetchids → JumpserverFetchIds               │
│                                                                │
└─────────────────┬──────────────────────────────────────────────┘
                  │
                  ▼
┌─ JumpServer REST API ─────────────────────────────────────────┐
│  JumpserverClient.php（HTTP Signature，hmac-sha256）           │
│    ├── POST /api/v1/assets/hosts/         → 创建资产            │
│    ├── PUT  /api/v1/assets/hosts/{id}/    → 更新资产            │
│    ├── GET  /api/v1/assets/hosts/         → 列出资产            │
│    ├── GET  /api/v1/nodes/                → 列出节点            │
│    ├── POST /api/v1/nodes/                → 创建节点            │
│    └── GET  /api/v1/users/                → 认证验证            │
│                                                                │
│  ConfigManager.php → 读取 data/config.json                     │
└────────────────────────────────────────────────────────────────┘
│
▼
┌─ Zabbix API（本地） ──────────────────────────────────────────┐
│    ├── API.Host.get()              → 读取主机 + 标签            │
│    ├── API.Host.update()           → 写入 jumpserver_asset_id  │
│    ├── API.HostGroup.get()         → 读取主机组                 │
│    ├── API.Problem.get()           → 读取活跃告警               │
│    └── API.Trigger.get()           → 过滤已启用触发器            │
└────────────────────────────────────────────────────────────────┘
```

## 功能特性

| 功能 | 说明 |
|------|------|
| **分组/主机筛选** | 页面顶部提供主机分组和主机下拉框 |
| **告警状态筛选** | 按严重度（灾难/严重/一般/警告/信息/未分类/正常）过滤 |
| **IP/主机名搜索** | 支持快速搜索 |
| **推送所有主机组** | 一键将 Zabbix 主机组推送为 JumpServer 节点 |
| **推送所有主机** | 一键推送所有主机为 JumpServer 资产（自动归属节点、识别平台） |
| **获取资产 ID** | 从 JumpServer 拉取资产按 IP 匹配，写回 Zabbix 主机标签 |
| **单主机推送/重推** | 未推送主机可单独推送；已推送可悬停状态徽章重新推送 |
| **告警展示** | 表格按严重度分别显示数量；点击行首展开查看告警明细 |
| **一键连接** | 已推送主机显示"连接"按钮，跳转 JumpServer 连接页面 |
| **资产 ID 持久化** | 以 `jumpserver_asset_id` 标签形式保存在 Zabbix 主机上 |

## 配置

模块凭据保存在 `data/config.json` 中：

```json
{
    "jumpserver_url": "http://192.168.3.29",
    "access_key_id": "<AccessKeyID>",
    "access_key_secret": "<AccessKeySecret>",
    "org_id": "00000000-0000-0000-0000-000000000002",
    "connect_url_template": "{base_url}/luna/connect?asset={asset_id}",
    "account_template_id": "",
    "verify_ssl": false
}
```

| 字段 | 说明 |
|------|------|
| `jumpserver_url` | JumpServer 访问地址 |
| `access_key_id` | JumpServer 用户 AccessKey ID |
| `access_key_secret` | JumpServer 用户 AccessKey Secret |
| `org_id` | 组织 ID，默认 DEFAULT 组织 |
| `connect_url_template` | 连接地址模板，`{base_url}` 与 `{asset_id}` 会被替换 |
| `account_template_id` | 账号模板 ID，留空则不自动关联账号 |
| `verify_ssl` | 是否校验 HTTPS 证书 |

### 获取 AccessKey

登录 JumpServer → 用户界面 → 个人信息 → API Key，创建后获得 ID 和 Secret。模块使用 HTTP Signature（hmac-sha256）认证。

### 自动关联登录账号

配置 `account_template_id` 后，模块在**创建** JumpServer 资产时通过账号模板自动关联登录账号：

1. 在 JumpServer 中预先创建账号模板（账号管理 → 账号模板）。
2. 复制模板 ID 填入 `data/config.json` 的 `account_template_id`。
3. 推送主机时，新建资产请求的 `accounts` 字段内嵌该模板，JumpServer 自动填充凭据。

> 仅创建时关联，更新已有资产时不携带 `accounts` 字段。

### 反向同步资产 ID

点击"获取 JumpServer 资产 ID"按钮：
1. 从 JumpServer 拉取全部主机资产。
2. 按资产 IP 与 Zabbix 主机主接口 IP 匹配。
3. 将匹配到的资产 ID 写入对应 Zabbix 主机的 `jumpserver_asset_id` 标签。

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
sed -i 's/"manifest_version": 2.0/"manifest_version": 1.0/' zabbix_jumpserver/manifest.json
```

### 配置凭据

编辑 `zabbix_jumpserver/data/config.json`，填写 JumpServer 地址与 AccessKey。

### 启用模块

1. **Administration → General → Modules** → **Scan directory**。
2. 找到 "Zabbix JumpServer" 模块，启用。
3. 菜单显示于 **Inventory → JumpServer**。

## 权限说明

- **查看页面**：Zabbix 普通用户
- **执行推送/获取资产 ID**：Zabbix 管理员（Admin）权限

## 注意事项

- 依赖网络：Zabbix Web 服务器需能访问 JumpServer。
- 平台识别依赖 Zabbix "Operating system" 监控项，缺失时默认按 Linux 处理。
- 推送主机后会写入 `jumpserver_asset_id` 标签，已有其它标签保留。
- `data/config.json` 含敏感凭据，请妥善控制文件权限。

## License

本项目遵循 Zabbix 的许可证。
