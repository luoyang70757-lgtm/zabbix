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
 * HTML <input> 输入组件。
 *
 * 对应 HTML 的自闭合 <input> 标签。是 Zabbix 表单中最基础的输入控件，
 * 支持所有 HTML input 类型（text、password、checkbox、hidden 等）。
 *
 * 核心特性：
 * - 可设置 type（text/password/hidden/checkbox 等）。
 * - 自动根据 name 生成 DOM id（通过 zbx_formatDomId()）。
 * - setReadonly()：设置只读状态，同时设置 tabindex="-1" 阻止 Tab 聚焦。
 * - setEnabled()：启用/禁用控件。
 * - disableAutocomplete()：关闭浏览器自动完成。
 * - 跟踪 enabled 状态（$enabled 属性），即使 disabled 属性被移除也能正确追踪。
 *
 * 继承关系：
 *   CInput -> CTag -> CObject
 *   CCheckBox 继承自 CInput，增加了复选框的 label 功能。
 *
 * 使用示例：
 *   (new CInput('text', 'hostname', 'server01'))
 *       ->setReadonly(true)
 *       ->setWidth(300);
 */
class CInput extends CTag {

	/**
	 * Enabled or disabled state of input field.
	 *
	 * @var bool
	 */
	protected $enabled = true;

	/**
	 * 创建 input 元素。
	 *
	 * @param string      $type  input 类型（'text', 'password', 'hidden' 等），默认 'text'。
	 * @param string|null $name  字段名。null 时不设置 name 和 id。
	 * @param string      $value 默认值。
	 */
	public function __construct($type = 'text', $name = 'textbox', $value = '') {
		parent::__construct('input');
		$this->setType($type);

		if ($name !== null) {
			$this->setId(zbx_formatDomId($name));
			$this->setAttribute('name', $name);
		}

		$this->setAttribute('value', $value);
	}

	/**
	 * 设置 input type 属性。
	 *
	 * @param string $type  HTML input 类型。
	 * @return $this
	 */
	public function setType($type) {
		$this->setAttribute('type', $type);
		return $this;
	}

	/**
	 * 设置只读状态。只读时自动设置 tabindex="-1" 禁止 Tab 键聚焦。
	 *
	 * @param bool $value
	 * @return $this
	 */
	public function setReadonly($value) {
		if ($value) {
			$this->setAttribute('readonly', 'readonly');
			$this->setAttribute('tabindex', '-1');
		}
		else {
			$this->removeAttribute('readonly');
			$this->removeAttribute('tabindex');
		}
		return $this;
	}

	/**
	 * 禁止浏览器自动完成。设置 autocomplete="off"。
	 */
	public function disableAutocomplete() {
		$this->setAttribute('autocomplete', 'off');

		return $this;
	}

	/**
	 * 启用或禁用 input 元素。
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

	public function removeAttribute($name) {
		if ($name === 'disabled') {
			$this->enabled = false;
		}

		return parent::removeAttribute($name);
	}

	public function setAttribute($name, $value) {
		if ($name === 'disabled') {
			$this->enabled = ($value !== 'disabled');
		}

		return parent::setAttribute($name, $value);
	}
}
