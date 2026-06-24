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
 * 软件版本检查请求控制器。
 *
 * 菜单: 管理 → 通用 → 软件更新（后台请求）
 * Action: softwareversioncheck.get
 * 页面: 返回 JSON 响应，检查软件版本更新状态。
 * doAction 逻辑: 检查软件更新功能是否启用，计算下次检查时间，返回是否需要发起版本检查的指示和必要参数。
 */
class CControllerSoftwareVersionCheckGet extends CController {

	protected function init(): void {
		$this->disableCsrfValidation();
	}

	protected function checkInput(): bool {
		return true;
	}

	protected function checkPermissions(): bool {
		return !CWebUser::isGuest();
	}

	protected function doAction(): void {
		$data = [
			'is_software_update_check_enabled' => CSettingsHelper::isSoftwareUpdateCheckEnabled()
		];

		if ($data['is_software_update_check_enabled']) {
			$now = time();
			$check_data = CSettingsHelper::getSoftwareUpdateCheckData() + [
				'lastcheck' => 0,
				'lastcheck_success' => 0,
				'nextcheck' => 0,
				'lastcheck_success_version' => ZABBIX_VERSION,
				'versions' => []
			];

			if ($check_data['nextcheck'] > $now	&& $check_data['lastcheck_success_version'] === ZABBIX_VERSION) {
				$data['delay'] = $check_data['nextcheck'] - $now + mt_rand(1, SEC_PER_MIN);
			}
			else {
				$check_data['nextcheck'] = $now + SEC_PER_MIN;

				CSettings::updatePrivate(['software_update_check_data' => $check_data]);

				$data['version'] = CSettingsHelper::getServerStatus()['version'];
				$data['check_hash'] = CSettingsHelper::getPrivate(CSettingsHelper::SOFTWARE_UPDATE_CHECKID);
				$data['csrf_token'] = CCsrfTokenHelper::get('softwareversioncheck');
			}
		}

		$this->setResponse(new CControllerResponseData(['main_block' => json_encode($data)]));
	}
}
