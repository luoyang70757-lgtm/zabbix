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
 * CCsrfTokenHelper - Zabbix CSRF 令牌辅助类
 *
 * 生成和验证 CSRF（跨站请求伪造）令牌，用于保护表单提交和 API 请求的安全性。
 * 令牌基于用户 secret 和操作 action 通过 HMAC 签名生成，
 * 通过 CEncryptHelper 的 sign/checkSign 方法进行签名和验证。
 */
class CCsrfTokenHelper {

	/**
	 * @deprecated  为兼容旧模块保留，请使用 CSRF_TOKEN_NAME 常量。
	 */
	public const CSRF_TOKEN_NAME = CSRF_TOKEN_NAME;

	/**
	 * 生成 CSRF 令牌。
	 * 使用用户 secret 和操作名拼接后进行 HMAC 签名。
	 *
	 * @param string $action  控制器应执行的操作名
	 *
	 * @return string  CSRF 令牌字符串
	 */
	public static function get(string $action): string {
		return CEncryptHelper::sign(CWebUser::$data['secret'].$action);
	}

	/**
	 * 验证表单提交的 CSRF 令牌是否有效。
	 *
	 * @param string $csrf_token_form  表单提交的 CSRF 令牌
	 * @param string $action           控制器操作名
	 *
	 * @return bool  令牌有效返回 true
	 */
	public static function check(string $csrf_token_form, string $action): bool {
		return CEncryptHelper::checkSign(self::get($action), $csrf_token_form);
	}
}
