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
 * HTML <button> 按钮组件（新版，推荐使用）。
 *
 * 是 CButton 的简化替代版。区别在于不自动设置 name/id，
 * 适用于不需要 name 属性的通用按钮场景。
 * 官方推荐在新代码中使用此类代替 CButton。
 *
 * CSubmitButton 继承自 CSimpleButton，将 type 改为 "submit"。
 *
 * 使用示例：
 *   (new CSimpleButton(_('刷新')))
 *       ->addClass(ZBX_STYLE_BTN_ALT)
 *       ->onClick('location.reload()');
 */
class CSimpleButton extends CTag implements CButtonInterface {

	/**
	 * 创建简单按钮。
	 *
	 * @param string $caption  按钮文字。
	 */
	public function __construct($caption = '') {
		parent::__construct('button', true, $caption);
		$this->setAttribute('type', 'button');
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
