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
 * CSeverityHelper - Zabbix 严重级别辅助类
 *
 * 管理触发器严重级别的名称、CSS 样式和颜色配置。
 * 支持 7 个级别：OK、未分类、信息、警告、平均、高、灾难。
 * 名称和颜色从全局设置（CSettingsHelper）中读取，支持用户自定义。
 */
class CSeverityHelper {

	/**
	 * 获取指定严重级别的名称（从全局设置中读取）。
	 */
	public static function getName(int $severity): string {
		switch ($severity) {
			case ZBX_SEVERITY_OK:
				return _('OK');
			case TRIGGER_SEVERITY_NOT_CLASSIFIED:
				return _(CSettingsHelper::get(CSettingsHelper::SEVERITY_NAME_0));
			case TRIGGER_SEVERITY_INFORMATION:
				return _(CSettingsHelper::get(CSettingsHelper::SEVERITY_NAME_1));
			case TRIGGER_SEVERITY_WARNING:
				return _(CSettingsHelper::get(CSettingsHelper::SEVERITY_NAME_2));
			case TRIGGER_SEVERITY_AVERAGE:
				return _(CSettingsHelper::get(CSettingsHelper::SEVERITY_NAME_3));
			case TRIGGER_SEVERITY_HIGH:
				return _(CSettingsHelper::get(CSettingsHelper::SEVERITY_NAME_4));
			case TRIGGER_SEVERITY_DISASTER:
				return _(CSettingsHelper::get(CSettingsHelper::SEVERITY_NAME_5));
			default:
				return _('Unknown');
		}
	}

	/**
	 * 获取严重级别的 CSS 背景样式类名。
	 */
	public static function getStyle(?int $severity, bool $type = true): ?string {
		if (!$type) { return ZBX_STYLE_NORMAL_BG; }

		switch ($severity) {
			case ZBX_SEVERITY_OK: return ZBX_STYLE_NORMAL_BG;
			case TRIGGER_SEVERITY_DISASTER: return ZBX_STYLE_DISASTER_BG;
			case TRIGGER_SEVERITY_HIGH: return ZBX_STYLE_HIGH_BG;
			case TRIGGER_SEVERITY_AVERAGE: return ZBX_STYLE_AVERAGE_BG;
			case TRIGGER_SEVERITY_WARNING: return ZBX_STYLE_WARNING_BG;
			case TRIGGER_SEVERITY_INFORMATION: return ZBX_STYLE_INFO_BG;
			case TRIGGER_SEVERITY_NOT_CLASSIFIED: return ZBX_STYLE_NA_BG;
			default: return null;
		}
	}

	public static function getStatusStyle(int $severity): ?string {
		switch ($severity) {
			case TRIGGER_SEVERITY_DISASTER: return ZBX_STYLE_STATUS_DISASTER_BG;
			case TRIGGER_SEVERITY_HIGH: return ZBX_STYLE_STATUS_HIGH_BG;
			case TRIGGER_SEVERITY_AVERAGE: return ZBX_STYLE_STATUS_AVERAGE_BG;
			case TRIGGER_SEVERITY_WARNING: return ZBX_STYLE_STATUS_WARNING_BG;
			case TRIGGER_SEVERITY_INFORMATION: return ZBX_STYLE_STATUS_INFO_BG;
			case TRIGGER_SEVERITY_NOT_CLASSIFIED: return ZBX_STYLE_STATUS_NA_BG;
			default: return null;
		}
	}

	public static function getSeverityFlhStyle($severity): ?string {
		switch ($severity) {
			case TRIGGER_SEVERITY_DISASTER: return ZBX_STYLE_FLH_DISASTER_BG;
			case TRIGGER_SEVERITY_HIGH: return ZBX_STYLE_FLH_HIGH_BG;
			case TRIGGER_SEVERITY_AVERAGE: return ZBX_STYLE_FLH_AVERAGE_BG;
			case TRIGGER_SEVERITY_WARNING: return ZBX_STYLE_FLH_WARNING_BG;
			case TRIGGER_SEVERITY_INFORMATION: return ZBX_STYLE_FLH_INFO_BG;
			case TRIGGER_SEVERITY_NOT_CLASSIFIED: return ZBX_STYLE_FLH_NA_BG;
			default: return null;
		}
	}

	/**
	 * 获取严重级别的颜色（从全局设置中读取）。
	 */
	public static function getColor(int $severity): ?string {
		switch ($severity) {
			case TRIGGER_SEVERITY_DISASTER: return CSettingsHelper::get(CSettingsHelper::SEVERITY_COLOR_5);
			case TRIGGER_SEVERITY_HIGH: return CSettingsHelper::get(CSettingsHelper::SEVERITY_COLOR_4);
			case TRIGGER_SEVERITY_AVERAGE: return CSettingsHelper::get(CSettingsHelper::SEVERITY_COLOR_3);
			case TRIGGER_SEVERITY_WARNING: return CSettingsHelper::get(CSettingsHelper::SEVERITY_COLOR_2);
			case TRIGGER_SEVERITY_INFORMATION: return CSettingsHelper::get(CSettingsHelper::SEVERITY_COLOR_1);
			case TRIGGER_SEVERITY_NOT_CLASSIFIED:
			default: return CSettingsHelper::get(CSettingsHelper::SEVERITY_COLOR_0);
		}
	}

	/**
	 * 生成严重级别选项数组（label、value、style）。
	 */
	public static function getSeverities(int $min = TRIGGER_SEVERITY_NOT_CLASSIFIED, int $max = TRIGGER_SEVERITY_COUNT - 1): array {
		$severities = [];
		foreach (range($min, $max) as $severity) {
			$severities[] = ['label' => self::getName($severity), 'value' => $severity, 'style' => self::getStyle($severity)];
		}
		return $severities;
	}

	/**
	 * 生成严重级别单元格的 HTML（表格列或 div）。
	 */
	public static function makeSeverityCell(int $severity, $text = null, bool $force_normal = false, bool $return_as_div = false) {
		if ($text === null) { $text = self::getName($severity); }
		if ($force_normal) { return new CCol($text); }

		$return = $return_as_div ? new CDiv($text) : new CCol($text);
		return $return->addClass(self::getStyle($severity));
	}
}
