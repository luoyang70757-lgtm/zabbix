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
 * CTimezoneHelper - Zabbix 时区辅助类
 *
 * 管理系统支持的所有时区列表，提供：
 * - 时区列表（含 UTC 偏移和标题）
 * - 时区标题获取（可选前缀）
 * - 时区支持检查
 * - 系统默认时区检测（从 php.ini date.timezone 获取）
 */
class CTimezoneHelper {

	/**
	 * 获取系统支持的时区列表。
	 * 格式：["Europe/London" => "(UTC+00:00) Europe/London", ...]
	 */
	public static function getList(): array {
		static $timezones;
		if ($timezones === null) {
			$timezones = [];
			foreach (DateTimeZone::listIdentifiers() as $timezone) {
				$offset = (new DateTimeZone($timezone))->getOffset(new DateTime());
				$timezones[$timezone] = ['offset' => $offset, 'timezone' => $timezone, 'title' => '(UTC'.($offset < 0 ? '-' : '+').gmdate('H:i', abs($offset)).') '.$timezone];
			}
			CArrayHelper::sort($timezones, ['offset', 'timezone']);
			$timezones = array_column($timezones, 'title', 'timezone');
		}
		return $timezones;
	}

	/**
	 * 获取时区标题，可选添加前缀。
	 */
	public static function getTitle(string $timezone, ?string $prefix = null): string {
		$timezone_title = self::getList()[$timezone];
		if ($prefix === null) { return $timezone_title; }
		return $prefix.': '.$timezone_title;
	}

	/**
	 * 检查指定时区是否在支持列表中。
	 */
	public static function isSupported(string $timezone): bool { return array_key_exists($timezone, self::getList()); }

	/**
	 * 获取系统默认时区（从 php.ini date.timezone 读取，不区分大小写，默认 UTC）。
	 */
	public static function getSystemTimezone(): string {
		$system_timezone_lower = strtolower(ini_get('date.timezone'));
		foreach (array_keys(self::getList()) as $timezone) {
			if ($system_timezone_lower === strtolower($timezone)) { return $timezone; }
		}
		return 'UTC';
	}
}
