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
 * 发现规则禁用控制器。
 *
 * 对应菜单：配置 -> 发现规则
 * 动作名称：discovery.disable
 * 渲染页面：无页面（返回 JSON 响应，用于前端列表批量禁用）
 *
 * doAction() 逻辑：
 * 将指定发现规则状态设为禁用，通过 API::DiscoveryRule()->update() 批量更新。
 */
class CControllerDiscoveryDisable extends CController {

	protected function init(): void {
		$this->setPostContentType(self::POST_CONTENT_TYPE_JSON);
	}

	protected function checkInput(): bool {
		$fields = [
			'druleids' =>	'required|array_db drules.druleid'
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
		return $this->checkAccess(CRoleHelper::UI_CONFIGURATION_DISCOVERY);
	}

	protected function doAction(): void {
		$drules = [];

		foreach ($this->getInput('druleids') as $druleid) {
			$drules[] = [
				'druleid' => $druleid,
				'status' => DRULE_STATUS_DISABLED
			];
		}

		$result = API::DRule()->update($drules);

		$output = [];
		$updated = count($drules);

		if ($result) {
			$output['success']['title'] = _n('Discovery rule disabled', 'Discovery rules disabled', $updated);

			if ($messages = get_and_clear_messages()) {
				$output['success']['messages'] = array_column($messages, 'message');
			}
		}
		else {
			$output['error'] = [
				'title' => _n('Cannot disable discovery rule', 'Cannot disable discovery rules', $updated),
				'messages' => array_column(get_and_clear_messages(), 'message')
			];
		}

		$this->setResponse(new CControllerResponseData(['main_block' => json_encode($output)]));
	}
}
