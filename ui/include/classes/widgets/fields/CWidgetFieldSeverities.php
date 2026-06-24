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


namespace Zabbix\Widgets\Fields;

/**
 * 严重性多选字段
 *
 * 仪表盘小部件配置表单中的告警严重性级别选择器。预设所有严重性级别选项。
 */
class CWidgetFieldSeverities extends CWidgetFieldCheckBoxList {

	public const DEFAULT_VIEW = \CWidgetFieldSeveritiesView::class;

	public function __construct(string $name, ?string $label = null) {
		parent::__construct($name, $label, range(TRIGGER_SEVERITY_NOT_CLASSIFIED, TRIGGER_SEVERITY_COUNT - 1));
	}
}
