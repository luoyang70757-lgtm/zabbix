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


if (version_compare(PHP_VERSION, '8.0.0', '<')) {
	echo sprintf('Minimum required PHP version is %1$s.', '8.0.0');
	exit;
}

require_once dirname(__FILE__).'/ZBase.php';

/**
 * Zabbix 前端应用程序主入口类
 *
 * APP 是 ZBase 的轻量级包装类，作为 Zabbix 前端整个请求生命周期的顶层入口。
 * 它继承自 ZBase，开发者可以在此扩展或覆盖 ZBase 的方法来实现自定义功能。
 *
 * 在请求生命周期中的角色：
 * 1. index.php / zabbix.php 入口文件 require 此文件
 * 2. 进行 PHP 版本检查（>= 8.0.0）
 * 3. 实例化 APP 并调用 run() 启动整个前端框架
 *
 * 注意：此文件同时负责 PHP 最低版本检查，如果不符合要求则直接退出。
 */
class APP extends ZBase {

}
