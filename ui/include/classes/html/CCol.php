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
 * HTML <td> 表格单元格组件。
 *
 * 对应 HTML 的 <td> 标签。通常由 CRow 在 addItem() 时自动创建，
 * 也可以手动创建后传入 CRow。支持 rowspan、colspan 和 width 属性。
 *
 * 继承关系：
 *   CCol (td) -> CTag -> CObject
 *   CColHeader (th) 继承自 CCol，用于表头单元格。
 *
 * 使用示例：
 *   // 由 CRow 自动创建（最常见）
 *   (new CRow(['名称', '值']))->toString();
 *
 *   // 手动创建带 colspan 的单元格
 *   (new CCol('跨列内容'))->setColSpan(3);
 */
class CCol extends CTag {

	/**
	 * 标签名。CCol 使用 'td'；子类 CColHeader 覆盖为 'th'。
	 * @var string
	 */
	protected $tag = 'td';

	/**
	 * 创建一个表格单元格。
	 *
	 * @param mixed $item  单元格内容。
	 */
	public function __construct($item = null) {
		parent::__construct($this->tag, true);
		$this->addItem($item);
	}

	/**
	 * 设置 rowspan 属性（跨行数）。
	 *
	 * @param int $value
	 * @return $this
	 */
	public function setRowSpan($value) {
		$this->setAttribute('rowspan', $value);

		return $this;
	}

	/**
	 * 获取 colspan 属性（跨列数），默认为 1。
	 *
	 * @return int
	 */
	public function getColSpan() {
		return $this->getAttribute('colspan') ?? 1;
	}

	/**
	 * 设置 colspan 属性（跨列数）。
	 *
	 * @param int $value
	 * @return $this
	 */
	public function setColSpan($value) {
		$this->setAttribute('colspan', $value);

		return $this;
	}

	/**
	 * 设置单元格宽度。
	 *
	 * @param string|int $value  宽度值。
	 * @return $this
	 */
	public function setWidth($value) {
		$this->setAttribute('width', $value);

		return $this;
	}
}
