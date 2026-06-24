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
 * 仪表盘页面属性编辑控制器。
 *
 * 对应菜单：监控 -> 仪表盘（弹出窗口）
 * 动作名称：dashboard.page.properties.edit
 * 渲染页面：弹出窗口（Popup），用于编辑仪表盘页面属性
 *
 * doAction() 逻辑：
 * 加载仪表盘页面属性数据传递给视图渲染编辑表单。
 */
class CControllerDashboardPagePropertiesEdit extends CController {

	protected function init() {
		$this->disableCsrfValidation();
	}

	protected function checkInput() {
		$fields = [
			'name' =>						'db dashboard_page.name',
			'dashboard_display_period' =>	'required|db dashboard.display_period|in '.implode(',', DASHBOARD_DISPLAY_PERIODS),
			'display_period' =>				'db dashboard_page.display_period|in '.implode(',', array_merge([0], DASHBOARD_DISPLAY_PERIODS)),
			'unique_id' =>					'string'
		];

		$ret = $this->validateInput($fields);

		if (!$ret) {
			$this->setResponse(
				(new CControllerResponseData(['main_block' => json_encode([
					'error' => [
						'messages' => array_column(get_and_clear_messages(), 'message')
					]
				])]))->disableView()
			);
		}

		return $ret;
	}

	protected function checkPermissions() {
		if ($this->hasInput('template')) {
			return $this->getUserType() >= USER_TYPE_ZABBIX_ADMIN;
		}
		else {
			return $this->checkAccess(CRoleHelper::UI_MONITORING_DASHBOARD)
				&& $this->checkAccess(CRoleHelper::ACTIONS_EDIT_DASHBOARDS);
		}
	}

	protected function doAction() {
		$data = [
			'dashboard' => [
				'display_period' => (int) $this->getInput('dashboard_display_period')
			],
			'dashboard_page' => [
				'name' => $this->getInput('name', DB::getDefault('dashboard_page', 'name')),
				'display_period' => (int) $this->getInput('display_period',
					DB::getDefault('dashboard_page', 'display_period')
				),
				'unique_id' => $this->hasInput('unique_id') ? $this->getInput('unique_id') : null
			],
			'user' => [
				'debug_mode' => $this->getDebugMode()
			]
		];

		$this->setResponse(new CControllerResponseData($data));
	}
}
