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
 * 致命错误响应类。
 *
 * 当控制器遇到无法恢复的致命错误时（如输入校验返回 VALIDATION_FATAL_ERROR），
 * 返回此响应对象，调度器会将用户重定向到系统警告页面。
 *
 * 构造时自动设置目标地址为 'zabbix.php?action=system.warning'，
 * 该 action 对应的 CControllerSystemWarning 会展示详细的错误信息。
 */
class CControllerResponseFatal extends CControllerResponse {

	/**
	 * 构造函数：自动将重定向目标设置为系统警告页面。
	 */
	public function __construct() {
		$this->location = 'zabbix.php?action=system.warning';
	}
}
