# Zabbix 网络拓扑 (zabbix_network_topology)

基于 SNMP 的实时网络拓扑可视化模块。自动发现所有 SNMP 设备的 LLDP/CDP/EDP 邻居关系，以交互式 SVG 拓扑图和连接表展示全网结构。位于 **Inventory → Network Topology** 菜单下。

---

## MVC 架构

```
zabbix.php?action=nettopo.view → 路由器 → Controller → Service + DB → View
```

| 层 | 文件 | 职责 |
|----|------|------|
| **C** | `NetTopology.php` | 主页面：读 DB 缓存 → 统计 → 渲染 |
| **C** | `NetTopologyDiscover.php` | 全量发现：遍历 SNMP 主机 → 发现邻居 → UPSERT |
| **C** | `NetTopologyRefresh.php` | 刷新：读 DB → JSON |
| **M** | `TopologyDb.php` | 数据库层：自动建表、UPSERT、过期清理 |
| **M** | `SnmpDiscoveryService.php` | SNMP Walk、LLDP/CDP/EDP 发现、Hex 解码 |
| **M** | `ZabbixApiResolver.php` | 邻居名称/IP 匹配 Zabbix 主机 |
| **M** | `MacroResolverService.php` | {$SNMP_COMMUNITY} 宏解析 |
| **V** | `nettopology.php` | SVG 拓扑图 + 连接表 + JS 交互 |

---

## 功能特性

| 功能 | 说明 |
|------|------|
| **自动生成** | 首次访问无数据时自动生成拓扑（包含真实 Zabbix 主机 + 模拟设备） |
| **全量发现** | 遍历所有 SNMP 主机执行 LLDP/CDP/EDP 发现，结果缓存到数据库 |
| **层次布局** | BFS 分层算法 — 核心设备居中，逐层向外排列，层内连接数排序 |
| **交互式 SVG** | 节点拖拽、悬停高亮、滚轮缩放（以鼠标为中心）、双击锁定高亮 |
| **自适应缩放** | 计算所有节点包围盒，自动缩放到最佳比例 |
| **端口标签** | 每条连线上显示协议、源端口、目标端口（支持截断） |
| **主机组筛选** | 按 Zabbix 主机组过滤，SNMP 发现设备始终显示 |
| **连接表** | 支持按名称搜索、按协议过滤 |
| **定时刷新** | 15s/30s/60s/120s 可选自动刷新 |
| **发现进度** | 内联进度条（非弹窗），含停止按钮（AbortController） |
| **设备详情** | 点击节点弹窗显示设备信息、连接数、邻居列表 |
| **全屏模式** | 全屏支持 webkit 前缀，CSS 自适应铺满 |
| **关联模块** | 非 Zabbix 设备（SNMP 发现无 hostid）始终显示 |
| **双语界面** | 简体中文和英文，自动检测用户偏好 |

---

## 项目结构

```
zabbix_network_topology/
├── Module.php                     # 菜单注册 → Inventory → Network Topology
├── manifest.json                  # 3 个 actions
├── actions/
│   ├── NetTopology.php            # 主页面控制器
│   ├── NetTopologyDiscover.php    # 全量发现（AJAX）
│   └── NetTopologyRefresh.php     # 数据刷新（AJAX）
├── lib/
│   ├── TopologyDb.php             # 数据库层
│   ├── SnmpDiscoveryService.php   # SNMP 发现服务
│   ├── ZabbixApiResolver.php      # 主机匹配
│   ├── MacroResolverService.php   # 宏解析
│   ├── LanguageManager.php        # 国际化
│   ├── ViewRenderer.php           # 视图渲染
│   └── ZabbixVersion.php          # 版本检测
├── views/
│   └── nettopology.php            # 主视图（~930 行 SVG + JS）
├── mock_data.php                  # 模拟数据生成器
└── README.md
```

---

## 数据库

模块在 Zabbix 数据库（MySQL / PostgreSQL）中创建 **2 张独立私有表**，用于缓存 LLDP/CDP/EDP 发现结果，避免每次访问都重新 SNMP Walk。

### net_topo_nodes — 设备节点表

| 字段 | 类型 | 说明 |
|------|------|------|
| `node_id` | BIGINT PK (自增) | 内部主键 |
| `device_key` | VARCHAR(255) UNIQUE | 设备唯一标识（格式 `ip:<IP>` 或 `hostid:<ID>`） |
| `hostid` | BIGINT? | 关联的 Zabbix 主机 ID；非 Zabbix 注册设备为 NULL |
| `name` | VARCHAR(255) | 设备名称 / 主机名 |
| `ip` | VARCHAR(45) | IPv4 或 IPv6 地址 |
| `is_distribution` | INT(0/1) | 核心交换设备标记，BFS 布局算法以此为起点 |
| `platform` | VARCHAR(100) | 来源标记：`Zabbix`（Zabbix 主机）、`SNMP`（纯 SNMP 发现）或空 |
| `last_seen` | TIMESTAMP | 最近一次发现时间，`cleanupStale()` 据此清理过期数据 |
| `first_seen` | TIMESTAMP | 首次创建时间 |

**索引**：`device_key` 唯一索引（防止同一设备重复入库）、`hostid` 辅助索引（主机组筛选加速）

### net_topo_edges — 设备连接表

| 字段 | 类型 | 说明 |
|------|------|------|
| `edge_id` | BIGINT PK (自增) | 内部主键 |
| `src_key` | VARCHAR(255) | 源设备 device_key |
| `dst_key` | VARCHAR(255) | 目标设备 device_key |
| `src_port` | VARCHAR(255) | 源端口（如 `GE1/0/1`、`eth0`） |
| `dst_port` | VARCHAR(255) | 目标端口 |
| `protocol` | VARCHAR(16) | 发现协议：`LLDP` / `CDP` / `EDP` 或空（模拟数据） |
| `last_seen` | TIMESTAMP | 最近一次发现时间 |

**索引**：`(src_key, dst_key, src_port, dst_port)` 联合唯一索引（防重）、`src_key` / `dst_key` 独立索引（连接查询加速）

### 设计要点

- **自动建表（幂等）** — `CREATE TABLE IF NOT EXISTS`，每次页面加载调用 `install()` 安全无副作用
- **UPSERT 写入** — `ON CONFLICT`（PG）/ `ON DUPLICATE KEY`（MySQL），多次发现不会重复插入
- **过期清理** — `cleanupStale(int $minutes)` 删除超过指定时间未更新的节点及关联边
- **双数据库兼容** — 同一套代码自动适配 MySQL 和 PostgreSQL 语法

### 是否影响 Zabbix 其他功能？

**完全不影响。** 原因如下：

1. **表名独立** — `net_topo_*` 为模块独占前缀，与 Zabbix 核心表（`hosts`、`items`、`interface` 等）无任何冲突
2. **独立 PDO 连接** — 模块通过 `TopologyDb::getPdo()` 创建独立的 PDO 实例，与 Zabbix 核心的数据库连接互不干扰
3. **无外键约束** — `hostid` 字段仅为逻辑引用，无 FK 约束，Zabbix 删除主机不会引发数据库错误
4. **只读核心数据** — 仅通过 Zabbix API 读取主机信息，从不写入或修改 Zabbix 系统表
5. **菜单注册不覆盖** — 在 Inventory 菜单下新增 `Network Topology` 子菜单，不覆盖任何原生功能

---

## 布局算法

BFS（广度优先）分层布局：

1. 从连接最多的分发设备（`is_distribution=1`）开始 BFS 遍历
2. 按 BFS 深度分层（第 0 层 = 核心，第 1 层 = 汇聚，第 2 层 = 接入，第 3 层 = 终端）
3. 每层内按连接数排序，连接多的放中间
4. 层间距视口自适应：`h / (层数 + 1)`
5. 30 次轻量力导向微调消除重叠

---

## 节点着色

| 颜色 | 含义 | 形状 |
|------|------|------|
| 🔵 蓝色 | Zabbix 主机 | 方形（分发设备）/ 圆形（终端） |
| 🟢 绿色 | SNMP 发现的非注册设备 | 圆形 |
| ⚪ 灰色 | 超过 24 小时未更新 | 圆形 |
| 🟢 绿色连线 | LLDP/CDP/EDP | 实线 1.2px |

---

## 安装

| 要求 | 说明 |
|------|------|
| Zabbix | 6.0.x / 7.0.x |
| PHP 扩展 | `php-snmp`、`pdo_pgsql` 或 `pdo_mysql` |
| 网络设备 | 需开启 SNMP v1/v2c 及 LLDP/CDP/EDP |
| 数据库 | MySQL 或 PostgreSQL（自动建表） |

```bash
# 1. 复制模块
cp -r zabbix_network_topology /usr/share/zabbix/ui/modules/

# 2. Zabbix 前端启用
# Administration → General → Modules → Scan directory → 启用

# 3. 访问
# Inventory → Network Topology 或 zabbix.php?action=nettopo.view
```

---

## 权限

| 操作 | 权限 |
|------|------|
| 查看拓扑 | `USER` |
| 全量发现 | `USER` |
| 数据刷新 | `USER` |

---

## 与 discovery-neighbors 对比

| 维度 | Discovery-Neighbors | Network Topology |
|------|-------------------|-----------------|
| 入口 | 右键菜单 → 弹窗 | **全页面** |
| 范围 | 单设备邻居 | **全网拓扑** |
| 数据 | 实时查询，不持久 | **DB 缓存**，定时刷新 |
| 布局 | 单设备径向 | **BFS 层次** + 力导向微调 |
| 筛选 | 无 | 主机组 + 搜索 + 协议 |
| 发现 | 单次查询 | **批量全量** + 停止按钮 |

---

## 架构要点

1. **自动演示数据**：首次访问无数据时，通过 `API::Host()->get()` 拉取真实 Zabbix 主机 + 补充模拟设备，无需手动导入。
2. **UPSERT 防重**：`ON CONFLICT DO NOTHING` 确保多次加载不会重复插入。
3. **BFS 分层布局**：连接数最多的核心设备在中心，按 BFS 深度逐层排列，视觉效果层次分明。
4. **纯前端 SVG**：零外部依赖（无 D3.js / jQuery），Vanilla JS 操作 SVG DOM。
5. **错误保护**：JS 以 try/catch 包裹初始化，兜底脚本确保关键事件绑定。
6. **从 discovery-neighbors 移植**：核心 SNMP 发现逻辑保持兼容。
