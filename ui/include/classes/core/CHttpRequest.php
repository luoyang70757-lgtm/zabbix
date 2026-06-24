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
 * HTTP 请求封装类
 *
 * 提供对 HTTP 请求的统一访问接口，封装了请求方法、请求头、请求体、URL 参数、
 * PATH_INFO、认证 Bearer Token 等信息的读取。
 *
 * 设计要点：
 * - 从 $_SERVER 超全局变量中解析 HTTP 头信息
 * - 处理 PHP 对 HTTP 头的命名转换（HTTP_ 前缀 + 下划线命名）
 * - 额外收集不以 HTTP_ 开头的关键头（如 CONTENT_TYPE、AUTHORIZATION）
 * - 支持通过 getallheaders() 和 $_SERVER 两种方式获取请求头
 *
 * 在请求生命周期中的角色：
 * - 在 API 模式下，CJsonRpc 使用它来获取认证头和请求方法
 * - 在路由器（CRouter）中使用它解析 PATH_INFO
 *
 * 认证相关：
 * - getAuthBearerValue() 解析 Authorization: Bearer <token> 头，用于 API 认证
 */
class CHttpRequest {

	/**
	 * 不在 $_SERVER 中以 HTTP_ 为前缀的额外 HTTP 头名称（必须为大写）。
	 */
	private array $extra_headers = ['CONTENT_TYPE', 'CONTENT_LENGTH', 'AUTHORIZATION', 'PATH_INFO'];

	private $body;
	private $method;
	private $protocol;
	private $request_method;
	private $headers;
	private $raw;

	/**
	 * Retrieve HTTP Body.
	 *
	 * @param array $extra_headers  Additional HTTP headers to retrieve.
	 */
	public function __construct(array $extra_headers = []) {
		$this->retrieveHeaders($extra_headers);
		$this->body = @file_get_contents('php://input');
	}

	/**
	 * Retrieve HTTP request headers from the $_SERVER super global variable.
	 *
	 * @param array $extra_headers  Additional headers to retrieve.
	 */
	public function retrieveHeaders(array $extra_headers = []): void {
		if ($extra_headers) {
			$this->extra_headers = array_unique(
				array_merge($this->extra_headers, array_map('strtoupper', $extra_headers))
			);
		}

		if (isset($_SERVER['HTTP_METHOD'])) {
			$this->method = $_SERVER['HTTP_METHOD'];
			unset($_SERVER['HTTP_METHOD']);
		}
		else {
			$this->method = isset($_SERVER['REQUEST_METHOD']) ? $_SERVER['REQUEST_METHOD'] : false;
		}

		$this->protocol = isset($_SERVER['SERVER_PROTOCOL']) ? $_SERVER['SERVER_PROTOCOL'] : false;
		$this->request_method = isset($_SERVER['REQUEST_METHOD']) ? $_SERVER['REQUEST_METHOD'] : false;

		$this->headers = [];

		if (function_exists('getallheaders')) {
			$headers = array_change_key_case(getallheaders(), CASE_UPPER);

			if (array_key_exists('AUTHORIZATION', $headers)) {
				$this->headers['AUTHORIZATION'] = $headers['AUTHORIZATION'];
			}
		}

		foreach (array_change_key_case($_SERVER, CASE_UPPER) as $i => $value) {
			if (strpos($i, 'HTTP_') === 0 || in_array($i, $this->extra_headers)) {
				$name = str_replace(['HTTP_', '_'], ['', '-'], $i);
				$this->headers[$name] = $value;
			}
		}
	}

	/**
	 * Retrieve HTTP Method
	 */
	public function method() {
		return $this->method;
	}

	/**
	 * Retrieve HTTP Body
	 */
	public function body() {
		return $this->body;
	}

	/**
	 * Retrieve an HTTP Header
	 * @param string Case-Insensitive HTTP Header Name (eg: "User-Agent")
	 */
	public function header($name) {
		$name = strtoupper($name);
		return isset($this->headers[$name]) ? $this->headers[$name] : false;
	}

	/**
	 * Retrieve all HTTP Headers
	 * @return array HTTP Headers
	 */
	public function headers() {
		return $this->headers;
	}

	/**
	 * 从 Authorization 头中提取 Bearer Token 值。
	 *
	 * 用于 API 认证：客户端通过 HTTP Header "Authorization: Bearer <token>" 传递访问令牌。
	 * 仅当认证方式为 Bearer 且前缀匹配 ZBX_API_HEADER_AUTHENTICATE_PREFIX 时返回令牌。
	 *
	 * @return string|null  成功返回 token 字符串，失败返回 null
	 */
	public function getAuthBearerValue() {
		$auth = $this->header('AUTHORIZATION');

		if (is_string($auth) && substr($auth, 0, 7) === ZBX_API_HEADER_AUTHENTICATE_PREFIX) {
			return substr($auth, 7);
		}

		return null;
	}

	/**
	 * Get request PATH-INFO segment by index. Return empty string if non-existing index requested.
	 *
	 * @param int $index  PATH-INFO segment index.
	 *
	 * @return string
	 */
	public function getPathInfoSegment(int $index): string {
		$pathinfo_segments = explode('/', substr($this->header('PATH-INFO'), 1));
		return array_key_exists($index, $pathinfo_segments) ? $pathinfo_segments[$index] : '';
	}

	/**
	 * Get argument passed in $_GET. Returns default value when argument not set.
	 *
	 * @param string $name     Argument's name.
	 * @param mixed  $default  Default value to return when requested argument not set.
	 *
	 * @return mixed
	 */
	public function getUrlArgument(string $name, $default = null) {
		return array_key_exists($name, $_GET) ? $_GET[$name] : $default;
	}

	/**
	 * Checks if argument exists in $_GET request.
	 *
	 * @param string $name  Argument's name.
	 *
	 * @return bool
	 */
	public function hasUrlArgument(string $name): bool {
		return array_key_exists($name, $_GET);
	}

	/**
	 * Return Raw HTTP Request (note: This is incomplete)
	 * @param bool ReBuild the Raw HTTP Request
	 */
	public function raw($refresh = false) {
		if (isset($this->raw) && !$refresh) {
			return $this->raw; // return cached
		}

		$headers = $this->headers();
		$this->raw = $this->method."\r\n";

		foreach ($headers as $i=>$header) {
			$this->raw .= $i.': '.$header."\r\n";
		}

		$this->raw .= "\r\n".$this->body;

		return $this->raw;
	}
}
