# Zabbix 数据中心运维驾驶舱 (zabbix_dashboard)

企业级全屏运维监控大屏，通过 Zabbix API 实时展示数据中心设备状态、告警概览和主机组健康度。

位于 **Monitoring → 大屏展示** 菜单下。

---

## 功能特性

### 全局概览

| 功能 | 说明 |
|------|------|
| **弧形仪表盘** | 4 个 240° 弧形 SVG 仪表，显示设备总数、在线、离线、在线率 |
| **状态摘要条** | 顶部信息条：设备/在线/离线/在线率 + 监控项/触发器统计 + 接口分布 |
| **数字跳动动画** | 页面加载时关键数字从 0 平滑滚动至目标值 |
| **实时时钟** | 右上角数字时钟（Orbitron 字体），跟随系统时间 |

### 告警监控

| 功能 | 说明 |
|------|------|
| **告警级别统计** | 6 级告警（灾难/严重/一般/警告/信息/未分类）数量卡片，颜色编码 |
| **最新告警条** | 最近 5 条高严重告警滚动显示，含主机名和严重度色点 |

### 主机组分析

| 功能 | 说明 |
|------|------|
| **3D 方块网格** | 主机组以 3D 透视方块展示，hover 回弹动画 |
| **在线率进度条** | 渐变进度条 + 右端发光游标，绿/黄/红三色 |
| **健康状态标签** | 正常/告警/危险三种状态标签 |
| **自适应布局** | 宽屏 5 列、中屏 4 列、窄屏自适应 |

### 目标主机组

互联网区、外联区、SDN区、核心区、广域网区、备份区、IT-BMS_DB_Storage、IT-BMS_DB_Server、IT-BMS_Server、运维管理区

> 自动匹配 Zabbix 中同名的主机组。未创建的组显示 `（未创建）` 标记，设备数为 0，不报错。

---

## 视觉效果

| 特性 | 说明 |
|------|------|
| **深色主题** | 背景色 `#454545` 与左侧菜单栏一致，主题自适应文本颜色 |
| **动态粒子背景** | 60 个浮动光点 + 连线动画，Canvas 实时渲染 |
| **霓虹边框动画** | 仪表卡片 conic-gradient 旋转霓虹边框 |
| **扫描线效果** | 顶部到底部的光带循环扫描 |
| **四角装饰** | SVG 双线描边角码 |
| **3D 景深** | CSS perspective + preserve-3d，hover 时卡片弹起 |
| **科技字体** | Orbitron（数字）+ Rajdhani（正文）Google Fonts |
| **响应式** | 适配 4K 大屏到移动端，自动调整列数和间距 |

### 配色方案

| 角色 | 色值 | 用途 |
|------|------|------|
| 青色 | `#00d4ff` | 设备总数、SNMP 主机、高亮装饰 |
| 蓝色 | `#3b82f6` | 辅助渐变 |
| 紫色 | `#8b5cf6` | 辅助渐变 |
| 绿色 | `#22d99a` | 在线设备、Agent 主机、正常状态 |
| 红色 | `#f34848` | 离线设备、危险告警、异常项 |
| 琥珀 | `#f59e0b` | 在线率、告警状态 |

---

## 架构

```
zabbix.php?action=dashboard.view → Controller → Zabbix API → View
```

| 层 | 文件 | 职责 |
|----|------|------|
| **C** | `actions/Dashboard.php` | 7 组 API 查询、分组统计、响应数据 |
| **V** | `views/dashboard.php` | 驾驶舱风格渲染（V4 旗舰版） |

**不需要数据库表** — 每次页面加载实时通过 Zabbix API (JSON-RPC) 查询数据。

### 数据流

```
用户访问页面
    ↓
Dashboard.php (doAction)
    ├── API::HostGroup()->get()         → 主机组名 → groupid 映射
    ├── API::Host()->get()              → 全部主机（含组关系、状态）
    ├── API::Problem()->get()           → 活跃告警严重级别统计
    ├── API::Trigger()->get()           → 触发器总数/启用/告警数
    ├── API::Item()->get()              → 监控项总数/异常项
    ├── API::HostInterface()->get()     → 主机接口类型分布
    ├── 按 TARGET_GROUPS 逐一统计各主机组设备数
    ├── 计算全局汇总
    └── CControllerResponseData
        ↓
dashboard.php (视图)
    ├── 弧形仪表 × 4（SVG 240° 半圆）
    ├── 状态摘要条（设备/监控项/触发器/接口）
    ├── 告警级别卡片 × 6
    ├── 最新告警滚动条（含主机名）
    └── 主机组 3D 方块网格
```

---

## 安装

| 要求 | 说明 |
|------|------|
| Zabbix | 6.0.x / 7.0.x |
| PHP | pdo_pgsql 或 pdo_mysql（Zabbix 自带） |
| 浏览器 | Chrome / Firefox / Edge 最新版（支持 CSS color-mix） |

```bash
# 1. 复制模块
cp -r zabbix_dashboard /usr/share/zabbix/ui/modules/

# 2. Zabbix 前端启用
# Administration → General → Modules → Scan directory → 启用

# 3. 访问
# Monitoring → 大屏展示 或 zabbix.php?action=dashboard.view
```

## 权限

| 操作 | 权限 |
|------|------|
| 查看大屏 | `USER`（最低 Zabbix User） |

---

## 项目结构

```
zabbix_dashboard/
├── Module.php                 # 菜单注册 → Monitoring → 大屏展示
├── manifest.json              # action 注册: dashboard.view
├── actions/
│   └── Dashboard.php          # 控制器：7 组 API 查询 + 分组统计
├── views/
│   └── dashboard.php          # 驾驶舱视图（CSS ~420行 + HTML ~200行 + JS）
└── README.md
```

### 控制器 API 查询一览

| # | API 调用 | 获取数据 | 用途 |
|---|----------|----------|------|
| 1 | `HostGroup->get()` | 所有主机组名→ID | 匹配目标主机组 |
| 2 | `Host->get()` | 主机列表+状态+组关系 | 全局统计、分组统计 |
| 3 | `Problem->get()` | 活跃告警+严重级别 | 告警卡片、最新告警 |
| 4 | `Trigger->get()` | 触发器统计 | 状态条触发器数 |
| 5 | `Item->get()` | 监控项统计 | 状态条监控项数 |
| 6 | `HostInterface->get()` | 接口类型分布 | 状态条 Agent/SNMP 主机数 |
| 7 | `Trigger->get()` | 告警→主机映射 | 告警条显示主机名 |

---

## 与网络拓扑模块对比

| 维度 | 网络拓扑 | 运维驾驶舱 |
|------|---------|-----------|
| 数据来源 | DB 缓存 (LLDP/CDP) | Zabbix API 实时查询 |
| 数据库表 | `net_topo_nodes` + `net_topo_edges` | 无 |
| 展示方式 | SVG 拓扑图 + 拖拽 | 弧形仪表 + 3D 方块 + 告警看板 |
| API 调用量 | 少量 | 7 组实时 API |
| 动画效果 | 力导向布局 | 粒子背景 + 霓虹边框 + 扫描线 + 数字跳动 |
| 目标用户 | 网络管理员 | 数据中心运维 |

## 版本历史

| 版本 | 说明 |
|------|------|
| V1 | 基础统计卡片 + 主机组表格 |
| V2 | 驾驶舱风格：深色主题 + 圆环仪表 |
| V3 | 企业级大屏：SVG 角标 + 扫描线 + 状态摘要条 |
| V4 | 旗舰版：弧形 240° 仪表 + 霓虹边框动画 + 3D 主机组方块 + 告警统计 |
