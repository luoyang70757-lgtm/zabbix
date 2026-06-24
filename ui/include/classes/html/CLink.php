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
 * HTML <a> 超链接组件。
 *
 * 对应 HTML 的 <a> 标签。提供 URL 导航、CSRF 令牌保护、确认对话框等功能。
 * 当 url 为 null 时自动设置 role="button"（表现为按钮行为）。
 *
 * 核心特性：
 * - CSRF 保护：addCsrfToken() 将 Token 附加到 URL 中，自动转换为 POST 跳转。
 * - 确认对话框：addConfirmation() 在跳转前弹出 JavaScript Confirm 确认框。
 * - _blank 安全：setTarget('_blank') 自动添加 rel="noopener noreferrer"。
 *
 * 使用示例：
 *   (new CLink('查看详情', 'zabbix.php?action=host.view'))
 *       ->addCsrfToken($csrf_token)
 *       ->addConfirmation('确定要执行此操作吗？');
 */
class CLink extends CTag {

	/**
	 * CSRF 令牌字符串。不为空时会在 toString() 中自动附加到 URL 并进行 POST 跳转。
	 * @var string
	 */
	private $csrf_token = '';

	/**
	 * 确认对话框消息。不为空时在点击链接前弹出 JavaScript Confirm。
	 * @var string
	 */
	private	$confirm_message = '';

	/**
	 * 目标 URL。
	 * @var string|null
	 */
	private $url;

	/**
	 * 创建链接。
	 *
	 * @param mixed       $item  链接内容（文字或其他 CTag）。
	 * @param string|null $url   目标 URL。null 时渲染为 role="button"。
	 */
	public function __construct($item = null, $url = null) {
		parent::__construct('a', true);

		if ($item !== null) {
			$this->addItem($item);
		}
		$this->url = $url;
	}

	/**
	 * 添加 CSRF 令牌。toString() 时会自动将 Token 附加到 URL 并通过 POST 方式跳转。
	 *
	 * @param string $csrf_token  已生成的 CSRF 令牌字符串。
	 * @return $this
	 */
	public function addCsrfToken(string $csrf_token) {
		$this->csrf_token = $csrf_token;

		return $this;
	}

	/**
	 * 添加确认消息。点击链接时会先弹出 JavaScript confirm 对话框。
	 *
	 * @param string $value  确认消息文本。
	 * @return $this
	 */
	public function addConfirmation($value) {
		$this->confirm_message = $value;
		return $this;
	}

	/**
	 * Set URL target. If target is "_blank", add "rel" tag and tag values "noopener" and "noreferrer". The "noreferrer"
	 * depends if it is set to true in defines.inc.php.
	 *
	 * @param string $value  URL target value.
	 *
	 * @return CLink
	 */
	public function setTarget(?string $value = null): self {
		$this->setAttribute('target', $value);

		if ($value === '_blank') {
			$this->setAttribute('rel', 'noopener'.(ZBX_NOREFERER ? ' noreferrer' : ''));
		}

		return $this;
	}

	/**
	 * 渲染链接。处理 CSRF 令牌（POST 跳转）和确认对话框逻辑。
	 * 如果 url 为 null，渲染为 role="button" 的按钮式链接。
	 *
	 * @return string
	 */
	public function toString($destroy = true) {
		$url = $this->url;

		if ($url === null) {
			$this->setAttribute('role', 'button');
		}

		if ($this->csrf_token != '') {
			if (array_key_exists(ZBX_SESSION_NAME, $_COOKIE)) {
				$url .= (strpos($url, '&') !== false || strpos($url, '?') !== false) ? '&' : '?';
				$url .= CSRF_TOKEN_NAME.'='.$this->csrf_token;
			}
			$confirm_script = ($this->confirm_message !== '')
				? 'Confirm('.json_encode($this->confirm_message).') && '
				: '';
			$this->onClick("javascript: return ".$confirm_script."redirect('".$url."', 'post', '".
				CSRF_TOKEN_NAME."', true)"
			);
			$this->setAttribute('href', 'javascript:void(0)');
		}
		else {
			$this->setAttribute('href', ($url == null) ? 'javascript:void(0)' : $url);

			if ($this->confirm_message !== '') {
				$this->onClick('javascript: return Confirm('.json_encode($this->confirm_message).');');
			}
		}

		return parent::toString($destroy);
	}
}
