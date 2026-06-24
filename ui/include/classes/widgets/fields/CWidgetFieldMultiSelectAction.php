<?php declare(strict_types=0);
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
 * 动作多选字段
 *
 * 仪表盘小部件配置表单中的动作选择器，用于选择告警动作。
 */
class CWidgetFieldMultiSelectAction extends CWidgetFieldMultiSelect {

	public const DEFAULT_VIEW = \CWidgetFieldMultiSelectActionView::class;

	public function __construct(string $name, ?string $label = null) {
		parent::__construct($name, $label);

		$this->inaccessible_caption = _('Inaccessible action');

		$this->setSaveType(ZBX_WIDGET_FIELD_TYPE_ACTION);
	}
}
