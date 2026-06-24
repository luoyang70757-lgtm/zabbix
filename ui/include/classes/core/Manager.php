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
 * 数据库对象管理器工厂（单例模式）
 *
 * 继承自 CRegistryFactory，专门用于管理 Zabbix 各类数据库对象管理器（如历史数据管理器、
 * Web 监控管理器等）的创建和访问。使用单例模式确保全局只有一个管理器工厂实例。
 *
 * 当前注册的管理器：
 * - 'history'  -> CHistoryManager：历史/趋势数据管理（读写 history/trends 表）
 * - 'httptest' -> CHttpTestManager：Web 监控场景管理
 *
 * 便捷静态方法：
 * - Manager::History() - 获取历史数据管理器（含主键检测逻辑）
 * - Manager::HttpTest() - 获取 HTTP 测试管理器
 *
 * 历史管理器特殊处理：
 * History() 方法会检查数据库版本信息中的 history_pk 标志，
 * 如果主键已启用（history_pk == 1），则调用 setPrimaryKeysEnabled() 启用主键功能。
 * 这是为了兼容不同版本的数据库结构（老版本可能没有自增主键）。
 *
 * 扩展方式：在 getInstance() 的构造函数参数中添加新的对象名称和类名映射即可。
 */
class Manager extends CRegistryFactory {

	/**
	 * 管理器工厂的单例实例。
	 *
	 * @var Manager
	 */
	protected static $instance;

	/**
	 * 返回管理器工厂的单例实例。
	 * 首次调用时初始化所有注册的管理器定义。
	 *
	 * @return Manager
	 */
	public static function getInstance() {
		if (!self::$instance) {
			$class = __CLASS__;
			self::$instance = new $class([
				'history' => 'CHistoryManager',
				'httptest' => 'CHttpTestManager'
			]);
		}

		return self::$instance;
	}

	/**
	 * 获取历史数据管理器实例（含主键检测）。
	 *
	 * 检查数据库版本是否支持 history 表主键，并根据检测结果配置管理器。
	 *
	 * @return CHistoryManager
	 */
	public static function History() {
		static $instance;

		if ($instance === null) {
			$instance = self::getInstance()->getObject('history');

			// 检测数据库版本中的 history_pk 标志
			foreach (CSettingsHelper::getDbVersionStatus() as $dbversion) {
				if (array_key_exists('history_pk', $dbversion)) {
					if ($dbversion['history_pk'] == 1) {
						$instance->setPrimaryKeysEnabled();
					}

					break;
				}
			}
		}

		return $instance;
	}

	/**
	 * 获取 HTTP 测试管理器实例。
	 *
	 * @return CHttpTestManager
	 */
	public static function HttpTest() {
		return self::getInstance()->getObject('httptest');
	}
}
