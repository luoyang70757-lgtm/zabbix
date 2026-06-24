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
 * HTML <div> 容器组件。
 *
 * 对应 HTML 的成对 <div> 标签，是 Zabbix UI 中最常用的布局容器。
 * 可以包含任意子元素（字符串、其他 CTag 组件、或数组）。
 *
 * 使用示例：
 *   (new CDiv([
 *       new CSpan('标题'),
 *       new CTable()
 *   ]))
 *       ->addClass('wrapper')
 *       ->setWidth(800)
 *       ->toString();
 */
class CDiv extends CTag {

	/**
	 * 创建一个 div 元素。
	 *
	 * @param mixed $items  初始内容，可以是字符串、CTag 对象或数组。
	 */
	public function __construct($items = null) {
		parent::__construct('div', true);

		$this->addItem($items);
	}

	/**
	 * 设置固定宽度（px）。
	 *
	 * @param int $value  宽度值（像素）。
	 * @return $this
	 */
	public function setWidth($value) {
		$this->addStyle('width: '.$value.'px;');

		return $this;
	}

	/**
	 * 设置自适应宽度：max-width 为指定值，width 为 100%。
	 * 常用于响应式布局，限制最大宽度同时充满父容器。
	 *
	 * @param int $value  最大宽度值（像素）。
	 * @return $this
	 */
	public function setAdaptiveWidth($value) {
		$this->addStyle('max-width: '.$value.'px;');
		$this->addStyle('width: 100%;');

		return $this;
	}
}
