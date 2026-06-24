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
 * 基于 Cookie 的会话存储包装器
 *
 * 实现了 PHP 的 SessionHandlerInterface 接口，将 Zabbix 会话数据存储在客户端 Cookie 中
 * （而不是服务器端的文件或数据库中）。会话数据使用 JSON 编码和 Base64 编码存储在
 * 名为 ZBX_SESSION_NAME 的 Cookie 中。
 *
 * 设计原因：
 * - Zabbix 前端是多进程架构，使用 Cookie 存储会话避免了服务端会话文件的竞争和锁问题
 * - 适合负载均衡环境（无状态，会话数据跟随请求）
 *
 * 输出缓冲机制：
 * - open() 时开启 ob_start()，close() 时 ob_get_clean() 刷新输出
 * - 这确保了任意控制器输出都不会在 session_write_close 之前意外发送到客户端
 * - ignore_user_abort(true) 防止客户端断开导致会话写入不完整
 *
 * 注意：此基类不提供加密/签名保护。对于需要防篡改的场景，请使用 CEncryptedCookieSession。
 */
class CCookieSession implements SessionHandlerInterface {

	/** Cookie 名称常量 */
	public const COOKIE_NAME = ZBX_SESSION_NAME;

	/** Cookie 生存期（秒），0 表示浏览器会话期间有效 */
	public $lifetime = 0;

	/**
	 * 构造函数。配置自定义会话处理器并初始化。
	 *
	 * 关键配置：
	 * - 禁用 PHP 原生 session cookie (PHPSESSID)，改用自定义 cookie
	 * - 设置 ignore_user_abort(true) 防止客户端中断导致会话数据不一致
	 */
	public function __construct() {
		// 禁用 PHP 标准 session cookie
		ini_set('session.use_cookies', '0');

		// 防止客户端断开导致 session 写入失败。
		// close() 处理器会刷新缓冲输出（例如图表图片可能很大），
		// 如果客户端在刷新过程中中断，session 状态将不一致，
		// PHP 会在请求关闭时发出 "Failed to write session data" 警告。
		ignore_user_abort(true);

		session_set_save_handler($this, true);
	}

	/**
	 * @inheritDoc
	 *
	 * @return boolean
	 */
	public function close(): bool {
		echo ob_get_clean();

		return true;
	}

	/**
	 * @inheritDoc
	 *
	 * @param string $id
	 *
	 * @return boolean
	 */
	public function destroy($id): bool {
		return CCookieHelper::unset(self::COOKIE_NAME);
	}

	/**
	 * @inheritDoc
	 *
	 * @param integer $maxlifetime
	 *
	 * @return integer
	 */
	#[\ReturnTypeWillChange]
	public function gc($maxlifetime) {
		return true;
	}

	/**
	 * @inheritDoc
	 *
	 * @param string $path
	 * @param string $name
	 *
	 * @return boolean
	 */
	public function open($path, $name): bool {
		ob_start();

		return session_status() === PHP_SESSION_ACTIVE;
	}

	/**
	 * @inheritDoc
	 *
	 * @param string $id
	 *
	 * @return string
	 */
	#[\ReturnTypeWillChange]
	/**
	 * 从 Cookie 中读取会话数据，解析后加载到 CSessionHelper 中。
	 *
	 * 流程：Cookie Base64 解码 -> JSON 解码 -> 逐项加载到 CSessionHelper -> session_encode
	 */
	public function read($id) {
		$session_data = json_decode($this->parseData(), true);

		if (!is_array($session_data)) {
			return '';
		}

		// 将会话数据逐项加载到全局 session helper
		foreach ($session_data as $key => $value) {
			CSessionHelper::set($key, $value);
		}

		return session_encode();
	}

	/**
	 * 将当前会话数据序列化并写入 Cookie。
	 *
	 * 流程：session_decode 解析 -> 从 CSessionHelper 获取全部数据 -> JSON 编码 -> Base64 编码 -> 写入 Cookie
	 *
	 * @param string $id
	 * @param string $data
	 *
	 * @return boolean
	 */
	public function write($id, $data): bool {
		session_decode($data);
		$data = $this->prepareData(CSessionHelper::getAll());

		return CCookieHelper::set(self::COOKIE_NAME, $data, $this->lifetime);
	}

	/**
	 * 启动会话（封装 session_start）。
	 * 如果响应头已发送或会话已处于活跃状态则返回 false。
	 *
	 * @param string $sessionid  要设置的会话 ID
	 *
	 * @return boolean
	 */
	public function session_start(string $sessionid): bool {
		if (headers_sent() || session_status() !== PHP_SESSION_NONE) {
			return false;
		}

		session_id($sessionid);

		return session_start();
	}

	/**
	 * 从会话数据中提取 session ID。
	 * 不需要启动完整会话，仅解析 Cookie 中的会话数据来获取 sessionid。
	 *
	 * @return string|null  成功返回 session ID，失败返回 null
	 */
	public function extractSessionId(): ?string {
		$session_data = $this->parseData();

		if ($session_data === '') {
			return null;
		}

		$session_data = json_decode($session_data, true);

		if (!is_array($session_data) || !array_key_exists('sessionid', $session_data)) {
			return null;
		}

		return $session_data['sessionid'];
	}

	/**
	 * 准备要存储的会话数据：JSON 编码后进行 Base64 编码。
	 *
	 * @param array $data
	 *
	 * @return string
	 */
	protected function prepareData(array $data): string {
		return base64_encode(json_encode($data));
	}

	/**
	 * 解析 Cookie 中的会话数据：Base64 解码后返回原始 JSON 字符串。
	 *
	 * @return string  解码后的 JSON 字符串，如果 Cookie 不存在则返回空字符串
	 */
	protected function parseData(): string {
		if (CCookieHelper::has(self::COOKIE_NAME)) {
			return base64_decode(CCookieHelper::get(self::COOKIE_NAME));
		}

		return '';
	}
}
