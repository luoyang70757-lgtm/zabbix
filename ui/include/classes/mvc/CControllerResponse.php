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
 * 控制器响应抽象基类。
 *
 * 所有控制器操作的返回值都封装为一个 CControllerResponse 子类实例。
 * 响应有三种类型：
 *   1. CControllerResponseData     —— 携带数据，交由 View 渲染页面。
 *   2. CControllerResponseRedirect  —— 重定向到另一个 URL。
 *   3. CControllerResponseFatal     —— 发生致命错误，跳转到系统警告页。
 *
 * 本类的 redirect() 方法实现了 Zabbix 特有的"表单式重定向"机制：
 * 当需要携带消息跨页面传递时，会生成一个自动提交的隐藏表单，
 * 用加密签名保护数据完整性，防止中间篡改。
 *
 * @see CControllerResponseData
 * @see CControllerResponseRedirect
 * @see CControllerResponseFatal
 */
abstract class CControllerResponse {

	/** @var string 重定向目标 URL */
	protected $location = '';

	/** @var array 待显示的消息列表 */
	protected $messages = [];

	/**
	 * 获取重定向目标地址。
	 *
	 * @return string
	 */
	public function getLocation(): string {
		return $this->location;
	}

	/**
	 * 执行响应重定向。
	 *
	 * 流程说明：
	 * - 如果是 CControllerResponseRedirect 且没有额外数据需要携带，
	 *   则直接通过 HTTP header 简单重定向（最快路径）。
	 * - 如果需要携带消息或表单数据，则输出一个隐藏的 <form> 自动提交，
	 *   数据经 base64+签名加密，确保安全传递。
	 * - 最后显式调用 session_write_close() 写入 session 后 exit() 终止脚本。
	 */
	public function redirect(): void {
		// 简单重定向：无表单数据且无消息标题时，直接 302 跳转（最快路径）。
		if ($this instanceof CControllerResponseRedirect) {
			if ($this->getFormData() === null && CMessageHelper::getTitle() === null) {
				redirect($this->getLocation());
			}

			// 恢复之前暂存的消息队列，合并到当前请求的消息中。
			CMessageHelper::restoreScheduleMessages();
		}

		// 输出 "Loading..." 过渡页面头部。
		(new CHtmlPageHeader(_('Loading...'), CWebUser::getLang()))->show();

		echo '<body>';

		// 渲染自动提交的表单（包含加密后的数据和签名）。
		echo $this
			->getForm()
			->toString();

		// 渲染自动提交的 <script> 标签。
		echo $this
			->getScript()
			->toString();

		echo '</body></html>';
		session_write_close();
		exit();
	}

	/**
	 * 构建用于跨页面传递数据的隐藏表单。
	 *
	 * 表单包含三个隐藏字段：
	 * - formdata: 标记位（空值），用于标识此请求来源于表单重定向。
	 * - sign:     HMAC 签名（base64），确保数据未被篡改。
	 * - data:     JSON 数据（base64），包含表单数据和消息。
	 *
	 * @return CForm
	 */
	protected function getForm(): CForm {
		$form = (new CForm())
				->setAction($this->getLocation())
				->setEnctype('multipart/form-data')
				->setId('form-data');

		$data = $this->getData();
		$data = json_encode($data);
		$sign = CEncryptHelper::sign($data);

		$form->addItem(new CInput('hidden', 'formdata', ''));
		$form->addItem(new CInput('hidden', 'sign', base64_encode($sign)));
		$form->addItem(new CInput('hidden', 'data', base64_encode($data)));

		return $form;
	}

	/**
	 * 生成页面加载后自动提交表单的 JavaScript 脚本。
	 *
	 * @return CJsScript
	 */
	protected function getScript(): CJsScript {
		$js = '
			<script>
				document.addEventListener("DOMContentLoaded", () => document.getElementById("form-data").submit());
			</script>
		';

		return new CJsScript($js);
	}

	/**
	 * 汇总需要跨页面传递的数据：表单数据 + 消息数组。
	 *
	 * @return array
	 */
	private function getData(): array {
		$data = [];
		$messages['messages'] = CMessageHelper::getMessages();

		// 如果是重定向响应，附加消息标题（按类型区分错误/成功）。
		if ($this instanceof CControllerResponseRedirect) {
			switch (CMessageHelper::getType()) {
				case CMessageHelper::MESSAGE_TYPE_ERROR:
					$messages[CMessageHelper::MESSAGE_TYPE_ERROR] = CMessageHelper::getTitle();
					break;
				case CMessageHelper::MESSAGE_TYPE_SUCCESS:
					$messages[CMessageHelper::MESSAGE_TYPE_SUCCESS] = CMessageHelper::getTitle();
					break;
			}

			$data = $this->getFormData();
		}

		return ['form' => $data, 'messages' => $messages];
	}
}
