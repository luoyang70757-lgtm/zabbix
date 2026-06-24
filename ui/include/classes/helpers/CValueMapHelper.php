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
 * CValueMapHelper - Zabbix 值映射辅助类
 *
 * 将监控项的原始值根据值映射规则转换为显示值。
 * 支持五种映射类型：
 * - EQUAL: 精确匹配
 * - GREATER_EQUAL: 大于等于
 * - LESS_EQUAL: 小于等于
 * - IN_RANGE: 范围内（如 1-5, 7, 10-20）
 * - REGEXP: 正则表达式匹配
 * - DEFAULT: 默认映射（没有匹配到其他规则时使用）
 *
 * 数值类型字段使用浮点比较，字符串类型字段使用精确比较。
 */
class CValueMapHelper {

	/**
	 * 对值应用值映射，返回格式："<映射值> (<原始值>)"。
	 * 如果没有匹配的映射，返回原始值。
	 */
	public static function applyValueMap($value_type, string $value, array $valuemap): string {
		$newvalue = static::getMappedValue($value_type, $value, $valuemap);
		return ($newvalue !== false) ? $newvalue.' ('.$value.')' : $value;
	}

	/**
	 * 获取值的映射结果。
	 * 遍历所有映射规则，找到第一个匹配的映射（DEFAULT类型始终匹配但优先级最低）。
	 */
	public static function getMappedValue($value_type, string $value, array $valuemap) {
		$newvalue = false;
		if (array_key_exists('mappings', $valuemap)) {
			foreach ($valuemap['mappings'] as $mapping) {
				if ($mapping['type'] == VALUEMAP_MAPPING_TYPE_DEFAULT) { $newvalue = $mapping['newvalue']; }
				elseif (static::matchMapping($value_type, $value, $mapping)) { $newvalue = $mapping['newvalue']; break; }
			}
		}
		return $newvalue;
	}

	/**
	 * 检查值是否匹配特定映射规则。
	 *
	 * @param int    $value_type       监控项值类型
	 * @param string $value            待匹配的值
	 * @param array  $mapping          映射规则（包含 type 和 value）
	 */
	public static function matchMapping($value_type, string $value, array $mapping): bool {
		$match_numeric = ($value_type == ITEM_VALUE_TYPE_FLOAT || $value_type == ITEM_VALUE_TYPE_UINT64);
		$result = false;

		switch ($mapping['type']) {
			case VALUEMAP_MAPPING_TYPE_EQUAL:
				$result = $match_numeric
					? (is_numeric($mapping['value']) && floatval($value) == floatval($mapping['value']))
					: ($value === $mapping['value']);
				break;

			case VALUEMAP_MAPPING_TYPE_GREATER_EQUAL:
				$result = ($match_numeric && floatval($value) >= floatval($mapping['value']));
				break;

			case VALUEMAP_MAPPING_TYPE_LESS_EQUAL:
				$result = ($match_numeric && floatval($value) <= floatval($mapping['value']));
				break;

			case VALUEMAP_MAPPING_TYPE_IN_RANGE:
				if (!$match_numeric) { break; }
				$ranges_parser = new CRangesParser(['with_minus' => true, 'with_float' => true, 'with_suffix' => true]);
				if ($ranges_parser->parse($mapping['value']) == CParser::PARSE_SUCCESS) {
					$value = floatval($value);
					foreach ($ranges_parser->getRanges() as $ranges) {
						if ($value == floatval($ranges[0]) || (count($ranges) == 2 && $value >= floatval($ranges[0]) && $value <= floatval($ranges[1]))) {
							$result = true;
							break;
						}
					}
				}
				break;

			case VALUEMAP_MAPPING_TYPE_REGEXP:
				$result = !$match_numeric
					&& @preg_match('/'.CRegexHelper::handleSlashEscaping($mapping['value']).'/', $value) == 1;
				break;

			case VALUEMAP_MAPPING_TYPE_DEFAULT:
				$result = true;
				break;
		}

		return $result;
	}
}
