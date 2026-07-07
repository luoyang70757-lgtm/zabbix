# IP 地址管理模块 — 开发说明文档

> 写给零 PHP 基础的新手：本文将用通俗的语言解释这个模块是怎么工作的、每个文件是干什么的、如果你想修改它应该从哪里入手。

---

## 目录

1. [这个模块能做什么](#1-这个模块能做什么)
2. [你需要知道的几个概念](#2-你需要知道的几个概念)
3. [文件结构一览](#3-文件结构一览)
4. [模块是怎么跑起来的](#4-模块是怎么跑起来的)
5. [CController 生命周期](#5-ccontroller-生命周期)
6. [数据库是怎么设计的](#6-数据库是怎么设计的)
7. [前端页面是怎么渲染的](#7-前端页面是怎么渲染的)
8. [JavaScript 是怎么和 PHP 配合的](#8-javascript-是怎么和-php-配合的)
9. [导入功能是怎么实现的](#9-导入功能是怎么实现的)
10. [如何修改这个模块](#10-如何修改这个模块)
11. [常见问题排查](#11-常见问题排查)

---

## 1. 这个模块能做什么

IP 地址管理（IPAM）是一个 Zabbix 插件模块，让你在 Zabbix 里管理 IP 地址规划、域名映射和 F5 负载均衡配置。

**三个子页面：**
- **IP 总体规划（planning）** — 管理 IP 网段分配、VLAN 信息、用途说明
- **IP 域名管理（domain）** — 管理域名解析、公网/私网 IP 映射
- **IP F5 映射（f5map）** — 管理 F5 负载均衡器上的应用 IP 映射

---

## 2. 文件结构一览

```
zabbix_ipam/
├── Module.php                     # 模块入口
├── manifest.json                  # 路由定义（15 个 action）
├── actions/
│   ├── IpamView.php               # 主页面控制器（规划/域名/F5 三合一）
│   ├── IpamSave.php               # 保存记录
│   ├── IpamDelete.php             # 删除记录
│   ├── IpamBatchDelete.php        # 批量删除记录
│   ├── IpamFieldSave.php          # 保存自定义字段
│   ├── IpamFieldDelete.php        # 删除自定义字段
│   ├── IpamFieldBatch.php         # 批量创建字段
│   ├── IpamFieldBatchDelete.php   # 批量删除字段（有数据保护）
│   ├── IpamFieldReorder.php       # 字段排序保存
│   ├── IpamImport.php             # CSV/XLSX 导入
│   ├── IpamExport.php             # CSV 导出
│   └── IpamTemplate.php           # 模板下载
├── views/
│   └── ipam.view.php              # 唯一视图模板（SPA 风格）
└── lib/
    ├── IpamDb.php                 # 数据库操作层（核心）
    ├── LanguageManager.php        # 中英文翻译
    ├── AuditLog.php               # 审计日志
    ├── XlsxReader.php             # XLSX 文件读取
    ├── ViewRenderer.php           # 页面渲染
    └── ZabbixVersion.php          # 版本兼容
```

---

## 3. 数据库设计

采用 **EAV（实体-属性-值）** 模式，每种模式使用独立的三张表：

```
ipam_{mode}_fields      ipam_{mode}_items       ipam_{mode}_values
┌─────────────┐        ┌─────────────┐        ┌─────────────┐
│ field_id    │        │ item_id     │        │ value_id    │
│ name        │        │ created_at  │        │ item_id ───→ FK
│ field_type  │        │ updated_at  │        │ field_id ──→ FK
│ sort_order  │        └─────────────┘        │ value       │
│ options     │                               └─────────────┘
│ required    │
└─────────────┘
```

三种模式独立表：
- `ipam_planning_*` — IP 总体规划
- `ipam_domain_*` — IP 域名管理
- `ipam_f5map_*` — IP F5 映射

---

## 4. 核心功能实现

### 自定义表头
- 字段存储在 `_fields` 表，通过 `sort_order` 控制显示顺序
- 前端支持列头拖拽排序（mousedown/move/up 实现）
- 拖拽后自动保存到后端（同步 AJAX 请求）

### 批量导入
- 支持 CSV 和 XLSX 格式
- XLSX 使用纯 PHP ZIP 解析（零依赖）
- SAVEPOINT 逐行事务隔离，单行失败不影响整批
- 自动列名匹配（autoMap）

### 字段保护
- 有非空数据的字段不可删除
- 批量删除时自动过滤掉有数据的字段

---

## 5. 常见问题排查

| 问题 | 原因 | 解决方法 |
|------|------|---------|
| 拖拽排序后刷新恢复 | 异步 XHR 未完成 | ✓ 改为同步请求 |
| 页面有两个 ipam-table | 模态框含隐藏表 | ✓ 循环查找有 thead 的表 |
| 删除表头提示有数据 | 孤儿值未清理 | ✓ install() 中清理孤儿值 |
| 字段保存报 HY093 | 参数名不匹配 | ✓ 统一参数名与列名 |
