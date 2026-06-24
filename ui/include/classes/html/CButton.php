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
 * HTML <button> 按钮组件（旧版）。
 *
 * 对应 HTML 的成对 <button> 标签。这是 Zabbix UI 中标准的操作按钮。
 * 注意：官方推荐在新增代码中使用 CSimpleButton 替代。
 *
 * 核心特性：
 * - 自动设置 type="button"（避免在表单中意外触发提交）。
 * - 自动根据 name 生成 DOM id。
 * - 支持启用/禁用状态切换。
 * - 实现 CButtonInterface 接口。
 *
 * 继承关系：
 *   CButton -> CTag -> CObject
 *   CSubmitButton -> CSimpleButton -> CTag -> CObject
 *
 * 使用示例：
 *   (new CButton('delete', _('Delete')))
 *       ->addClass(ZBX_STYLE_BTN_ALT)
 *       ->onClick('deleteItem()');
 */
class CButton extends CTag implements CButtonInterface {

	/**
	 * 创建按钮。
	 *
	 * @param string|null $name    按钮名称，用于 id 和 name 属性。null 不设置。
	 * @param string      $caption 按钮文字。
	 */
	public function __construct($name = 'button', $caption = '') {
		parent::__construct('button', true, $caption);
		$this->setAttribute('type', 'button');

		if ($name !== null) {
			$this->setId(zbx_formatDomId($name));
			$this->setAttribute('name', $name);
		}
	}

	/**
	 * 启用或禁用按钮。
	 *
	 * @param bool $value  true=启用，false=禁用。
	 * @return $this
	 */
	public function setEnabled($value) {
		if ($value) {
			$this->removeAttribute('disabled');
		}
		else {
			$this->setAttribute('disabled', 'disabled');
		}
		return $this;
	}
}
