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
 * CRegexHelper - Zabbix 正则表达式辅助类
 *
 * 管理全局正则表达式的类型定义和分隔符列表，
 * 以及正则表达式中斜杠转义处理（用于值映射和正则匹配）。
 */
class CRegexHelper {

	/**
	 * 将正则表达式类型常量转换为可读字符串。
	 */
	public static function expression_type2str(?int $type = null) {
		$types = [
			EXPRESSION_TYPE_INCLUDED => _('Character string included'),
			EXPRESSION_TYPE_ANY_INCLUDED => _('Any character string included'),
			EXPRESSION_TYPE_NOT_INCLUDED => _('Character string not included'),
			EXPRESSION_TYPE_TRUE => _('Result is TRUE'),
			EXPRESSION_TYPE_FALSE => _('Result is FALSE')
		];

		if ($type === null) {
			return $types;
		}

		return array_key_exists($type, $types) ? $types[$type] : _('Unknown');
	}

	/**
	 * 返回正则表达式可用的分隔符列表。
	 */
	public static function expressionDelimiters(): array {
		return [
			',' => ',',
			'.' => '.',
			'/' => '/'
		];
	}

	/**
	 * 处理正则表达式中的斜杠转义。
	 * 当 '/' 前面有偶数个反斜杠时需要转义（前面没有转义它的反斜杠）。
	 *
	 * @param string $regex
	 *
	 * @return string
	 */
	public static function handleSlashEscaping(string $regex): string {
		$formatted_regex = '';
		$backslash_count = 0;

		for ($p = 0; isset($regex[$p]); $p++) {
			if ($regex[$p] === '\\') {
				$backslash_count++;
			}
			else {
				if ($regex[$p] === '/' && $backslash_count % 2 == 0) {
					$formatted_regex .= '\\';  // 转义未被转义的斜杠
				}
				$backslash_count = 0;
			}

			$formatted_regex .= $regex[$p];
		}

		return $formatted_regex;
	}
}
