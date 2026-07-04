# Zabbix CMDB 模块

[English](README_en.md)

Configuration Management Database（配置管理数据库）——在 Zabbix 中集中查看和管理主机信息。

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
| **Inventory → CMDB → 主机列表** | `cmdb` | 搜索和浏览所有主机，查看关键指标 |
| **Inventory → CMDB → 主机分组** | `cmdb.groups` | 查看主机分组统计和成员数量 |

## 功能特性

| 功能 | 说明 |
|------|------|
| **主机搜索** | 支持通过主机名或 IP 地址进行搜索 |
| **分组筛选** | 支持按主机分组进行筛选 |
| **主机信息展示** | 主机名（可点击跳转详情）、IP 地址、接口方式（Agent/SNMP/IPMI/JMX）、CPU 总量、内存总量、内核版本、主机分组、状态 |
| **主机分组管理** | 查看所有主机分组的统计信息 |
| **分组搜索** | 支持按分组名称搜索 |
| **分组统计** | 显示分组中的主机数量、CPU 总量、内存总量 |
| **国际化支持** | 支持中英文界面 |
| **响应式设计** | 适配不同屏幕尺寸 |
| **统计信息** | 显示主机总数、分组总数和活跃主机数统计 |

## 项目结构

```
zabbix_cmdb/
├── Module.php                     # 模块入口——在 Inventory 下注册 CMDB 菜单
├── manifest.json                  # 模块元数据与动作路由（3 个动作）
├── actions/
│   ├── Cmdb.php                   # 主机列表页面控制器
│   ├── CmdbGroups.php             # 主机分组页面控制器
│   ├── CmdbDebug.php              # 调试工具（JSON 接口）
├── lib/
│   ├── ItemFinder.php             # 监控项查找工具——CPU 数量、内存、CPU 使用率
│   ├── LanguageManager.php        # 国际化——简体中文和英文
│   ├── ViewRenderer.php           # 视图兼容层（Zabbix 6.0 / 7.0）
│   └── ZabbixVersion.php          # 版本检测与抽象层
├── views/
│   ├── cmdb.php                   # 主机列表视图
│   └── cmdb.groups.php            # 主机分组视图
├── images/                        # 截图
└── README.md / README_en.md       # 文档
```

## 架构说明

CMDB 模块通过 **Zabbix API** 直接从 Zabbix 读取主机数据（无需自定义数据库表）：

```
┌─ 用户浏览器 ───────────────────────────────────────┐
│                                                     │
│  cmdb.php → Cmdb.php → Zabbix API（主机/监控项/…）   │
│  cmdb.groups.php → CmdbGroups.php → API（主机组）   │
│                                                     │
│  ItemFinder.php：                                   │
│    ├── findCpuCount(hostid)    → system.cpu.num      │
│    ├── findMemoryTotal(hostid) → vm.memory.size[]    │
│    ├── findCpuUsage(hostid)    → system.cpu.util[]   │
│    ├── findOs(hostid)          → system.sw.os[]      │
│    └── findKernel(hostid)      → system.uname[]      │
└─────────────────────────────────────────────────────┘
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
sed -i 's/"manifest_version": 2.0/"manifest_version": 1.0/' zabbix_cmdb/manifest.json
```

### 启用模块

1. 转到 **Administration → General → Modules**。
2. 点击 **Scan directory** 扫描新模块。
3. 找到 "Zabbix CMDB" 模块，点击启用。
4. 刷新页面，菜单显示于 **Inventory → CMDB**。

## 注意事项

- **性能考虑**：大型环境建议适当限制查询结果数量。
- **数据准确性**：显示信息基于 Zabbix 数据库的当前状态。
- **监控项依赖**：CPU 和内存信息依赖于相应的监控项配置（`ItemFinder.php` 会自动尝试多种常见的 key 模式）。

## License

本项目遵循 Zabbix 的许可证。
