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
 * 图标映射删除控制器。
 *
 * 菜单: 管理 → 通用 → 图标映射
 * Action: iconmap.delete
 * 页面: 处理删除图标映射请求，成功后重定向到列表页，失败则回编辑页。
 * doAction 逻辑: 调用 API 删除指定的图标映射，根据结果重定向并显示相应的提示消息。
 */
class CControllerIconMapDelete extends CController {

	protected function checkInput() {
		$fields = [
			'iconmapid' => 'required|db icon_map.iconmapid'
		];

		$ret = $this->validateInput($fields);

		if (!$ret) {
			$this->setResponse(new CControllerResponseFatal());
		}

		return $ret;
	}

	protected function checkPermissions() {
		if (!$this->checkAccess(CRoleHelper::UI_ADMINISTRATION_GENERAL)) {
			return false;
		}

		// 验证该图标映射是否可编辑
		return (bool) API::IconMap()->get([
			'output' => [],
			'iconmapids' => $this->getInput('iconmapid'),
			'editable' => true
		]);
	}

	protected function doAction() {
		// 调用 API 删除图标映射
		$result = (bool) API::IconMap()->delete([$this->getInput('iconmapid')]);

		if ($result) {
			// 删除成功：重定向到列表页
			$response = new CControllerResponseRedirect(
				(new CUrl('zabbix.php'))->setArgument('action', 'iconmap.list')
			);
			CMessageHelper::setSuccessTitle(_('Icon map deleted'));
		}
		else {
			// 删除失败：重定向回编辑页
			$response = new CControllerResponseRedirect(
				(new CUrl('zabbix.php'))
					->setArgument('action', 'iconmap.edit')
					->setArgument('iconmapid', $this->getInput('iconmapid'))
			);
			CMessageHelper::setErrorTitle(_('Cannot delete icon map'));
		}

		$this->setResponse($response);
	}
}
