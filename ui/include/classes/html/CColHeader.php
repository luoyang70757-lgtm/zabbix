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
 * HTML <th> 表头单元格组件。
 *
 * 继承自 CCol，将标签名覆盖为 'th'。用于表格的表头行。
 * 当 CRow 设置了 heading_column 参数时，该列会自动使用 CColHeader。
 *
 * 使用示例：
 *   // 手动创建表头单元格
 *   (new CColHeader('主机名'))->setColSpan(2);
 */
class CColHeader extends CCol {

	public function __construct($item = null) {
		$this->tag = 'th';
		parent::__construct($item);
	}
}
