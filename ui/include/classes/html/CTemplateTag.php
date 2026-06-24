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


/**
 * HTML <template> 模板片段组件。
 *
 * 对应 HTML5 的 <template> 标签。内容不会在页面加载时渲染，
 * 而是作为客户端模板存储，由 JavaScript 在运行时克隆和使用。
 * 常用于存储可复用的 HTML 片段（如动态插入的表格行、选项模板等）。
 *
 * 使用示例：
 *   (new CTemplateTag('row-template',
 *       (new CRow([
 *           new CCol('{{name}}'),
 *           new CCol('{{status}}')
 *       ]))->toString()
 *   ));
 */
class CTemplateTag extends CTag {

	/**
	 * 创建 template 标签。
	 *
	 * @param string      $id    模板 ID，供 JavaScript 通过 document.getElementById 获取。
	 * @param mixed       $value 模板内容。
	 */
	public function __construct($id, $value = null) {
		parent::__construct('template', true);

		$this
			->setId($id)
			->addItem($value);
	}
}
