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
 * Zabbix 自动类加载器
 *
 * 实现自定义的 PSR 风格自动加载机制，用于在 Zabbix 前端中按需加载 PHP 类文件。
 * 支持多命名空间到多目录的映射，并采用类似 PSR-0 的目录结构（子命名空间映射到子目录）。
 *
 * 加载策略：
 * 1. 将完整类名按 '\' 分割，最后一段作为文件名（.php 后缀）
 * 2. 从完整命名空间开始逐级向上查找（先精确匹配命名空间，再逐步移到父级命名空间）
 * 3. 每次回退时，将当前命名空间段转为小写并作为子目录追加到文件名前
 * 4. 在注册的路径列表中查找匹配文件，找到即加载
 *
 * 在请求生命周期中的角色：
 * - 在 ZBase::init() 阶段注册
 * - 为 include/classes/ 下的所有类以及用户模块提供自动加载
 * - 通过 spl_autoload_register 集成到 PHP 原生自动加载链
 */
class CAutoloader {

	/**
	 * 已注册的命名空间映射。
	 * 键为命名空间名称（不含尾部 '\'），值为目录绝对路径数组（含尾部 '/'）。
	 *
	 * @var array
	 */
	protected $namespaces = [];

	/**
	 * 注册一个命名空间及其对应的类文件目录。
	 *
	 * @param string $namespace  命名空间（不含尾部 '\'）
	 * @param array  $paths      该命名空间对应的一组目录绝对路径（不含尾部 '/'）
	 */
	public function addNamespace(string $namespace, array $paths): void {
		foreach ($paths as $path) {
			$path = realpath($path);  // 解析为规范化的绝对路径

			if ($path) {
				$this->namespaces[$namespace][] = $path.'/';
			}
		}
	}

	/**
	 * 将 loadClass 方法注册为 PHP 自动加载处理器。
	 *
	 * @return bool
	 */
	public function register(): bool {
		return spl_autoload_register([$this, 'loadClass']);
	}

	/**
	 * 尝试查找并加载指定类。
	 *
	 * 查找逻辑（PSR-0 风格）：
	 * 例如类名 "Zabbix\Core\CModule"：
	 * - 第1轮：在 "Zabbix\Core" 命名空间目录下找 "CModule.php"
	 * - 第2轮：回退命名空间到 "Zabbix"，文件名变为 "core/CModule.php"（转为小写）
	 * - 第3轮：回退到 ""，文件名变为 "zabbix/core/CModule.php"
	 *
	 * @param string $class_name  完整的类名（含命名空间）
	 *
	 * @return bool
	 */
	protected function loadClass(string $class_name): bool {
		$chunks = explode('\\', $class_name);
		$file_name = array_pop($chunks).'.php';  // 最后一段作为文件名

		do {
			$namespace = implode('\\', $chunks);

			// 在当前命名空间注册的目录下查找文件
			if (array_key_exists($namespace, $this->namespaces)) {
				foreach ($this->namespaces[$namespace] as $dir) {
					if (is_file($dir.$file_name)) {
						require $dir.$file_name;

						return true;
					}
				}
			}

			// 回退到上一级命名空间，并将当前段转为小写作为子目录
			if ($chunks) {
				$file_name = strtolower(array_pop($chunks)).'/'.$file_name;
			}
		} while ($chunks);

		return false;
	}
}
