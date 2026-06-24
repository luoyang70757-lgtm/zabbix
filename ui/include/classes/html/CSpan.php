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
 * HTML <span> 内联容器组件。
 *
 * 对应 HTML 的成对 <span> 标签，是最常用的内联元素容器。
 * 通常用于包裹文本、图标等内联内容，配合 CSS class 进行样式化。
 *
 * 使用示例：
 *   (new CSpan('状态: 正常'))
 *       ->addClass(ZBX_STYLE_GREEN)
 *       ->toString();
 */
class CSpan extends CTag {

	public function __construct($items = null) {
		parent::__construct('span', true);
		$this->addItem($items);
	}
}
