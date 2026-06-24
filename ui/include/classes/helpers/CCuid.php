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
 * CCuid - Zabbix 唯一标识符生成辅助类
 *
 * 生成 CUID（Collision-resistant Unique IDentifier），基于服务端 CUID 实现。
 * CUID 的结构为：前缀 'c' + 时间戳块 + 计数器块 + 指纹块 + 2个随机块
 * 固定长度 25 字符，每块 4 字符，使用 36 进制编码。
 * 指纹块由 PID 子块和主机名字节和子块组成，增强唯一性。
 */
class CCuid {
	private const BASE36 = 36;
	private const BLOCK_SIZE = 4;
	private const DECIMAL = 10;
	private const PREFIX = 'c';
	private const DISCRETE_VALUES = 1679616;

	public const LENGTH = 25;

	/** @var int 计数器，用于区分同一毫秒内生成的多个 ID */
	private static $counter = -1;

	/**
	 * 生成一个新的 CUID 字符串。
	 * 格式：c + 8位时间戳 + 4位计数器 + 4位指纹(PID+主机名) + 4位随机 + 4位随机
	 *
	 * @return string
	 */
	public static function generate(): string {
		return sprintf('%s%s%s%s%s%s', self::PREFIX, self::getTimestampBlock(), self::getCounterBlock(),
			self::getFingerprintBlock(), self::getRandomBlock(), self::getRandomBlock()
		);
	}

	/**
	 * 检查字符串是否为 CUID 格式（以 'c' 开头）。
	 *
	 * @return bool
	 */
	public static function isCuid(string $hash): bool {
		return $hash[0] === self::PREFIX;
	}

	/**
	 * 检查 CUID 长度是否为标准 25 字符。
	 *
	 * @return bool
	 */
	public static function checkLength(string $hash): bool {
		return strlen($hash) === self::LENGTH;
	}

	/**
	 * 将十进制值转换为固定宽度的 36 进制字符串。
	 *
	 * @param string $value  十进制字符串
	 * @param int    $size   目标宽度
	 *
	 * @return string
	 */
	private static function pad(string $value, int $size): string {
		return substr(str_pad(base_convert($value, self::DECIMAL, self::BASE36), $size, '0', STR_PAD_LEFT), -$size);
	}

	/**
	 * 获取下一个计数器值（循环使用，达到上限归零）。
	 *
	 * @return int
	 */
	private static function next(): int {
		self::$counter++;

		if (self::$counter >= self::DISCRETE_VALUES) {
			self::$counter = 0;
		}

		return self::$counter;
	}

	/**
	 * 生成 4 位的随机块。
	 *
	 * @return string
	 */
	private static function getRandomBlock(): string {
		$rand = floor(mt_rand() / mt_getrandmax() * self::DISCRETE_VALUES);

		return self::pad((string) $rand, self::BLOCK_SIZE);
	}

	/**
	 * 生成 4 位的递增计数器块。
	 *
	 * @return string
	 */
	private static function getCounterBlock(): string {
		return self::pad((string) self::next(), self::BLOCK_SIZE);
	}

	/**
	 * 生成 8 位的时间戳块（毫秒精度）。
	 *
	 * @return string
	 */
	private static function getTimestampBlock(): string {
		return self::pad((string) floor(microtime(true) * 1000), self::BLOCK_SIZE * 2);
	}

	/**
	 * 生成主机名子块（2位）：主机名长度+36，加上所有字符的 ASCII 码和。
	 *
	 * @return string
	 */
	private static function getHostnameSubBlock(): string {
		$sum = strlen(gethostname()) + self::BASE36;

		foreach (str_split(gethostname()) as $char) {
			$sum += ord($char);
		}

		return self::pad((string) $sum, self::BLOCK_SIZE / 2);
	}

	/**
	 * 生成 PID 子块（2位）：当前进程 ID。
	 *
	 * @return string
	 */
	private static function getPidSubBlock(): string {
		return self::pad((string) getmypid(), self::BLOCK_SIZE / 2);
	}

	/**
	 * 生成 4 位的指纹块：由 PID 子块和主机名子块拼接而成。
	 *
	 * @return string
	 */
	private static function getFingerprintBlock(): string {
		return self::getPidSubBlock().self::getHostnameSubBlock();
	}
}
