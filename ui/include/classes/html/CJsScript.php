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
 * JavaScript 脚本容器组件。
 *
 * 注意：此类直接继承 CObject（而非 CTag），因为它不渲染 HTML 标签，
 * 而是收集 JavaScript 代码片段。通常由页面渲染器收集所有 CJsScript 对象后，
 * 统一输出到页面的 <script> 标签中。
 *
 * 与 CTag 的关键区别：
 * - 不生成 HTML 标签包裹。
 * - addItem() 不进行 htmlspecialchars 转义（JavaScript 代码需要原样输出）。
 * - 通过 unpack_object() 将子元素转为字符串。
 *
 * 使用示例：
 *   $js = new CJsScript('jQuery("#mydiv").hide();');
 */
class CJsScript extends CObject {

	/**
	 * 创建脚本容器。
	 *
	 * @param mixed $item  JavaScript 代码字符串或数组。
	 */
	public function __construct($item = null) {
		$this->items = [];
		$this->addItem($item);
	}

	/**
	 * 添加 JavaScript 代码。支持字符串和数组。
	 * 与 CTag::addItem 不同，不进行 htmlspecialchars 转义。
	 *
	 * @param mixed $value  JavaScript 代码。
	 * @return $this
	 */
	public function addItem($value) {
		if (is_array($value)) {
			foreach ($value as $item) {
				array_push($this->items, unpack_object($item));
			}
		}
		elseif (!is_null($value)) {
			array_push($this->items, unpack_object($value));
		}
		return $this;
	}
}
