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
 * API 客户端抽象基类。
 *
 * 定义了调用 API 服务的统一接口。子类（如 CLocalApiClient）实现具体的调用逻辑。
 * 所有 API 调用最终都通过 callMethod() 方法执行，返回 CApiClientResponse 响应对象。
 */
abstract class CApiClient {

	/**
	 * 调用指定的 API 服务方法并返回响应。
	 *
	 * @param string $api             API 服务名称（如 'host', 'item', 'user' 等）
	 * @param string $method          要调用的方法名（如 'get', 'create', 'update', 'delete' 等）
	 * @param array  $params          传递给 API 方法的参数数组
	 * @param array  $auth            认证信息
	 * @param int    $auth['type']    认证类型：CJsonRpc::AUTH_TYPE_PARAM（参数传递）、
	 *                                CJsonRpc::AUTH_TYPE_HEADER（Header 传递）、
	 *                                CJsonRpc::AUTH_TYPE_COOKIE（Cookie 传递）
	 * @param string $auth['auth']    认证令牌（session ID 或 API token）
	 *
	 * @return CApiClientResponse     封装了调用结果的响应对象
	 */
	abstract public function callMethod(string $api, string $method, array $params, array $auth);
}
