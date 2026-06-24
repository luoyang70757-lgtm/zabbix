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
 * HTML <ul> 无序列表组件。
 *
 * 对应 HTML 的 <ul> 标签。列表项会自动包装为 CListItem（<li>）。
 * 如果传入空数组，会自动显示"列表为空"的占位项。
 *
 * 核心特性：
 * - 自动包装：非 CListItem 内容会自动用 CListItem 包裹。
 * - 空列表处理：空数组会生成 "列表为空" 占位消息。
 * - 首次添加真实数据时自动清除占位消息。
 * - 支持为列表项设置 class 和 id。
 *
 * 使用示例：
 *   (new CList([
 *       '项目一',
 *       '项目二',
 *       new CLink('项目三', '#')
 *   ]))->addClass('my-list');
 */
class CList extends CTag {

	/**
	 * 标记当前列表是否为空（显示占位消息）。
	 * @var bool
	 */
	private $emptyList;

	/**
	 * 创建 UL 列表。
	 *
	 * @param array $values  初始列表项数组。
	 */
	public function __construct(array $values = []) {
		parent::__construct('ul', true);

		foreach ($values as $value) {
			$this->addItem($value);
		}

		if (!$values) {
			$this->addItem(_('List is empty'), 'empty');
			$this->emptyList = true;
		}
	}

	/**
	 * 预处理列表项：非 CListItem 内容自动包装为 CListItem。
	 *
	 * @param mixed       $value  列表项内容。
	 * @param string|null $class  CSS class。
	 * @param string|null $id     DOM id。
	 * @return CListItem|null
	 */
	private function prepareItem($value = null, $class = null, $id = null) {
		if ($value !== null) {
			$value = new CListItem($value);
			if ($class !== null) {
				$value->addClass($class);
			}
			if ($id !== null) {
				$value->setId($id);
			}
		}

		return $value;
	}

	/**
	 * 添加列表项。首次添加真实数据时自动清除空列表占位消息。
	 *
	 * @param mixed       $value  列表项内容。
	 * @param string|null $class  CSS class。
	 * @param string|null $id     DOM id。
	 * @return $this
	 */
	public function addItem($value, $class = null, $id = null) {
		if (!is_null($value) && $this->emptyList) {
			$this->emptyList = false;
			$this->items = [];
		}

		if ($value instanceof CListItem) {
			parent::addItem($value);
		}
		else {
			parent::addItem($this->prepareItem($value, $class, $id));
		}

		return $this;
	}
}
