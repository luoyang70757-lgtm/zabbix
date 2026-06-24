# 本机已安装 Skills 说明文档

> 生成日期：2026-06-09 | 本机：macOS (Darwin 24.6.0)

---

## 一、Zabbix 前端模块（6 个）

位置：`ui/modules/` | 访问：`http://127.0.0.1:8080` → Administration → General → Modules → Scan directory

### 1. Zabbix CMDB（配置管理数据库）`v1.1.0`

- **ID**：`zabbix-cmdb`
- **功能**：主机信息集中查看，支持按名称/IP搜索，按分组筛选，显示CPU/内存/接口信息
- **访问路径**：Inventory → CMDB
- **路由**：`zabbix.php?action=cmdb` / `zabbix.php?action=cmdb.groups`

### 2. Zabbix Graph Trees（图表树）`v1.0.0`

- **ID**：`zabbix-graphtrees`
- **功能**：树形结构浏览主机分组和监控项，SVG实时图表，多图表tooltip同步，自动刷新
- **访问路径**：Monitoring → Graph Trees
- **路由**：`zabbix.php?action=graphtrees` / `graphtrees.data`

### 3. Zabbix JumpServer（堡垒机集成）`v1.0.0`

- **ID**：`zabbix-jumpserver`
- **功能**：同步Zabbix主机到JumpServer堡垒机，一键推送，自动识别平台，告警状态显示
- **访问路径**：资产记录 → JumpServer
- **路由**：`zabbix.php?action=jumpserver` / `jumpserver.push` / `jumpserver.fetchids`

### 4. Zabbix Rack（机柜管理）`v1.1.0`

- **ID**：`zabbix-rack`
- **功能**：数据中心机柜可视化，机房/机柜管理，U位占用状态，主机搜索分配
- **访问路径**：Inventory → Rack Management
- **路由**：`zabbix.php?action=rack.view` / `rack.manage`

### 5. Zabbix Reports（报表系统）`v1.1.0`

- **ID**：`zabbix-reports`
- **功能**：日报/周报/月报生成，报警统计，CPU/内存TOP10，PDF导出，邮件推送
- **访问路径**：Reports → Zabbix Reports
- **路由**：`zabbix.php?action=reports.daily` / `reports.weekly` / `reports.monthly` / `reports.custom`

### 6. Zabbix SNMP（SNMP 助手）`v1.0.0` ⭐ 已增强

- **ID**：`zabbix-snmp`
- **功能**：MIB浏览器、SNMP Walk、OID解析、一键创建监控项、批量创建SNMP模板
- **访问路径**：Data collection → SNMP Assistant → Zabbix Mibs / Zabbix Walk
- **路由**：`zabbix.php?action=snmp` / `snmp.walk` / `snmp.source`
- **本次修复**：
  - 添加 brew net-snmp MIB 目录扫描（`/usr/local/Cellar/net-snmp/*/share/snmp/mibs`）
  - 修复 LanguageManager MySQL 硬编码→Zabbix API
  - 修复分支OID测试回退 snmpwalk（`ifMIB` 等树节点）
  - 支持 macOS 本地 SNMP 服务

---

## 二、CyberSecurity-Skills 安全技能库（195 个技能）

位置：`/Users/major/Desktop/CyberSecurity-Skills` | 版本：2.4.0 | 框架：PTES

### 查询工具用法

```bash
cd /Users/major/Desktop/CyberSecurity-Skills

# 列出全部 39 个模块
python3 skill_query.py list-modules

# 搜索技能
python3 skill_query.py search --keyword "SQL注入"
python3 skill_query.py search --keyword "漏洞扫描"
python3 skill_query.py search --keyword "权限提升"

# 查看指定技能详情
python3 skill_query.py get-skill --id 03-002

# 列出模块下的技能
python3 skill_query.py list-skills --module 03
python3 skill_query.py list-skills --module 16

# 验证技能完整性
python3 skill_query.py validate

# 技能列表
python3 skill_query.py list-all
```

### 模块速查表

| ID | 模块 | 英文 | 技能数 |
|----|------|------|--------|
| 01 | 信息搜集 | Reconnaissance | 7 |
| 02 | 漏洞扫描 | Vulnerability Scanning | 6 |
| 03 | 漏洞利用 | Exploitation | 9 |
| 04 | 权限提升 | Privilege Escalation | 4 |
| 05 | 后渗透 | Post-Exploitation | 4 |
| 06 | 横向移动 | Lateral Movement | 3 |
| 07 | 持久化 | Persistence | 5 |
| 08 | 痕迹清除 | Covering Tracks | 4 |
| 09 | 报告撰写 | Reporting | 5 |
| 10 | 移动安全 | Mobile Security | 2 |
| 11 | 无线安全 | Wireless Security | 1 |
| 12 | 代码审计 | Code Audit | 9 |
| 13 | 逆向工程 | Reverse Engineering | 3 |
| 14 | 安全审计 | Security Audit | 7 |
| 15 | 应急响应 | Incident Response | 7 |
| 16 | 大模型安全 | LLM Security | 10 |
| 17 | 云安全 | Cloud Security | 8 |
| 18 | 安全开发运维 | DevSecOps | 6 |
| 19 | 工控安全 | ICS/OT Security | 6 |
| 20 | 区块链/Web3 | Blockchain/Web3 | 6 |
| 21 | 物联网安全 | IoT Security | 6 |
| 22 | 数据安全与隐私 | Data Security & Privacy | 6 |
| 23 | 社会工程学 | Social Engineering | 5 |
| 24 | 红蓝对抗 | Red/Blue Team | 5 |
| 25 | 供应链安全 | Supply Chain Security | 5 |
| 26 | 漏洞管理 | Vulnerability Management | 6 |
| 27 | 操作系统安全 | OS Security | 6 |
| 28 | 威胁狩猎 | Threat Hunting | 4 |
| 29 | 威胁情报 | Threat Intelligence | 4 |
| 30 | 数字取证 | Digital Forensics | 5 |
| 31 | SOC运营 | SOC Operations | 4 |
| 32 | 身份与访问管理 | IAM | 4 |
| 33 | 容器安全 | Container Security | 4 |
| 34 | API安全 | API Security | 3 |
| 35 | 密码学与PKI | Cryptography & PKI | 3 |
| 36 | 零信任架构 | Zero Trust Architecture | 3 |
| 37 | 端点安全 | Endpoint Security | 4 |
| 38 | 勒索软件防御 | Ransomware Defense | 3 |
| 39 | 安全治理与合规 | Governance & Compliance | 3 |

---

## 三、Claude Code 可用 Skills

使用时输入 `/<skill-name>` 即可调用：

| Skill | 用途 |
|-------|------|
| `/zabbix` | Zabbix 项目专用 skill |
| `/brainstorming` | 创意设计前先探索需求 |
| `/test-driven-development` | TDD 模式开发 |
| `/systematic-debugging` | 系统化调试 |
| `/verification-before-completion` | 完成前验证 |
| `/code-review` | 代码审查 |
| `/simplify` | 代码简化 |
| `/writing-plans` | 编写实现计划 |
| `/executing-plans` | 执行计划 |
| `/finishing-a-development-branch` | 完成开发分支 |
| `/ssh` | SSH 连接管理 |
| `/web-access` | Web 访问 |
| `/deep-research` | 深度研究 |
| `/loop` | 循环执行 |
| `/run` | 启动项目 |

---

## 四、快速参考

```bash
# Zabbix 前端
open http://127.0.0.1:8080          # Admin / zabbix

# Zabbix 模块管理
http://127.0.0.1:8080/zabbix.php?action=module.list

# SNMP 助手
http://127.0.0.1:8080/zabbix.php?action=snmp
http://127.0.0.1:8080/zabbix.php?action=snmp.walk

# CMDB
http://127.0.0.1:8080/zabbix.php?action=cmdb

# 安全技能查询
cd /Users/major/Desktop/CyberSecurity-Skills && python3 skill_query.py search --keyword "<关键词>"
```
