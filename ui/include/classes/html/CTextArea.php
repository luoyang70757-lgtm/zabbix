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
 * HTML <textarea> 多行文本输入组件。
 *
 * 对应 HTML 的成对 <textarea> 标签。用于多行文本输入场景。
 *
 * 核心特性：
 * - setRows()：设置可见行数。
 * - setMaxlength()：设置最大字符数。
 * - setReadonly()：设置只读状态。
 * - setEnabled()：启用/禁用控件。
 * - setWidth()/setAdaptiveWidth()：设置宽度。
 * - disableSpellcheck()：关闭浏览器拼写检查。
 *
 * 使用示例：
 *   (new CTextArea('description', '默认文本', ['rows' => 5, 'maxlength' => 500]))
 *       ->setWidth(600)
 *       ->disableSpellcheck();
 */
class CTextArea extends CTag {

	/**
	 * 创建 textarea。
	 *
	 * @param string $name    字段名。
	 * @param string $value   默认文本内容。
	 * @param array  $options 可选配置：
	 *        int  $options['rows']      可见行数（默认 ZBX_TEXTAREA_STANDARD_ROWS）。
	 *        int  $options['maxlength'] 最大字符数。
	 *        bool $options['readonly']  是否只读。
	 */
	public function __construct(string $name = 'textarea', $value = '', array $options = []) {
		parent::__construct('textarea', true);

		$this
			->setId(zbx_formatDomId($name))
			->setName($name)
			->setValue($value)
			->setRows(array_key_exists('rows', $options) ? $options['rows'] : ZBX_TEXTAREA_STANDARD_ROWS);

		if (array_key_exists('readonly', $options)) {
			$this->setReadonly($options['readonly']);
		}

		if (array_key_exists('maxlength', $options)) {
			$this->setMaxlength($options['maxlength']);
		}
	}

	/**
	 * 设置只读状态。
	 */
	public function setReadonly(bool $is_readonly = true): self {
		if ($is_readonly) {
			$this->setAttribute('readonly', 'readonly');
		}
		else {
			$this->removeAttribute('readonly');
		}

		return $this;
	}

	/**
	 * 设置文本内容。
	 */
	public function setValue($value = ''): self {
		$this->addItem($value);

		return $this;
	}

	/**
	 * 设置可见行数。
	 */
	public function setRows(int $rows): self {
		$this->setAttribute('rows', $rows);

		return $this;
	}

	/**
	 * 设置最大字符数。
	 */
	public function setMaxlength(int $maxlength): self {
		$this->setAttribute('maxlength', $maxlength);

		return $this;
	}

	/**
	 * 关闭浏览器拼写检查。
	 */
	public function disableSpellcheck(): self {
		$this->setAttribute('spellcheck', 'false');

		return $this;
	}

	/**
	 * 设置固定宽度（px）。
	 */
	public function setWidth(int $width): self {
		$this->addStyle('width: '.$width.'px;');

		return $this;
	}

	/**
	 * 设置自适应宽度：max-width 为指定值，width 为 100%。
	 */
	public function setAdaptiveWidth(int $width): self {
		$this->addStyle('max-width: '.$width.'px;');
		$this->addStyle('width: 100%;');

		return $this;
	}

	/**
	 * 启用或禁用 textarea。
	 */
	public function setEnabled(bool $is_enabled = true): self {
		if ($is_enabled) {
			$this->removeAttribute('disabled');
		}
		else {
			$this->setAttribute('disabled', 'disabled');
		}

		return $this;
	}
}
