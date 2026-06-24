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


namespace Widgets\Problems;

use Zabbix\Core\CWidget;

/**
 * 问题列表小部件
 *
 * 在仪表盘以列表形式展示告警问题，支持按严重性、状态、时间等条件筛选和排序。
 */
class Widget extends CWidget {

	public function getDefaultName(): string {
		return _('Problems');
	}

	public function getTranslationStrings(): array {
		return [
			'class.widget.js' => [
				'Collapse' => _('Collapse'),
				'Expand' => _('Expand')
			]
		];
	}
}
