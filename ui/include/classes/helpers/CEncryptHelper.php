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
 * CEncryptHelper - Zabbix 加密/签名辅助类
 *
 * 提供数据签名和验证功能，主要用于 CSRF 令牌生成和验证。
 * 使用 SHA256 哈希算法和 HMAC 进行消息签名。
 * 密钥存储在数据库 config 表的 session_key 字段中，
 * 首次使用时自动生成 16 字节的随机密钥（32 字符十六进制）。
 * 签名验证使用 hash_equals 进行时序攻击安全的字符串比较。
 */
class CEncryptHelper {

	/**
	 * 签名算法（SHA256）。
	 */
	public const SIGN_ALGO = 'sha256';

	/**
	 * 会话密钥（存储于数据库 config.session_key）。
	 *
	 * @var string
	 */
	private static $key;

	/**
	 * 获取或生成会话密钥。
	 * 如果密钥尚未初始化，从数据库读取或生成新的随机密钥。
	 *
	 * @return string|null
	 */
	private static function getKey(): ?string {
		if (!self::$key) {
			// 与 CEncryptedCookieSession 类中的逻辑保持一致
			if (CSettingsHelper::getPrivate(CSettingsHelper::SESSION_KEY) === '') {
				self::$key = self::generateKey();

				if (!self::updateKey(self::$key)) {
					return null;
				}

				return self::$key;
			}

			self::$key = CSettingsHelper::getPrivate(CSettingsHelper::SESSION_KEY);
		}

		return self::$key;
	}

	/**
	 * 时序攻击安全的字符串比较。
	 * 使用 PHP 内置的 hash_equals 防止时序攻击。
	 *
	 * @param string $known_string  已知字符串（期望值）
	 * @param string $user_string   用户提供的字符串
	 *
	 * @return boolean
	 */
	public static function checkSign(string $known_string, string $user_string): bool {
		return hash_equals($known_string, $user_string);
	}

	/**
	 * 使用会话密钥对数据进行 HMAC 签名。
	 *
	 * @param string $data  待签名的数据
	 *
	 * @return string
	 */
	public static function sign(string $data): string {
		$key = self::getKey() ?? '';

		return hash_hmac(self::SIGN_ALGO, $data, $key);
	}

	/**
	 * 生成 16 字节随机密钥（32 字符十六进制字符串）。
	 *
	 * @return string
	 */
	public static function generateKey(): string {
		return bin2hex(openssl_random_pseudo_bytes(16));
	}

	/**
	 * 更新数据库中的会话密钥。
	 *
	 * @param string $key
	 *
	 * @return boolean
	 */
	public static function updateKey(string $key): bool {
		$db_config = DB::select('config', ['output' => ['configid']])[0];

		return DBexecute(
			'UPDATE config'.
			' SET session_key='.zbx_dbstr($key).
			' WHERE '.dbConditionInt('configid', [$db_config['configid']])
		);
	}
}
