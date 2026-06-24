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
 * HTML <form> 表单组件。
 *
 * Zabbix UI 中所有表单的容器组件。提供标准的表单配置：
 * method（GET/POST）、action（提交地址）、enctype（编码类型）、
 * 隐藏变量（CVar）添加以及密码自动填充禁用等功能。
 *
 * 核心特性：
 * - 默认 method 为 post，action 自动取当前页面。
 * - addVar()：添加隐藏的 CVar 字段（用于传递额外参数）。
 * - disablePasswordAutofill()：插入隐藏的密码输入框来阻止浏览器自动填充。
 * - accept-charset 自动设置为 utf-8。
 *
 * 使用示例：
 *   $form = (new CForm('post', 'zabbix.php'))
 *       ->addVar('action', 'host.edit')
 *       ->addItem(new CInput('text', 'host', ''))
 *       ->addItem(new CSubmitButton('保存'));
 */
class CForm extends CTag {

	/**
	 * 创建表单。
	 *
	 * @param string      $method  提交方法（'post' 或 'get'），默认 'post'。
	 * @param string|null $action  提交地址，默认当前页面。
	 * @param string|null $enctype 编码类型（如 'multipart/form-data'），默认无。
	 */
	public function __construct($method = 'post', $action = null, $enctype = null) {
		parent::__construct('form', true);
		$this->setMethod($method);
		$this->setAction($action);
		$this->setEnctype($enctype);
		$this->setAttribute('accept-charset', 'utf-8');
	}

	/**
	 * 设置表单提交方法。
	 *
	 * @param string $value  'post' 或 'get'。
	 * @return $this
	 */
	public function setMethod($value = 'post') {
		$this->attributes['method'] = $value;
		return $this;
	}

	/**
	 * 设置表单 action 地址。
	 *
	 * @param string|null $value  URL 路径。null 时自动使用当前页面。
	 * @return $this
	 */
	public function setAction($value) {
		global $page;

		if (is_null($value)) {
			$value = isset($page['file']) ? $page['file'] : 'zabbix.php';
		}
		$this->attributes['action'] = $value;
		return $this;
	}

	/**
	 * 设置表单 enctype 属性。
	 *
	 * @param string|null $value  编码类型。null 时移除该属性。
	 * @return $this
	 */
	public function setEnctype($value = null) {
		if (is_null($value)) {
			$this->removeAttribute('enctype');
		}
		else {
			$this->setAttribute('enctype', $value);
		}
		return $this;
	}

	/**
	 * 添加隐藏变量（CVar）。用于在表单中传递额外参数。
	 *
	 * @param string      $name  变量名。
	 * @param mixed       $value 变量值。null 时不添加。
	 * @param string|null $id    可选的 DOM id。
	 * @return $this
	 */
	public function addVar($name, $value, $id = null) {
		if (!is_null($value)) {
			$this->addItem(new CVar($name, $value, $id));
		}
		return $this;
	}

	/**
	 * 禁止浏览器自动填充密码。通过在表单开头插入一个隐藏的密码输入框来实现。
	 *
	 * @return CForm
	 */
	public function disablePasswordAutofill() {
		$this->addItem((new CDiv([
			(new CInput('password', null, null))->setAttribute('tabindex', '-1')->removeId()
		]))->addStyle('display: none;'));

		return $this;
	}
}
