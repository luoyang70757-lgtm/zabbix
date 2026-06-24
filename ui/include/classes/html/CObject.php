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
 * Zabbix UI 组件体系的最顶层基类。
 *
 * 所有 UI 组件（CTag、CJsScript 等）均直接或间接继承自 CObject。
 * 提供 items 数组管理、toString() 渲染、show() 输出等核心能力。
 *
 * 使用方式：
 * - 子类通过 addItem($value) 添加子元素（支持字符串、对象、数组递归添加）。
 * - 调用 toString($destroy=true) 将 items 拼接为字符串并输出；默认会销毁自身以释放内存。
 * - 调用 show($destroy=true) 直接 echo 输出。
 * - itemsCount() 返回子元素数量。
 */
class CObject {

	public $items;

	public function __construct($items = null) {
		$this->items = [];
		if (isset($items)) {
			$this->addItem($items);
		}
	}

	/**
	 * 将 items 数组拼接为字符串输出。这是 Zabbix UI 渲染的核心方法。
	 *
	 * @param bool $destroy  是否在渲染后销毁自身（释放内存）。默认为 true。
	 * @return string
	 */
	public function toString($destroy = true) {
		$res = implode('', $this->items);
		if ($destroy) {
			$this->destroy();
		}
		return $res;
	}

	public function __toString() {
		return $this->toString();
	}

	/**
	 * 直接 echo 输出组件内容，等同于 echo $obj->toString()。
	 */
	public function show($destroy = true) {
		echo $this->toString($destroy);
		return $this;
	}

	/**
	 * 销毁组件：清空所有子元素以释放内存。
	 */
	public function destroy() {
		$this->cleanItems();
		return $this;
	}

	/**
	 * 清空 items 数组。
	 */
	public function cleanItems() {
		$this->items = [];
		return $this;
	}

	/**
	 * 返回当前子元素数量。
	 *
	 * @return int
	 */
	public function itemsCount() {
		return count($this->items);
	}

	/**
	 * 添加子元素。支持以下类型：
	 * - 对象：递归调用 unpack_object 将其转换为字符串。
	 * - 字符串：直接追加。
	 * - 数组：递归遍历每个元素调用 addItem。
	 * - null：忽略。
	 *
	 * @param mixed $value
	 * @return $this
	 */
	public function addItem($value) {
		if (is_object($value)) {
			array_push($this->items, unpack_object($value));
		}
		elseif (is_string($value)) {
			array_push($this->items, $value);
		}
		elseif (is_array($value)) {
			foreach ($value as $item) {
				$this->addItem($item); // attention, recursion !!!
			}
		}
		elseif (!is_null($value)) {
			array_push($this->items, unpack_object($value));
		}
		return $this;
	}
}

function unpack_object(&$item) {
	$res = '';
	if ($item instanceof CPartial) {
		$res = $item->getOutput();
	}
	elseif (is_object($item)) {
		$res = $item->toString(false);
	}
	elseif (is_array($item)) {
		foreach ($item as $id => $dat) {
			$res .= unpack_object($item[$id]); // attention, recursion !!!
		}
	}
	elseif (!is_null($item)) {
		$res = strval($item);
		unset($item);
	}
	return $res;
}
