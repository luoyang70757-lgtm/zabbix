# Zabbix 邮件告警原理与排障指南

> 适用版本：Zabbix 7.0.x
> 环境：Docker 容器化部署（CentOS 基础镜像）

---

## 1. 告警全链路

```
被监控对象故障
    ↓  值超过触发器阈值
Zabbix 服务端生成事件（Event）            ← 内部事件引擎
    ↓  动作条件匹配
动作（Action）处理事件                     ← 动作配置
    ↓  操作触发
操作（Operation）→ 发送通知               ← 操作定义
    ↓  查找用户媒介
媒介类型（Media Type）定义"如何发送"        ← 脚本 / 内置 SMTP
    ↓  告警进程执行
告警脚本 / 内置 SMTP 客户端                ← 告警脚本路径
    ↓  TCP 连接
SMTP 服务器（163.com:465 / smtp.qq.com:465 等）
    ↓
收件人邮箱
```

### 1.1 核心进程

Zabbix 服务端中有两个关键进程负责告警：

| 进程 | 配置项 | 作用 |
|------|--------|------|
| **告警进程** | `StartAlerters=N` | 执行脚本媒介或 SMTP 发送，默认 3 个 |
| **告警管理器** | 内置 | 管理告警队列，将待发送告警分发给告警进程 |

如果 `StartAlerters=0`，所有告警会被静默丢弃。

---

## 2. Zabbix 7.0 的两种邮件发送方式

### 2.1 方式 A：内置 SMTP 客户端（推荐）

Zabbix 5.4+ 内置了 SMTP 客户端，服务端进程直接发邮件，**无需外部脚本**。

**Web 配置路径：**

```
管理 → 媒介类型 → 创建媒介类型 → Email
```

**关键字段：**

| 字段 | 值 |
|------|-----|
| **类型** | `Email` |
| **SMTP 服务器** | `smtp.163.com` |
| **SMTP 服务器端口** | `465` |
| **SMTP HELO** | `smtp.163.com` |
| **连接加密** | `SSL/TLS` |
| **认证** | `用户名和密码` |
| **用户名** | `your_email@163.com` |
| **密码** | `SMTP 授权码` |

**优点：**
- ✅ 不依赖外部脚本
- ✅ 不需要容器额外安装软件包
- ✅ 错误日志直接写入 Zabbix 服务端日志
- ✅ 配置变更即时生效，无需重启
- ✅ 官方镜像开箱即用

**局限性：**
- 如果需要复杂的邮件格式（HTML 模板、附件等），脚本方式更灵活

### 2.2 方式 B：脚本媒介（传统方式）

Zabbix 服务端在收到告警时，以 `zabbix` 用户执行 `告警脚本路径` 下的脚本：

```bash
/usr/lib/zabbix/alertscripts/send_email.sh \
  "{ALERT.SENDTO}" \
  "{ALERT.SUBJECT}" \
  "{ALERT.MESSAGE}"
```

**Web 配置路径：**

```
管理 → 媒介类型 → 创建媒介类型 → 脚本
```

| 字段 | 值 |
|------|-----|
| **类型** | `Script` |
| **脚本名称** | `send_163mail.sh` |
| **脚本参数** | `{ALERT.SENDTO}` |
| | `{ALERT.SUBJECT}` |
| | `{ALERT.MESSAGE}` |

**需要确保**：
- 脚本存在于 `告警脚本路径` 下（默认为 `/usr/lib/zabbix/alertscripts/`）
- 脚本有可执行权限（chmod 755）
- 脚本对 `zabbix` 用户可读可执行
- 容器内安装了脚本所需的依赖（openssl、curl、mail 等）

---

## 3. 告警脚本路径（AlertScriptsPath）详解

### 3.1 默认路径

```bash
# 编译时默认值
/usr/lib/zabbix/alertscripts

# 可在 zabbix_server.conf 中覆盖
AlertScriptsPath=/usr/lib/zabbix/alertscripts
```

### 3.2 查看实际路径

```bash
# 方法一：查看编译默认值
docker exec zabbix-server zabbix_server --help | grep AlertScriptsPath

# 方法二：查看配置文件
docker exec zabbix-server grep AlertScriptsPath /etc/zabbix/zabbix_server.conf

# 方法三：列出目录内容
docker exec zabbix-server ls -la /usr/lib/zabbix/alertscripts/
```

### 3.3 配置注意

- `AlertScriptsPath` 未设置时，使用编译默认值
- 脚本 **必须** 在这个目录下，子目录不生效
- 脚本需要有 `zabbix` 用户的执行权限

---

## 4. 排障清单

### 4.1 第一梯队：容器环境

```bash
# 1. 检查正在运行的镜像（官方 vs 自定义）
docker inspect zabbix-server | jq '.[0].Config.Image'

# 2. 检查告警脚本是否存在
docker exec zabbix-server ls -la /usr/lib/zabbix/alertscripts/

# 3. 检查必要工具
docker exec zabbix-server which openssl mail curl

# 4. 检查告警进程数配置
docker exec zabbix-server grep -E "^StartAlerters|^# StartAlerters" /etc/zabbix/zabbix_server.conf

# 5. 检查告警进程是否在运行
docker exec zabbix-server ps aux | grep -i alerter

# 6. 查看 Zabbix 服务端日志
docker exec zabbix-server tail -200 /var/log/zabbix/zabbix_server.log | grep -iE "alert|mail|script|send|error|fail"
```

### 4.2 第二梯队：网络与 SMTP

```bash
# 1. DNS 解析
docker exec zabbix-server nslookup smtp.163.com
# 或
docker exec zabbix-server getent hosts smtp.163.com

# 2. SMTP 端口可达性
docker exec zabbix-server timeout 5 bash -c \
  'echo "EHLO test" | openssl s_client -connect smtp.163.com:465 -quiet 2>/dev/null'

# 3. 全链路 SMTP 认证测试
docker exec zabbix-server bash -c '
{
  sleep 1
  echo "EHLO smtp.163.com"
  sleep 1
  echo "AUTH LOGIN"
  sleep 1
  echo "MTgzMjI1MzI2NDNAMTYzLmNvbQ=="   # base64（邮箱）
  sleep 1
  echo "WUFnRXgzNVlCQWhrQXc2Nw=="        # base64（密码）
  sleep 1
  echo "MAIL FROM:<your@163.com>"
  sleep 1
  echo "RCPT TO:<recipient@domain.com>"
  sleep 1
  echo "DATA"
  sleep 1
  echo "From: test@163.com"
  echo "To: recipient@domain.com"
  echo "Subject: SMTP 直连测试"
  echo ""
  echo "这是一封通过 openssl 发送的测试邮件"
  echo "."
  sleep 1
  echo "QUIT"
} | openssl s_client -connect smtp.163.com:465 -quiet 2>/dev/null'
```

### 4.3 第三梯队：Zabbix 配置

| 检查项 | 位置 | 确认标准 |
|--------|------|----------|
| 媒介类型已创建 | `管理 → 媒介类型` | 状态为 **已启用**，参数正确 |
| 动作已启用 | `配置 → 动作` | 状态为 **已启用** |
| 操作配置正确 | 动作 → 操作 | 选择了正确的 **用户 / 用户组** |
| 用户媒介已添加 | `管理 → 用户 → [用户] → 媒介` | 邮箱地址正确，状态 **已启用** |
| 事件已生成 | `监控 → 问题` | 存在活动问题 |
| 动作已触发 | `配置 → 动作 → [动作] → 事件` | 有执行记录 |

### 4.4 第四梯队：手工测试脚本

```bash
# 以 zabbix 用户执行脚本（模拟告警进程行为）
docker exec -it zabbix-server su - zabbix -c \
  '/usr/lib/zabbix/alertscripts/send_163mail.sh \
    "recipient@example.com" \
    "Zabbix 测试邮件" \
    "这是一封来自 Zabbix 容器的手工测试邮件"'
```

---

## 5. 常见错误及原因

### 5.1 日志错误对照

| Zabbix 服务端日志 | 原因 | 解决 |
|--------------------|------|------|
| `cannot execute [script.sh]: No such file or directory` | 脚本不在告警脚本路径下 | 检查脚本路径 |
| `cannot execute [script.sh]: Permission denied` | 脚本无执行权限 | `chmod 755 script.sh` |
| `alert handler failed with exit code 1` | 脚本返回非 0 退出码 | 手工执行脚本查看报错 |
| `failed to send email: Connection refused` | SMTP 端口不通 | 检查网络隧道 / 代理 / 防火墙 |
| `failed to send email: authentication failed` | 邮箱或密码错误 | 重新生成 SMTP 授权码 |
| `failed to send email: timeout` | SMTP 连接超时 | 检查网络 MTU / DNS |
| `Unable to send email to user "xxx"` | 用户没有配置媒介 | 检查用户 → 媒介 |
| `alerter #0 started` 但没有后续发送日志 | 告警进程数为 0 | 设置 `StartAlerters=3` |

### 5.2 脚本无输出的隐藏陷阱

在 Docker 中，以下问题会导致脚本静默失败：

```
s-nail（mailx）在容器中默认无配置文件 → 找不到 SMTP 服务器
openssl CA 证书路径不完整               → TLS 握手失败
DNS 解析超时                           → 域名查不到
/proc 挂载限制                         → 部分工具行为异常
```

---

## 6. 常见容器部署错误

### 6.1 Docker Compose 使用官方镜像而非自定义镜像

```yaml
# ❌ 错误：官方镜像没有告警脚本
zabbix-server:
  image: zabbix/zabbix-server-pgsql:7.0.28-centos

# ✅ 正确：使用自定义构建的镜像
zabbix-server:
  build:
    context: .
    dockerfile: Dockerfile.server
  image: zabbix/zabbix-server-pgsql:7.0.28-custom
```

### 6.2 重新构建后未重建容器

```bash
# 只拉取不构建
docker compose pull
docker compose up -d

# ✅ 需要先构建
docker compose build zabbix-server
docker compose up -d
```

### 6.3 使用内置 SMTP 类型但镜像没有安装 s-nail

内置 SMTP 类型 **不需要** s-nail，它走的是 Zabbix 服务端内部的 SMTP 客户端，与操作系统邮件命令无关。这是它比脚本方式更可靠的原因之一。

---

## 7. 推荐配置方案

### 方案 A：内置 SMTP（首选，零依赖）

```yaml
# docker-compose.yml — 无需改变，官方镜像即可
zabbix-server:
  image: zabbix/zabbix-server-pgsql:7.0.28-centos
```

Web 配置：
```
管理 → 媒介类型 → 创建媒介类型 → Email
  SMTP 服务器:       smtp.163.com
  端口:              465
  连接加密:          SSL/TLS
  认证:              用户名和密码
  用户名:            your@163.com
  密码:              <SMTP 授权码>
```

### 方案 B：自定义镜像 + 脚本

```yaml
# docker-compose.yml
zabbix-server:
  build:
    context: .
    dockerfile: Dockerfile.server
  image: zabbix/zabbix-server-pgsql:7.0.28-custom
```

```dockerfile
# Dockerfile.server
FROM zabbix/zabbix-server-pgsql:7.0.28-centos
USER root
RUN microdnf install -y s-nail openssl
COPY send_163mail.sh /usr/lib/zabbix/alertscripts/
RUN chmod 755 /usr/lib/zabbix/alertscripts/send_163mail.sh
USER zabbix
```

Web 配置：
```
管理 → 媒介类型 → 创建媒介类型 → 脚本
  类型:        Script
  脚本名称:    send_163mail.sh
  脚本参数:    {ALERT.SENDTO}
               {ALERT.SUBJECT}
               {ALERT.MESSAGE}
```

---

## 8. Base64 编码速查

SMTP AUTH LOGIN 需要 Base64 编码：

```bash
# 编码邮箱
echo -n "your_email@163.com" | base64

# 编码密码（SMTP 授权码）
echo -n "your_auth_code" | base64

# 解码
echo "MTgzMjI1MzI2NDNAMTYzLmNvbQ==" | base64 -d
```

---

## 附录：send_163mail.sh 参考脚本

```bash
#!/bin/bash
# Zabbix 163 邮箱告警脚本 — 通过 openssl SMTP 发送
TO="$1"
SUBJECT="$2"
BODY="$3"

# 通过 openssl 发送 SMTP 邮件
{
  sleep 2
  echo "EHLO smtp.163.com"
  sleep 1
  echo "AUTH LOGIN"
  sleep 1
  echo "MTgzMjI1MzI2NDNAMTYzLmNvbQ=="
  sleep 1
  echo "WUFnRXgzNVlCQWhrQXc2Nw=="
  sleep 1
  echo "MAIL FROM:<18322532643@163.com>"
  sleep 1
  echo "RCPT TO:<$TO>"
  sleep 1
  echo "DATA"
  sleep 1
  echo "From: Zabbix <18322532643@163.com>"
  echo "To: $TO"
  echo "Subject: $SUBJECT"
  echo "Content-Type: text/plain; charset=UTF-8"
  echo "MIME-Version: 1.0"
  echo ""
  echo "$BODY"
  echo "."
  sleep 1
  echo "QUIT"
} | openssl s_client -connect smtp.163.com:465 -quiet 2>/dev/null

# openssl 即使成功也返回非零退出码；始终返回 0
exit 0
```

---

## 9. 完整示例：Web 服务器 CPU 负载告警

> 场景：监控 `web-01` 服务器的 CPU 负载，超过 80% 时发送邮件通知运维人员

### 9.1 环境信息

| 项目 | 值 |
|------|-----|
| 主机名 | `web-01` |
| 监控项 | `system.cpu.util[,idle]`（CPU 空闲率） |
| 触发器 | CPU 空闲率 < 20%（即负载 > 80%） |
| 通知方式 | 163 邮箱 SMTP |
| 收件人 | `ops@example.com` |
| 严重级别 | `警告` |

### 9.2 配置步骤

#### 步骤 1：配置媒介类型

```
管理 → 媒介类型 → 创建媒介类型 → Email
```

参数填写：

```
名称:               163 邮箱
SMTP 服务器:        smtp.163.com
SMTP 服务器端口:    465
SMTP HELO:          smtp.163.com
连接加密:           SSL/TLS
认证:               用户名和密码
用户名:             ops-notify@163.com
密码:               <SMTP 授权码>

描述:               用于生产环境告警通知
已启用:             ✅
```

点击 **添加** 后，列表中出现状态为 **已启用** 的 `163 邮箱` 媒介。

#### 步骤 2：配置用户媒介

```
管理 → 用户 → 点击 "张三" → 媒介 → 添加
```

```
媒介类型:     163 邮箱
收件人:       ops@example.com
当启用时:     ✅
严重程度:     ✅ 未分类 ✅ 信息 ✅ 警告 ✅ 一般严重 ✅ 严重 ✅ 灾难
状态:         ✅ 已启用
```

#### 步骤 3：配置动作

```
配置 → 动作 → 创建动作 → 触发器动作
```

**动作 选项卡：**

```
名称:       Web 服务器 CPU 负载告警
条件:       A  主机组 = Linux servers
条件:       B  触发器严重级别 ≥ 警告
条件类型:   全部满足（AND）
已启用:     ✅
```

**操作 选项卡：**

```
默认操作步骤持续时间:   60s
操作:

  步骤 1 (0-1):
    发送到用户:   张三     → 仅通过: 163 邮箱
    仅送到:       163 邮箱

  步骤 2 (1-10):
    发送到用户组: 运维组   → 仅通过: 163 邮箱
    仅送到:       163 邮箱
```

**恢复操作 选项卡：**

```
操作:
  发送到用户:   张三     → 仅通过: 163 邮箱
  发送到用户组: 运维组   → 仅通过: 163 邮箱
```

#### 步骤 4：配置触发器

```
配置 → 主机 → web-01 → 触发器 → 创建触发器
```

```
名称:       web-01 CPU 负载过高
严重级别:   警告
表达式:     {web-01:system.cpu.util[,idle].last()}<20
```

### 9.3 告警触发全流程演示

下面模拟一次完整的告警触发过程：

```
 时间轴
 ──────

 10:00:00  web-01 CPU 空闲率跌至 15%（低于阈值 20%）
          ↓
 10:00:01  Zabbix 服务端内部事件引擎生成事件：
           事件 ID: 187234
           事件来源: TRIGGERS
           事件对象: 18765 (触发器 "web-01 CPU 负载过高")
           事件值: PROBLEM
          ↓
 10:00:01  事件匹配动作 "Web 服务器 CPU 负载告警"：
           条件 A: 主机组 = Linux servers         ✅ 匹配
           条件 B: 触发器严重级别 ≥ 警告            ✅ 匹配（级别为警告）
           动作已启用                                ✅
          ↓
 10:00:02  动作命中 → 执行操作步骤 1：
           查找用户 "张三" 的媒介 "163 邮箱"
           收件人: ops@example.com
          ↓
 10:00:02  告警管理器将发送任务加入队列
           告警队列: [ {收件人, 主题, 正文} ]
          ↓
 10:00:02  告警进程（Alerter #2）从队列取出任务
          ↓
 10:00:02  告警进程执行内置 SMTP 客户端：
           → 连接 smtp.163.com:465
           → TLS 握手
           → AUTH LOGIN 认证
           → MAIL FROM:<ops-notify@163.com>
           → RCPT TO:<ops@example.com>
           → DATA
           → QUIT
          ↓
 10:00:03  SMTP 服务器接受邮件，返回 250 OK
          ↓
 10:00:03  日志写入：
           [信息] 已发送邮件 "PROBLEM: web-01 CPU 负载过高" 至 ops@example.com
          ↓
 10:00:05  ops@example.com 收到告警邮件
```

### 9.4 收到的告警邮件内容

**问题 邮件：**

```
发件人:   Zabbix <ops-notify@163.com>
收件人:   ops@example.com
主题:     PROBLEM: web-01 CPU 负载过高

────── 邮件正文 ──────

告警主机:   web-01 (192.168.1.100)
告警时间:   2026-07-09 10:00:00 CST
告警等级:   警告
告警信息:   CPU 负载过高（当前值：15%）
告警ID:     187234

当前状态:   PROBLEM
持续时间:   1m 30s

最近值:
  CPU 空闲率: 15% (4m 平均: 18%)

触发器表达式:
  {web-01:system.cpu.util[,idle].last()}<20

─────────────────────
```

**恢复 邮件：**

```
主题:     OK: web-01 CPU 负载过高

────── 邮件正文 ──────

告警主机:   web-01 (192.168.1.100)
恢复时间:   2026-07-09 10:15:00 CST
告警等级:   警告
告警ID:     187234

当前状态:   OK
持续时间:   15m 30s

最近值:
  CPU 空闲率: 65% (4m 平均: 52%)

─────────────────────
```

### 9.5 各环节日志对照

```
Zabbix 服务端日志（/var/log/zabbix/zabbix_server.log）：

 10:00:00.123 [触发器] 评估触发器 "web-01 CPU 负载过高": PROBLEM
 10:00:00.234 [事件]    创建事件 ID 187234 (PROBLEM)
 10:00:00.345 [动作]    动作 "Web 服务器 CPU 负载告警" 开始处理事件 187234
 10:00:00.456 [动作]    执行操作步骤 1: 发送通知给 "张三"
 10:00:00.567 [告警]    发送邮件至 ops@example.com，标题 "PROBLEM: web-01 CPU 负载过高"
 10:00:03.789 [告警]    已成功发送邮件至 ops@example.com
```

### 9.6 手工验证各环节

```bash
# 1. 验证触发器
docker exec zabbix-server zabbix_get -s 192.168.1.100 -k system.cpu.util[,idle]

# 2. 验证最近事件
#     监控 → 问题 → 确认看到 web-01 的 CPU 问题

# 3. 验证动作是否触发
#     配置 → 动作 → 点击 "Web 服务器 CPU 负载告警" → 事件
#     确认有 PROBLEM 事件的执行记录

# 4. 验证服务端日志
docker exec zabbix-server tail -100 /var/log/zabbix/zabbix_server.log | grep "187234"

# 5. 手工测试邮件发送
docker exec zabbix-server su - zabbix -c \
  '/usr/lib/zabbix/alertscripts/send_163mail.sh \
    "ops@example.com" \
    "手工测试：Zabbix 告警脚本" \
    "这是一封手工触发的测试邮件，模拟告警进程行为"'

# 6. 模拟恢复
#     在主机 web-01 上降低负载，等待触发器自动恢复
#     或使用 zabbix_get 验证当前值已恢复正常
```

### 9.7 常见故障模拟与排查

| 故障场景 | 触发方式 | 日志表现 | 排查命令 |
|----------|----------|----------|----------|
| 脚本权限错误 | `chmod 644 send_163mail.sh` | `Permission denied` | `ls -la /usr/lib/zabbix/alertscripts/` |
| SMTP 密码错误 | 改错密码 | `authentication failed` | `openssl s_client` 手工认证测试 |
| 网络不通 | `iptables -A OUTPUT -p tcp --dport 465 -j DROP` | `Connection refused/timeout` | `telnet smtp.163.com 465` |
| 用户未配媒介 | 不配置用户媒介 | `Unable to send email to user "张三"` | `管理 → 用户 → 媒介` |
| 告警进程数为 0 | `StartAlerters=0` | 无任何告警日志 | `grep StartAlerters /etc/zabbix/zabbix_server.conf` |
| 动作已禁用 | 不勾选"已启用" | 事件不触发动作 | `配置 → 动作 → 状态列` |
| 触发器表达式错误 | 写错表达式 | 触发器状态为"未知" | `配置 → 主机 → 触发器 → 检查表达式` |
