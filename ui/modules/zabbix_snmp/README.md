# Zabbix SNMP 模块

[English](README_en.md)

SNMP 辅助助手——浏览 MIB 文件、执行 SNMP Walk、解析 OID，并一键创建监控项或批量生成 SNMP 模板。

## ✨ 版本兼容性

本模块兼容 Zabbix 6.0 / 7.0+ / 8.0+ 版本。

- ✅ Zabbix 6.0.x
- ✅ Zabbix 7.0.x
- ✅ Zabbix 7.4.x
- ✅ Zabbix 8.0.x

**兼容性说明**：模块内置智能版本检测机制，自动适配不同版本的 Zabbix API 和类库，无需手动配置。

## 菜单

| 菜单项 | 动作标识 | 说明 |
|--------|----------|------|
| **Data collection → SNMP Assistant → Zabbix Mibs** | `snmp` | 浏览 MIB 文件，查看 OID 定义 |
| **Data collection → SNMP Assistant → Zabbix Walk** | `snmp.walk` | 对主机执行 SNMP Walk，创建监控项或模板 |

## 功能特性

### MIB 浏览（Zabbix Mibs）

| 功能 | 说明 |
|------|------|
| 自动扫描 MIB 目录 | 自动识别 Linux/Unix/Windows 常见 SNMP MIB 目录，优先读取 `MIBDIRS` 环境变量 |
| 目录与文件下拉选择 | 通过下拉框选择目录和 MIB 文件 |
| 对象表格展示 | 解析 MIB 对象，展示 OID、解析 OID、语法/权限/状态、描述 |
| 查看源码 | 一键查看 MIB 文件原始内容 |
| 全屏查看 | 对象列表支持全屏对话框 |
| 复制与测试 | 复制 `snmpget` 命令，对选中主机执行测试 |

### SNMP Walk（Zabbix Walk）

| 功能 | 说明 |
|------|------|
| 主机分组 + 主机选择 | 自动读取主机的 SNMP 接口和连接参数（v1/v2c/v3，支持宏解析） |
| 结果表格化 | 展示序号、OID、解析 OID、MIB 文件、模块、数据类型、值 |
| 查看原数据 | 弹窗查看原始 snmpwalk 输出 |
| 复制命令 / 复制 OID | 一键复制 `snmpget` 命令或数字 OID |
| 客户端分页 | 大数据量结果分页渲染（50/100/200 条每页） |
| 创建监控项 | 选中单条结果，一键在主机上创建 SNMP 监控项（自动映射数据类型，key 去重） |
| 批量创建模板 | 勾选多条结果，填写模板名称和模板群组，一键创建 SNMP 模板并批量添加监控项 |

## 项目结构

```
zabbix_snmp/
├── Module.php                     # 模块入口——在 Data collection 下注册菜单
├── manifest.json                  # 模块元数据与动作路由（5 个动作）
├── actions/
│   ├── Snmp.php                   # MIB 浏览页面控制器
│   ├── SnmpWalk.php               # SNMP Walk 页面控制器
│   ├── SnmpSource.php             # MIB 源码查看（JSON 接口）
│   ├── SnmpItemCreate.php         # 单监控项创建（JSON 接口）
│   └── SnmpTemplateCreate.php     # 批量模板+监控项创建（JSON 接口）
├── lib/
│   ├── MibRepository.php          # MIB 解析、SNMP Walk 执行、OID 处理
│   ├── LanguageManager.php        # 国际化——简体中文和英文
│   ├── ViewRenderer.php           # 视图兼容层（Zabbix 6.0 / 7.0）
│   └── ZabbixVersion.php          # 版本检测与抽象层
├── views/
│   ├── snmp.php                   # MIB 浏览视图
│   └── snmp.walk.php              # SNMP Walk 视图
├── images/                        # 截图
└── README.md / README_en.md       # 文档
```

## 架构说明

```
┌─ 用户浏览器 ──────────────────────────────────────────────────┐
│                                                                │
│  snmp.php（MIB 浏览）                                           │
│    ├── 扫描 MIB 目录 → 下拉选择目录/文件 → 解析并展示对象表格     │
│    └── MibRepository::parseMibFile(filepath) → 对象列表         │
│                                                                │
│  snmp.walk.php（SNMP Walk）                                     │
│    ├── 选择主机 → 自动获取 SNMP 参数 → 执行 snmpwalk             │
│    ├── 结果表格化 + 客户端分页                                   │
│    ├── 选中单条 → SnmpItemCreate → Zabbix API item.create       │
│    └── 勾选多条 → SnmpTemplateCreate → API template.create + item.create |
│                                                                │
│  MibRepository.php                                              │
│    ├── scanDirectories() — 检测系统 MIB 目录                    │
│    ├── parseMibFile(path) — 使用 snmptranslate 或内置解析       │
│    ├── walk(host, community, version, oid) — 调用系统 snmpwalk  │
│    └── translateOid(oid) — 使用 snmptranslate 解析 OID          │
│                                                                │
│  系统依赖：snmpwalk、snmpget、snmptranslate（net-snmp 工具集）   │
└────────────────────────────────────────────────────────────────┘
```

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

## 系统依赖

SNMP Walk 功能依赖 Zabbix Web 服务器上已安装 `net-snmp` 工具集：

- `snmpwalk` — 执行 SNMP 遍历
- `snmpget` — 复制用于测试的命令
- `snmptranslate` — OID 解析和转换

```bash
# Debian/Ubuntu
apt-get install snmp snmp-mibs-downloader

# RHEL/CentOS
dnf install net-snmp net-snmp-utils
```

## 权限说明

- **查看页面和操作**：需要 `USER_TYPE_ZABBIX_USER`
- **创建监控项和模板**：需要 Zabbix 管理员（Admin）权限

## License

本项目遵循 Zabbix 的许可证。
