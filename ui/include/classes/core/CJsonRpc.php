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
 * Zabbix JSON-RPC 2.0 协议处理器
 *
 * 负责解析、验证和执行 JSON-RPC 2.0 格式的 API 请求，并生成符合规范的 JSON-RPC 响应。
 * 支持单次请求、批量请求（数组格式）和通知（无 id 字段的请求）。
 *
 * 认证方式（按优先级从高到低）：
 * - AUTH_TYPE_HEADER (2): 从 Authorization: Bearer <token> HTTP 头获取
 * - AUTH_TYPE_PARAM (1): 从 JSON-RPC 请求的 auth 参数获取（已废弃）
 * - AUTH_TYPE_COOKIE (3): 从加密 Cookie 会话中提取 session ID（兜底方案）
 *
 * 错误码映射：
 * - Zabbix 内部 API 错误码（ZBX_API_ERROR_*）映射到标准 JSON-RPC 错误码
 * - 对非超级管理员用户隐藏数据库错误细节（安全考虑）
 *
 * 协议规范：
 * - 通知请求（无 "id" 字段）不返回响应
 * - 批量请求按顺序处理，返回对应结果数组
 * - 空 id 的通知请求必须被响应（JSON 解析错误时）
 *
 * 在请求生命周期中的角色：
 * - API 模式入口（api_jsonrpc.php）创建 CJsonRpc 实例并调用 execute()
 * - 调用 CApiClient 执行具体的 API 方法
 */
class CJsonRpc {

	/** JSON-RPC 协议版本 */
	const VERSION = '2.0';

	/** @var int 前端认证类型（通过登录会话） */
	public const AUTH_TYPE_FRONTEND = 0;
	/** @var int 参数认证类型（通过请求参数中的 auth 字段） */
	public const AUTH_TYPE_PARAM = 1;
	/** @var int HTTP 头认证类型（通过 Authorization: Bearer header） */
	public const AUTH_TYPE_HEADER = 2;
	/** @var int Cookie 认证类型（通过加密会话 Cookie） */
	public const AUTH_TYPE_COOKIE = 3;

	/**
	 * 用于执行 API 请求的客户端实例。
	 *
	 * @var CApiClient
	 */
	protected $apiClient;

	/** @var array JSON-RPC 响应列表 */
	private $_response;
	/** @var array JSON-RPC 错误码定义表 */
	private $_error_list;
	/** @var array Zabbix 内部错误码到 JSON-RPC 错误码的映射 */
	private $_zbx2jsonErrors;
	/** @var array 解码后的 JSON-RPC 请求数据 */
	private $_jsonDecoded;

	/**
	 * 构造函数。
	 *
	 * @param CApiClient $apiClient  API 客户端实例
	 * @param string     $data       原始 JSON-RPC 请求体
	 */
	public function __construct(CApiClient $apiClient, $data) {
		$this->apiClient = $apiClient;

		$this->initErrors();

		$this->_response = [];
		$this->_jsonDecoded = json_decode($data, true);
	}

	/**
	 * 执行 API 请求的主方法。
	 *
	 * 处理流程：
	 * 1. JSON 解析错误检查（语法错误 -> -32700）
	 * 2. 空请求检查（无效请求 -> -32600）
	 * 3. 遍历每个请求调用（zbx_toArray 统一处理单请求和批量请求）
	 * 4. 确定认证方式（Header > Param > Cookie）
	 * 5. 调用 API 客户端执行方法
	 * 6. 处理响应：批量请求返回数组，单次请求返回对象
	 *
	 * 通知处理：所有响应项为 null 时（全部为通知请求），返回空字符串
	 *
	 * @param CHttpRequest $request  HTTP 请求对象
	 *
	 * @return string JSON 编码的响应
	 */
	public function execute(CHttpRequest $request) {
		// JSON 解析错误
		if (json_last_error()) {
			$this->jsonError([], '-32700', null, null, true);
			return json_encode($this->_response[0], JSON_UNESCAPED_SLASHES);
		}

		// 空请求
		if (!is_array($this->_jsonDecoded) || $this->_jsonDecoded === []) {
			$this->jsonError([], '-32600', null, null, true);
			return json_encode($this->_response[0], JSON_UNESCAPED_SLASHES);
		}

		// zbx_toArray 统一处理单请求和批量请求
		foreach (zbx_toArray($this->_jsonDecoded) as $call) {
			if (!$this->validate($call)) {
				continue;
			}

			// 默认使用参数认证
			$auth = [
				'type' => self::AUTH_TYPE_PARAM,
				'auth' => $call['auth']
			];

			// 解析 API 服务名和方法名（如 "item.get" -> api="item", method="get"）
			list($api, $method) = explode('.', $call['method']) + [1 => ''];

			// 认证优先级：Bearer Token > Cookie 会话
			$header = $request->getAuthBearerValue();
			if ($header != null) {
				$auth = [
					'type' => self::AUTH_TYPE_HEADER,
					'auth' => $header
				];
			}
			elseif ($call['auth'] === null) {
				// auth 参数为 null 时，回退到 Cookie 会话认证
				$session = new CEncryptedCookieSession();

				$auth = [
					'type' => self::AUTH_TYPE_COOKIE,
					'auth' => $session->extractSessionId()
				];
			}

			$result = $this->apiClient->callMethod($api, $method, $call['params'], $auth);

			$this->processResult($call, $result);
		}

		// 如果所有响应都是 null（全部为通知请求），返回空字符串
		if ($this->_response === array_fill(0, count($this->_response), null)) {
			return '';
		}

		// 如果原始请求是数字索引数组（批量请求），返回数组响应
		if (is_array($this->_jsonDecoded)
				&& array_keys($this->_jsonDecoded) === range(0, count($this->_jsonDecoded) - 1)) {
			// 过滤掉 null 响应（通知请求不返回），并重置索引
			return json_encode(array_values(array_filter($this->_response)), JSON_UNESCAPED_SLASHES);
		}

		return ($this->_response[0] !== null) ? json_encode($this->_response[0], JSON_UNESCAPED_SLASHES) : '';
	}

	/**
	 * 验证 JSON-RPC 请求的格式是否符合规范。
	 *
	 * 验证字段：jsonrpc（必须为 "2.0"）、method（必填）、params（必填）、
	 * auth（已废弃，可选允许 null）、id（可选）
	 *
	 * @param array &$call  请求数据（引用传递，验证过程中可能被修改）
	 *
	 * @return bool  验证通过返回 true
	 */
	public function validate(&$call) {
		$api_input_rules = ['type' => API_OBJECT, 'fields' => [
			'jsonrpc' =>	['type' => API_STRING_UTF8, 'flags' => API_REQUIRED, 'in' => self::VERSION],
			'method' =>		['type' => API_STRING_UTF8, 'flags' => API_REQUIRED],
			'params' =>		['type' => API_JSONRPC_PARAMS, 'flags' => API_REQUIRED],
			'auth' =>		['type' => API_STRING_UTF8, 'flags' => API_NOT_EMPTY | API_ALLOW_NULL | API_DEPRECATED, 'default' => null],
			'id' =>			['type' => API_JSONRPC_ID]
		]];

		if (!CApiInputValidator::validate($api_input_rules, $call, '/', $error)) {
			// 提取请求中的 id（如果有），用于构造错误响应
			$call_id = is_array($call) ? array_intersect_key($call, array_flip(['id'])) : [];
			$api_input_rules = ['type' => API_OBJECT, 'fields' => [
				'id' =>	['type' => API_JSONRPC_ID]
			]];

			if (!CApiInputValidator::validate($api_input_rules, $call_id, '', $err)) {
				$call_id = [];
			}

			$this->jsonError($call_id, '-32600', $error, null, true);

			return false;
		}

		return true;
	}

	/**
	 * 处理 API 调用的结果，将其转换为 JSON-RPC 响应格式。
	 *
	 * 安全设计：对于非超级管理员用户，数据库错误消息被替换为通用提示，
	 * 防止泄露内部数据库结构信息。
	 *
	 * @param array              $call      原始请求数据
	 * @param CApiClientResponse $response  API 客户端响应
	 */
	public function processResult(array $call, CApiClientResponse $response) {
		if ($response->errorCode) {
			// 获取当前用户类型，未登录默认为普通用户
			$user_type = CUser::$userData === null ? USER_TYPE_ZABBIX_USER : CUser::$userData['type'];

			// 对非超级管理员隐藏数据库错误细节
			if ($response->errorCode == ZBX_API_ERROR_DB && $user_type != USER_TYPE_SUPER_ADMIN) {
				$response->errorMessage = _('System error occurred. Please contact Zabbix administrator.');
			}

			// 将 Zabbix 内部错误码映射为 JSON-RPC 标准错误码
			$errno = $this->_zbx2jsonErrors[$response->errorCode];

			$this->jsonError($call, $errno, $response->errorMessage, $response->debug);
		}
		else {
			// 通知请求（无 id）不返回响应，存储 null
			$this->_response[] = array_key_exists('id', $call)
				? [
					'jsonrpc' => self::VERSION,
					'result' => $response->data,
					'id' => $call['id']
				]
				: null;
		}
	}

	/**
	 * 构造 JSON-RPC 错误响应。
	 *
	 * 协议规则：
	 * - 通知请求（无 id）一般不返回错误，但 JSON 解析错误时必须返回（$force_err=true）
	 * - 如果错误码不在注册表中，生成系统错误（-32400）
	 *
	 * @param array       $call       原始请求数据
	 * @param string      $errno      JSON-RPC 错误码
	 * @param string|null $data       附加错误数据
	 * @param mixed|null  $debug      调试信息
	 * @param bool        $force_err  强制对通知请求也返回错误（JSON 解析错误等场景）
	 */
	private function jsonError(array $call, $errno, $data = null, $debug = null, $force_err = false) {
		// 通知请求一般不返回错误，但解析错误例外
		if (!$force_err && !array_key_exists('id', $call)) {
			$this->_response[] = null;
			return;
		}

		// 错误码不存在于注册表中，生成系统错误
		if (!array_key_exists($errno, $this->_error_list)) {
			$data = _s('JSON-RPC error generation failed. No such error "%1$s".', $errno);
			$errno = '-32400';
		}

		$error = $this->_error_list[$errno];

		if ($data !== null) {
			$error['data'] = $data;
		}

		if ($debug !== null) {
			$error['debug'] = $debug;
		}

		$this->_response[] = [
			'jsonrpc' => self::VERSION,
			'error' => $error,
			'id' => array_key_exists('id', $call) ? $call['id'] : null
		];
	}

	/**
	 * 初始化 JSON-RPC 标准错误码表和 Zabbix 内部错误映射表。
	 */
	private function initErrors() {
		$this->_error_list = [
			'-32700' => [
				'code' => -32700,
				'message' => _('Parse error'),
				'data' => _('Invalid JSON. An error occurred on the server while parsing the JSON text.')
			],
			'-32600' => [
				'code' => -32600,
				'message' => _('Invalid request.'),
				'data' => _('The received JSON is not a valid JSON-RPC request.')
			],
			'-32601' => [
				'code' => -32601,
				'message' => _('Method not found.'),
				'data' => _('The requested remote-procedure does not exist / is not available')
			],
			'-32602' => [
				'code' => -32602,
				'message' => _('Invalid params.'),
				'data' => _('Invalid method parameters.')
			],
			'-32603' => [
				'code' => -32603,
				'message' => _('Internal error.'),
				'data' => _('Internal JSON-RPC error.')
			],
			'-32500' => [
				'code' => -32500,
				'message' => _('Application error.'),
				'data' => _('No details')
			],
			'-32400' => [
				'code' => -32400,
				'message' => _('System error.'),
				'data' => _('No details')
			],
			'-32300' => [
				'code' => -32300,
				'message' => _('Transport error.'),
				'data' => _('No details')
			]
		];

		$this->_zbx2jsonErrors = [
			ZBX_API_ERROR_NO_METHOD => '-32601',
			ZBX_API_ERROR_PARAMETERS => '-32602',
			ZBX_API_ERROR_NO_AUTH => '-32602',
			ZBX_API_ERROR_PERMISSIONS => '-32500',
			ZBX_API_ERROR_INTERNAL => '-32500',
			ZBX_API_ERROR_DB => '-32500'
		];
	}
}
