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
 * HTML <button type="submit"> 表单提交按钮组件。
 *
 * 继承自 CSimpleButton，将 type 设为 "submit"。
 * 点击会自动提交所在的 <form> 表单。
 *
 * 使用示例：
 *   $form = (new CForm())
 *       ->addItem(new CInput('text', 'username'))
 *       ->addItem(new CSubmitButton('登录', 'login'));
 */
class CSubmitButton extends CSimpleButton {

	/**
	 * 创建提交按钮。
	 *
	 * @param string      $caption  按钮文字。
	 * @param string|null $name     按钮 name 属性。
	 * @param string|null $value    按钮 value 属性。
	 */
	public function __construct($caption = '', $name = null, $value = null) {
		parent::__construct($caption);
		$this->setAttribute('type', 'submit');

		if ($name !== null) {
			$this->setAttribute('name', $name);
		}
		if ($value !== null) {
			$this->setAttribute('value', $value);
		}
	}
}
