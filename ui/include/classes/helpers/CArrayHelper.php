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
 * CArrayHelper - Zabbix 数组操作辅助类
 *
 * 提供各种数组操作方法，包括：
 * - 数组键的复制、重命名（支持普通数组和对象数组）
 * - 严格/宽松的按键获取值
 * - 多字段排序（支持升序/降序、自然排序）
 * - 数组去重查找、按模式过滤排序
 * - 哈希数组检测
 * - 按范围获取键值
 */
class CArrayHelper {

	/**
	 * @var array
	 */
	protected static $fields;

	private function __construct() {}

	/**
	 * 将数组中每个元素的键按照映射表复制为新键（保留旧键）。
	 *
	 * @param array $array
	 * @param array $field_map  键映射 ['旧键' => '新键']
	 *
	 * @return array
	 */
	public static function copyObjectsKeys(array $array, array $field_map) {
		foreach ($array as &$object) {
			foreach ($field_map as $old_key => $new_key) {
				$object[$new_key] = $object[$old_key];
			}
		}
		unset($object);

		return $array;
	}

	/**
	 * 严格按指定键获取数组中的值，如果缺少键则抛出异常。
	 *
	 * @throws InvalidArgumentException
	 *
	 * @param array $array
	 * @param array $keys
	 *
	 * @return array
	 */
	public static function getByKeysStrict(array $array, array $keys) {
		$result = [];
		foreach ($keys as $key) {
			if (!isset($array[$key])) {
				throw new InvalidArgumentException(sprintf('Array does not have element with key "%1$s".', $key));
			}
			$result[$key] = $array[$key];
		}

		return $result;
	}

	/**
	 * 宽松按指定键获取数组中的值，缺少键则跳过。
	 *
	 * @param array $array
	 * @param array $keys
	 *
	 * @return array
	 */
	public static function getByKeys(array $array, array $keys) {
		$result = [];
		foreach ($keys as $key) {
			if (array_key_exists($key, $array)) {
				$result[$key] = $array[$key];
			}
		}

		return $result;
	}

	/**
	 * 按数字键的范围获取数组子集。
	 *
	 * @param array $array
	 * @param int   $start  范围起始值
	 * @param int   $end    范围结束值
	 *
	 * @return array
	 */
	public static function getByKeysRange(array $array, $start, $end) {
		$result = [];
		foreach ($array as $key => $val) {
			if ($key >= $start && $key <= $end) {
				$result[$key] = $val;
			}
		}

		return $result;
	}

	/**
	 * 按映射表重命名单个数组中的键。
	 *
	 * @param array $array
	 * @param array $field_map  ['旧键' => '新键']
	 *
	 * @return array
	 */
	public static function renameKeys(array $array, array $field_map) {
		foreach ($field_map as $old_key => $new_key) {
			if (array_key_exists($old_key, $array)) {
				$array[$new_key] = $array[$old_key];
				unset($array[$old_key]);
			}
		}

		return $array;
	}

	/**
	 * 按映射表重命名对象数组中每个元素的键。
	 *
	 * @param array $array
	 * @param array $field_map  ['旧键' => '新键']
	 *
	 * @return array
	 */
	public static function renameObjectsKeys(array $array, array $field_map) {
		foreach ($array as &$object) {
			foreach ($field_map as $old_key => $new_key) {
				$object[$new_key] = $object[$old_key];
				unset($object[$old_key]);
			}
		}
		unset($object);

		return $array;
	}

	/**
	 * 按多字段对数组排序。
	 * 使用 uasort 保持键值关联，支持多字段组合排序。
	 *
	 * @param array $array  要排序的数组（引用传递）
	 * @param array $fields 排序字段，可以是字符串（字段名）或带 field/order 的数组
	 */
	public static function sort(array &$array, array $fields) {
		foreach ($fields as $fid => $field) {
			if (!is_array($field)) {
				$fields[$fid] = ['field' => $field, 'order' => ZBX_SORT_UP];
			}
		}
		self::$fields = $fields;
		uasort($array, [self::class, 'compare']);
	}

	/**
	 * uasort 回调比较方法。
	 * 按字段顺序逐一比较，支持自然排序（不区分大小写）。
	 * 缺失或为 null 的字段被视为最小值。
	 *
	 * @param $a
	 * @param $b
	 *
	 * @return int
	 */
	protected static function compare($a, $b) {
		foreach (self::$fields as $field) {
			// 缺失字段按最小字符串处理
			if (!isset($a[$field['field']]) && !isset($b[$field['field']])) {
				$cmp = 0;
			}
			elseif (!isset($a[$field['field']])) {
				$cmp = -1;
			}
			elseif (!isset($b[$field['field']])) {
				$cmp = 1;
			}
			else {
				$cmp = strnatcasecmp($a[$field['field']], $b[$field['field']]);
			}

			if ($cmp != 0) {
				return $cmp * ($field['order'] == ZBX_SORT_UP ? 1 : -1);
			}
		}
		return 0;
	}

	/**
	 * 按键对数组升序排序（自然排序，不区分大小写）。
	 *
	 * @param array $array
	 */
	public static function ksort(array &$array): void {
		uksort($array, 'strnatcasecmp');
	}

	/**
	 * 比较两个数组，从 $a1 中删除与 $a2 值相等的项（跳过数组类型和 $skipKeys 中的键）。
	 *
	 * @param array $a1       要修改的数组
	 * @param array $a2       比较参照数组
	 * @param array $skipKeys 忽略的键
	 *
	 * @return array
	 */
	public static function unsetEqualValues(array $a1, array $a2, array $skipKeys = []) {
		foreach ($skipKeys as $key) {
			unset($a2[$key]);
		}

		foreach ($a1 as $key => $value) {
			if (isset($a2[$key]) && !is_array($value) && !is_array($a2[$key])
					&& (string) $a1[$key] === (string) $a2[$key]) {
				unset($a1[$key]);
			}
		}

		return $a1;
	}

	/**
	 * 在二维数组中查找指定字段有重复值的元素。
	 * 支持单字段和双字段联合去重查找。
	 *
	 * @param array      $arrays         二维数组
	 * @param string     $uniqueField    唯一性字段
	 * @param string     $uniqueField2   第二个唯一性字段（可选）
	 *
	 * @return null|array  找到的第一个重复元素，没有则返回 null
	 */
	public static function findDuplicate(array $arrays, $uniqueField, $uniqueField2 = null) {
		$uniqueValues = [];

		foreach ($arrays as $array) {
			$value = $array[$uniqueField];

			if ($uniqueField2 !== null) {
				$uniqueByValue = $array[$uniqueField2];

				if (isset($uniqueValues[$uniqueByValue]) && isset($uniqueValues[$uniqueByValue][$value])) {
					return $array;
				}
				$uniqueValues[$uniqueByValue][$value] = $value;
			}
			else {
				if (isset($uniqueValues[$value])) {
					return $array;
				}
				$uniqueValues[$value] = $value;
			}
		}
	}

	/**
	 * 按字段值匹配模式排序，匹配项排在最前，返回前 $limit 个对象。
	 *
	 * @param array  $array
	 * @param string $field
	 * @param string $pattern
	 * @param int    $limit
	 *
	 * @return array
	 */
	public static function sortByPattern(array $array, $field, $pattern, $limit) {
		$chunk_size = $limit;

		$result = [];

		foreach ($array as $key => $value) {
			if (mb_strtolower($value[$field]) === mb_strtolower($pattern)) {
				$result = [$key => $value] + $result;
			}
			elseif ($limit > 0) {
				$result[$key] = $value;
			}
			else {
				continue;
			}
			$limit--;
		}

		if ($result) {
			$result = array_chunk($result, $chunk_size, true);
			$result = $result[0];
		}

		return $result;
	}

	/**
	 * 判断数组是否为哈希数组（关联数组）。
	 * 如果键从 0 开始连续递增则为普通索引数组，否则为哈希数组。
	 *
	 * @param array $value
	 *
	 * @return bool
	 */
	public static function isHash($value): bool
	{
		$expectedKey = 0;

		foreach ($value as $key => $val) {
			if ($key !== $expectedKey++) {
				return true;
			}
		}

		return false;
	}
}
