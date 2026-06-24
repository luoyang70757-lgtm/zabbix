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
 * 动作删除控制器。
 *
 * 对应菜单：配置 -> 动作
 * 动作名称：action.delete
 * 渲染页面：无页面（返回 JSON 响应，用于前端列表批量删除操作）
 *
 * doAction() 逻辑：
 * 接收前端传入的 actionids 数组，调用 API 批量删除动作。成功时返回成功消息，失败时返回错误及仍存在的动作 ID 列表。
 */
class CControllerActionDelete extends CController {

	protected function init(): void {
		$this->setPostContentType(self::POST_CONTENT_TYPE_JSON);
	}

	protected function checkInput(): bool {
		$fields = [
			'actionids' =>	'required|array_db actions.actionid'
		];

		$ret = $this->validateInput($fields);

		if (!$ret) {
			$this->setResponse(
				new CControllerResponseData(['main_block' => json_encode([
					'error' => [
						'messages' => array_column(get_and_clear_messages(), 'message')
					]
				])])
			);
		}

		return $ret;
	}

	protected function checkPermissions(): bool {
		$permissions = array_filter([
			EVENT_SOURCE_TRIGGERS => $this->checkAccess(CRoleHelper::UI_CONFIGURATION_TRIGGER_ACTIONS),
			EVENT_SOURCE_DISCOVERY => $this->checkAccess(CRoleHelper::UI_CONFIGURATION_DISCOVERY_ACTIONS),
			EVENT_SOURCE_AUTOREGISTRATION => $this->checkAccess(CRoleHelper::UI_CONFIGURATION_AUTOREGISTRATION_ACTIONS),
			EVENT_SOURCE_INTERNAL => $this->checkAccess(CRoleHelper::UI_CONFIGURATION_INTERNAL_ACTIONS),
			EVENT_SOURCE_SERVICE => $this->checkAccess(CRoleHelper::UI_CONFIGURATION_SERVICE_ACTIONS)
		]);

		if (!$permissions) {
			return false;
		}

		$actionids = $this->getInput('actionids');

		return count($actionids) == API::Action()->get([
				'countOutput' => true,
				'actionids' => $actionids,
				'filter' => ['eventsource' => array_keys($permissions)]
			]);
	}

	protected function doAction(): void {
		$actionids = $this->getInput('actionids');
		$actions_count = count($actionids);

		$result = API::Action()->delete($actionids);

		$output = [];

		if ($result) {
			$output['success']['title'] = _n('Action deleted', 'Actions deleted', $actions_count);

			if ($messages = get_and_clear_messages()) {
				$output['success']['messages'] = array_column($messages, 'message');
			}
		}
		else {
			$output['error'] = [
				'title' => _n('Cannot delete action', 'Cannot delete actions', $actions_count),
				'messages' => array_column(get_and_clear_messages(), 'message')
			];

			$actions = API::Action()->get([
				'output' => [],
				'actionids' => $actionids,
				'preservekeys' => true
			]);

			$output['keepids'] = array_keys($actions);
		}

		$this->setResponse(new CControllerResponseData(['main_block' => json_encode($output)]));
	}
}
