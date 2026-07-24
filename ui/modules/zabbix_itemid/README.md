# Zabbix ItemID — 监控项 ID 故障查询模块

> 通过监控项 ID（itemid）、事件 ID（eventid）或触发器 ID（triggerid）快速查询问题事件。

---

## 功能概览

- 🔍 **输入原始故障ID**，查询关联的监控项信息及历史故障事件
- 📋 **信息卡片** — 展示监控项状态、最新值、所属主机、IP 等
- 📊 **统计摘要** — 事件总数、未恢复数、已恢复数
- 📝 **故障事件表格** — 事件 ID、时间、持续时间、严重级别、确认状态
- 📈 **时间轴图表**（SVG）— 可视化展示事件时间分布和持续时间
- 🌐 **中英文双语** — 根据 Zabbix 用户语言设置自动切换
- 🔄 **AJAX 数据接口** — 支持异步刷新，无需整页重载

---

## 智能 ID 识别

除了直接输入 itemid，模块还能**自动解析**：

| 输入类型 | 解析方式 |
|---------|---------|
| itemid | 直接查询监控项 |
| eventid | 解析事件 → 触发器 → 找到关联的 itemid |
| triggerid | 解析触发器 → 找到关联的 itemid |

> 如果输入的 ID 不是有效的 itemid，模块会自动尝试作为 eventid 或 triggerid 进行解析，找到对应的监控项。

---

## 安装

1. 将 `zabbix_itemid` 目录复制到 Zabbix 前端 `modules/` 目录下：

   ```bash
   cp -r ui/modules/zabbix_itemid /usr/share/zabbix/modules/
   ```

2. 在 Zabbix 前端管理页面启用模块：
   - **管理 → 模块 → 扫描 → 启用 "Zabbix ItemID"**

3. 模块会在 **监控** 菜单下添加 **"原始故障ID"** 入口。

---

## 使用说明

1. 进入 **监控 → 原始故障ID**
2. 在输入框中输入原始故障ID（itemid / eventid / triggerid）
3. 点击 **查询**
4. 查看监控项信息卡片和故障事件列表

### 快捷方式

直接通过 URL 传参：

```
zabbix.php?action=itemid&itemid=12345
```

### 数据接口

AJAX JSON 接口（用于自定义前端集成）：

```
zabbix.php?action=itemid.data&itemid=12345
```

返回 JSON：
```json
{
  "success": true,
  "error": null,
  "item": { "itemid": "12345", "name": "...", ... },
  "events": [ ... ],
  "host_ip": "192.168.1.1"
}
```

---

## 系统要求

| 组件 | 要求 |
|------|------|
| Zabbix | 6.0 / 7.0+ |
| PHP | 7.4+ |
| 数据库 | MySQL / PostgreSQL（使用 DBselect 接口，自动兼容） |

---

## 项目结构

```
zabbix_itemid/
├── Module.php                 # 模块入口 —— 注册菜单
├── manifest.json              # 模块清单（id/version/author）
├── README.md                  # 本文件
├── actions/
│   ├── ItemId.php             # 主页面控制器
│   └── ItemIdData.php         # AJAX JSON 数据接口
├── lib/
│   ├── ItemIdDb.php           # 数据库查询层（SQL JOIN）
│   ├── LanguageManager.php    # 中英文双语翻译
│   ├── ViewRenderer.php       # 视图渲染器（兼容 6.0/7.0）
│   └── ZabbixVersion.php      # 版本检测兼容层
└── views/
    ├── itemid.php             # 主页面视图（搜索框 + 结果）
    ├── itemid.result.php      # 结果渲染（卡片 + 表格）
    ├── itemid.json.php        # JSON 输出模板
    └── itemid.graph.php       # 时间轴 SVG 图表
```

---

## 兼容性说明

模块自动检测 Zabbix 版本，适配差异：

| 特性 | Zabbix 6.0 | Zabbix 7.0+ |
|------|-----------|-------------|
| 模块基类 | `Core\CModule` | `Zabbix\Core\CModule` |
| CSRF 兼容 | `disableSIDvalidation` | `disableCsrfValidation` |
| 页面渲染 | 降级为直接输出 HTML | `CHtmlPage` 原生渲染 |

---

## 作者

- **Author**: Major
- **GitHub**: https://github.com/X-Mars/zabbix_modules

---

## License

This module is distributed under the same license as Zabbix (GNU General Public License v2).
