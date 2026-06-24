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
 * CSessionHelper - Zabbix 会话管理辅助类
 *
 * 封装 PHP 原生 $_SESSION 超全局变量的读写操作，提供统一的会话数据管理接口。
 * 支持会话数据的增删改查，以及会话销毁和会话ID获取。
 * 所有方法均为静态方法，可全局直接调用。
 */
class CSessionHelper {

	/**
	 * 销毁当前会话，清除所有会话数据。
	 *
	 * @return boolean
	 */
	public static function clear(): bool {
		return session_destroy();
	}

	/**
	 * 检查指定键是否存在于会话数据中。
	 *
	 * @param string $key
	 *
	 * @return boolean
	 */
	public static function has(string $key): bool {
		return array_key_exists($key, $_SESSION);
	}

	/**
	 * 获取会话中指定键的值，不存在则返回 null。
	 *
	 * @param string $key
	 *
	 * @return mixed
	 */
	public static function get(string $key) {
		return self::has($key) ? $_SESSION[$key] : null;
	}

	/**
	 * 向会话中存储一个键值对。
	 *
	 * @param string $key
	 * @param mixed $value
	 */
	public static function set(string $key, $value): void {
		$_SESSION[$key] = $value;
	}

	/**
	 * 批量删除会话中的指定键。
	 *
	 * @param array $keys
	 */
	public static function unset(array $keys): void {
		foreach ($keys as $key) {
			unset($_SESSION[$key]);
		}
	}

	/**
	 * 获取当前会话 ID。
	 *
	 * @return string
	 */
	public static function getId(): string {
		return session_id();
	}

	/**
	 * 获取所有会话数据。
	 *
	 * @return array
	 */
	public static function getAll(): array {
		return $_SESSION;
	}
}
