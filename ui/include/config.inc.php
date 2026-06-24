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
 * Zabbix 应用启动文件（Bootstrap）
 *
 * 这是整个 Zabbix 前端的核心引导文件，由 index.php 和 zabbix.php
 * 两个入口文件引入。它负责：
 *   1. 加载 APP 类（继承自 ZBase 框架核心）
 *   2. 启动应用程序（APP::run）
 *   3. 捕获启动过程中的各类异常，渲染友好的错误页面
 *   4. 初始化全局 $page 变量（页面标题、类型、菜单等元数据）
 *
 * 启动模式：
 *   APP::EXEC_MODE_DEFAULT  — 正常 Web 请求（默认）
 *   APP::EXEC_MODE_SETUP    — 安装/配置向导
 *   APP::EXEC_MODE_API      — JSON-RPC API 请求
 *
 * @see include/classes/core/APP.php  APP 类（继承 ZBase）
 * @see include/classes/core/ZBase.php  框架核心（run 方法在此）
 */

// 加载 APP 类。APP 继承 ZBase，ZBase 中包含了自动加载器（CAutoloader），
// 后续所有类的加载都由自动加载器按命名空间处理。
require_once dirname(__FILE__).'/classes/core/APP.php';

// ─────────────────────────────────────────────────
// 启动应用
// APP::getInstance() 是单例模式，确保全局只有一个应用实例
// run() 方法执行完整请求生命周期：
//   init → loadModules → runModules → processRequest → processResponse
// ─────────────────────────────────────────────────
try {
	APP::getInstance()->run(APP::EXEC_MODE_DEFAULT);
}

// ── 异常处理：数据库连接失败 ──
// 可能是数据库服务未启动、用户名/密码错误、网络不通等问题
catch (DBException $e) {
	echo (new CView('general.warning', [
		'header' => 'Database error',
		'messages' => [$e->getMessage()],
		'theme' => ZBX_DEFAULT_THEME
	]))->getOutput();

	exit;
}

// ── 异常处理：配置文件问题 ──
// 可能是 conf/zabbix.conf.php 不存在、格式错误、Vault 连接失败
catch (ConfigFileException $e) {
	switch ($e->getCode()) {
		// 配置文件未找到 → 重定向到安装向导
		case CConfigFile::CONFIG_NOT_FOUND:
			redirect('setup.php');
			exit;

		// 配置文件存在但有语法/配置错误
		case CConfigFile::CONFIG_ERROR:
			echo (new CView('general.warning', [
				'header' => 'Configuration file error',
				'messages' => [$e->getMessage()],
				'theme' => ZBX_DEFAULT_THEME
			]))->getOutput();

			exit;

		// Vault（密钥管理）连接失败
		case CConfigFile::CONFIG_VAULT_ERROR:
			echo (new CView('general.warning', [
				'header' => _('Vault connection failed.'),
				'messages' => [$e->getMessage()],
				'theme' => ZBX_DEFAULT_THEME
			]))->getOutput();

			exit;
	}
}

// ── 异常处理：其他未预料到的运行时错误 ──
catch (Exception $e) {
	echo (new CView('general.warning', [
		'header' => $e->getMessage(),
		'messages' => [],
		'theme' => ZBX_DEFAULT_THEME
	]))->getOutput();

	exit;
}

// ─────────────────────────────────────────────────
// 应用启动成功后的初始化
// ─────────────────────────────────────────────────

// 启动性能分析器（用于开发调试，记录各阶段的耗时）
CProfiler::getInstance()->start();

// 初始化全局页面元数据变量。
// 后续各个控制器和视图会往 $page 中填充 title、file、scripts 等字段，
// Zabbix 的页面外壳（page_header / page_footer）根据这些数据渲染完整 HTML。
global $page;

$page = [
	'title' => null,     // 页面标题（<title> 标签内容）
	'file' => null,      // 当前页面文件名（用于权限校验、菜单高亮等）
	'scripts' => null,   // 需要额外引入的 JS 文件列表
	'type' => null,      // 页面类型（影响布局渲染方式）
	'menu' => null       // 当前激活的菜单项
];
