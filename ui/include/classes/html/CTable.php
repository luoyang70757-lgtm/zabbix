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
 * HTML <table> 表格组件。
 *
 * Zabbix UI 中最常用的数据展示组件之一。提供完整的表格结构管理：
 * colgroup（列样式）、thead（表头）、tbody（数据行）、tfoot（表尾）。
 *
 * 核心特性：
 * - setColumns()：通过 CTableColumn 数组设置列样式（colgroup）和表头。
 * - setHeader()：直接设置表头行内容。
 * - setHeadingColumn()：指定某列为行标题（该列自动使用 <th> 标签）。
 * - addRow()：添加数据行，自动包装为 CRow。
 * - prepareRow()：预处理行数据，在行内容不是 CRow 时自动创建 CRow 包装。
 * - 自动维护列数（colnum）和行数（rownum）计数。
 *
 * 使用示例：
 *   $table = (new CTable())
 *       ->setHeader(['主机', '状态', '可用性'])
 *       ->addRow(['主机A', '启用', '正常'])
 *       ->addRow(['主机B', '禁用', '异常']);
 */
class CTable extends CTag {

	/** @var string colgroup HTML 内容（列样式定义） */
	protected $colgroup;

	/** @var string thead HTML 内容（表头） */
	protected $header;

	/** @var string tfoot HTML 内容（表尾） */
	protected $footer;

	/** @var int 列数 */
	protected $colnum;

	/** @var int 行数 */
	protected $rownum;

	/** @var int|null 行标题列索引 */
	protected $heading_column;

	public function __construct() {
		parent::__construct('table', true);
		$this->rownum = 0;
		$this->colgroup = '';
		$this->header = '';
		$this->footer = '';
		$this->colnum = 1;
		$this->heading_column = null;
	}

	public function setCellPadding($value) {
		$this->attributes['cellpadding'] = strval($value);
		return $this;
	}

	public function setCellSpacing($value) {
		$this->attributes['cellspacing'] = strval($value);
		return $this;
	}

	/**
	 * 预处理行数据：确保传入内容被包装为 CRow。
	 * 如果只传入 CCol，且表头存在，自动设置 colspan 为 colnum。
	 *
	 * @param mixed       $item  行内容。
	 * @param string|null $class 行 CSS class。
	 * @param string|null $id    行 DOM id。
	 * @return CRow|null
	 */
	public function prepareRow($item, $class = null, $id = null) {
		if ($item === null) {
			return null;
		}

		if ($item instanceof CCol) {
			if (isset($this->header) && !isset($item->attributes['colspan'])) {
				$item->attributes['colspan'] = $this->colnum;
			}
		}

		if (!($item instanceof CRow)) {
			$item = new CRow($item, $this->heading_column);
			if ($id !== null) {
				$item->setId($id);
			}
		}

		if ($class !== null) {
			$item->addClass($class);
		}

		return $item;
	}

	/**
	 * Setup table column styles by colgroup and setup table headers.
	 * Note: should not be used together with setHeader() function.
	 *
	 * @param array $columns  Array with CTableColumn elements.
	 *
	 * @return CTable
	 */
	/**
	 * 通过 CTableColumn 数组设置列样式（colgroup）和表头。
	 * 注意：不能与 setHeader() 同时使用。
	 *
	 * @param array $columns  CTableColumn 元素数组。
	 * @return CTable
	 */
	public function setColumns(array $columns = []): self {
		$headers = [];
		$cols = [];

		foreach ($columns as $col) {
			if ($col instanceof CTableColumn) {
				$headers[] = $col->getHeader();
				$cols[] = $col;
			}
		}

		$this->colgroup = new CTag('colgroup', true, $cols);
		$this->setHeader($headers);

		return $this;
	}

	/**
	 * Setup table header row.
	 * Note: should not be used together with setColumns() function.
	 *
	 * @param mixed $value  Table header row or array with table header cells.
	 *
	 * @return CTable
	 */
	/**
	 * 设置表头行。
	 * 注意：不能与 setColumns() 同时使用（后者会自动调用本方法）。
	 *
	 * @param mixed $value  表头行内容或数组。
	 * @return CTable
	 */
	public function setHeader($value = null) {
		if (!($value instanceof CRow)) {
			$value = new CRowHeader($value);
		}

		$this->colnum = $value->getColSpan();

		$value = new CTag('thead', true, $value);
		$this->header = $value->toString();

		return $this;
	}

	/**
	 * Format given column as row header.
	 *
	 * @param int|null $heading_column  Column index for heading column. Starts from 0. 'null' if no heading column.
	 *
	 * @return CTable
	 */
	/**
	 * 设置行标题列索引。该列会自动渲染为 <th>（通过 CColHeader）。
	 *
	 * @param int|null $heading_column  列索引（从 0 开始），null 表示无行标题。
	 * @return CTable
	 */
	public function setHeadingColumn($heading_column) {
		$this->heading_column = $heading_column;

		return $this;
	}

	public function setFooter($value = null, $class = null) {
		$this->footer = $this->prepareRow($value, $class);
		$this->footer = $this->footer->toString();
		return $this;
	}

	/**
	 * 添加一行数据。内容会自动通过 prepareRow() 预处理。
	 *
	 * @param mixed       $item  行内容。
	 * @param string|null $class 行 CSS class。
	 * @param string|null $id    行 DOM id。
	 * @return CTable
	 */
	public function addRow($item, $class = null, $id = null) {
		$this->addItem($this->prepareRow($item, $class, $id));
		++$this->rownum;
		return $this;
	}

	public function getNumCols() {
		return $this->colnum;
	}

	public function getNumRows() {
		return $this->rownum;
	}

	/**
	 * 渲染 table 起始部分：<table> + colgroup + thead + <tbody>。
	 */
	protected function startToString() {
		$ret = parent::startToString();
		$ret .= $this->colgroup;
		$ret .= $this->header;
		$ret .= '<tbody>';
		return $ret;
	}

	/**
	 * 渲染 table 结束部分：tfoot + </tbody> + </table>。
	 */
	protected function endToString() {
		$ret = $this->footer;
		$ret .= '</tbody>';
		$ret .= parent::endToString();
		return $ret;
	}
}
