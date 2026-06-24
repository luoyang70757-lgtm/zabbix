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
 * Zabbix 自定义下拉选择组件（<z-select>）。
 *
 * 这不是原生的 HTML <select>，而是 Zabbix 自定义的 Web Component <z-select>。
 * 选项通过 data-options 属性以 JSON 格式传递，由前端 JavaScript 渲染为可交互的下拉选择器。
 *
 * 核心特性：
 * - addOption()/addOptions()：添加 CSelectOption 选项。
 * - addOptionGroup()：添加 CSelectOptionGroup 选项分组。
 * - setValue()：设置当前选中值。
 * - setDisabled()/setReadonly()：禁用或只读模式。
 * - setWidth()/setAdaptiveWidth()：设置宽度。
 * - setFocusableElementId()：指定聚焦时应聚焦的实际元素 ID。
 * - createOptionsFromArray()：静态辅助方法，从简单数组快速创建选项列表。
 * - onChange() 已废弃，抛异常（不可用）。
 *
 * 使用示例：
 *   (new CSelect('time_period'))
 *       ->addOptions(CSelect::createOptionsFromArray([
 *           0 => '最小值',
 *           1 => '平均值',
 *           2 => '最大值'
 *       ]))
 *       ->setValue(1)
 *       ->setWidth(200);
 */
class CSelect extends CTag {

	/**
	 * 下拉选择器 name 属性。
	 *
	 * @var string
	 */
	protected $name;

	/**
	 * 选项列表，包含 CSelectOption 和 CSelectOptionGroup 元素。
	 *
	 * @var CSelectOption[]|CSelectOptionGroup[]
	 */
	protected $options = [];

	/**
	 * 创建下拉选择器。
	 *
	 * @param string|null $name  字段名。
	 */
	public function __construct(?string $name = null) {
		parent::__construct('z-select', true);

		$this->name = $name;
	}

	/**
	 * 添加单个选项。
	 *
	 * @param CSelectOption $option
	 * @return self
	 */
	public function addOption(CSelectOption $option): self {
		$this->options[] = $option;

		return $this;
	}

	/**
	 * 批量添加选项。
	 *
	 * @param CSelectOption[] $options
	 * @return self
	 */
	public function addOptions(array $options): self {
		foreach ($options as $option) {
			$this->addOption($option);
		}

		return $this;
	}

	/**
	 * 添加选项分组。
	 *
	 * @param CSelectOptionGroup $option_group
	 * @return self
	 */
	public function addOptionGroup(CSelectOptionGroup $option_group): self {
		$this->options[] = $option_group;

		return $this;
	}

	/**
	 * 设置当前选中值。如果未设置，前端将默认选中第一个可用选项。
	 *
	 * @param mixed $value
	 * @return self
	 */
	public function setValue($value): self {
		$this->setAttribute('value', $value);

		return $this;
	}

	/**
	 * 获取聚焦时应聚焦元素的 ID。
	 *
	 * @return string|null
	 */
	public function getFocusableElementId(): ?string {
		return $this->getAttribute('focusable-element-id');
	}

	/**
	 * 设置聚焦时应聚焦元素的 ID（例如将焦点委托给内部的 input 元素）。
	 *
	 * @param string $id
	 * @return self
	 */
	public function setFocusableElementId(string $id): self {
		$this->setAttribute('focusable-element-id', $id);

		return $this;
	}

	/**
	 * 设置禁用状态。
	 *
	 * @param bool $value
	 * @return self
	 */
	public function setDisabled(bool $value = true): self {
		if ($value) {
			$this->setAttribute('disabled', 'disabled');
		}
		else {
			$this->removeAttribute('disabled');
		}

		return $this;
	}

	/**
	 * 设置只读模式。
	 *
	 * @param bool $value
	 * @return self
	 */
	public function setReadonly(bool $value = true): self {
		if ($value) {
			$this->setAttribute('readonly', 'readonly');
		}
		else {
			$this->removeAttribute('readonly');
		}

		return $this;
	}

	/**
	 * 设置 name 属性。
	 *
	 * @param string|null $name
	 * @return self
	 */
	public function setName($name): self {
		$this->name = $name;

		return $this;
	}

	/**
	 * 设置固定宽度（px）。
	 *
	 * @param int $width
	 * @return self
	 */
	public function setWidth(int $width): self {
		$this->setAttribute('width', $width);

		return $this;
	}

	/**
	 * 设置宽度为自适应（auto）。
	 *
	 * @return self
	 */
	public function setWidthAuto(): self {
		$this->setAttribute('width', 'auto');

		return $this;
	}

	/**
	 * 设置自适应宽度：max-width 为指定值，width 为 auto。
	 *
	 * @param int $value  最大宽度（px）。
	 * @return self
	 */
	public function setAdaptiveWidth(int $value): self {
		$this->addStyle('max-width: '.$value.'px;');

		return $this->setWidthAuto();
	}

	/**
	 * 设置选项的自定义 HTML 模板。
	 *
	 * @param string $template
	 * @return self
	 */
	public function setOptionTemplate(string $template) {
		$this->setAttribute('option-template', $template);

		return $this;
	}

	/**
	 * 设置已选中选项的自定义 HTML 模板。
	 *
	 * @param string $template
	 * @return self
	 */
	public function setSelectedOptionTemplate(string $template) {
		$this->setAttribute('selected-option-template', $template);

		return $this;
	}

	/**
	 * @deprecated 已废弃，调用会抛出 RuntimeException。
	 *
	 * @param string $onchange
	 * @throws RuntimeException
	 */
	public function onChange($onchange): self {
		throw new RuntimeException(sprintf('Method is not implemented: "%s".', __METHOD__));
	}

	/**
	 * 从关联数组创建 CSelectOption 对象集合。
	 *
	 * 示例 1 - 简单键值对：
	 *   CSelect::createOptionsFromArray([
	 *       0 => '最小值',
	 *       1 => '平均值',
	 *       2 => '最大值'
	 *   ])
	 *
	 * 示例 2 - 带 disabled 状态：
	 *   CSelect::createOptionsFromArray([
	 *       0 => ['label' => '最小值', 'disabled' => true],
	 *       1 => ['label' => '平均值', 'disabled' => false],
	 *       2 => '最大值'
	 *   ])
	 *
	 * @param array $values
	 * @return CSelectOption[]
	 */
	public static function createOptionsFromArray(array $values): array {
		$options = [];

		foreach ($values as $value => $label) {
			$disabled = false;

			if (is_array($label)) {
				$disabled = $label['disabled'];
				$label = $label['label'];
			}

			$options[] = (new CSelectOption($value, (string) $label))->setDisabled($disabled);
		}

		return $options;
	}

	/**
	 * 将选项列表转换为数组（供 JSON 序列化到 data-options 属性）。
	 *
	 * @return array
	 */
	public function toArray(): array {
		$options = [];

		foreach ($this->options as $option) {
			$options[] = $option->toArray();
		}

		return $options;
	}

	/**
	 * 渲染 <z-select> 标签。将选项序列化为 JSON 存入 data-options 属性，
	 * 并设置 tabindex="-1" 使元素可被 jQuery(':focusable') 匹配和 autofocus 正确工作。
	 *
	 * @param bool $destroy
	 * @return string
	 */
	public function toString($destroy = true) {
		$this->setAttribute('name', $this->name);
		$this->setAttribute('data-options', json_encode($this->toArray()));

		/*
		 * 设置 tabindex 使元素"可聚焦"：jQuery(':focusable') 可以匹配，
		 * 浏览器也能正确处理 autofocus 属性。
		 */
		$this->setAttribute('tabindex', '-1');

		return parent::toString($destroy);
	}
}
