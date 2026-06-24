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
 * Zabbix API 异常类。
 *
 * 所有 API 调用错误都通过此异常抛出，包含错误码和错误消息。
 * 错误码使用 ZBX_API_ERROR_* 常量（如 ZBX_API_ERROR_INTERNAL、ZBX_API_ERROR_PARAMETERS 等）。
 */
class APIException extends Exception {

	/**
	 * 构造函数。
	 *
	 * @param int    $code    错误码，默认为 ZBX_API_ERROR_INTERNAL（内部错误）
	 * @param string $message 错误消息
	 */
	public function __construct($code = ZBX_API_ERROR_INTERNAL, $message = '') {
		parent::__construct($message, $code);
	}
}
