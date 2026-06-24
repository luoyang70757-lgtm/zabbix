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
 * CTimePeriodHelper - Zabbix 时间周期辅助类
 *
 * 管理图表时间范围的操作，包括：
 * - 最小/最大支持周期
 * - 时间范围的前移/后移
 * - 缩放（zoom out）
 * - 时间格式规范化
 * - 相对偏移调整
 */
class CTimePeriodHelper {

	/**
	 * 获取最小支持的时间周期（秒）。
	 */
	public static function getMinPeriod(): int { return ZBX_MIN_PERIOD; }

	/**
	 * 获取最大支持的时间周期（秒）。
	 * 根据 CSettingsHelper::MAX_PERIOD 计算。
	 */
	public static function getMaxPeriod(?DateTimeZone $timezone = null): int {
		static $max_period;
		if ($max_period === null) {
			$range_time_parser = new CRangeTimeParser();
			$range_time_parser->parse('now-'.CSettingsHelper::get(CSettingsHelper::MAX_PERIOD));
			$max_period = time() - $range_time_parser->getDateTime(true, $timezone)->getTimestamp();
		}
		return $max_period;
	}

	/**
	 * 向前移动时间范围（偏移一个周期，但不超过当前时间）。
	 */
	public static function increment(array &$time_period): void {
		$period = $time_period['to_ts'] - $time_period['from_ts'] + 1;
		$offset = min($period, time() - $time_period['to_ts']);
		$time_period['from_ts'] += $offset;
		$time_period['to_ts'] += $offset;
		$time_period['from'] = date(ZBX_FULL_DATE_TIME, $time_period['from_ts']);
		$time_period['to'] = date(ZBX_FULL_DATE_TIME, $time_period['to_ts']);
	}

	/**
	 * 向后移动时间范围。
	 */
	public static function decrement(array &$time_period): void {
		$period = $time_period['to_ts'] - $time_period['from_ts'] + 1;
		$offset = min($period, $time_period['from_ts']);
		$time_period['from_ts'] -= $offset;
		$time_period['to_ts'] -= $offset;
		$time_period['from'] = date(ZBX_FULL_DATE_TIME, $time_period['from_ts']);
		$time_period['to'] = date(ZBX_FULL_DATE_TIME, $time_period['to_ts']);
	}

	/**
	 * 放大时间范围（zoom out，范围扩大两倍左右）。
	 */
	public static function zoomOut(array &$time_period): void {
		$period = $time_period['to_ts'] - $time_period['from_ts'] + 1;
		$to_offset = min((int) ($period / 2), time() - $time_period['to_ts']);
		$from_offset = min($period - $to_offset, $time_period['from_ts']);
		$time_period['from_ts'] -= $from_offset;
		$time_period['to_ts'] += $to_offset;
		$max_period = self::getMaxPeriod();
		if ($time_period['to_ts'] - $time_period['from_ts'] + 1 > $max_period) { $time_period['from_ts'] = $time_period['to_ts'] - $max_period; }
		$time_period['from'] = date(ZBX_FULL_DATE_TIME, $time_period['from_ts']);
		$time_period['to'] = date(ZBX_FULL_DATE_TIME, $time_period['to_ts']);
	}

	/**
	 * 用户修改时间范围后应用正确格式。
	 */
	public static function rangeChange(array &$time_period): void {
		$absolute_time_parser = new CAbsoluteTimeParser();
		foreach (['from' => 'from_ts', 'to' => 'to_ts'] as $field => $field_ts) {
			if ($absolute_time_parser->parse($time_period[$field]) === CParser::PARSE_SUCCESS) {
				$time_period[$field] = date(ZBX_FULL_DATE_TIME, $time_period[$field_ts]);
			}
		}
	}

	/**
	 * 对时间范围应用相对偏移（微调时间范围）。
	 */
	public static function rangeOffset(array &$time_period, int $from_offset, int $to_offset): void {
		$time_period['from_ts'] += $from_offset;
		$time_period['to_ts'] -= $to_offset;
		$time_period['from'] = date(ZBX_FULL_DATE_TIME, $time_period['from_ts']);
		$time_period['to'] = date(ZBX_FULL_DATE_TIME, $time_period['to_ts']);
	}
}
