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
 * 控制器抽象基类 —— Zabbix MVC 框架的核心调度器。
 *
 * 所有页面交互（列表、编辑、创建、删除、弹窗等）均由继承此类的具体控制器处理。
 * 每个具体的控制器对应一个 "action"（如 'host.list'、'trigger.edit'）。
 *
 * 请求生命周期（由 final 方法 run() 编排，子类不可覆盖）：
 *   ┌─────────────────────────────────────────────────────┐
 *   │ 1. new Controller()                                │
 *   │    ├── init()                  子类初始化钩子       │
 *   │    └── populateRawInput()      读取原始输入         │
 *   │                                                     │
 *   │ 2. setAction('host.list')      设置 action 名称     │
 *   │                                                     │
 *   │ 3. run()                       final，不可覆盖！    │
 *   │    ├── CSRF 令牌校验           安全网关             │
 *   │    ├── checkInput()            子类：输入校验        │
 *   │    ├── checkPermissions()      子类：权限检查        │
 *   │    └── doAction()              子类：业务逻辑        │
 *   │                                                     │
 *   │ 4. getResponse()              返回响应对象          │
 *   └─────────────────────────────────────────────────────┘
 *
 * 输入处理：
 *   - 支持两种 POST 内容类型：FORM（默认）和 JSON。
 *   - raw_input（原始输入）→ validateInput() → input（已验证输入）。
 *   - 验证结果分三级：VALIDATION_OK / VALIDATION_ERROR / VALIDATION_FATAL_ERROR。
 *
 * 安全机制：
 *   - CSRF 校验：默认启用，通过 disableCsrfValidation() 关闭（如旧版 Action）。
 *   - 输入白名单校验：通过 validateInput() 定义允许的字段和校验规则。
 *   - 权限路由：checkPermissions() → checkAccess() → CRoleHelper。
 *
 * @see CRouter   路由表：将 URL action 映射到具体控制器类。
 * @see CView     视图渲染：控制器返回 CControllerResponseData 后由 CView 渲染。
 */
abstract class CController {

	/** POST 内容类型：标准表单提交（application/x-www-form-urlencoded 或 multipart/form-data） */
	protected const POST_CONTENT_TYPE_FORM = 0;

	/** POST 内容类型：JSON 请求体（application/json） */
	protected const POST_CONTENT_TYPE_JSON = 1;

	/** 输入校验结果：校验通过 */
	protected const VALIDATION_OK = 0;

	/** 输入校验结果：有错误但可恢复（显示错误消息，仍可渲染页面） */
	protected const VALIDATION_ERROR = 1;

	/** 输入校验结果：致命错误（无法继续，应重定向到错误页） */
	protected const VALIDATION_FATAL_ERROR = 2;

	/**
	 * POST 请求的内容类型。
	 *
	 * @var int
	 */
	private $post_content_type = self::POST_CONTENT_TYPE_FORM;

	/**
	 * Action 名称，告知控制器当前执行的是哪个操作。
	 * 例如：'host.list'、'trigger.edit'、'popup.media'。
	 *
	 * @var string
	 */
	private $action;

	/**
	 * 控制器生成的响应对象。
	 *
	 * @var CControllerResponse
	 */
	private $response;

	/**
	 * 输入校验结果：VALIDATION_OK / VALIDATION_ERROR / VALIDATION_FATAL_ERROR。
	 *
	 * @var int
	 */
	private $validation_result;

	/**
	 * 未校验的原始输入参数（直接从 $_REQUEST 或 php://input 获取）。
	 *
	 * @var array|null
	 */
	private $raw_input;

	/**
	 * 经过校验的输入参数（由 validateInput() 填充）。
	 *
	 * @var array
	 */
	protected $input = [];

	/**
	 * CSRF 令牌校验开关。默认 true（必须校验）。
	 * 子类可通过 disableCsrfValidation() 关闭（如 CLegacyAction）。
	 *
	 * @var bool
	 */
	private bool $validate_csrf_token = true;

	/**
	 * 构造函数：初始化 + 收集原始输入。
	 *
	 * 子类不应在构造中做大量工作；重写 init() 即可。
	 */
	public function __construct() {
		$this->init();
		$this->populateRawInput();
	}

	/**
	 * 初始化钩子，子类可重写。
	 * 例如：设置 POST 内容类型、禁用 CSRF 校验等。
	 */
	protected function init() {
	}

	/**
	 * 获取 POST 请求的内容类型。
	 *
	 * @return int  POST_CONTENT_TYPE_FORM 或 POST_CONTENT_TYPE_JSON
	 */
	protected function getPostContentType(): int {
		return $this->post_content_type;
	}

	/**
	 * 设置 POST 请求的内容类型。
	 *
	 * @param int $post_content_type  POST_CONTENT_TYPE_FORM 或 POST_CONTENT_TYPE_JSON
	 */
	protected function setPostContentType(int $post_content_type): void {
		$this->post_content_type = $post_content_type;
	}

	/**
	 * 获取控制器 action 名称。
	 *
	 * @return string
	 */
	public function getAction() {
		return $this->action;
	}

	/**
	 * 设置控制器 action 名称（由 CRouter 在调度时调用）。
	 *
	 * @param string $action
	 */
	public function setAction($action) {
		$this->action = $action;
	}

	/**
	 * 获取控制器生成的响应对象。
	 *
	 * @return CControllerResponse
	 */
	public function getResponse() {
		return $this->response;
	}

	/**
	 * 设置控制器响应对象（由子类在 doAction() 中调用）。
	 *
	 * @param CControllerResponse $response
	 */
	protected function setResponse($response) {
		$this->response = $response;
	}

	/**
	 * 获取当前用户的调试模式状态。
	 *
	 * @return bool
	 */
	protected function getDebugMode() {
		return CWebUser::getDebugMode();
	}

	/**
	 * 获取当前用户类型（USER_TYPE_ZABBIX_USER / USER_TYPE_ZABBIX_ADMIN / USER_TYPE_SUPER_ADMIN）。
	 *
	 * @return int
	 */
	protected function getUserType() {
		return CWebUser::getType();
	}

	/**
	 * 检查当前用户是否有特定角色规则的访问权限。
	 *
	 * @param string $rule_name  规则名称（如 CRoleHelper::UI_MONITORING_HOSTS）。
	 *
	 * @return bool  有权限返回 true，否则 false。
	 */
	protected function checkAccess(string $rule_name): bool {
		return CWebUser::checkAccess($rule_name);
	}

	/**
	 * 禁用 CSRF 令牌校验。
	 *
	 * 调用后 run() 将跳过 CSRF 校验步骤。
	 * 典型场景：
	 *   - CLegacyAction（旧版脚本有自己的 CSRF 处理）。
	 *   - API 风格 JSON 请求（通过 token 认证，非表单提交）。
	 */
	protected function disableCsrfValidation(): void {
		$this->validate_csrf_token = false;
	}

	/**
	 * 从表单提交中获取原始输入参数（支持加密的 formdata 机制）。
	 *
	 * 当请求中包含 'formdata' 参数时（即 CControllerResponse::getForm() 生成的
	 * 加密数据传递），进行以下处理：
	 *   1. 验证 'data' 和 'sign' 参数存在且为字符串。
	 *   2. base64 解码数据，并用 HMAC 签名验证完整性。
	 *   3. 签名验证通过后，将 JSON 解码的 form 字段合并到 $_REQUEST。
	 *   结果使用 static 变量缓存，同一请求内多次调用不会重复计算。
	 *
	 * @throws Exception  签名参数缺失或格式错误时抛出。
	 *
	 * @return array  合并后的输入数组。
	 */
	private static function getFormInput(): array {
		static $input;

		if ($input === null) {
			$input = $_REQUEST;

			// 检查是否存在加密表单数据标记。
			if (hasRequest('formdata')) {
				// 必须同时存在 data 和 sign 参数，且均为字符串。
				if (!hasRequest('data') || !is_string(getRequest('data'))
						|| !hasRequest('sign') || !is_string(getRequest('sign'))) {
					throw new Exception(_('Operation cannot be performed due to unauthorized request.'));
				}

				$data = base64_decode(getRequest('data'));
				$sign = base64_decode(getRequest('sign'));
				$request_sign = CEncryptHelper::sign($data);

				// HMAC 签名验证：确保数据未被篡改。
				if (CEncryptHelper::checkSign($sign, $request_sign)) {
					$data = json_decode($data, true);

					// 恢复跨页面传递的消息。
					if ($data['messages']) {
						CMessageHelper::setScheduleMessages($data['messages']);
					}

					// 合并解密后的表单数据到 $_REQUEST。
					$input = array_replace($input, $data['form']);
				}
				else {
					info(_('Operation cannot be performed due to unauthorized request.'));
				}

				// 替换浏览器历史记录状态，避免表单重新提交的警告对话框。
				zbx_add_post_js("history.replaceState({}, '');");
			}
		}

		return $input;
	}

	/**
	 * 从 JSON 请求体（php://input）中获取原始输入参数。
	 *
	 * 适用于 API 风格的 JSON POST 请求。
	 * 结果使用 static 变量缓存，同一请求内多次调用不会重复解析。
	 *
	 * @return array  合并后的输入数组。
	 */
	private static function getJsonInput(): array {
		static $input;

		if ($input === null) {
			$input = $_REQUEST;

			// 读取原始请求体并尝试解码为 JSON 数组。
			$json_input = json_decode(file_get_contents('php://input'), true);

			if (is_array($json_input)) {
				$input += $json_input;
			}
			else {
				info(_('JSON array input is expected.'));
			}
		}

		return $input;
	}

	/**
	 * 根据校验规则验证输入参数。
	 *
	 * 这是控制器输入安全的第一道防线。子类在 checkInput() 中定义校验规则，
	 * 调用此方法批量验证。只白名单化的参数才能进入 $this->input。
	 *
	 * @param array $validation_rules  校验规则数组（由 CNewValidator 定义的格式）。
	 *
	 * @return bool  校验完全通过返回 true。
	 */
	protected function validateInput(array $validation_rules): bool {
		if ($this->raw_input === null) {
			$this->validation_result = self::VALIDATION_FATAL_ERROR;

			return false;
		}

		$validator = new CNewValidator($this->raw_input, $validation_rules);

		// 将所有错误信息推送到消息队列（前端可显示）。
		foreach ($validator->getAllErrors() as $error) {
			info($error);
		}

		if ($validator->isErrorFatal()) {
			$this->validation_result = self::VALIDATION_FATAL_ERROR;
		}
		else {
			// 即使有非致命错误，也提取已通过校验的字段供后续使用。
			$this->input = $validator->getValidInput();
			$this->validation_result = $validator->isError() ? self::VALIDATION_ERROR : self::VALIDATION_OK;
		}

		return $this->validation_result == self::VALIDATION_OK;
	}

	/**
	 * 校验时间选择器的 "from" 和 "to" 参数是否在允许的时间范围内。
	 *
	 * 这是常用的工具方法，许多需要时间范围筛选的控制器（如监控数据、报表）
	 * 都会在 checkInput() 中调用它。
	 *
	 * 校验逻辑：
	 *   - 解析 'from' 和 'to' 参数字符串为 Unix 时间戳。
	 *   - 检查时间段是否 >= 最小时间周期（默认 1 分钟）。
	 *   - 检查时间段是否 <= 最大时间周期（由用户权限决定）。
	 *
	 * @throws CAccessDeniedException  无法获取时间周期限制时抛出（权限不足）。
	 *
	 * @return bool  在有效范围内返回 true。
	 */
	protected function validateTimeSelectorPeriod(): bool {
		if (!$this->hasInput('from') || !$this->hasInput('to')) {
			return true;
		}

		try {
			$min_period = CTimePeriodHelper::getMinPeriod();
			$max_period = CTimePeriodHelper::getMaxPeriod();
		}
		catch (Exception $x) {
			throw new CAccessDeniedException();
		}

		$range_time_parser = new CRangeTimeParser();

		$time_period = [
			'from' => $this->getInput('from'),
			'to' => $this->getInput('to')
		];

		// 将字符串时间参数解析为时间戳。
		foreach (['from' => 'from_ts', 'to' => 'to_ts'] as $field => $field_ts) {
			$range_time_parser->parse($time_period[$field]);
			$time_period[$field_ts] = $range_time_parser->getDateTime($field === 'from')->getTimestamp();
		}

		$period = $time_period['to_ts'] - $time_period['from_ts'] + 1;

		if ($period < $min_period) {
			info(_n('Minimum time period to display is %1$s minute.',
				'Minimum time period to display is %1$s minutes.', (int) ($min_period / SEC_PER_MIN)
			));

			return false;
		}
		elseif ($period > $max_period + 1) {
			info(_n('Maximum time period to display is %1$s day.',
				'Maximum time period to display is %1$s days.', (int) round($max_period / SEC_PER_DAY)
			));

			return false;
		}

		return true;
	}

	/**
	 * 获取输入校验结果。
	 *
	 * @return int  VALIDATION_OK / VALIDATION_ERROR / VALIDATION_FATAL_ERROR
	 */
	protected function getValidationError() {
		return $this->validation_result;
	}

	/**
	 * 检查某个已验证的输入参数是否存在。
	 *
	 * @param string $var  参数名。
	 *
	 * @return bool
	 */
	protected function hasInput($var) {
		return array_key_exists($var, $this->input);
	}

	/**
	 * 获取单个已验证的输入参数。
	 *
	 * @param string $var     参数名。
	 * @param mixed  $default  参数不存在时的默认值（仅当显式传入时生效）。
	 *
	 * @return mixed
	 */
	protected function getInput($var, $default = null) {
		if ($default === null) {
			return $this->input[$var];
		}
		else {
			return array_key_exists($var, $this->input) ? $this->input[$var] : $default;
		}
	}

	/**
	 * 批量获取已验证的输入参数（通过引用写入 $var）。
	 *
	 * @param array $var    输出变量（引用，结果写入此数组）。
	 * @param array $names  需要提取的参数名列表。
	 */
	protected function getInputs(&$var, $names) {
		foreach ($names as $name) {
			if ($this->hasInput($name)) {
				$var[$name] = $this->getInput($name);
			}
		}
	}

	/**
	 * 获取所有已验证的输入参数。
	 *
	 * @return array
	 */
	protected function getInputAll() {
		return $this->input;
	}

	/**
	 * 检查用户是否有权限执行此操作。
	 *
	 * 每个具体控制器必须实现此方法，定义自己的权限逻辑。
	 * 返回 false 时，run() 将抛出 CAccessDeniedException。
	 *
	 * @abstract
	 *
	 * @return bool
	 */
	abstract protected function checkPermissions();

	/**
	 * 检查并验证输入参数。
	 *
	 * 每个具体控制器必须实现此方法，通常调用 validateInput() 进行白名单校验。
	 * 返回 false 时，run() 跳过 doAction()，允许控制器渲染错误状态页面。
	 *
	 * @abstract
	 *
	 * @return bool
	 */
	abstract protected function checkInput();

	/**
	 * 验证请求中的 CSRF 令牌是否有效。
	 *
	 * 采用分段匹配策略：
	 *   - 对 action 名称按 '.' 分段（如 'host.list' → ['host', 'list']）。
	 *   - 跳过 'popup' 和 'massupdate' 通用段（它们在 token 生成时使用更具体的命名）。
	 *   - 对于模块（Modules\ 命名空间下的控制器），使用完整 action 名校验。
	 *
	 * 仅 POST 请求且 raw_input 中包含 CSRF_TOKEN_NAME 字段时才执行校验。
	 *
	 * @return bool  CSRF 令牌有效返回 true。
	 */
	private function checkCsrfToken(): bool {
		// 仅处理 POST 请求且包含 CSRF token 字段。
		if (!isRequestMethod('post') || !is_array($this->raw_input)
				|| !array_key_exists(CSRF_TOKEN_NAME, $this->raw_input)) {
			return false;
		}

		$skip = ['popup', 'massupdate'];
		$csrf_token_form = $this->raw_input[CSRF_TOKEN_NAME];

		if (!is_string($csrf_token_form)) {
			return false;
		}

		// 模块控制器的 CSRF token 使用完整 action 名称。
		if (strpos(get_class($this), 'Modules\\') === 0) {
			return CCsrfTokenHelper::check($csrf_token_form, $this->action);
		}

		// 核心控制器的 CSRF token 按 action 分段匹配。
		// 例如 'host.list' → 分别用 'host' 和 'list' 尝试匹配。
		foreach (explode('.', $this->action) as $segment) {
			if (!in_array($segment, $skip, true)) {
				return CCsrfTokenHelper::check($csrf_token_form, $segment);
			}
		}

		return false;
	}

	/**
	 * 执行具体的业务逻辑并生成响应对象。
	 *
	 * 每个具体控制器必须实现此方法，通常以以下之一结束：
	 *   - $this->setResponse(new CControllerResponseData($data))
	 *   - $this->setResponse(new CControllerResponseRedirect($url))
	 *   - $this->setResponse(new CControllerResponseFatal())
	 *
	 * @abstract
	 */
	abstract protected function doAction();

	/**
	 * 根据 POST 内容类型收集原始输入参数。
	 *
	 * 在构造函数中自动调用。
	 */
	private function populateRawInput(): void {
		switch ($this->getPostContentType()) {
			case self::POST_CONTENT_TYPE_FORM:
				$this->raw_input = self::getFormInput();
				break;

			case self::POST_CONTENT_TYPE_JSON:
				$this->raw_input = self::getJsonInput();
				break;

			default:
				$this->raw_input = null;
		}
	}

	/**
	 * 控制器主调度入口（final，子类不可覆盖）。
	 *
	 * 这是 Zabbix MVC 框架的核心执行流程，按固定顺序执行：
	 *   1. CSRF 令牌校验（安全网关，防止跨站请求伪造）。
	 *   2. checkInput()      —— 输入白名单校验。
	 *   3. checkPermissions() —— 权限/角色检查。
	 *   4. doAction()        —— 业务逻辑执行。
	 *
	 * 任何一步失败：
	 *   - CSRF/permissions 失败 → 抛出 CAccessDeniedException。
	 *   - checkInput() 失败   → 跳过 doAction()，控制器可渲染错误信息页面。
	 *
	 * @throws CAccessDeniedException  CSRF 校验或权限检查失败。
	 *
	 * @return CControllerResponse|null  响应对象或 null（checkInput 失败时）。
	 */
	final public function run(): ?CControllerResponse {
		// 第一步：CSRF 令牌校验（需用户已登录）。
		if ($this->validate_csrf_token && (!CWebUser::isLoggedIn() || !$this->checkCsrfToken())) {
			throw new CAccessDeniedException();
		}

		// 第二步：输入校验；通过后才继续。
		if ($this->checkInput()) {
			// 第三步：权限检查。
			if ($this->checkPermissions() !== true) {
				throw new CAccessDeniedException();
			}

			// 第四步：执行业务逻辑。
			$this->doAction();
		}

		return $this->getResponse();
	}
}
