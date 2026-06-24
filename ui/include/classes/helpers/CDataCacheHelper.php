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
 * CDataCacheHelper - Zabbix 数据缓存辅助类
 *
 * 将数据缓存在系统临时目录的 JSON 文件中（zbx_config_cache）。
 * 提供基于文件的键值对缓存，支持 TTL 过期机制。
 * 缓存文件在 ZBX_DATA_CACHE_TTL 为 0 或被清空时自动删除。
 */
class CDataCacheHelper {

	/**
	 * 缓存数据缓冲区。
	 *
	 * @var array
	 */
	protected static $data = null;

	/**
	 * 缓存文件名。
	 *
	 * @var string
	 */
	protected const DATA_CACHE_FILE_NAME = 'zbx_config_cache';

	/**
	 * 批量保存键值对到缓存。
	 *
	 * @param array $values  键值对数组
	 */
	public static function setValueArray(array $values): void {
		if (self::$data === null) {
			self::loadCache();
		}

		foreach ($values as $key => $value) {
			self::$data[$key] = $value;
		}

		self::saveCache();
	}

	/**
	 * 获取指定键的缓存值。
	 *
	 * @param string $key      缓存键
	 * @param type   $default  默认值（键不存在时返回）
	 *
	 * @return mixed
	 */
	public static function getValue(string $key, $default = null) {
		if (self::$data === null) {
			self::loadCache();
		}

		return (array_key_exists($key, self::$data)) ? self::$data[$key] : $default;
	}

	/**
	 * 清除指定键的缓存值。
	 * 如果所有键都被清除，则删除缓存文件。
	 *
	 * @param array $keys  要清除的键列表
	 */
	public static function clearValues(array $keys): void {
		if (self::$data === null) {
			self::loadCache();
		}

		foreach ($keys as $key) {
			unset(self::$data[$key]);
		}

		if (count(self::$data) > 0) {
			self::saveCache();
		}
		else {
			self::deleteCacheFile();
		}
	}

	/**
	 * 从文件加载缓存到内存缓冲区。
	 * 如果缓存文件不存在或已过期，初始化为空数组。
	 */
	protected static function loadCache(): void {
		self::$data = (is_file(self::getDataCacheFileName()) && self::checkCacheTTL())
			? (array) json_decode(file_get_contents(self::getDataCacheFileName()))
			: [];
	}

	/**
	 * 将缓存缓冲区保存到文件。
	 * 如果 ZBX_DATA_CACHE_TTL 为 0，则删除缓存文件（禁用缓存）。
	 */
	protected static function saveCache(): void {
		if (ZBX_DATA_CACHE_TTL == 0) {
			self::deleteCacheFile();
		}
		else {
			file_put_contents(self::getDataCacheFileName(), json_encode(self::$data));
		}
	}

	/**
	 * 删除缓存文件。
	 */
	protected static function deleteCacheFile(): void {
		if (is_file(self::getDataCacheFileName())) {
			unlink(self::getDataCacheFileName());
		}
	}

	/**
	 * 获取缓存文件的绝对路径。
	 *
	 * @return string
	 */
	protected static function getDataCacheFileName(): string {
		return sys_get_temp_dir().'/'.self::DATA_CACHE_FILE_NAME;
	}

	/**
	 * 检查缓存文件是否未过期（基于文件修改时间和 ZBX_DATA_CACHE_TTL）。
	 *
	 * @return bool
	 */
	protected static function checkCacheTTL(): bool {
		return (ZBX_DATA_CACHE_TTL != 0 && filemtime(self::getDataCacheFileName()) + ZBX_DATA_CACHE_TTL > time());
	}
}
