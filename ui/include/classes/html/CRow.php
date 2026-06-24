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
 * HTML <tr> 表格行组件。
 *
 * 对应 HTML 的 <tr> 标签。智能处理子元素：非 CCol 类型的内容会自动包装为 CCol 单元格。
 * 支持通过 heading_column 参数指定某一列为行标题（自动使用 <th> 代替 <td>）。
 *
 * 核心特性：
 * - 自动单元格包装：传入字符串或 CTag 会自动创建 CCol 包裹。
 * - 行标题支持：指定 heading_column 索引，该列自动渲染为 <th>。
 * - colspan 追踪：自动累计所有单元格的 colspan 总数。
 *
 * 使用示例：
 *   // 简单行（自动创建 td）
 *   (new CRow(['主机A', '启用', '正常']))->toString();
 *
 *   // 带行标题的行（第一列使用 th）
 *   (new CRow(['名称', '主机A'], 0))->toString();
 */
class CRow extends CTag {

	/**
	 * 行标题列索引（0 起始）。null 表示无行标题。
	 * @var int|null
	 */
	protected $heading_column;

	/**
	 * 所有单元格 colspan 的累计值。
	 * @var int
	 */
	protected $colspan = 0;

	/**
	 * 创建表格行。
	 *
	 * @param CTag|array|null $item           行内容。
	 * @param int|null        $heading_column 行标题列索引（从 0 开始），null 表示无行标题。
	 */
	public function __construct($item = null, $heading_column = null) {
		parent::__construct('tr', true);
		$this->heading_column = $heading_column;
		$this->addItem($item);
	}

	/**
	 * 添加行内容。自动将非 CCol 元素包装为 CCol；如果设置了 heading_column
	 * 且当前列索引匹配，则使用 CColHeader（<th>）代替。
	 *
	 * @param CTag|array $item  列标签、列数据或它们的数组。
	 * @return CRow
	 */
	public function addItem($item) {
		if ($item instanceof CCol) {
			$this->colspan += $item->getColSpan();
			parent::addItem($item);
		}
		elseif (is_array($item)) {
			foreach ($item as $el) {
				if ($el instanceof CCol) {
					$this->colspan += $el->getColSpan();
					parent::addItem($el);
				}
				elseif ($el !== null) {
					$col = $this->createCell($el);
					$this->colspan += $col->getColSpan();
					parent::addItem($col);
				}
			}
		}
		elseif ($item !== null) {
			$col = $this->createCell($item);
			$this->colspan += $col->getColSpan();
			parent::addItem($col);
		}

		return $this;
	}

	/**
	 * 根据 heading_column 设置决定创建 CColHeader（<th>）还是 CCol（<td>）。
	 *
	 * @param CTag|array $el  单元格内容。
	 * @return CCol
	 */
	protected function createCell($el) {
		return ($this->heading_column !== null && $this->itemsCount() == $this->heading_column)
			? (new CColHeader($el))
			: (new CCol($el));
	}

	/**
	 * 获取所有单元格 colspan 的总和。
	 *
	 * @return int
	 */
	public function getColSpan(): int {
		return $this->colspan;
	}
}
