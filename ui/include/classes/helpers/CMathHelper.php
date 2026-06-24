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
 * CMathHelper - Zabbix 数学运算辅助类
 *
 * 提供防溢出（overflow safe）的数学运算方法：
 * - safeSum: 防溢出求和（优先累加小的正数或大的负数）
 * - safeMul: 防溢出乘法（优先乘绝对值接近 1 的值）
 * - safeAvg: 防溢出平均值（使用 Welford 增量算法）
 */
class CMathHelper {

	/**
	 * 防溢出求和。
	 * 先将数组按数值排序，然后交替从两端取值累加：
	 * 当前结果为正时加小值（头部），为负时加大值（尾部），以减小溢出风险。
	 *
	 * @param array $values
	 *
	 * @return float
	 */
	public static function safeSum(array $values): float {
		sort($values, SORT_NUMERIC);

		$result = $values[0];

		$head = 1;
		$tail = count($values) - 1;

		while ($head <= $tail) {
			$result += $values[$result > 0 ? $head++ : $tail--];
		}

		return $result;
	}

	/**
	 * 防溢出乘法。
	 * 按绝对值排序后，优先乘绝对值接近 1 的数。
	 *
	 * @param array $values
	 *
	 * @return float
	 */
	public static function safeMul(array $values): float {
		usort($values, function(float $a, float $b): int {
			return abs($a) <=> abs($b);
		});

		$result = $values[0];

		$head = 1;
		$tail = count($values) - 1;

		while ($head <= $tail) {
			$result *= $values[abs($result) > 1 ? $head++ : $tail--];
		}

		return $result;
	}

	/**
	 * 防溢出平均值（使用 Welford 增量算法避免除零和溢出）。
	 *
	 * @param array $values  非空数组
	 *
	 * @return float
	 */
	public static function safeAvg(array $values): float {
		sort($values, SORT_NUMERIC);

		$result = 0;

		$count = 1;
		$head = 0;
		$tail = count($values) - 1;

		while ($head <= $tail) {
			$value = $values[$result > 0 ? $head++ : $tail--];

			// 优化表达式避免溢出：M_n = M_{n-1} + (x_n - M_{n-1}) / n
			$result += $value / $count - $result / $count;

			$count++;
		}

		return $result;
	}
}
