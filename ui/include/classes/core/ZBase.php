<?php declare(strict_types = 0);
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


use Zabbix\Core\CModule;

use CController as CAction;

require_once dirname(__FILE__).'/CAutoloader.php';

/**
 * Zabbix 前端核心基类 - 应用程序生命周期管理器
 *
 * ZBase 是整个 Zabbix 前端的核心引擎，负责管理从请求进入到响应输出的完整生命周期。
 * 它是 Zabbix 前端框架的"胶水代码"，将所有子系统（配置、数据库、认证、路由、模块、
 * 视图渲染）串联在一起。
 *
 * ## 三种执行模式
 *
 * 1. **EXEC_MODE_DEFAULT ('default')** - 标准 Web 页面模式
 *    流程：加载配置 -> 初始化加密 -> 连接数据库 -> 用户认证 ->
 *          初始化菜单/组件 -> 路由匹配 -> 控制器执行 -> 视图渲染 -> 输出响应
 *
 * 2. **EXEC_MODE_API ('api')** - JSON-RPC API 模式（api_jsonrpc.php）
 *    流程：加载配置 -> 初始化加密 -> 连接数据库 -> 初始化语言（固定 en_US）->
 *          后续由 CJsonRpc 接管请求处理
 *
 * 3. **EXEC_MODE_SETUP ('setup')** - 安装向导模式
 *    流程：尝试加载配置 -> 如果配置不存在则进入安装流程 ->
 *          配置存在时正常认证用户并显示安装页面
 *
 * ## 关键子系统初始化顺序（EXEC_MODE_DEFAULT）
 *
 * 1. findRootDir() - 确定前端根目录
 * 2. initAutoloader() - 注册类自动加载器
 * 3. loadConfigFile() - 加载 zabbix.conf.php
 * 4. initVault() - 初始化 Vault 密钥管理器
 * 5. initDB() - 建立数据库连接
 * 6. setServerAddress() - 解析 HA 节点地址
 * 7. authenticateUser() - 用户认证与会话管理
 * 8. initMessages() - 恢复 Cookie 中的消息
 * 9. initComponents() - 注册路由器、菜单等核心组件
 * 10. initModuleManager() - 加载用户模块
 * 11. processRequest() - 路由匹配 -> 控制器执行 -> 视图渲染
 *
 * ## 全局访问入口
 *
 * - APP::getInstance() - 获取 APP 单例
 * - APP::Component() - 获取组件注册表
 * - APP::ModuleManager() - 获取模块管理器
 * - APP::View() - 获取当前视图实例
 * - APP::getMode() - 获取当前执行模式
 * - APP::getRootDir() - 获取前端根目录路径
 */
class ZBase {

	/** 标准 Web 页面执行模式 */
	const EXEC_MODE_DEFAULT = 'default';
	/** 安装向导执行模式 */
	const EXEC_MODE_SETUP = 'setup';
	/** JSON-RPC API 执行模式 */
	const EXEC_MODE_API = 'api';

	/**
	 * 当前 APP 实例（单例模式）。
	 *
	 * @var APP
	 */
	protected static $instance;

	/**
	 * 前端根目录的绝对路径。
	 *
	 * @var string
	 */
	protected $root_dir;

	/**
	 * 从 zabbix.conf.php 加载的配置数据。
	 *
	 * @var array
	 */
	protected $config = [];

	/**
	 * Vault 密钥管理器实例（CyberArk 或 HashiCorp）。
	 *
	 * @var CVault|null
	 */
	protected $vault;

	/**
	 * 自动类加载器实例。
	 *
	 * @var CAutoloader
	 */
	protected $autoloader;

	/**
	 * 全局组件注册表（存储路由器、菜单等单例组件）。
	 *
	 * @var CComponentRegistry
	 */
	private $component_registry;

	/**
	 * 应用程序执行模式（default / setup / api）。
	 *
	 * @var string
	 */
	private $mode;

	/** @var CModuleManager 模块管理器实例 */
	private CModuleManager $module_manager;

	/** @var CView|null 当前请求的视图实例 */
	private ?CView $view = null;

	/**
	 * Returns the current instance of APP.
	 *
	 * @return APP
	 */
	public static function getInstance(): APP {
		if (self::$instance === null) {
			self::$instance = new static;
		}

		return self::$instance;
	}

	/**
	 * Get component registry.
	 *
	 * @return CComponentRegistry
	 */
	public static function Component(): CComponentRegistry {
		return self::getInstance()->component_registry;
	}

	/**
	 * Get module manager.
	 *
	 * @return CModuleManager
	 */
	public static function ModuleManager(): CModuleManager {
		return self::getInstance()->module_manager;
	}

	/**
	 * @return CView|null
	 */
	public static function View(): ?CView {
		return self::getInstance()->view;
	}

	/**
	 * 前端核心初始化。
	 *
	 * 执行顺序：
	 * 1. 确定根目录路径
	 * 2. 初始化自动加载器
	 * 3. 创建全局组件注册表
	 * 4. 构建 API 调用链：CApiServiceFactory -> CLocalApiClient -> CFrontendApiWrapper -> API
	 * 5. 加载所有系统级别的函数库文件（分为基础类库和页面功能类库两层）
	 *
	 * API 调用链架构：
	 *   API (静态门面) -> CFrontendApiWrapper (前端包装层，添加认证/调试) ->
	 *   CLocalApiClient (本地调用，不走 HTTP) -> CApiServiceFactory -> 具体 Service 类
	 */
	protected function init() {
		$this->root_dir = $this->findRootDir();
		$this->initAutoloader();
		$this->component_registry = new CComponentRegistry;

		// 构建 API 服务调用链
		$apiServiceFactory = new CApiServiceFactory();

		$client = new CLocalApiClient();
		$client->setServiceFactory($apiServiceFactory);
		$wrapper = new CFrontendApiWrapper($client);
		$wrapper->setProfiler(CProfiler::getInstance());
		API::setWrapper($wrapper);
		API::setApiServiceFactory($apiServiceFactory);

		// 加载系统基础类库（所有模式都需要）
		require_once 'include/debug.inc.php';
		require_once 'include/gettextwrapper.inc.php';
		require_once 'include/defines.inc.php';
		require_once 'include/func.inc.php';
		require_once 'include/html.inc.php';
		require_once 'include/perm.inc.php';
		require_once 'include/js.inc.php';
		require_once 'include/users.inc.php';
		require_once 'include/validate.inc.php';
		require_once 'include/locales.inc.php';
		require_once 'include/db.inc.php';
		require_once 'vendor/autoload.php';

		// 加载页面功能类库（各功能模块的实现）
		require_once 'include/actions.inc.php';
		require_once 'include/discovery.inc.php';
		require_once 'include/draw.inc.php';
		require_once 'include/events.inc.php';
		require_once 'include/graphs.inc.php';
		require_once 'include/hostgroups.inc.php';
		require_once 'include/hosts.inc.php';
		require_once 'include/httptest.inc.php';
		require_once 'include/images.inc.php';
		require_once 'include/items.inc.php';
		require_once 'include/maps.inc.php';
		require_once 'include/sounds.inc.php';
		require_once 'include/triggers.inc.php';
	}

	/**
	 * 应用程序主入口。根据执行模式分派不同的初始化流程。
	 *
	 * @param string $mode  执行模式（EXEC_MODE_DEFAULT / EXEC_MODE_SETUP / EXEC_MODE_API）
	 *
	 * @throws Exception
	 */
	public function run($mode) {
		$this->mode = $mode;

		// 基础初始化（所有模式共享：自动加载器、API链、函数库）
		$this->init();

		// 检查维护模式
		$this->setMaintenanceMode();

		// 统一错误处理：关闭 PHP 原生错误显示，使用 Zabbix 自定义错误处理器
		ini_set('display_errors', 'Off');
		set_error_handler('zbx_err_handler');

		switch ($mode) {
			case self::EXEC_MODE_DEFAULT:
				// 从 URL 或脚本名称中解析动作名称
				$file = basename($_SERVER['SCRIPT_NAME']);
				$action_name = ($file === 'zabbix.php') ? getRequest('action', '') : $file;

				// notifications.get 禁用会话自动续期（长轮询场景）
				if ($action_name === 'notifications.get') {
					CWebUser::disableSessionExtension();
				}

				// 标准模式的完整初始化流程
				$this->loadConfigFile();
				$this->initVault();
				$this->initDB();
				$this->setServerAddress();
				$this->authenticateUser();

				$this->initMessages();
				$this->setLayoutModeByUrl();
				$this->initComponents();
				$this->initModuleManager();

				// 注册模块提供的所有动作到路由器
				/** @var CRouter $router */
				$router = $this->component_registry->get('router');
				$router->addActions($this->module_manager->getActions());

				// 验证动作名称合法性
				$validator = new CNewValidator(['action' => $action_name], ['action' => 'fatal|required|string']);
				$errors = $validator->getAllErrors();

				if ($errors) {
					// 动作名称非法，通过 Cookie 传递错误消息后重定向到警告页面
					CCookieHelper::set('system-message-details', base64_encode(json_encode(
						['type' => 'error', 'messages' => $errors]
					)));

					redirect('zabbix.php?action=system.warning');
				}

				$router->setAction($action_name);

				// 根据当前动作设置菜单高亮
				if (CWebUser::isLoggedIn()) {
					$this->component_registry->get('menu.main')
						->setSelectedByAction($action_name, $_REQUEST,
							CViewHelper::loadSidebarMode() != ZBX_SIDEBAR_VIEW_MODE_COMPACT
						);

					$this->component_registry->get('menu.user')
						->setSelectedByAction($action_name, $_REQUEST,
							CViewHelper::loadSidebarMode() != ZBX_SIDEBAR_VIEW_MODE_COMPACT
						);
				}

				// 启动性能分析器
				CProfiler::getInstance()->start();

				// 处理请求：路由 -> 控制器 -> 视图
				$this->processRequest($router);
				break;

			case self::EXEC_MODE_API:
				// API 模式：最小化初始化（不加载 UI 组件，固定使用英文）
				$this->loadConfigFile();
				$this->initVault();
				$this->initDB();
				$this->setServerAddress();
				$this->initLocales('en_us');
				break;

			case self::EXEC_MODE_SETUP:
				try {
					// 安装模式：尝试加载已有配置（如果存在，则检查权限并显示相应页面）
					$this->loadConfigFile();
					$this->initVault();
					$this->initDB();
					$this->authenticateUser();
					$this->initComponents();
				}
				catch (ConfigFileException $e) {
					if ($e->getCode() == CConfigFile::CONFIG_VAULT_ERROR) {
						// Vault 连接失败：显示错误页面并退出
						echo (new CView('general.warning', [
							'header' => _('Vault connection failed.'),
							'messages' => [$e->getMessage()],
							'theme' => ZBX_DEFAULT_THEME
						]))->getOutput();

						session_write_close();
						exit;
					}
					else {
						// 配置文件不存在或无效：初始化会话，准备进入安装向导
						$session = new CCookieSession();
						$sessionid = $session->extractSessionId() ?: CEncryptHelper::generateKey();

						if (!$session->session_start($sessionid)) {
							throw new Exception(_('Session initialization error.'));
						}

						CSessionHelper::set('sessionid', $sessionid);
					}
				}
				break;
		}
	}

	/**
	 * Returns the application mode.
	 *
	 * @return string
	 */
	public static function getMode(): string {
		return self::getInstance()->mode;
	}

	/**
	 * Returns the absolute path to the root dir.
	 */
	public static function getRootDir(): string {
		return self::getInstance()->root_dir;
	}

	/**
	 * Returns the path to the frontend's root dir.
	 *
	 * @return string
	 */
	private function findRootDir() {
		return realpath(dirname(__FILE__).'/../../..');
	}

	/**
	 * An array of directories to add to the autoloader include paths.
	 *
	 * @return array
	 */
	private function getIncludePaths() {
		return [
			$this->root_dir.'/include/classes/api',
			$this->root_dir.'/include/classes/api/services',
			$this->root_dir.'/include/classes/api/helpers',
			$this->root_dir.'/include/classes/api/item_types',
			$this->root_dir.'/include/classes/api/managers',
			$this->root_dir.'/include/classes/api/clients',
			$this->root_dir.'/include/classes/api/wrappers',
			$this->root_dir.'/include/classes/core',
			$this->root_dir.'/include/classes/data',
			$this->root_dir.'/include/classes/mvc',
			$this->root_dir.'/include/classes/db',
			$this->root_dir.'/include/classes/debug',
			$this->root_dir.'/include/classes/validators',
			$this->root_dir.'/include/classes/validators/schema',
			$this->root_dir.'/include/classes/validators/string',
			$this->root_dir.'/include/classes/validators/object',
			$this->root_dir.'/include/classes/validators/hostgroup',
			$this->root_dir.'/include/classes/validators/host',
			$this->root_dir.'/include/classes/validators/hostprototype',
			$this->root_dir.'/include/classes/validators/event',
			$this->root_dir.'/include/classes/export',
			$this->root_dir.'/include/classes/export/writers',
			$this->root_dir.'/include/classes/export/elements',
			$this->root_dir.'/include/classes/graph',
			$this->root_dir.'/include/classes/graphdraw',
			$this->root_dir.'/include/classes/import',
			$this->root_dir.'/include/classes/import/converters',
			$this->root_dir.'/include/classes/import/importers',
			$this->root_dir.'/include/classes/import/preprocessors',
			$this->root_dir.'/include/classes/import/readers',
			$this->root_dir.'/include/classes/import/validators',
			$this->root_dir.'/include/classes/items',
			$this->root_dir.'/include/classes/triggers',
			$this->root_dir.'/include/classes/server',
			$this->root_dir.'/include/classes/screens',
			$this->root_dir.'/include/classes/services',
			$this->root_dir.'/include/classes/sysmaps',
			$this->root_dir.'/include/classes/helpers',
			$this->root_dir.'/include/classes/helpers/trigger',
			$this->root_dir.'/include/classes/macros',
			$this->root_dir.'/include/classes/html',
			$this->root_dir.'/include/classes/html/svg',
			$this->root_dir.'/include/classes/html/widgets',
			$this->root_dir.'/include/classes/html/widgets/fields',
			$this->root_dir.'/include/classes/html/interfaces',
			$this->root_dir.'/include/classes/parsers',
			$this->root_dir.'/include/classes/parsers/results',
			$this->root_dir.'/include/classes/controllers',
			$this->root_dir.'/include/classes/routing',
			$this->root_dir.'/include/classes/json',
			$this->root_dir.'/include/classes/user',
			$this->root_dir.'/include/classes/setup',
			$this->root_dir.'/include/classes/regexp',
			$this->root_dir.'/include/classes/ldap',
			$this->root_dir.'/include/classes/pagefilter',
			$this->root_dir.'/include/classes/xml',
			$this->root_dir.'/include/classes/vaults',
			$this->root_dir.'/local/app/controllers',
			$this->root_dir.'/app/controllers'
		];
	}

	/**
	 * An array of available themes.
	 *
	 * @return array
	 */
	public static function getThemes() {
		return [
			'blue-theme' => _('Blue'),
			'dark-theme' => _('Dark'),
			'hc-light' => _('High-contrast light'),
			'hc-dark' => _('High-contrast dark')
		];
	}

	public static function getColorScheme(string $theme): string {
		return match ($theme) {
			'dark-theme', 'hc-dark' => ZBX_COLOR_SCHEME_DARK,
			default => ZBX_COLOR_SCHEME_LIGHT
		};
	}

	/**
	 * 检查是否启用了维护模式。
	 *
	 * 读取 conf/maintenance.inc.php 中的配置：
	 * - ZBX_DENY_GUI_ACCESS：是否拒绝 GUI 访问
	 * - ZBX_GUI_ACCESS_IP_RANGE：允许访问的 IP 白名单
	 *
	 * 如果当前客户端 IP 不在白名单中，抛出异常阻止进一步访问。
	 *
	 * @throws Exception  维护模式下 IP 不在白名单时抛出
	 */
	protected function setMaintenanceMode() {
		require_once 'conf/maintenance.inc.php';

		if (defined('ZBX_DENY_GUI_ACCESS')) {
			if (!isset($ZBX_GUI_ACCESS_IP_RANGE) || !in_array(CWebUser::getIp(), $ZBX_GUI_ACCESS_IP_RANGE)) {
				throw new Exception($ZBX_GUI_ACCESS_MESSAGE ?? 'Zabbix is under maintenance.');
			}
		}
	}

	/**
	 * Load zabbix config file.
	 */
	protected function loadConfigFile(): void {
		$configFile = $this->root_dir.CConfigFile::CONFIG_FILE_PATH;

		$config = new CConfigFile($configFile);

		$this->config = $config->load();
	}

	/**
	 * 初始化自动类加载器。
	 *
	 * 配置：
	 * - 设置 PHP include_path（确保 include/require 能找到相对路径文件）
	 * - 注册空命名空间（全局类）到 include/classes/ 下的所有子目录
	 * - 注册 Zabbix\Core 和 Zabbix\Widgets 命名空间
	 * - 注册到 SPL 自动加载链
	 */
	protected function initAutoloader() {
		// 设置 include_path，使 include/require 能基于根目录查找文件
		set_include_path(get_include_path().PATH_SEPARATOR.$this->root_dir);
		$autoloader = new CAutoloader;
		$autoloader->addNamespace('', $this->getIncludePaths());
		$autoloader->addNamespace('Zabbix\\Core', [$this->root_dir.'/include/classes/core']);
		$autoloader->addNamespace('Zabbix\\Widgets', [$this->root_dir.'/include/classes/widgets']);
		$autoloader->register();
		$this->autoloader = $autoloader;
	}

	/**
	 * 初始化 Vault 密钥管理器（如果配置文件中指定了）。
	 *
	 * 支持的 Vault 类型：
	 * - CVaultCyberArk：CyberArk Conjur / Privileged Access Manager
	 * - CVaultHashiCorp：HashiCorp Vault
	 *
	 * Vault 用于安全存储数据库凭据，替代在配置文件中明文存储密码。
	 */
	protected function initVault(): void {
		switch ($this->config['DB']['VAULT']) {
			case CVaultCyberArk::NAME:
				$this->vault = new CVaultCyberArk($this->config['DB']['VAULT_URL'], $this->config['DB']['VAULT_PREFIX'],
					$this->config['DB']['VAULT_DB_PATH'], $this->config['DB']['VAULT_CERT_FILE'],
					$this->config['DB']['VAULT_KEY_FILE']
				);
				break;

			case CVaultHashiCorp::NAME:
				$this->vault = new CVaultHashiCorp($this->config['DB']['VAULT_URL'],
					$this->config['DB']['VAULT_PREFIX'], $this->config['DB']['VAULT_DB_PATH'],
					$this->config['DB']['VAULT_TOKEN']
				);
				break;
		}
	}

	/**
	 * 数据库连接初始化。
	 *
	 * Vault 集成：
	 * - 如果配置了 Vault（CyberArk 或 HashiCorp），从 Vault 获取数据库用户名和密码
	 * - 支持凭据缓存（VAULT_CACHE），减少 Vault 调用频率
	 * - 缓存失效时自动重新获取凭据
	 *
	 * @throws DBException  数据库连接失败时抛出
	 */
	protected function initDB(): void {
		global $DB;

		$error = null;

		// Vault 凭据管理
		if ($this->vault !== null) {
			// 尝试从缓存中获取已缓存的凭据
			$db_user = $this->config['DB']['VAULT_CACHE'] ? CDataCacheHelper::getValue('db_user', '') : '';
			$db_password = $this->config['DB']['VAULT_CACHE'] ? CDataCacheHelper::getValue('db_password', '') : '';

			if ($db_user === '' || $db_password === '') {
				// 缓存未命中，向 Vault 请求凭据
				$db_credentials = $this->vault->getCredentials();

				if ($db_credentials === null) {
					throw new DBException(_('Unable to load database credentials from Vault.'), DB::INIT_ERROR);
				}

				['user' => $db_user, 'password' => $db_password] = $db_credentials;
			}

			// 更新缓存
			if ($this->config['DB']['VAULT_CACHE'] && $db_user !== '' && $db_password !== '') {
				CDataCacheHelper::setValueArray([
					'db_user' => $db_user,
					'db_password' => $db_password
				]);
			}
			else {
				CDataCacheHelper::clearValues(['db_user', 'db_password']);
			}

			// 覆盖配置文件中的数据库凭据
			$this->config['DB']['USER'] = $db_user;
			$this->config['DB']['PASSWORD'] = $db_password;

			$DB = $this->config['DB'];
		}

		// 建立数据库连接
		if (!DBconnect($error)) {
			// 连接失败时清除可能已过期的缓存凭据
			CDataCacheHelper::clearValues(['db_user', 'db_password']);

			throw new DBException($error, DB::INIT_ERROR);
		}
	}

	/**
	 * Initialize translations, set up translated date and time constants.
	 *
	 * @param string|null $language  Locale variant prefix like en_US, ru_RU etc.
	 */
	public function initLocales(?string $language): void {
		if (!setupLocale($language, $error)) {
			error($error);
		}

		require_once $this->root_dir.'/include/translateDefines.inc.php';
	}

	/**
	 * 从 Cookie 中恢复系统消息（成功/错误提示）。
	 *
	 * Zabbix 使用 Cookie 在页面重定向之间传递消息：
	 * - system-message-ok：成功标题
	 * - system-message-error：错误标题
	 * - system-message-details：详细消息数组（Base64 编码的 JSON）
	 *
	 * 消息恢复后立即清除对应的 Cookie。
	 */
	private function initMessages(): void {
		if (CCookieHelper::has('system-message-ok')) {
			CMessageHelper::setSuccessTitle(CCookieHelper::get('system-message-ok'));
			CCookieHelper::unset('system-message-ok');
		}
		if (CCookieHelper::has('system-message-error')) {
			CMessageHelper::setErrorTitle(CCookieHelper::get('system-message-error'));
			CCookieHelper::unset('system-message-error');
		}
		if (CCookieHelper::has('system-message-details')) {
			$details = json_decode(base64_decode(CCookieHelper::get('system-message-details')), true);
			if ($details['type'] === 'success') {
				foreach ($details['messages'] as $message) {
					CMessageHelper::addSuccess($message);
				}
			}
			else {
				foreach ($details['messages'] as $message) {
					CMessageHelper::addError($message);
				}
			}
			CCookieHelper::unset('system-message-details');
		}
	}

	/**
	 * 用户认证与会话初始化。
	 *
	 * 流程：
	 * 1. 从加密 Cookie 中提取 session ID
	 * 2. 使用 CWebUser::checkAuthentication 验证会话有效性
	 * 3. 验证失败则设置为默认用户（匿名/访客）
	 * 4. 根据用户语言设置初始化本地化
	 * 5. 启动 PHP 会话
	 * 6. 将 session ID 同步到 CSessionHelper
	 * 7. 为内部 API 调用设置认证令牌
	 * 8. 如果启用了"保持登录"，设置 Cookie 生存期为 31 天
	 * 9. 根据用户设置启用/禁用 API 调试模式
	 *
	 * @throws Exception  会话初始化失败时抛出
	 */
	protected function authenticateUser(): void {
		$session = new CEncryptedCookieSession();

		// 验证会话有效性
		if (!CWebUser::checkAuthentication($session->extractSessionId() ?: '')) {
			CWebUser::setDefault();
		}

		// 根据用户偏好语言初始化翻译
		$this->initLocales(CWebUser::$data['lang']);

		// 启动 PHP 会话
		if (!$session->session_start(CWebUser::$data['sessionid'])) {
			throw new Exception(_('Session initialization error.'));
		}

		// 会话 ID 变化时（如重新登录），清除 SAML 数据等旧会话状态
		if (CSessionHelper::get('sessionid') !== CWebUser::$data['sessionid']) {
			CSessionHelper::unset(['saml_data']);
			CSessionHelper::set('sessionid', CWebUser::$data['sessionid']);
		}

		// 为内部 API 调用设置认证令牌（Cookie 认证方式）
		API::getWrapper()->auth = [
			'type' => CJsonRpc::AUTH_TYPE_COOKIE,
			'auth' => CWebUser::$data['sessionid']
		];

		// 自动登录：延长 Cookie 生存期
		if (CWebUser::isAutologinEnabled()) {
			$session->lifetime = time() + SEC_PER_MONTH;
		}

		// 根据用户设置开启/关闭 API 调试模式
		API::getWrapper()->debug = CWebUser::getDebugMode();
	}

	/**
	 * 处理请求并生成响应（核心请求处理管道）。
	 *
	 * 流程：
	 * 1. 从路由器获取动作名称和控制器类名
	 * 2. 验证控制器类存在（支持命名空间回退：去掉命名空间后重试）
	 * 3. 验证控制器继承自 CAction
	 * 4. 注册模块视图和部件目录
	 * 5. 注册 shutdown 函数（确保 onTerminate 事件在脚本结束时触发）
	 * 6. 发布 onBeforeAction 事件
	 * 7. 执行控制器 run()
	 * 8. 处理控制器响应（重定向、致命错误、布局渲染）
	 *
	 * 视图目录注册顺序：
	 * - 先注册责任模块（action_module）的视图目录（如果有）
	 * - 然后逆序注册其他模块的视图目录（最后注册的优先级最高）
	 *
	 * 异常处理：
	 * - CAccessDeniedException -> denyPageAccess() 显示权限拒绝页面
	 * - 其他 Exception -> terminateWithError() 显示错误页面
	 *
	 * @param CRouter $router  路由器实例
	 */
	private function processRequest(CRouter $router): void {
		$action_name = $router->getAction();
		$action_class = $router->getController();

		try {
			if ($action_class === null) {
				throw new Exception(_('Page not found'));
			}

			// 控制器类不存在时，尝试去掉命名空间回退查找
			if (!class_exists($action_class)) {
				$namespace_parts = explode('\\', $action_class);

				if (count($namespace_parts) > 1) {
					$action_class_fallback = end($namespace_parts);

					if (!class_exists($action_class_fallback)) {
						throw new Exception(_s('Class %1$s not found for action %2$s.', $action_class, $action_name));
					}

					$action_class = $action_class_fallback;
				}
				else {
					throw new Exception(_s('Class %1$s not found for action %2$s.', $action_class, $action_name));
				}
			}

			$action = new $action_class();

			// 验证控制器类继承关系
			if (!is_subclass_of($action, CAction::class)) {
				throw new Exception(_s('Action class %1$s must extend %2$s class.', $action_class, CAction::class));
			}

			$action->setAction($action_name);
			$this->module_manager->setActionName($action_name);

			$modules = $this->module_manager->getModules();

			$action_module = $this->module_manager->getActionModule();

			// 如果当前请求由某个模块处理，将该模块移到列表首位
			if ($action_module !== null) {
				$modules = array_replace([$action_module->getId() => $action_module], $modules);

				// 小组件模块注册其视图目录
				if ($action_module->getType() === CModule::TYPE_WIDGET) {
					CView::registerDirectory($this->root_dir.'/'.$action_module->getRelativePath().'/views');
					CPartial::registerDirectory($this->root_dir.'/'.$action_module->getRelativePath().'/partials');
				}
			}

			// 逆序注册模块视图目录（后注册的优先级更高）
			foreach (array_reverse($modules) as $module) {
				if ($module->getType() === CModule::TYPE_MODULE) {
					CView::registerDirectory($this->root_dir.'/'.$module->getRelativePath().'/views');
					CPartial::registerDirectory($this->root_dir.'/'.$module->getRelativePath().'/partials');
				}
			}

			// 注册 shutdown 函数确保 onTerminate 一定被触发
			register_shutdown_function(function() use ($action) {
				$this->module_manager->publishEvent($action, 'onTerminate');
			});

			// 发布 onBeforeAction 事件
			$this->module_manager->publishEvent($action, 'onBeforeAction');

			// 执行控制器
			$action->run();

			// 非 LegacyAction 由框架处理响应
			if (!($action instanceof CLegacyAction)) {
				$this->processResponseFinal($router, $action);
			}
		}
		catch (CAccessDeniedException $e) {
			$this->denyPageAccess($router);
		}
		catch (Exception $e) {
			self::terminateWithError($router, $e->getMessage());
		}
	}

	/**
	 * 处理控制器响应并输出最终页面。
	 *
	 * 响应类型处理：
	 * - CControllerResponseRedirect：重定向到另一个页面
	 * - CControllerResponseFatal：控制器返回致命错误，收集请求数据后重定向
	 * - 其他：根据路由配置渲染布局和视图
	 *
	 * 布局渲染流程：
	 * 1. 使用控制器返回的 data 渲染视图（如果有 view 配置）
	 * 2. 将视图输出注入布局模板
	 * 3. 收集视图所需的 JS/CSS 文件
	 * 4. 输出完整 HTML 页面
	 *
	 * @param CRouter $router  路由器实例
	 * @param CAction $action  控制器实例
	 */
	private function processResponseFinal(CRouter $router, CAction $action): void {
		$response = $action->getResponse();

		// 重定向响应
		if ($response instanceof CControllerResponseRedirect) {
			header('Content-Type: text/html; charset=UTF-8');

			filter_messages();

			$response->redirect();
		}
		// 致命错误响应
		elseif ($response instanceof CControllerResponseFatal) {
			header('Content-Type: text/html; charset=UTF-8');

			filter_messages();

			// 收集诊断信息
			CMessageHelper::addError('Controller: '.$router->getAction());
			ksort($_REQUEST);
			foreach ($_REQUEST as $key => $value) {
				if ($key !== CSRF_TOKEN_NAME) {
					CMessageHelper::addError(is_scalar($value) ? $key.': '.$value : $key.': '.gettype($value));
				}
			}

			$response->redirect();
		}

		// 渲染布局和视图
		if ($router->getLayout() !== null) {
			if (!($response instanceof CControllerResponseData)) {
				throw new Exception(_s('Unexpected response for action %1$s.', $router->getAction()));
			}

			$layout_data_defaults = [
				'page' => [
					'title' => $response->getTitle(),
					'file' => $response->getFileName()
				],
				'controller' => [
					'action' => $router->getAction()
				],
				'main_block' => '',
				'javascript' => [
					'files' => []
				],
				'stylesheet' => [
					'files' => []
				],
				'web_layout_mode' => ZBX_LAYOUT_NORMAL
			];

			// 获取服务器端配置（容错处理：数据库读取失败时使用默认值）
			try {
				$layout_data_defaults['config'] = [
					'server_check_interval' => CSettingsHelper::get(CSettingsHelper::SERVER_CHECK_INTERVAL),
					'x_frame_options' => CSettingsHelper::get(CSettingsHelper::X_FRAME_OPTIONS)
				];
			}
			catch (Throwable $e) {
				$layout_data_defaults['config'] = [
					'server_check_interval' => DB::getDefault('config', 'server_check_interval'),
					'x_frame_options' => DB::getDefault('config', 'x_frame_options')
				];
			}

			// 渲染视图（如果路由配置了 view 且控制器允许）
			if ($router->getView() !== null && $response->isViewEnabled()) {
				$this->view = new CView($router->getView(), $response->getData());

				$module = $this->module_manager->getActionModule();

				// 设置模块静态资源路径
				if ($module !== null) {
					$this->view->setAssetsPath($module->getRelativePath().'/assets');
				}

				// 将视图渲染结果与 JS/CSS 文件列表合并到布局数据
				$layout_data = array_replace($layout_data_defaults, [
					'main_block' => $this->view->getOutput(),
					'javascript' => [
						'files' => $this->view->getJsFiles()
					],
					'stylesheet' => [
						'files' => $this->view->getCssFiles()
					],
					'web_layout_mode' => $this->view->getLayoutMode()
				]);
			}
			else {
				// 无视图时，直接将控制器数据与布局默认值合并
				$layout_data = array_replace_recursive($layout_data_defaults, $response->getData());
			}

			// 渲染布局并输出
			echo (new CView($router->getLayout(), $layout_data))->getOutput();
		}

		session_write_close();
		exit();
	}

	/**
	 * 处理页面访问被拒绝的情况。
	 *
	 * 根据用户状态和认证方式显示不同的页面：
	 * - 已登录用户：显示"访问被拒绝"页面，提示权限不足
	 * - 未登录用户：显示"请登录"页面，提供登录按钮
	 * - HTTP 认证模式：重定向到 HTTP 认证登录页面
	 * - API/Widget 布局：返回 JSON 格式的错误信息
	 *
	 * @param CRouter $router  路由器实例
	 */
	private static function denyPageAccess(CRouter $router): void {
		$request_url = (new CUrl(array_key_exists('request', $_REQUEST) ? $_REQUEST['request'] : ''))
			->removeArgument(CSRF_TOKEN_NAME)
			->toString();

		// HTTP 认证模式：重定向到 HTTP 认证登录页
		if (CAuthenticationHelper::getPublic(CAuthenticationHelper::HTTP_LOGIN_FORM) == ZBX_AUTH_FORM_HTTP
				&& CAuthenticationHelper::getPublic(CAuthenticationHelper::HTTP_AUTH_ENABLED) == ZBX_AUTH_HTTP_ENABLED
				&& (!CWebUser::isLoggedIn() || CWebUser::isGuest())) {
			redirect(
				(new CUrl('index_http.php'))
					->setArgument('request', $request_url)
					->toString()
			);
		}

		$view = [
			'messages' => [],
			'buttons' => [],
			'theme' => getUserTheme(CWebUser::$data)
		];

		if (CWebUser::isLoggedIn()) {
			$view['header'] = _('Access denied');
			$view['messages'][] = _s('You are logged in as "%1$s".', CWebUser::$data['username']).' '.
				_('You have no permissions to access this page.');
		}
		else {
			$view['header'] = _('You are not logged in');
			$view['messages'][] = _('You must login to view this page.');
			$view['messages'][] = _('Possibly the session has expired or the password was changed.');
		}

		$view['messages'][] = _('If you think this message is wrong, please consult your administrators about getting the necessary permissions.');

		if (!CWebUser::isLoggedIn() || CWebUser::isGuest()) {
			$view['buttons'][] = (new CButton('login', _('Login')))
				->setAttribute('data-login-url',
					(new CUrl('index.php'))
						->setArgument('request', $request_url)
						->toString()
				)
				->onClick('document.location = this.dataset.loginUrl;');
		}

		if (CWebUser::isLoggedIn()) {
			$view['buttons'][] = (new CButton('back', _s('Go to "%1$s"', CMenuHelper::getFirstLabel())))
				->setAttribute('data-home-url', CMenuHelper::getFirstUrl())
				->onClick('document.location = this.dataset.homeUrl;');
		}

		// 根据布局类型选择输出格式：JSON（API/Widget）或 HTML 警告页面
		switch ($router->getLayout()) {
			case 'layout.json':
			case 'layout.widget':
				echo (new CView('layout.json', [
					'main_block' => json_encode([
						'error' => [
							'title' => $view['header'],
							'messages' => $view['messages']
						]
					])
				]))->getOutput();

				break;

			default:
				echo (new CView('general.warning', $view))->getOutput();
		}

		session_write_close();
		exit();
	}

	/**
	 * 发生未捕获异常时，根据请求类型输出适当的错误页面。
	 *
	 * 布局选择逻辑：
	 * - layout.json / layout.widget：输出 JSON 错误响应
	 * - 无布局但请求是 AJAX 或 JSON 类型：也输出 JSON
	 * - 其他情况：输出 HTML 警告页面
	 *
	 * @param CRouter $router  路由器实例
	 * @param string  $error   错误消息
	 */
	private static function terminateWithError(CRouter $router, string $error): void {
		switch ($router->getLayout()) {
			case 'layout.json':
			case 'layout.widget':
				$layout = 'layout.json';
				break;

			case null:
				// 通过 Content-Type 或 X-Requested-With 头检测是否为 AJAX/API 请求
				if ((array_key_exists('CONTENT_TYPE', $_SERVER) && $_SERVER['CONTENT_TYPE'] === 'application/json')
						|| (array_key_exists('HTTP_X_REQUESTED_WITH', $_SERVER)
							&& strcasecmp($_SERVER['HTTP_X_REQUESTED_WITH'], 'XMLHttpRequest') == 0)) {
					$layout = 'layout.json';
				}
				else {
					$layout = 'general.warning';
				}
				break;

			default:
				$layout = 'general.warning';
		}

		switch ($layout) {
			case 'layout.json':
				echo (new CView('layout.json', [
					'main_block' => json_encode([
						'error' => [
							'title' => $error
						]
					])
				]))->getOutput();

				break;

			default:
				echo (new CView('general.warning', [
					'header' => $error,
					'messages' => [],
					'theme' => getUserTheme(CWebUser::$data)
				]))->getOutput();
		}

		session_write_close();
		exit();
	}

	/**
	 * 通过 URL 参数设置布局模式（信息亭模式/普通模式）。
	 *
	 * 当 URL 中包含 ?kiosk=1 时，隐藏侧边栏和顶部菜单，以全屏模式显示页面。
	 * 设置后立即从 $_GET 中移除该参数，防止 CUrl 在生成后续链接时携带它。
	 */
	private function setLayoutModeByUrl() {
		if (hasRequest('kiosk')) {
			CViewHelper::saveLayoutMode(getRequest('kiosk') === '1' ? ZBX_LAYOUT_KIOSKMODE : ZBX_LAYOUT_NORMAL);

			// 从 $_GET 中移除参数，防止 CUrl 生成的 URL 中携带 kiosk 参数
			unset($_GET['kiosk']);
		}
	}

	/**
	 * 初始化核心 UI 组件并注册到组件注册表。
	 *
	 * 注册的组件：
	 * - 'router'：CRouter 路由器实例（处理 URL 到控制器的映射）
	 * - 'menu.main'：主导航菜单（仅登录用户）
	 * - 'menu.user'：用户菜单（仅登录用户）
	 */
	private function initComponents(): void {
		$this->component_registry->register('router', new CRouter());

		if (CWebUser::isLoggedIn()) {
			$this->component_registry->register('menu.main', CMenuHelper::getMainMenu());
			$this->component_registry->register('menu.user', CMenuHelper::getUserMenu());
		}
	}

	/**
	 * 初始化模块管理器并加载所有启用且用户有权限访问的模块。
	 *
	 * 流程：
	 * 1. 创建 CModuleManager 实例
	 * 2. 从数据库查询所有启用状态的模块
	 * 3. 逐个检查用户权限（CWebUser::checkAccess）
	 * 4. 加载模块清单（addModule）
	 * 5. 注册模块命名空间到自动加载器
	 * 6. 初始化所有非冲突模块
	 * 7. 收集并报告加载错误
	 */
	private function initModuleManager(): void {
		$this->module_manager = new CModuleManager($this->root_dir);

		// 从数据库获取所有启用的模块
		$db_modules = API::getApiService('module')->get([
			'output' => ['moduleid', 'id', 'relative_path', 'config'],
			'filter' => ['status' => MODULE_STATUS_ENABLED],
			'sortfield' => 'relative_path'
		], false);

		$modules_missing = [];

		foreach ($db_modules as $db_module) {
			// 检查用户是否有此模块的访问权限
			if (!CWebUser::checkAccess('modules.module.'.$db_module['moduleid'])) {
				continue;
			}

			$manifest = $this->module_manager->addModule($db_module['relative_path'], $db_module['moduleid'],
				$db_module['id'], $db_module['config']
			);

			if (!$manifest) {
				$modules_missing[] = $db_module['relative_path'];
			}
		}

		// 报告无法加载的模块
		if ($modules_missing) {
			error(_n('Cannot load module at: %1$s.', 'Cannot load modules at: %1$s.', implode(', ', $modules_missing),
				count($modules_missing)
			));
		}

		// 注册模块命名空间到自动加载器
		foreach ($this->module_manager->getNamespaces() as $namespace => $paths) {
			$this->autoloader->addNamespace($namespace, $paths);
		}

		// 初始化模块
		$this->module_manager->initModules();

		// 报告初始化错误
		array_map('error', $this->module_manager->getErrors());
	}

	/**
	 * 设置 Zabbix Server 地址（支持 HA 高可用集群自动发现）。
	 *
	 * 优先级：
	 * 1. 如果配置文件中已指定 ZBX_SERVER，直接使用
	 * 2. 否则查询 HA 节点列表（按最近访问时间排序）
	 * 3. 单个节点时直接使用该节点
	 * 4. 多节点时选择状态为 ACTIVE 的节点
	 * 5. 未找到活跃节点时保持 null（前端将通过页面提示）
	 */
	private function setServerAddress(): void {
		global $ZBX_SERVER, $ZBX_SERVER_PORT;

		// 配置文件已指定服务器地址，直接使用
		if ($ZBX_SERVER !== null) {
			$ZBX_SERVER_PORT = $ZBX_SERVER_PORT !== null ? (int) $ZBX_SERVER_PORT : ZBX_SERVER_PORT_DEFAULT;

			return;
		}

		// 查询 HA 节点列表
		$ha_nodes = API::getApiService('hanode')->get([
			'output' => ['address', 'port', 'status'],
			'sortfield' => 'lastaccess',
			'sortorder' => 'DESC'
		], false);

		$active_node = null;

		// 单个节点：直接使用（可能是单节点部署）
		if (count($ha_nodes) == 1) {
			$active_node = $ha_nodes[0];
		}
		else {
			// 多节点：选择状态为 ACTIVE 的节点
			foreach ($ha_nodes as $node) {
				if ($node['status'] == ZBX_NODE_STATUS_ACTIVE) {
					$active_node = $node;
					break;
				}
			}
		}

		if ($active_node !== null) {
			$ZBX_SERVER = $active_node['address'];
			$ZBX_SERVER_PORT = $active_node['port'];
		}

		if ($ZBX_SERVER_PORT !== null) {
			$ZBX_SERVER_PORT = (int) $ZBX_SERVER_PORT;
		}
	}
}
