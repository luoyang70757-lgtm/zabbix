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
 * 视图（View）渲染类。
 *
 * 在 Zabbix 的 MVC 框架中，CView 负责将控制器传递的数据渲染为最终的 HTML/JSON/CSV 等输出。
 * 典型调用链：
 *   CRouter::setAction()  → 根据路由表确定 view 名称
 *   CController::run()    → 返回 CControllerResponseData
 *   index.php /调度器/    → 根据 response 创建 CView 实例并调用 getOutput()
 *
 * 目录搜索优先级（从高到低）：
 *   1. 通过 registerDirectory() 注册的自定义目录。
 *   2. local/app/views/     —— 本地覆盖（优先级最高）。
 *   3. app/views/           —— 默认模块视图。
 *   4. include/views/       —— 核心系统视图（fallback）。
 *
 * 布局模式（Layout Modes）：
 *   - ZBX_LAYOUT_NORMAL：标准页面布局。
 *   - ZBX_LAYOUT_KIOSKMODE：信息亭模式，隐藏导航和菜单。
 *   通过 enableLayoutModes() 启用后，布局会从 CViewHelper 读取用户偏好。
 */
class CView {

	/**
	 * 视图目录列表，按搜索优先级排序。
	 * 模块可通过 registerDirectory() 注入自定义目录。
	 */
	private static array $directories = ['local/app/views', 'app/views', 'include/views'];

	/**
	 * 是否启用布局模式切换（Normal / Kiosk）。
	 */
	private bool $layout_modes_enabled = false;

	/**
	 * 显式设置的布局模式（覆盖用户偏好）。
	 */
	private ?int $layout_mode = null;

	/**
	 * 找到视图文件的所在目录。
	 */
	private ?string $directory = null;

	/**
	 * 静态资源路径前缀（用于 <script src="..."> 等引用）。
	 */
	private string $assets_path = 'assets';

	/**
	 * 视图名称（点号分隔，如 'configuration.host.list'）。
	 */
	private string $name;

	/**
	 * 待通过 <script src="..."> 引入的 JavaScript 文件列表。
	 */
	private array $js_files = [];

	/**
	 * 待通过 <link rel="stylesheet"> 引入的 CSS 文件列表。
	 */
	private array $css_files = [];

	/**
	 * 传递给视图的数据数组（在视图文件内通过 $data 变量访问）。
	 */
	private array $data;

	/**
	 * 根据名称和数据创建视图实例。
	 *
	 * 名称格式严格控制：仅允许小写字母、正斜杠和点号，防止路径遍历攻击。
	 *
	 * @param string $name  视图名称（如 'configuration.host.list'）。
	 * @param array  $data  传递给视图的数据。
	 *
	 * @throws InvalidArgumentException 名称格式不合法。
	 * @throws RuntimeException          视图文件未找到或不可读。
	 */
	public function __construct(string $name, array $data = []) {
		if (!preg_match('/^[a-z]+(\/[a-z]+)*(\.[a-z]+)*$/', $name)) {
			throw new InvalidArgumentException(sprintf('Invalid view name: "%s".', $name));
		}

		$file_path = null;

		// 按优先级搜索视图文件。
		foreach (self::$directories as $directory) {
			$file_path = $directory.'/'.$name.'.php';

			if (is_file($file_path)) {
				$this->directory = $directory;
				break;
			}
		}

		if ($this->directory === null) {
			throw new RuntimeException(sprintf('View not found: "%s".', $name));
		}

		if (!is_readable($file_path)) {
			throw new RuntimeException(sprintf('View not readable: "%s".', $file_path));
		}

		$this->name = $name;
		$this->data = $data;
	}

	/**
	 * 获取视图文件所在目录路径。
	 *
	 * @return string
	 */
	public function getDirectory(): string {
		return $this->directory;
	}

	/**
	 * 设置静态资源路径前缀。
	 *
	 * @param string $asset_path
	 *
	 * @return $this
	 */
	public function setAssetsPath(string $asset_path): self {
		$this->assets_path = $asset_path;

		return $this;
	}

	/**
	 * 获取静态资源路径前缀。
	 *
	 * @return string
	 */
	public function getAssetsPath(): string {
		RETURN $this->assets_path;
	}

	/**
	 * 渲染视图并以字符串返回输出。
	 *
	 * 使用输出缓冲（ob_start）捕获 include 产生的输出。
	 * 视图文件内可直接使用 $data 变量访问控制器传递的数据。
	 *
	 * @throws RuntimeException 渲染失败时抛出。
	 *
	 * @return string 渲染后的 HTML/JSON/CSV 等文本内容。
	 */
	public function getOutput(): string {
		$data = $this->data;

		$file_path = $this->directory.'/'.$this->name.'.php';

		ob_start();

		if ((include $file_path) === false) {
			ob_end_clean();

			throw new RuntimeException(sprintf('Cannot render view: "%s".', $file_path));
		}

		return ob_get_clean();
	}

	/**
	 * 读取经 PHP 预处理后的 JavaScript 文件内容。
	 *
	 * JS 文件位于视图同目录的 "js/"（或指定相对目录）子目录中。
	 * 在 include 时 $data 变量在文件作用域内可用，支持在 JS 中嵌入 PHP 变量。
	 *
	 * @param string     $file_name    JS 文件名。
	 * @param array|null $data         可选的自定义数据（默认使用视图数据）。
	 * @param string     $relative_dir 相对于视图目录的 JS 子目录（默认 '/js'）。
	 *
	 * @return string JS 文件预处理后的内容。
	 */
	public function readJsFile(string $file_name, ?array $data = null, $relative_dir = '/js'): string {
		$data = $data ?? $this->data;

		$file_path = $this->directory.$relative_dir.'/'.$file_name;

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
	 * 与 readJsFile() 功能相同，但直接 echo 输出而非返回字符串。
	 *
	 * @param string     $file_name JS 文件名。
	 * @param array|null $data      可选的自定义数据。
	 *
	 * @throws RuntimeException 文件未找到、不可读或 include 失败。
	 *
	 * @return $this
	 */
	public function includeJsFile(string $file_name, ?array $data = null): self {
		echo $this->readJsFile($file_name, $data);

		return $this;
	}

	/**
	 * 添加一个原生 JavaScript 文件到视图中（通过 <script src="..."> 引入）。
	 *
	 * @param string $js JS 文件路径。
	 *
	 * @return $this
	 */
	public function addJsFile(string $js): self {
		$this->js_files[] = $js;

		return $this;
	}

	/**
	 * 获取已添加到视图的 JS 文件列表。
	 *
	 * @return array
	 */
	public function getJsFiles(): array {
		return $this->js_files;
	}

	/**
	 * 添加一个 CSS 文件到视图中（通过 <link rel="stylesheet"> 引入）。
	 *
	 * @param string $css CSS 文件路径。
	 *
	 * @return $this
	 */
	public function addCssFile($css): self {
		$this->css_files[] = $css;

		return $this;
	}

	/**
	 * 获取已添加到视图的 CSS 文件列表。
	 *
	 * @return array
	 */
	public function getCssFiles(): array {
		return $this->css_files;
	}

	/**
	 * 启用布局模式支持。
	 *
	 * 启用后，布局渲染器会根据用户偏好或显式设置的模式
	 * 选择 ZBX_LAYOUT_NORMAL 或 ZBX_LAYOUT_KIOSKMODE 布局。
	 *
	 * @return $this
	 */
	public function enableLayoutModes(): self {
		$this->layout_modes_enabled = true;

		return $this;
	}

	/**
	 * 显式设置布局模式（覆盖用户保存的偏好设置）。
	 *
	 * @param int $layout_mode  ZBX_LAYOUT_NORMAL | ZBX_LAYOUT_KIOSKMODE
	 *
	 * @return $this
	 */
	public function setLayoutMode(int $layout_mode): self {
		$this->layout_mode = $layout_mode;

		return $this;
	}

	/**
	 * 获取当前生效的布局模式。
	 *
	 * 优先级：显式设置 > 用户偏好 > 默认 ZBX_LAYOUT_NORMAL。
	 *
	 * @return int  ZBX_LAYOUT_NORMAL | ZBX_LAYOUT_KIOSKMODE
	 */
	public function getLayoutMode(): int {
		if ($this->layout_modes_enabled) {
			return $this->layout_mode ?? CViewHelper::loadLayoutMode();
		}

		return ZBX_LAYOUT_NORMAL;
	}

	/**
	 * 注册自定义的视图目录。
	 *
	 * 后注册的目录具有更高的搜索优先级（数组头部插入）。
	 * 模块（Modules）通过此方法将自己的 views 注入搜索路径。
	 *
	 * @param string $directory 目录路径（相对于 Zabbix UI 根目录）。
	 */
	public static function registerDirectory(string $directory): void {
		if (!in_array($directory, self::$directories, true)) {
			array_unshift(self::$directories, $directory);
		}
	}
}
