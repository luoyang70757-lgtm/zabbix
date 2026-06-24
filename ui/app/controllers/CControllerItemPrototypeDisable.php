<?php declare(strict_types=0);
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
 * 监控项原型禁用控制器。
 *
 * 菜单: 配置 → 主机（或模板）→ 发现规则 → 监控项原型
 * Action: item.prototype.disable
 * 页面: 返回 JSON 响应，批量禁用监控项原型或停止发现功能。
 * doAction 逻辑: 根据 field 参数判断是禁用状态还是停止发现，构造更新数据后调用 API 批量更新，返回 JSON 结果。
 */
class CControllerItemPrototypeDisable extends CControllerItemPrototype {

	protected function init(): void {
		$this->setPostContentType(self::POST_CONTENT_TYPE_JSON);
	}

	protected function checkInput(): bool {
		$fields = [
			'context'	=> 'required|in host,template',
			'field'		=> 'required|in status,discover',
			'itemids'	=> 'required|array_id'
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

	public function doAction() {
		$output = [];
		$items = [];
		$fields = $this->getInput('field') === 'status'
			? ['status' => ITEM_STATUS_DISABLED]
			: ['discover' => ITEM_NO_DISCOVER];

		foreach ($this->getInput('itemids') as $itemid) {
			$items[] = ['itemid' => $itemid] + $fields;
		}

		$result = API::ItemPrototype()->update($items);
		$messages = array_column(get_and_clear_messages(), 'message');
		$count = count($items);

		if ($result) {
			$output['success']['title'] = _n('Item prototype updated', 'Item prototypes updated', $count);

			if ($messages) {
				$output['success']['messages'] = $messages;
			}
		}
		else {
			$output['error'] = [
				'title' => _n('Cannot update item prototype', 'Cannot update item prototypes', $count),
				'messages' => $messages
			];
		}

		$this->setResponse(new CControllerResponseData(['main_block' => json_encode($output)]));
	}
}
