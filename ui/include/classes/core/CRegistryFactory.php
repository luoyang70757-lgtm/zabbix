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
 * 对象注册工厂（轻量级依赖注入容器）
 *
 * 提供一个延迟实例化的对象注册和获取机制。每个注册的对象可以是一个类名或一个闭包，
 * 只有在首次通过 getObject() 获取时才被实例化（懒加载模式）。
 *
 * 与 CComponentRegistry 的区别：
 * - CComponentRegistry：存储已创建的对象实例（外部负责实例化）
 * - CRegistryFactory：存储对象定义，在获取时自动实例化（延迟加载）
 *
 * 对象定义方式：
 * 1. 类名字符串：getObject() 时直接 new 实例化
 * 2. 闭包：getObject() 时调用闭包，闭包返回实例
 *
 * 实例缓存：
 * - 已创建的对象实例存储在 $instances 中
 * - 同一对象多次调用 getObject() 返回同一实例（单例模式）
 *
 * 使用场景：
 * - Manager 类继承此工厂，管理 DB 对象管理器（CHistoryManager、CHttpTestManager）的创建
 */
class CRegistryFactory {

	/**
	 * 已定义的对象。每个对象可以是类名字符串，或者返回实例的闭包。
	 *
	 * @var array
	 */
	protected $objects = [];

	/**
	 * 已创建的对象实例缓存（单例）。
	 *
	 * @var array
	 */
	protected $instances = [];

	/**
	 * @param array $objects  对象定义数组
	 */
	public function __construct(array $objects = []) {
		$this->objects = $objects;
	}

	/**
	 * 创建并返回指定对象的实例（懒加载，单例缓存）。
	 *
	 * @param string $object  对象名称
	 *
	 * @return object
	 */
	public function getObject($object) {
		if (!isset($this->instances[$object])) {
			$definition = $this->objects[$object];
			// 闭包调用返回实例，类名字符串直接 new
			$this->instances[$object] = ($definition instanceof Closure) ? $definition() : new $definition();
		}

		return $this->instances[$object];
	}

	/**
	 * 检查指定对象是否已在工厂中定义。
	 *
	 * @param string $object  对象名称
	 *
	 * @return bool
	 */
	public function hasObject($object) {
		return isset($this->objects[$object]);
	}

}
