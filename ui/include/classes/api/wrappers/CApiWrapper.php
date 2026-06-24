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
 * API 包装器基类。
 *
 * 作为调用 API 服务的客户端包装器，通过 PHP 魔术方法 __call 拦截 API 方法调用。
 * 使用示例：$wrapper->get(['output' => 'extend']) 实际执行的是 callMethod('get', $params)。
 *
 * 子类 CFrontendApiWrapper 添加了 Profiling 和错误格式化等前端特定处理。
 */
class CApiWrapper {

	/**
	 * 当前使用的 API 服务名称（如 'host', 'item' 等）。
	 *
	 * @var string
	 */
	public $api;

	/**
	 * 认证信息，包含认证类型和认证令牌。
	 *
	 * @var array
	 */
	public $auth;

	/**
	 * 底层的 API 客户端（如 CLocalApiClient）。
	 *
	 * @var CApiClient
	 */
	protected $client;

	/**
	 * 构造函数。
	 *
	 * @param CApiClient $client 要使用的 API 客户端
	 */
	public function __construct(CApiClient $client) {
		$this->setClient($client);
	}

	/**
	 * 设置 API 客户端。
	 *
	 * @param CApiClient $client
	 */
	public function setClient(CApiClient $client) {
		$this->client = $client;
	}

	/**
	 * 获取 API 客户端。
	 *
	 * @return CApiClient
	 */
	public function getClient() {
		return $this->client;
	}

	/**
	 * PHP 魔术方法 - 拦截对 API 方法的调用。
	 * 例如 $wrapper->get(['output' => 'extend']) 会转换为 callMethod('get', $params)。
	 *
	 * @param string $method  API 方法名（如 get、create、update、delete）
	 * @param array  $params  API 方法参数
	 *
	 * @return CApiClientResponse
	 */
	public function __call($method, array $params) {
		return $this->callMethod($method, reset($params));
	}

	/**
	 * 预处理并调用客户端方法。可在子类中重写以添加额外处理。
	 *
	 * @param string $method  API 方法名
	 * @param array  $params  API 方法参数
	 *
	 * @return CApiClientResponse
	 */
	protected function callMethod($method, array $params) {
		return $this->callClientMethod($method, $params);
	}

	/**
	 * 调用底层客户端的 API 方法并返回结果。
	 *
	 * @param string $method  API 方法名
	 * @param array  $params  API 方法参数
	 *
	 * @return CApiClientResponse
	 */
	protected function callClientMethod($method, array $params) {
		return $this->client->callMethod($this->api, $method, $params, $this->auth);
	}
}
