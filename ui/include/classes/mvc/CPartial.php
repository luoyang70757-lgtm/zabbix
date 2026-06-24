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
 * 局部视图（Partial）渲染类。
 *
 * 局部视图是可在多个页面中复用的 HTML 片段，支持两种使用模式：
 *   1. 初始渲染：在 View 中通过 PHP include 直接嵌入页面。
 *   2. 异步更新：通过 AJAX 请求重新渲染同一个 Partial，替换页面中的对应区域。
 *
 * 与 CView 的区别：
 *   - CView 渲染完整的页面视图，通常配合 Layout（布局）使用。
 *   - CPartial 渲染可复用的页面片段，不涉及 Layout。
 *
 * 目录搜索优先级（从高到低）：
 *   1. 通过 registerDirectory() 注册的自定义目录（后注册的优先）。
 *   2. local/app/partials/     —— 本地覆盖（优先级高于默认）。
 *   3. app/partials/           —— 默认模块目录。
 */
class CPartial {

	/**
	 * 局部视图目录列表，按搜索优先级排序。
	 * 静态变量，可通过 registerDirectory() 扩展。
	 *
	 * @var array
	 */
	private static $directories = ['local/app/partials', 'app/partials'];

	/**
	 * 局部视图名称（点号分隔，如 'monitoring.overview' 对应文件 monitoring/overview.php）。
	 *
	 * @var string
	 */
	private $name;

	/**
	 * 传递给局部视图的数据。
	 *
	 * @var array
	 */
	private $data;

	/**
	 * 找到局部视图文件的实际目录。
	 *
	 * @var string
	 */
	private $directory;

	/**
	 * 根据名称和数据创建局部视图实例。
	 *
	 * 名称格式校验：仅允许小写字母、正斜杠（子目录）和点号，防止路径遍历攻击。
	 *
	 * @param string $name  局部视图名称（如 'monitoring.overview'）。
	 * @param array  $data  传递到局部视图内部的可用数据。
	 *
	 * @throws InvalidArgumentException 名称格式不合法。
	 * @throws RuntimeException          文件未找到或不可读。
	 */
	public function __construct($name, array $data = []) {
		// 严格控制名称格式，防止路径遍历。
		if (!preg_match('/^[a-z]+(\/[a-z]+)*(\.[a-z]+)*$/', $name)) {
			throw new InvalidArgumentException(sprintf('Invalid partial name: "%s".', $name));
		}

		$file_path = null;

		// 按优先级顺序搜索局部视图文件。
		foreach (self::$directories as $directory) {
			$file_path = $directory.'/'.$name.'.php';
			if (is_file($file_path)) {
				$this->directory = $directory;
				break;
			}
		}

		if ($this->directory === null) {
			throw new RuntimeException(sprintf('Partial not found: "%s".', $name));
		}

		if (!is_readable($file_path)) {
			throw new RuntimeException(sprintf('Partial not readable: "%s".', $file_path));
		}

		$this->name = $name;
		$this->data = $data;
	}

	/**
	 * 渲染局部视图并以字符串返回输出。
	 *
	 * 使用输出缓冲（ob_start）捕获 include 产生的 HTML 输出。
	 * 局部视图文件内可直接使用 $data 变量访问传入的数据。
	 *
	 * @throws RuntimeException 渲染失败时抛出。
	 *
	 * @return string 渲染后的 HTML/JSON/脚本等文本内容。
	 */
	public function getOutput() {
		$data = $this->data;

		$file_path = $this->directory.'/'.$this->name.'.php';

		ob_start();

		if ((include $file_path) === false) {
			ob_end_clean();

			throw new RuntimeException(sprintf('Cannot render partial: "%s".', $file_path));
		}

		return ob_get_clean();
	}

	/**
	 * 读取经 PHP 预处理后的 JavaScript 文件内容。
	 *
	 * JS 文件位于局部视图同目录下的 "js/" 子目录中。
	 * 在 include 时 $data 变量在文件作用域内可用，因此可以在 JS 中内嵌 PHP 变量。
	 *
	 * @param string     $file_name JS 文件名。
	 * @param array|null $data      可选的自定义数据（默认使用构造时传入的数据）。
	 *
	 * @throws RuntimeException 文件未找到、不可读或 include 失败。
	 *
	 * @return string JS 文件预处理后的内容。
	 */
	public function readJsFile(string $file_name, ?array $data = null): string {
		$data = ($data === null) ? $this->data : $data;

		$file_path = $this->directory.'/js/'.$file_name;

		ob_start();

		if ((include $file_path) === false) {
			ob_end_clean();

			throw new RuntimeException(sprintf('Cannot read file: "%s".', $file_path));
		}

		return ob_get_clean();
	}

	/**
	 * 内联输出（echo）经 PHP 预处理后的 JavaScript 文件。
	 *
	 * 与 readJsFile() 功能相同，但直接输出而非返回字符串。
	 * 适用于在 PHP 模板中通过 <?php $partial->includeJsFile(...) ?> 语法引入 JS。
	 *
	 * @param string     $file_name JS 文件名。
	 * @param array|null $data      可选的自定义数据。
	 *
	 * @throws RuntimeException 文件未找到、不可读或 include 失败。
	 */
	public function includeJsFile(string $file_name, ?array $data = null): void {
		echo $this->readJsFile($file_name, $data);
	}

	/**
	 * 注册自定义的局部视图目录。
	 *
	 * 后注册的目录具有更高的搜索优先级（插入到数组头部）。
	 * 这允许模块（Modules）将自己的 partials 注入到搜索路径中。
	 *
	 * @param string $directory 目录路径（相对于 Zabbix UI 根目录）。
	 */
	public static function registerDirectory($directory) {
		if (!in_array($directory, self::$directories)) {
			array_unshift(self::$directories, $directory);
		}
	}

	/**
	 * 获取局部视图名称。
	 *
	 * @return string
	 */
	public function getName(): string {
		return $this->name;
	}
}
