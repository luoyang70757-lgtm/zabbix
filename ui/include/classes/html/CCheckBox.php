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
 * 复选框组件（HTML <input type="checkbox">）。
 *
 * 继承自 CInput，提供完整的复选框功能：label 文字、label 位置控制、
 * 选中/未选中值设置等。
 *
 * 核心特性：
 * - setLabel()：设置复选框旁边的文字标签。
 * - setLabelPosition()：控制文字在复选框的左侧（LABEL_POSITION_LEFT）还是右侧（LABEL_POSITION_RIGHT）。
 * - setChecked()：设置选中/未选中状态。
 * - setUncheckedValue()：设置未选中时提交的值（原生 checkbox 未选中不会提交值）。
 * - setTitle()：设置 title 属性（鼠标悬浮提示）。
 * - toString() 自动生成 <label> 包裹结构，包含 CSS checkbox/radio 样式（ZBX_STYLE_CHECKBOX_RADIO）。
 *
 * 使用示例：
 *   (new CCheckBox('enable_monitoring', '1'))
 *       ->setLabel('启用监控')
 *       ->setChecked(true)
 *       ->setUncheckedValue('0');
 */
class CCheckBox extends CInput {

	/**
	 * label 文字在复选框左侧。
	 */
	const LABEL_POSITION_LEFT = 0;

	/**
	 * label 文字在复选框右侧（默认）。
	 */
	const LABEL_POSITION_RIGHT = 1;

	/**
	 * Checkbox label.
	 *
	 * @var string
	 */
	private $label = '';

	/**
	 * Checkbox name.
	 *
	 * @var string
	 */
	private $name = '';

	/**
	 * Checkbox value.
	 *
	 * @var string
	 */
	private $value = '';

	/**
	 * Checked or unchecked state of checkbox.
	 *
	 * @var bool
	 */
	private $checked = false;

	/**
	 * Checkbox label position (LABEL_POSITION_LEFT or LABEL_POSITION_RIGHT).
	 *
	 * @var int
	 */
	private $label_position = self::LABEL_POSITION_RIGHT;

	/**
	 * Checkbox title.
	 *
	 * @var string|null
	 */
	private $title = null;

	/**
	 * 创建复选框。
	 *
	 * @param string $name  字段名。
	 * @param string $value 选中时的值。
	 */
	public function __construct($name = 'checkbox', $value = '1') {
		$this->name = $name;
		$this->value = $value;

		parent::__construct('checkbox', $this->name, $this->value);

		$this->setChecked(false);
		$this->addClass(ZBX_STYLE_CHECKBOX_RADIO);
	}

	/**
	 * 设置复选框选中/未选中状态。
	 *
	 * @param bool $checked  true=选中，false=未选中。
	 * @return CCheckBox
	 */
	public function setChecked($checked) {
		$this->checked = $checked;

		if ($this->checked) {
			$this->attributes['checked'] = 'checked';
		}
		else {
			$this->removeAttribute('checked');
		}

		return $this;
	}

	/**
	 * 设置复选框的文字标签。
	 *
	 * @param string $label
	 * @return CCheckBox
	 */
	public function setLabel($label) {
		$this->label = $label;

		return $this;
	}

	/**
	 * 获取复选框的文字标签。
	 *
	 * @return string
	 */
	public function getLabel() {
		return $this->label;
	}

	/**
	 * 设置 label 文字位置。
	 *
	 * - LABEL_POSITION_LEFT：文字在前，checkbox 在后 → <label>$label<span></span></label>
	 * - LABEL_POSITION_RIGHT：checkbox 在前，文字在后 → <label><span></span>$label</label>
	 *
	 * @param int $label_position  LABEL_POSITION_LEFT 或 LABEL_POSITION_RIGHT。
	 * @return CCheckBox
	 */
	public function setLabelPosition($label_position) {
		$this->label_position = $label_position;

		return $this;
	}

	/**
	 * 设置未选中时的提交值。原生 checkbox 未选中时不提交任何值，
	 * 通过此方法可以定义一个替代值。
	 *
	 * @param string $value  未选中状态的值。
	 * @return CCheckBox
	 */
	public function setUncheckedValue($value) {
		$this->setAttribute('unchecked-value', $value);

		return $this;
	}

	/**
	 * 设置 title 属性（鼠标悬浮提示）。
	 *
	 * @param string $title
	 * @return CCheckBox
	 */
	public function setTitle($title) {
		$this->title = $title;

		return $this;
	}

	/**
	 * 渲染复选框。生成 <input type="checkbox"> + <label> 的完整结构，
	 * 包含用于自定义样式绘制的 <span> 和 label 文字。
	 *
	 * @param bool $destroy
	 * @return string
	 */
	public function toString($destroy = true) {
		$elements = ($this->label_position === self::LABEL_POSITION_LEFT)
			? [$this->label, new CSpan()]
			: [new CSpan(), $this->label];

		$label = (new CLabel($elements, $this->getId()))
			->addClass($this->label_position === self::LABEL_POSITION_LEFT ? 'label-pos-left' : null)
			->setTitle($this->title);

		return parent::toString($destroy).$label->toString();
	}
}
