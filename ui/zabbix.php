<?php
/*
** Copyright (C) 2001-2026 Zabbix SIA
**
** This program is free software: you can redistribute it and/or modify it under the terms of
** the GNU Affero General Public License as published by the Free Software Foundation, version 3.
**
** This program is distributed in the hope that it will be useful, but WITHOUT ANY WARRANTY;
** without even the implied warranty of MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
** See the GNU Affero General Public License for more details.
**
** You should have received a copy of the GNU Affero General Public License along with this program.
** If not, see <https://www.gnu.org/licenses/>.
**/


/**
 * Zabbix 主应用入口（Front Controller）
 *
 * 这个文件是 Zabbix 前端所有非登录页面的统一入口。所有请求
 * （比如查看主机、图表、监控项、仪表盘等）都先经由 nginx/Apache
 * 重写到这个文件，然后由它启动整个 Zabbix 应用。
 *
 * 它的唯一职责就是加载 config.inc.php，其中会调用：
 *   APP::getInstance()->run(APP::EXEC_MODE_DEFAULT);
 *
 * 执行流程（在 config.inc.php → APP::run() 内部）：
 *   1. 初始化：加载配置、连接数据库、启动会话、初始化认证
 *   2. 加载模块：CModuleManager 扫描 modules/ 目录下所有第三方模块
 *   3. 运行模块：调用每个 Module::init()，注册菜单项
 *   4. 路由匹配：根据 ?action=xxx 参数匹配到对应的 CController
 *   5. 执行控制器：init → checkInput → checkPermissions → doAction
 *   6. 渲染响应：根据控制器返回的响应类型，渲染视图或输出 JSON
 *
 * 这是一个极简的门面文件——自身不包含任何业务逻辑，
 * 所有工作都委托给 include/config.inc.php 和 ZBase 框架。
 *
 * @see    include/config.inc.php  应用启动文件
 * @see    include/classes/core/ZBase.php  框架核心，包含 run() 方法
 */

// 加载应用启动文件：完成数据库连接、会话初始化、模块加载、
// 路由分发、控制器执行、响应渲染等全部流程。
require_once dirname(__FILE__).'/include/config.inc.php';
