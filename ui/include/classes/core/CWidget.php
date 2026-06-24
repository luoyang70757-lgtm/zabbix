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


namespace Zabbix\Core;

use CControllerDashboardWidgetEdit,
	CControllerDashboardWidgetView,
	CWidgetsData;

use Zabbix\Widgets\{
	CWidgetField,
	CWidgetForm
};

use Zabbix\Widgets\Fields\{
	CWidgetFieldReference,
	CWidgetFieldSelect
};

/**
 * Zabbix 仪表盘小组件基类
 *
 * 继承自 CModule，为仪表盘小组件提供专门的表单构建、默认值配置和刷新频率等扩展功能。
 * 如果用户小组件没有提供自定义的 Widget.php，系统会使用此基类实例化。
 *
 * 小组件特有功能：
 * - 自动注册 widget.{id}.view 和 widget.{id}.edit 两个标准动作
 * - 构建配置表单（CWidgetForm），包含刷新频率、数据输入/输出等标准字段
 * - 支持通过 manifest.json 的 widget.in/widget.out 定义数据流
 * - 提供默认尺寸、默认名称、默认刷新频率等配置
 *
 * 数据流模型（in/out）：
 * - in：小组件可以接收的数据类型（如 host.groups、item.values 等）
 * - out：小组件可以输出的数据类型（供其他小组件引用）
 *
 * 表单构建流程（getForm）：
 * 1. 如果用户提供了自定义表单类，使用自定义类
 * 2. 否则使用系统默认 CWidgetForm，根据 in 参数自动生成字段
 * 3. 添加标准的刷新频率选择字段
 * 4. 如果定义了 out 参数，添加数据引用字段（供其他小组件引用此组件的数据）
 *
 * @see CModule 模块基类
 */
class CWidget extends CModule {

	/** 默认的表单类名 */
	public const DEFAULT_FORM_CLASS		= 'WidgetForm';
	/** 默认的前端 JS 类名 */
	public const DEFAULT_JS_CLASS		= 'CWidget';
	/** 默认小组件尺寸（宽36列，高5行） */
	public const DEFAULT_SIZE			= ['width' => 36, 'height' => 5];
	/** 默认刷新频率（60秒） */
	public const DEFAULT_REFRESH_RATE	= 60;

	/**
	 * 构建小组件的配置表单。
	 *
	 * 流程：
	 * 1. 确定表单类（优先使用小组件自定义类，否则使用默认 CWidgetForm）
	 * 2. 添加标准刷新频率选择字段
	 * 3. 添加输入数据字段（使用自定义表单时调用 addFields()，否则按 in 参数自动生成）
	 * 4. 为每个字段设置数据类型标记（in type、accepts dashboard/widget 等）
	 * 5. 如果有输出数据，添加引用字段
	 * 6. 设置字段值
	 *
	 * @param array       $values      已保存的字段值
	 * @param string|null $templateid  仪表盘模板 ID
	 *
	 * @return CWidgetForm
	 */
	final public function getForm(array $values, ?string $templateid): CWidgetForm {
		// 组装自定义表单类的完整命名空间
		$form_class = implode('\\', [$this->getNamespace(), 'Includes', $this->manifest['widget']['form_class']]);

		// 如果自定义表单类不存在，回退到系统默认表单
		if (!class_exists($form_class)) {
			$form_class = CWidgetForm::class;
		}

		$form = new $form_class($values, $templateid);

		$refresh_rates = self::getRefreshRates();

		// 添加刷新频率选择字段（-1 表示使用默认值）
		$form->addField(
			(new CWidgetFieldSelect('rf_rate', _('Refresh interval'),
				[
					-1 => _('Default').' ('.$refresh_rates[$this->getDefaultRefreshRate()].')'
				] + $refresh_rates
			))->setDefault(-1)
		);

		$in_params = $this->getIn();

		// 使用默认表单时自动生成字段，自定义表单调用 addFields() 自行添加
		if ($form_class === CWidgetForm::class) {
			foreach ($in_params as $name => $param) {
				$form->addField($this->makeField($name, $param));
			}
		}
		else {
			$form->addFields();
		}

		$data_types = CWidgetsData::getDataTypes();

		// 为每个字段设置数据流类型标记
		/** @var CWidgetField $field */
		foreach ($form->getFields() as $field) {
			if (array_key_exists($field->getName(), $in_params)) {
				$data_type = $in_params[$field->getName()]['type'];

				$field->setInType($data_type);

				// 如果数据类型支持从仪表盘接收数据，标记 acceptDashboard
				if (array_key_exists($data_type, $data_types) && $data_types[$data_type]['accepts_dashboard']) {
					$field->acceptDashboard();
				}

				$field->acceptWidget();

				// 阻止默认值的字段处理
				if (array_key_exists('prevent_default', $in_params[$field->getName()])) {
					$field->preventDefault();
				}
			}
		}

		// 如果有输出数据，添加引用字段（其他小组件可以引用此组件的数据）
		if ($this->getOut()) {
			$form->addField(
				new CWidgetFieldReference()
			);
		}

		$form->setFieldsValues();

		return $form;
	}

	final public function getActions(): array {
		$actions = parent::getActions() + [
			'widget.'.$this->getId().'.view' => [],
			'widget.'.$this->getId().'.edit' => []
		];

		$actions['widget.'.$this->getId().'.view'] += [
			'class' => CControllerDashboardWidgetView::class,
			'view' => 'widget.view',
			'layout' => 'layout.widget'
		];

		$actions['widget.'.$this->getId().'.edit'] += [
			'class' => CControllerDashboardWidgetEdit::class,
			'view' => 'widget.edit',
			'layout' => 'layout.json'
		];

		return $actions;
	}

	public function getDefaults(): array {
		return [
			'name' => $this->getDefaultName(),
			'size' => $this->getDefaultSize(),
			'js_class' => $this->getJSClass(),
			'in' => $this->getIn(),
			'out' => $this->getOut()
		];
	}

	public function isDeprecated(): bool {
		return false;
	}

	public function getDefaultName(): string {
		return $this->manifest['widget']['name'] !== ''
			? $this->manifest['widget']['name']
			: $this->getName();
	}

	public function getDefaultSize(): array {
		$size = $this->manifest['widget']['size'];

		if (!array_key_exists('width', $size) || !array_key_exists('height', $size)) {
			return self::DEFAULT_SIZE;
		}

		if ($size['width'] < 1) {
			$size['width'] = 1;
		}

		if ($size['width'] > DASHBOARD_MAX_COLUMNS) {
			$size['width'] = DASHBOARD_MAX_COLUMNS;
		}

		if ($size['height'] < 1) {
			$size['height'] = 1;
		}

		if ($size['height'] > DASHBOARD_MAX_ROWS) {
			$size['height'] = DASHBOARD_MAX_ROWS;
		}

		return $size;
	}

	public function getJSClass(): string {
		return $this->manifest['widget']['js_class'];
	}

	public function getIn(): array {
		return $this->manifest['widget']['in'];
	}

	public function getOut(): array {
		return $this->manifest['widget']['out'];
	}

	public function getDefaultRefreshRate(): int {
		return array_key_exists($this->manifest['widget']['refresh_rate'], self::getRefreshRates())
			? (int) $this->manifest['widget']['refresh_rate']
			: self::DEFAULT_REFRESH_RATE;
	}

	private static function getRefreshRates(): array {
		return [
			0 => _('No refresh'),
			10 => _n('%1$s second', '%1$s seconds', 10),
			30 => _n('%1$s second', '%1$s seconds', 30),
			60 => _n('%1$s minute', '%1$s minutes', 1),
			120 => _n('%1$s minute', '%1$s minutes', 2),
			600 => _n('%1$s minute', '%1$s minutes', 10),
			900 => _n('%1$s minute', '%1$s minutes', 15)
		];
	}

	private function makeField($name, $param): ?CWidgetField {
		$data_types = CWidgetsData::getDataTypes();

		if (!array_key_exists($param['type'], $data_types)) {
			return null;
		}

		[
			'field_class' => $field_class,
			'label' => $label,
			'is_multiple' => $is_multiple
		] = $data_types[$param['type']];

		/** @var CWidgetField $field */
		$field = new $field_class($name, $label);

		if ($is_multiple !== null) {
			$field->setMultiple($is_multiple);
		}

		if (array_key_exists('required', $param) && $param['required']) {
			$field->setFlags(CWidgetField::FLAG_LABEL_ASTERISK | CWidgetField::FLAG_NOT_EMPTY);
		}

		return $field;
	}
}
