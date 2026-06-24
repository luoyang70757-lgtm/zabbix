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
 * Zabbix 登录页面入口
 *
 * 这个文件处理所有用户登录相关的逻辑，包括：
 *   - 用户名/密码表单登录
 *   - HTTP 认证跳转
 *   - SAML SSO 跳转
 *   - MFA（多因素认证）跳转
 *   - 游客登录
 *   - 退出登录（含 CSRF 无效时的处理）
 *   - 已登录用户的自动跳转
 *
 * 执行流程概览：
 *   1. 检测 reconnect 参数（退出登录请求）
 *   2. 检测 HTTP 认证是否启用，自动跳转
 *   3. 检测是否有登录表单提交，验证用户名密码
 *   4. 如果用户开启了 MFA，跳转到 MFA 验证页面
 *   5. 登录成功后跳转到目标页面
 *   6. 如果已登录，直接跳转到首页
 *   7. 以上都不满足，渲染登录表单页面
 */


// 加载用户会话类
require_once dirname(__FILE__).'/include/classes/user/CWebUser.php';

// 加载应用启动文件（初始化数据库连接、会话、模块等）
require_once dirname(__FILE__).'/include/config.inc.php';
// 加载表单辅助函数
require_once dirname(__FILE__).'/include/forms.inc.php';

// 标记当前页面文件名（用于 Zabbix 内部的页面追踪和日志）
$page['file'] = 'index.php';

// ─────────────────────────────────────────────────
// 第 1 步：处理 CSRF 无效时的退出登录
// 如果用户带 reconnect 参数但已经不在登录状态（比如 CSRF token 过期），
// 重定向到干净的登录页面，避免循环
// ─────────────────────────────────────────────────
if (hasRequest('reconnect') && !CWebUser::isLoggedIn()) {
	redirect('index.php');
}

// ─────────────────────────────────────────────────
// 第 2 步：定义并校验输入参数
// 格式：[类型, 是否必填, 标志位, 校验规则, 触发条件(用于必填校验), 字段显示名]
// ─────────────────────────────────────────────────
// VAR	TYPE	OPTIONAL	FLAGS	VALIDATION	EXCEPTION
$fields = [
	'name' =>		[T_ZBX_STR, O_NO,	null,			null,		'isset({enter}) && {enter} != "'.ZBX_GUEST_USER.'"', _('Username')],
	'password' =>	[T_ZBX_STR, O_OPT,	P_NO_TRIM,		null,		'isset({enter}) && {enter} != "'.ZBX_GUEST_USER.'"'],
	'sessionid' =>	[T_ZBX_STR, O_OPT,	null,			null,		null],
	'reconnect' =>	[T_ZBX_INT, O_OPT,	P_SYS|P_ACT,	IN([1]),	null],
	'enter' =>		[T_ZBX_STR, O_OPT,	P_SYS,			null,		null],
	'autologin' =>	[T_ZBX_INT, O_OPT,	P_SYS,			IN([0,1]),	null],
	'request' =>	[T_ZBX_STR, O_OPT,	null,			null,		null],
	'form' =>		[T_ZBX_STR, O_OPT,	null,			null,		null]
];
check_fields($fields);

// ─────────────────────────────────────────────────
// 第 3 步：处理有效的退出登录请求
// 如果用户已登录且带了 reconnect 参数：
//   - SAML 启用了 SLO → 跳转到 SAML 单一登出
//   - 否则清除会话 → 重定向回登录页面
// ─────────────────────────────────────────────────
if (hasRequest('reconnect') && CWebUser::isLoggedIn()) {
	// SAML 认证开启时，如果配置了 SLO 登出 URL，先跳转到 SAML 登出
	if (CAuthenticationHelper::get(CAuthenticationHelper::SAML_AUTH_ENABLED) == ZBX_AUTH_SAML_ENABLED) {
		$provisioning = CProvisioning::forUserDirectoryId(CAuthenticationHelper::getSamlUserdirectoryid());
		$saml_config = $provisioning->getIdpConfig();

		if ($saml_config['slo_url'] !== '' && CSessionHelper::has('saml_data')) {
			redirect('index_sso.php?slo');
		}
	}

	// 非 SAML 或没有配置 SLO：直接注销并重定向
	CWebUser::logout();
	redirect('index.php');
}

// ─────────────────────────────────────────────────
// 第 4 步：读取自动登录和跳转目标参数
// autologin=1 表示用户勾选了"保持登录"复选框
// request 参数存储登录后要跳转的目标页面 URL
// ─────────────────────────────────────────────────
$autologin = hasRequest('enter') ? getRequest('autologin', 0) : getRequest('autologin', 1);
$request = getRequest('request', '');

// 安全检查：request 参数必须是本站 URL，防止开放重定向攻击
if ($request !== '' && !CHtmlUrlValidator::validateSameSite($request)) {
	$request = '';
}

// ─────────────────────────────────────────────────
// 第 5 步：HTTP 认证自动跳转
// 如果系统启用了 HTTP 认证（如 LDAP Basic Auth），
// 且不是通过表单提交来的，自动跳转到 HTTP 认证登录页
// ─────────────────────────────────────────────────
if (!hasRequest('form')
		&& CAuthenticationHelper::getPublic(CAuthenticationHelper::HTTP_AUTH_ENABLED) == ZBX_AUTH_HTTP_ENABLED
		&& CAuthenticationHelper::getPublic(CAuthenticationHelper::HTTP_LOGIN_FORM) == ZBX_AUTH_FORM_HTTP
		&& !hasRequest('enter')) {
	redirect('index_http.php');
}

// ─────────────────────────────────────────────────
// 第 6 步：表单登录处理
// 用户提交了登录表单（enter 参数存在），尝试验证用户名密码
// ─────────────────────────────────────────────────
if (hasRequest('enter') && CWebUser::login(getRequest('name', ZBX_GUEST_USER), getRequest('password', ''))) {
	// 登录成功：保存会话 ID
	CSessionHelper::set('sessionid', CWebUser::$data['sessionid']);

	// 如果用户的"自动登录"偏好与当前选择不一致，更新数据库
	if (CWebUser::$data['autologin'] != $autologin) {
		API::User()->update([
			'userid' => CWebUser::$data['userid'],
			'autologin' => $autologin
		]);
	}

	// ── MFA 处理 ──
	// 如果用户配置了多因素认证（mfaid > 0），
	// 先跳转到 MFA 验证页面，验证通过后再跳转目标页面
	if (CWebUser::$data['mfaid']) {
		CSessionHelper::set('confirmid', CWebUser::$data['sessionid']);

		// 清除 Duo 认证之前保存的临时状态数据
		if (CSessionHelper::has('state')) {
			CSessionHelper::unset(['state', 'username']);
		}

		$mfa_url = (new CUrl('index_mfa.php'));

		// 保留原始的跳转目标，MFA 验证完成后会继续跳转
		if ($request !== '') {
			$mfa_url->setArgument('request', $request);
		}

		redirect($mfa_url->toString());
	}

	// 无 MFA：直接跳转
	// 优先级：用户请求的目标页面 > 用户配置的默认首页 > 系统默认首页
	$redirect = array_filter([$request, CWebUser::$data['url'], CMenuHelper::getFirstUrl()]);
	redirect(reset($redirect));
}

// ─────────────────────────────────────────────────
// 第 7 步：已登录用户自动跳转
// 如果用户已有有效会话（非游客），直接跳转到首页，
// 不需要再显示登录页面
// ─────────────────────────────────────────────────
if (CWebUser::isLoggedIn() && !CWebUser::isGuest()) {
	redirect(CWebUser::$data['url'] ? : CMenuHelper::getFirstUrl());
}

// ─────────────────────────────────────────────────
// 第 8 步：渲染登录页面
// 以上所有条件都不满足时，显示登录表单
// ─────────────────────────────────────────────────

// 获取并清除系统中的消息（可能是上一次请求的提示信息）
$messages = get_and_clear_messages();

// 渲染登录视图，传入：
//   - http_login_url: HTTP 认证登录链接（如启用）
//   - saml_login_url: SAML SSO 登录链接（如启用）
//   - guest_login_url: 游客登录链接（如启用）
//   - autologin: 是否默认勾选"保持登录"
//   - error: 登录失败时的错误消息
echo (new CView('general.login', [
	'http_login_url' => (CAuthenticationHelper::getPublic(CAuthenticationHelper::HTTP_AUTH_ENABLED) == ZBX_AUTH_HTTP_ENABLED)
		? (new CUrl('index_http.php'))->setArgument('request', getRequest('request'))
		: '',
	'saml_login_url' => (CAuthenticationHelper::getPublic(CAuthenticationHelper::SAML_AUTH_ENABLED) == ZBX_AUTH_SAML_ENABLED)
		? (new CUrl('index_sso.php'))->setArgument('request', getRequest('request'))
		: '',
	'guest_login_url' => CWebUser::isGuestAllowed() ? (new CUrl())->setArgument('enter', ZBX_GUEST_USER) : '',
	'autologin' => $autologin == 1,
	'error' => (hasRequest('enter') && $messages) ? array_pop($messages) : null
]))->getOutput();

// 将 session 数据写入存储（文件/数据库），确保数据持久化
session_write_close();
