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
 * 图标映射列表控制器。
 *
 * 菜单: 管理 → 通用 → 图标映射
 * Action: iconmap.list
 * 页面: 渲染图标映射列表页，显示所有可编辑的图标映射及其映射规则。
 * doAction 逻辑: 从 API 获取所有图标映射数据（含映射规则），同时加载可用图标列表和资产清单字段列表，传递到视图进行渲染。
 */
class CControllerIconMapList extends CController {

	protected function init() {
		$this->disableCsrfValidation();
	}

	protected function checkInput() {
		$fields = [
			// 空的校验规则仅用于初始化 CMessageHelper。
		];

		$ret = $this->validateInput($fields);

		if (!$ret) {
			$this->setResponse(new CControllerResponseFatal());
		}

		return $ret;
	}

	protected function checkPermissions() {
		return $this->checkAccess(CRoleHelper::UI_ADMINISTRATION_GENERAL);
	}

	protected function doAction() {

		$data = [
			'icon_list' => [],
			'inventory_list' => []
		];

		// 获取所有可用图标（类型为 IMAGE_TYPE_ICON）
		$icon_list = API::Image()->get([
			'output' => ['imageid', 'name'],
			'filter' => ['imagetype' => IMAGE_TYPE_ICON]
		]);

		foreach ($icon_list as $icon) {
			$data['icon_list'][$icon['imageid']] = $icon['name'];
		}

		// 获取主机资产清单字段列表
		$inventory_fields = getHostInventories();
		foreach ($inventory_fields as $field) {
			$data['inventory_list'][$field['nr']] = $field['title'];
		}

		// 获取所有可编辑的图标映射（含映射规则）
		$data['iconmaps'] = API::IconMap()->get([
			'output' => ['iconmapid', 'name'],
			'selectMappings' => ['inventory_link', 'expression', 'iconid'],
			'editable' => true
		]);
		order_result($data['iconmaps'], 'name');

		$response = new CControllerResponseData($data);
		$response->setTitle(_('Configuration of icon mapping'));
		$this->setResponse($response);
	}
}
