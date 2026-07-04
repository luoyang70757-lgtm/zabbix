# Zabbix Graph Trees 模块

[English](README_en.md)

树形资源浏览和监控图形可视化模块。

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
| **Monitoring → Graph Trees** | `graphtrees` | 树形资源浏览器，实时 SVG 折线图展示监控数据 |

## 功能特性

### 树形资源浏览
- 主机分组层级展示
- 主机列表展示
- 快速搜索定位
- 展开/收起控制

### 标记过滤
- 支持按 Tag 和 Tag 值筛选监控项
- 监控项多选下拉框，灵活选择要展示的图表

### 图形展示
- **SVG 折线图**实时展示监控数据
- 多图表 tooltip 同步显示
- 图表放大全屏查看
- 自动刷新功能（支持 5/10/20/30/60 秒间隔）
- 多种时间范围选择（1 小时至 30 天）

### 通用
- 国际化支持（中英文）
- 响应式设计，适配不同屏幕尺寸
- 现代化界面设计

## 项目结构

```
zabbix_graphtrees/
├── Module.php                     # 模块入口——在 Monitoring 下注册菜单
├── manifest.json                  # 模块元数据与动作路由（2 个动作）
├── actions/
│   ├── GraphTrees.php             # 主页面控制器——渲染树形导航和图形
│   ├── GraphTreesData.php         # 数据接口——返回图形数据（JSON）
├── lib/
│   ├── LanguageManager.php        # 国际化——简体中文和英文
│   ├── ViewRenderer.php           # 视图兼容层（Zabbix 6.0 / 7.0）
│   └── ZabbixVersion.php          # 版本检测与抽象层
├── views/
│   └── graphtrees.php             # 主视图——树形导航 + SVG 折线图
├── images/                        # 截图
└── README.md / README_en.md       # 文档
```

## 架构说明

```
┌─ 用户浏览器 ────────────────────────────────────────────────┐
│                                                              │
│  graphtrees.php（主页面）                                     │
│    ├── 左侧：树形导航（主机组 → 主机）                         │
│    ├── 顶部：Tag 筛选 + 时间范围 + 自动刷新                    │
│    └── 右侧：SVG 折线图（多图表同步 tooltip）                  │
│                                                              │
│  GraphTreesData.php（AJAX 数据接口）                          │
│    ├── action=graphtrees.data                                 │
│    ├── 参数：hostid、itemids、from、to、interval              │
│    └── 返回：JSON {timestamps[], series[{name,data[]}]}       │
│                                                              │
│  数据来源：Zabbix API（History/Item/Trend）                   │
│    ├── 短范围（< 7天）→ History（实时值）                     │
│    └── 长范围（≥ 7天）→ Trend（聚合值）                       │
└──────────────────────────────────────────────────────────────┘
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
sed -i 's/"manifest_version": 2.0/"manifest_version": 1.0/' zabbix_graphtrees/manifest.json
```

### 启用模块

1. 转到 **Administration → General → Modules**。
2. 点击 **Scan directory** 扫描新模块。
3. 找到 "Zabbix Graph Trees" 模块，点击启用。
4. 刷新页面，菜单显示于 **Monitoring → Graph Trees**。

## 注意事项

- **性能考虑**：大型环境建议适当限制查询范围。
- **监控项依赖**：图形展示依赖于相应的监控项配置。
- **数据源切换**：< 7 天使用 History（原始值），≥ 7 天自动切换到 Trend（聚合值），保证查询性能。

## License

本项目遵循 Zabbix 的许可证。
