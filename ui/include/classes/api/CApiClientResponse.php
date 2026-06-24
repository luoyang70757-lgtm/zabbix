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
 * API 客户端响应类。
 *
 * 封装 API 调用的返回结果，包含以下信息：
 * - data:        服务方法返回的业务数据
 * - errorCode:   错误码（0 表示成功）
 * - errorMessage: 错误消息
 * - debug:       调试信息（调用栈等）
 *
 * 由 CApiClient 子类在执行 API 方法后填充并返回给调用方。
 */
class CApiClientResponse {

	/**
	 * 服务方法返回的数据。
	 *
	 * @var mixed
	 */
	public $data;

	/**
	 * 错误码。0 表示调用成功。
	 *
	 * @var	int
	 */
	public $errorCode;

	/**
	 * 错误消息。
	 *
	 * @var	string
	 */
	public $errorMessage;

	/**
	 * 调试信息（仅在调试模式开启时填充）。
	 *
	 * @var	array
	 */
	public $debug;
}
