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


/**
 * CAuthenticationHelper - Zabbix 认证辅助类
 *
 * 用于访问一次性加载的认证 API 参数。定义了所有认证相关的常量，包括：
 * - 认证类型（内部认证、LDAP、SAML、HTTP 认证）
 * - 密码检查规则和最小长度
 * - LDAP/SAML JIT 配置状态
 * - MFA 多因素认证状态
 *
 * 提供懒加载机制：首次调用 get() 时从 API 加载所有认证参数并缓存，
 * 同时支持获取无需认证的公共参数（如登录页面所需的认证配置）。
 */
class CAuthenticationHelper {

	// 认证类型
	public const AUTHENTICATION_TYPE = 'authentication_type';
	// 已禁用用户的默认用户组 ID
	public const DISABLED_USER_GROUPID = 'disabled_usrgrpid';
	// HTTP 认证是否启用
	public const HTTP_AUTH_ENABLED = 'http_auth_enabled';
	// HTTP 认证用户名是否区分大小写
	public const HTTP_CASE_SENSITIVE = 'http_case_sensitive';
	// HTTP 认证是否显示登录表单
	public const HTTP_LOGIN_FORM = 'http_login_form';
	// HTTP 认证是否去除域名前缀
	public const HTTP_STRIP_DOMAINS = 'http_strip_domains';
	// JIT 配置间隔
	public const JIT_PROVISION_INTERVAL = 'jit_provision_interval';
	// LDAP 认证是否启用
	public const LDAP_AUTH_ENABLED = 'ldap_auth_enabled';
	// LDAP 用户目录 ID
	public const LDAP_USERDIRECTORYID = 'ldap_userdirectoryid';
	// LDAP 认证用户名是否区分大小写
	public const LDAP_CASE_SENSITIVE = 'ldap_case_sensitive';
	// LDAP JIT 配置状态
	public const LDAP_JIT_STATUS = 'ldap_jit_status';
	// 密码检查规则
	public const PASSWD_CHECK_RULES = 'passwd_check_rules';
	// 密码最小长度
	public const PASSWD_MIN_LENGTH = 'passwd_min_length';
	// SAML 认证是否启用
	public const SAML_AUTH_ENABLED = 'saml_auth_enabled';
	// SAML 认证用户名是否区分大小写
	public const SAML_CASE_SENSITIVE = 'saml_case_sensitive';
	// SAML JIT 配置状态
	public const SAML_JIT_STATUS = 'saml_jit_status';
	// MFA（多因素认证）状态
	public const MFA_STATUS = 'mfa_status';
	// MFA ID
	public const MFAID = 'mfaid';

	/** @var array 认证参数缓存（需登录后访问） */
	private static $params = [];
	/** @var array 公共认证参数缓存（登录前即可访问） */
	private static $params_public = [];

	/**
	 * 用户目录 API 对象参数数组。
	 *
	 * @var array
	 */
	protected static array $userdirectory_params = [];

	/**
	 * 获取指定认证参数字段的值（懒加载）。
	 * 首次调用时从 Authentication API 加载全部参数，后续调用直接返回缓存值。
	 *
	 * @throws Exception
	 *
	 * @return string
	 */
	public static function get(string $field): string {
		if (!self::$params) {
			self::$params = API::Authentication()->get(['output' => CAuthentication::getOutputFields()]);

			if (self::$params === false) {
				throw new Exception(_('Unable to load authentication API parameters.'));
			}
		}

		return self::$params[$field];
	}

	/**
	 * 重置认证参数缓存（通常在配置变更后调用）。
	 */
	public static function reset() {
		self::$params = [];
	}

	/**
	 * 获取无需认证即可访问的公共认证参数。
	 * 用于登录页面等在用户未认证时仍需获取认证配置的场景。
	 *
	 * @param string $field
	 *
	 * @return string
	 */
	public static function getPublic(string $field): string {
		if (!self::$params_public) {
			self::$params_public = CAuthentication::getPublic();
		}

		return self::$params_public[$field];
	}

	/**
	 * 获取 SAML 用户目录 ID。
	 * 通过 userdirectory API 查询 idp_type 为 SAML 的用户目录。
	 *
	 * @return string
	 *
	 */
	public static function getSamlUserdirectoryid(): string {
		$userdirectoryid = API::getApiService('userdirectory')->get([
			'output' => ['userdirectoryid'],
			'filter' => ['idp_type' => IDP_TYPE_SAML]
		]);

		if (!$userdirectoryid) {
			throw new Exception(_('Unable to find SAML userdirectory.'));
		}

		return $userdirectoryid[0]['userdirectoryid'];
	}

	/**
	 * 获取启用了 SCIM 的 SAML 用户目录 ID。
	 * 与 getSamlUserdirectoryid 的区别是额外检查 scim_status 必须已启用。
	 *
	 * @return string
	 *
	 */
	public static function getSamlUserdirectoryidForScim(): string {
		$userdirectoryid = API::getApiService('userdirectory')->get([
			'output' => ['userdirectoryid', 'scim_status'],
			'filter' => ['idp_type' => IDP_TYPE_SAML]
		]);

		if (!$userdirectoryid || $userdirectoryid[0]['scim_status'] == 0) {
			throw new Exception(_('Unable to find SAML userdirectory.'));
		}

		return $userdirectoryid[0]['userdirectoryid'];
	}

	/**
	 * 检查指定用户目录的 LDAP 配置是否已启用。
	 * 条件：LDAP JIT 全局启用 + 指定用户目录的配置状态已启用 + 类型为 LDAP。
	 *
	 * @return bool
	 */
	public static function isLdapProvisionEnabled($userdirectoryid): bool {
		if ($userdirectoryid == 0 || self::get(self::LDAP_JIT_STATUS) != JIT_PROVISIONING_ENABLED) {
			return false;
		}

		return API::UserDirectory()->get([
			'countOutput' => true,
			'userdirectoryids' => [$userdirectoryid],
			'filter' => ['provision_status' => JIT_PROVISIONING_ENABLED, 'idp_type' => IDP_TYPE_LDAP]
		]) > 0;
	}

	/**
	 * 根据 JIT 配置间隔检查是否需要为用户执行配置操作。
	 * 将 jit_provision_interval 转换为秒数，判断时间戳加上间隔后是否已过期。
	 *
	 * @param int $timestamp
	 *
	 * @return bool true 表示需要执行配置
	 */
	public static function isTimeToProvision($timestamp): bool {
		$jit_interval = timeUnitToSeconds(self::get(self::JIT_PROVISION_INTERVAL));

		return ($timestamp + $jit_interval) < time();
	}
}
