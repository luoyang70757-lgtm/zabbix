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
 * 带加密签名的 Cookie 会话存储包装器
 *
 * 继承自 CCookieSession，增加了会话数据的数字签名验证机制，防止客户端篡改 Cookie 中的会话数据。
 * 这是 Zabbix 生产环境中实际使用的会话类。
 *
 * 安全机制：
 * - 写入时：对会话数据 JSON 进行 HMAC 签名，签名值存储在 'sign' 字段中
 * - 读取时：验证签名是否匹配，签名无效则拒绝读取（返回空字符串）
 * - 签名密钥使用 CEncryptHelper 管理
 *
 * 签名保护流程：
 * 1. prepareData(): 移除旧签名 -> JSON 编码 -> 计算新签名 -> 附加到数据 -> Base64 编码
 * 2. checkSign(): Base64 解码 -> JSON 解码 -> 分离 sign 字段 -> 重新计算签名 -> 对比验证
 *
 * 自动密钥初始化：
 * - extractSessionId() 中，如果签名密钥为空（首次运行），自动生成密钥
 */
class CEncryptedCookieSession extends CCookieSession {

	/**
	 * 读取会话数据（带签名验证）。
	 * 只有签名验证通过的数据才会被加载。
	 *
	 * @param string $id
	 *
	 * @return string  验证通过返回会话数据，否则返回空字符串
	 */
	#[\ReturnTypeWillChange]
	public function read($id) {
		return $this->checkSign($this->parseData()) ? parent::read($id) : '';
	}

	/**
	 * 从 Cookie 中提取 session ID（带签名验证和自动密钥初始化）。
	 *
	 * @return string|null
	 */
	public function extractSessionId(): ?string {
		// 如果签名密钥为空，自动初始化（首次运行场景）
		if (CSettingsHelper::getPrivate(CSettingsHelper::SESSION_KEY) === '') {
			CEncryptHelper::updateKey(CEncryptHelper::generateKey());
		}

		$session_data = $this->parseData();

		// 签名验证失败，拒绝读取
		if (!$this->checkSign($session_data)) {
			return null;
		}

		$session_data = json_decode($session_data, true);

		if (!array_key_exists('sessionid', $session_data)) {
			return null;
		}

		return $session_data['sessionid'];
	}

	/**
	 * 准备会话数据（附加签名）。
	 *
	 * @param array $data
	 *
	 * @return string  Base64 编码的带签名 JSON 数据
	 */
	protected function prepareData(array $data): string {
		// 移除可能存在的旧签名，避免重复签名
		if (array_key_exists('sign', $data)) {
			unset($data['sign']);
		}

		// 计算并附加新签名
		$data['sign'] = CEncryptHelper::sign(json_encode($data));

		return base64_encode(json_encode($data));
	}

	/**
	 * 验证会话数据的签名。
	 *
	 * 验证逻辑：
	 * 1. 从数据中提取 sign 字段
	 * 2. 移除 sign 后对剩余数据重新计算签名
	 * 3. 对比两个签名是否匹配
	 *
	 * @param string $data  Base64 编码的会话数据
	 *
	 * @return boolean  签名有效返回 true
	 */
	protected function checkSign(string $data): bool {
		$data = json_decode($data, true);

		if (!is_array($data) || !array_key_exists('sign', $data)) {
			return false;
		}

		$session_sign = $data['sign'];
		unset($data['sign']);
		$sign = CEncryptHelper::sign(json_encode($data));

		return $session_sign && $sign && CEncryptHelper::checkSign($session_sign, $sign);
	}
}
