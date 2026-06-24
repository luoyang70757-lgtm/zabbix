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


namespace Widgets\DataOver;

use Zabbix\Core\CWidget;

/**
 * 数据概览小部件（已弃用）
 *
 * 在仪表盘中以表格形式展示多个主机和监控项的数据概览。此小部件已弃用。
 */
class Widget extends CWidget {

	public function getDefaultName(): string {
		return _('Data overview');
	}

	public function isDeprecated(): bool {
		return true;
	}
}
