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
 * CCookieHelper - Zabbix Cookie 辅助类
 *
 * 封装 PHP Cookie 操作，提供统一的 cookie 读写删除接口。
 * set() 方法会自动从 REQUEST_URI 中提取当前路径作为 cookie 的 path 参数。
 * 支持设置过期时间和安全标志（HTTPS、HttpOnly）。
 */
class CCookieHelper {

	/**
	 * 检查指定 cookie 是否存在。
	 *
	 * @param string $name
	 *
	 * @return boolean
	 */
	public static function has(string $name): bool {
		return array_key_exists($name, $_COOKIE);
	}

	/**
	 * 获取 cookie 值。
	 *
	 * @param string $name
	 *
	 * @return mixed
	 */
	public static function get(string $name) {
		return self::has($name) ? $_COOKIE[$name] : null;
	}

	/**
	 * 设置 cookie。
	 * 自动从当前请求 URI 中提取路径前缀作为 cookie 的路径范围。
	 *
	 * @param string  $name
	 * @param string  $value
	 * @param integer $time   过期时间戳，0 表示会话结束时过期
	 *
	 * @return boolean
	 */
	public static function set(string $name, string $value, int $time = 0): bool {
		// 从 REQUEST_URI 中提取路径前缀作为 cookie 路径
		$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
		$path = rtrim(substr($path, 0, strrpos($path, '/')), '/');

		if (!setcookie($name, $value, $time, $path, '', HTTPS, true)) {
			return false;
		}

		$_COOKIE[$name] = $value;

		return true;
	}

	/**
	 * 删除 cookie。
	 *
	 * @param string $name
	 *
	 * @return boolean
	 */
	public static function unset(string $name): bool {
		if (!setcookie($name, '', 0)) {
			return false;
		}

		unset($_COOKIE[$name]);

		return true;
	}

	/**
	 * 获取所有 cookie。
	 *
	 * @return array
	 */
	public static function getAll(): array {
		return $_COOKIE;
	}
}
