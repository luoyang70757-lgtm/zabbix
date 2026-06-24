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
 * Web 用户会话管理类。
 *
 * 管理前端用户的认证状态和用户数据。核心属性 $data 包含当前用户的所有信息：
 *   - sessionid: 会话 ID
 *   - username:   用户名
 *   - userid:     用户 ID（0 表示未登录/Guest）
 *   - lang:       界面语言
 *   - theme:      界面主题
 *   - type:       用户类型（USER_TYPE_ZABBIX_USER / USER_TYPE_ZABBIX_ADMIN / USER_TYPE_SUPER_ADMIN）
 *   - gui_access: 前端访问权限
 *   - debug_mode: 调试模式
 *   - roleid:     角色 ID
 *   - autologin:  自动登录
 *
 * 主要功能：login（登录）、logout（退出）、checkAuthentication（会话验证）、
 * checkAccess（权限检查）、setDefault（设置默认访客数据）、isLoggedIn / isGuest 状态查询。
 */
class CWebUser {

	/** @var array|null 当前用户的完整数据 */
	public static $data = null;

	/**
	 * 控制 checkAuthentication 中是否延长会话有效期的标志。
	 * 设置为 false 可禁用自动续期。
	 */
	static $extend_session = true;

	/**
	 * 禁用会话自动续期。
	 */
	public static function disableSessionExtension() {
		self::$extend_session = false;
	}

	/**
	 * 尝试登录用户。成功后将用户数据填充到 self::$data。
	 *
	 * 登录流程：
	 * 1. 调用 API::User()->login() 验证用户名密码
	 * 2. 检查 GUI 访问权限是否被禁用
	 * 3. 处理登录失败尝试的记录（存储在 CProfile 中）
	 * 4. 设置 API 包装器的认证信息
	 *
	 * @param string $login    用户名
	 * @param string $password 密码
	 *
	 * @throws Exception 如果用户无法登录
	 *
	 * @return bool
	 */
	public static function login(string $login, string $password): bool {
		try {
			self::$data = API::User()->login([
				'username' => $login,
				'password' => $password,
				'userData' => true
			]);

			if (!self::$data) {
				throw new Exception();
			}

			API::getWrapper()->auth = [
				'type' => CJsonRpc::AUTH_TYPE_FRONTEND,
				'auth' => self::$data['sessionid']
			];

			if (self::$data['gui_access'] == GROUP_GUI_ACCESS_DISABLED) {
				error(_('GUI access disabled.'));
				throw new Exception();
			}

			if (self::$data['mfaid'] == 0 && isset(self::$data['attempt_failed']) && self::$data['attempt_failed']) {
				CProfile::init();
				CProfile::update('web.login.attempt.failed', self::$data['attempt_failed'], PROFILE_TYPE_INT);
				CProfile::update('web.login.attempt.ip', self::$data['attempt_ip'], PROFILE_TYPE_STR);
				CProfile::update('web.login.attempt.clock', self::$data['attempt_clock'], PROFILE_TYPE_INT);
				if (!CProfile::flush()) {
					return false;
				}
			}

			return true;
		}
		catch (Exception $e) {
			self::setDefault();
			return false;
		}
	}

	/**
	 * 退出当前用户登录，销毁 PHP 会话。
	 */
	public static function logout(): void {
		if (API::User()->logout([])) {
			self::$data = null;
			session_destroy();
		}
	}

	/**
	 * 通过 session ID 验证用户身份。成功后将用户数据填充到 self::$data。
	 *
	 * @param string $sessionid 会话 ID
	 *
	 * @return bool 验证成功且 GUI 访问未被禁用返回 true
	 */
	public static function checkAuthentication(string $sessionid): bool {
		self::$data = API::User()->checkAuthentication([
			'sessionid' => $sessionid,
			'extend' => self::$extend_session
		]);

		return self::$data && self::$data['gui_access'] != GROUP_GUI_ACCESS_DISABLED;
	}

	/**
	 * 检查当前已认证用户是否有指定访问规则的权限。
	 *
	 * @param string $rule_name 规则名称
	 *
	 * @return bool 有权限返回 true，否则返回 false
	 *
	 * @throws Exception
	 */
	public static function checkAccess(string $rule_name): bool {
		if (empty(self::$data) || self::$data['roleid'] == 0) {
			return false;
		}

		return CRoleHelper::checkAccess($rule_name, self::$data['roleid']);
	}

	/**
	 * 设置默认用户数据（用于未登录/Guest 状态）。
	 * 重置所有用户属性为安全默认值。
	 */
	public static function setDefault(): void {
		self::$data = [
			'sessionid' => CEncryptHelper::generateKey(),
			'username' => ZBX_GUEST_USER,
			'userid' => 0,
			'lang' => CSettingsHelper::getPublic(CSettingsHelper::DEFAULT_LANG),
			'theme' => CSettingsHelper::getPublic(CSettingsHelper::DEFAULT_THEME),
			'type' => 0,
			'gui_access' => GROUP_GUI_ACCESS_SYSTEM,
			'debug_mode' => false,
			'roleid' => 0,
			'autologin' => 0
		];
	}

	/**
	 * 返回当前用户类型。
	 *
	 * @return int USER_TYPE_ZABBIX_USER / USER_TYPE_ZABBIX_ADMIN / USER_TYPE_SUPER_ADMIN
	 */
	public static function getType() {
		return self::$data ? self::$data['type'] : 0;
	}

	/**
	 * 返回调试模式是否启用。
	 *
	 * @return bool
	 */
	public static function getDebugMode() {
		return (self::$data && self::$data['debug_mode']);
	}

	/**
	 * 返回当前用户是否已登录（userid > 0）。
	 *
	 * @return bool
	 */
	public static function isLoggedIn() {
		return (self::$data && self::$data['userid']);
	}

	/**
	 * 返回当前用户是否为 Guest（用户名等于 ZBX_GUEST_USER）。
	 *
	 * @return bool
	 */
	public static function isGuest() {
		return (self::$data && self::$data['username'] == ZBX_GUEST_USER);
	}

	/**
	 * 返回 Guest 用户是否有前端访问权限。
	 *
	 * @return bool
	 */
	public static function isGuestAllowed() {
		$guest = DB::select('users', [
			'output' => ['userid'],
			'filter' => ['username' => ZBX_GUEST_USER]
		]);

		return check_perm2system($guest[0]['userid'])
			&& getUserGuiAccess($guest[0]['userid']) != GROUP_GUI_ACCESS_DISABLED;
	}

	/**
	 * 返回页面刷新频率（秒）。
	 *
	 * @return int
	 */
	public static function getRefresh() {
		return timeUnitToSeconds(self::$data['refresh']);
	}

	/**
	 * 返回界面语言的 HTML lang 标签属性值（如 'en', 'zh'）。
	 *
	 * @return string
	 */
	public static function getLang() {
		return (self::$data) ? substr(self::$data['lang'], 0, strpos(self::$data['lang'], '_')) : 'en';
	}

	/**
	 * 获取用户 IP 地址（来自 $_SERVER['REMOTE_ADDR']）。
	 *
	 * @return string
	 */
	public static function getIp(): string {
		return $_SERVER['REMOTE_ADDR'];
	}

	/**
	 * 检查用户是否启用了自动登录。
	 *
	 * @return bool
	 */
	public static function isAutologinEnabled(): bool {
		return (CWebUser::$data['autologin'] === '1');
	}
}
