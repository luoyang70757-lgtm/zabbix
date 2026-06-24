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
 * URL 上下文工厂类。
 *
 * 根据当前页面上下文创建 CUrl 对象，自动添加和移除相关的查询参数。
 * 解决了不同页面之间导航时 URL 参数的传递和清理问题——例如从图表页跳转到主机发现页时，
 * 需要移除 graphid 参数，同时保留 hostid 等通用上下文参数。
 *
 * 核心功能：
 * - 上下文感知 URL 生成：根据当前页面（$page['file']）决定哪些参数保留、哪些移除
 * - 默认参数清理：所有页面默认移除 cancel、form、delete 等临时操作参数
 * - 参数继承：通过 'add' 配置将当前请求中的关键参数传递到目标 URL
 *
 * 路由注册与参数映射通过 $contextConfigs 静态配置数组实现：
 * - 顶层键为页面文件名（对应 $page['file']），'__default' 为所有页面共用的默认配置
 * - 'remove' 数组：从 URL 中移除的参数名列表
 * - 'add' 数组：从 $_REQUEST 中提取并添加到 URL 的参数名列表
 */
class CUrlFactory {

	/**
	 * 页面上下文参数配置表。
	 *
	 * 定义了各个页面在生成 URL 时需要移除或保留的参数。
	 * - 顶层键对应 $page['file'] 中的页面文件名
	 * - '__default' 为所有页面共用的默认配置
	 * - 'remove': 需要从 URL 中移除的参数列表
	 * - 'add': 需要从当前请求中提取并保留的参数列表
	 *
	 * Configuration of context configurations. Top-level key is file name from $page['file'], below goes:
	 * 'remove' - to remove arguments
	 * 'add' - name of $_REQUEST keys to be kept as arguments
	 * 'callable' - callable to apply to argument list
	 *
	 * @var array
	 */
	protected static $contextConfigs = [
		'graphs.php' => [
			'remove' => ['graphid'],
			'add' => ['hostid', 'parent_discoveryid']
		],
		'host_discovery.php' => [
			'remove' => ['itemid'],
			'add' => ['hostid']
		],
		'host_prototypes.php' => [
			'remove' => ['hostid'],
			'add' => ['parent_discoveryid']
		],
		'httpconf.php' => [
			'remove' => ['httptestid']
		],
		'sysmaps.php' => [
			'remove' => ['sysmapid']
		],
		'__default' => [
			'remove' => ['cancel', 'form', 'delete']  // 所有页面默认移除临时操作参数
		]
	];

	/**
	 * 根据当前页面上下文创建 CUrl 对象。
	 *
	 * 流程：
	 * 1. 解析当前页面的上下文配置（合并默认配置和页面特定配置）
	 * 2. 创建 CUrl 对象（如果 $sourceUrl 为 null，则使用当前请求的 $_REQUEST 参数）
	 * 3. 移除配置中指定要删除的参数
	 * 4. 添加配置中指定要保留的参数（从 $_REQUEST 中获取值）
	 *
	 * Creates new CUrl object based on giver URL (or $_REQUEST if null is given),
	 * and adds/removes parameters based on current page context.
	 *
	 * @param string $sourceUrl  源 URL，为 null 时使用当前请求参数
	 *
	 * @return CUrl
	 */
	public static function getContextUrl($sourceUrl = null) {
		$config = self::resolveConfig();

		$url = new CUrl($sourceUrl);

		// 移除当前页面不需要的参数（防止参数污染目标页面）
		if (isset($config['remove'])) {
			foreach ($config['remove'] as $key) {
				$url->removeArgument($key);
			}
		}

		// 添加需要跨页面传递的上下文参数
		if (isset($config['add'])) {
			foreach ($config['add'] as $key) {
				$url->setArgument($key, getRequest($key));
			}
		}

		return $url;
	}

	/**
	 * 解析当前页面的上下文配置。
	 *
	 * 根据全局变量 $page['file'] 获取当前页面文件名，在 $contextConfigs 中查找对应配置。
	 * 如果找到页面特定配置，则与 '__default' 默认配置合并；否则仅使用默认配置。
	 *
	 * Resolves context configuration for current file (based on $page['file'] global variable)
	 *
	 * @return array  合并后的参数配置数组（包含 'remove' 和 'add' 键）
	 */
	protected static function resolveConfig() {
		global $page;

		if (isset($page['file']) && isset(self::$contextConfigs[$page['file']])) {
			// 合并默认配置和页面特定配置，页面配置优先级更高
			return array_merge_recursive(self::$contextConfigs['__default'], self::$contextConfigs[$page['file']]);
		}

		// 未知页面仅使用默认清理规则
		return self::$contextConfigs['__default'];
	}
}
