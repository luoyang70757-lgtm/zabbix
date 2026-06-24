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
 * 重定向响应类。
 *
 * 控制器执行完 POST 操作（如创建、更新、删除）后，通常返回此对象来重定向到
 * 列表页或详情页，遵循标准的 POST-Redirect-GET 模式。
 *
 * 安全机制：
 *   构造函数会对传入的 URL 进行三重校验：
 *     1. parse_url() 解析失败 → 拒绝（格式不合法）。
 *     2. URL 中包含 host 组件 → 拒绝（防止外部重定向攻击）。
 *     3. CHtmlUrlValidator::validateSameSite() 失败 → 拒绝（非同源 URL）。
 *   任何一项校验失败都会抛出 CAccessDeniedException，确保不会被用于开放重定向漏洞。
 *
 * 消息传递：
 *   通过 setFormData() 可在重定向时携带额外表单数据，
 *   这些数据会被父类 CControllerResponse 的 getForm() 加密签名后自动提交。
 */
class CControllerResponseRedirect extends CControllerResponse {

	/** @var array 重定向时需携带的表单数据 */
	protected $formData = [];

	/**
	 * 构造函数：校验并设置重定向目标 URL。
	 *
	 * @param CUrl $location 目标 URL 对象
	 *
	 * @throws CAccessDeniedException 当 URL 不合法或非同源时拒绝访问
	 */
	public function __construct(CUrl $location) {
		$url = $location->getUrl();
		$url_parts = parse_url($url);

		// 三重安全检查：URL 格式、不含 host（防外部跳转）、同源验证。
		if (!$url_parts || array_key_exists('host', $url_parts) || !CHtmlUrlValidator::validateSameSite($url)) {
			throw new CAccessDeniedException();
		}

		$this->location = $url;
	}

	/**
	 * 设置重定向时携带的额外表单数据。
	 *
	 * @param array $formData
	 */
	public function setFormData(array $formData): void {
		$this->formData = $formData;
	}

	/**
	 * 获取重定向时携带的表单数据。
	 *
	 * @return array
	 */
	public function getFormData(): array {
		return $this->formData;
	}
}
