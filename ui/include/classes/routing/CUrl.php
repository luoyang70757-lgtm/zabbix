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
 * URL 解析与生成类。
 *
 * 负责将 URL 字符串解析为结构化组件（路径、查询参数、锚点），并提供查询参数的增删改查操作，
 * 最终将各组件重新拼接为完整的相对 URL 字符串。
 *
 * 核心功能：
 * - URL 解析：将 URL 拆分为 path（路径）、query（查询字符串）和 reference（锚点/fragment）
 * - 参数管理：添加、删除、检查查询参数
 * - URL 生成：根据当前各组件状态重新构建完整的相对 URL
 *
 * 注意：该类不支持解析包含多维数组的查询字符串。
 */
class CUrl {

	/** @var string URL 中的路径部分（不含查询字符串和锚点） */
	private $url;

	/** @var string|null URL 中的锚点（fragment/#reference）部分 */
	protected $reference;

	/** @var string|null 格式化后的查询字符串（如 key1=val1&key2=val2） */
	protected $query;

	/** @var array 查询参数的键值对数组 */
	protected $arguments = [];

	/**
	 * 构造函数：解析给定的 URL 字符串。
	 *
	 * 如果未提供 URL，则从当前请求的 $_GET 参数和 SCRIPT_NAME 中构建 URL。
	 * 解析顺序：先提取 #reference 锚点，再提取 ?query 查询字符串，剩余部分作为 path。
	 *
	 * WARNING: the class doesn't support parsing query strings with multi-dimensional arrays.
	 *
	 * @param string|null $url  要解析的 URL 字符串，为 null 时使用当前请求上下文
	 */
	public function __construct($url = null) {
		if (empty($url)) {
			// 从当前 HTTP 请求中获取参数和脚本名称
			$this->formatGetArguments();

			$this->url = basename($_SERVER['SCRIPT_NAME']);
		}
		else {
			$this->url = $url;

			// 解析 #reference 锚点部分
			$pos = strpos($url, '#');
			if ($pos !== false) {
				$this->reference = substr($url, $pos + 1);
				$this->url = substr($url, 0, $pos);
			}

			// 解析 ?query 查询字符串部分
			$pos = strpos($url, '?');
			if ($pos !== false) {
				$this->query = substr($url, $pos + 1);
				$this->url = substr($url, 0, $pos);
			}

			// 将查询字符串解析为键值对数组
			$this->formatArguments();
		}
	}

	/**
	 * 将 $this->arguments 数组重新构建为查询字符串并保存到 $this->query。
	 *
	 * Creates a HTTP query string from the arguments set in self::$arguments and saves it in self::$query.
	 */
	public function formatQuery() {
		$this->query = http_build_query($this->arguments);
	}

	/**
	 * 从 $_GET 全局变量中获取当前请求的所有查询参数。
	 *
	 * @return $this 支持链式调用
	 */
	public function formatGetArguments() {
		$this->arguments = $_GET;

		$this->formatQuery();

		return $this;
	}

	/**
	 * 将原始查询字符串解析为键值对并存入 $this->arguments。
	 *
	 * 手动解析查询字符串（不使用 parse_str），逐项处理 & 分隔的键值对。
	 * 支持无值参数（如 ?flag 将被解析为 flag => ''）。
	 *
	 * @param string|null $query  要解析的查询字符串，为 null 时使用 $this->query
	 */
	public function formatArguments($query = null) {
		if ($query === null) {
			$query = $this->query;
		}
		if ($query !== null) {
			// 按 & 分隔查询字符串中的各参数
			$args = explode('&', $query);
			foreach ($args as $id => $arg) {
				if (empty($arg)) {
					continue;
				}

				if (strpos($arg, '=') !== false) {
					// 标准键值对参数：name=value
					list($name, $value) = explode('=', $arg);
					$this->arguments[urldecode($name)] = urldecode($value);
				}
				else {
					// 仅有键名无值的参数
					$this->arguments[$arg] = '';
				}
			}
		}
		$this->formatQuery();
	}

	/**
	 * 返回完整的相对 URL 字符串。
	 *
	 * 将 path、查询字符串、锚点按顺序拼接：
	 * path?query#reference
	 *
	 * Return relative url.
	 *
	 * @return string
	 */
	public function getUrl() {
		$this->formatQuery();

		$url = $this->url;
		$url .= $this->query ? '?'.$this->query : '';
		$url .= $this->reference ? '#'.urlencode($this->reference) : '';

		return $url;
	}

	/**
	 * 从 URL 参数中移除指定键。
	 *
	 * @param string $key  要移除的参数名
	 * @return $this       支持链式调用
	 */
	public function removeArgument($key) {
		unset($this->arguments[$key]);

		return $this;
	}

	/**
	 * 设置或添加 URL 查询参数。
	 *
	 * @param string $key    参数名
	 * @param string $value  参数值，默认为空字符串
	 * @return $this         支持链式调用
	 */
	public function setArgument($key, $value = '') {
		$this->arguments[$key] = $value;

		return $this;
	}

	/**
	 * 检查指定参数是否存在于当前 URL 中。
	 *
	 * Returns true if the specified argument is present in $this->arguments.
	 *
	 * @param $key string  The name of the argument.
	 *
	 * @return bool
	 */
	public function hasArgument($key) {
		return array_key_exists($key, $this->arguments) ;
	}

	/**
	 * 返回 URL 的字符串表示，等同于 getUrl()。
	 *
	 * @return string
	 */
	public function toString() {
		return $this->getUrl();
	}
}
