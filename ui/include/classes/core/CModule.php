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


namespace Zabbix\Core;

use API,
	CController as CAction;

/**
 * Zabbix 用户模块基类
 *
 * 所有用户开发的模块（包括组件模块和仪表盘小组件）都继承此类或其子类 CWidget。
 * 如果用户模块没有提供自定义的 Module.php，系统会使用此基类实例化。
 *
 * 模块生命周期：
 * 1. addModule() - 加载模块的 manifest.json 清单文件
 * 2. initModules() - 实例化模块类并调用 init()
 * 3. onBeforeAction() - 在执行每个控制器动作之前触发
 * 4. onTerminate() - 在请求结束时触发
 *
 * 模块类型：
 * - TYPE_MODULE ('module')：标准的 Zabbix 模块，可以添加自定义页面和功能
 * - TYPE_WIDGET ('widget')：仪表盘小组件，继承自 CWidget
 *
 * 核心数据源 - manifest.json：
 * - id, name, namespace, version：基础标识信息
 * - actions：定义模块提供的控制器动作
 * - assets：前端 CSS/JS 资源文件
 * - config：模块配置项（可持久化到数据库）
 *
 * @see CWidget 小组件基类
 */
class CModule {

	public const TYPE_MODULE = 'module';
	public const TYPE_WIDGET = 'widget';

	/** @var array 从 manifest.json 解析的模块清单数据 */
	protected array $manifest;
	/** @var string 模块在数据库中的 moduleid */
	protected string $moduleid;
	/** @var string 模块相对于前端根目录的路径 */
	protected string $relative_path;

	public function __construct(array $manifest, string $moduleid, string $relative_path) {
		$this->manifest = $manifest;
		$this->moduleid = $moduleid;
		$this->relative_path = $relative_path;
	}

	/**
	 * 模块初始化回调。子类可以覆盖此方法执行自定义初始化逻辑。
	 */
	public function init(): void {
	}

	public function getManifest(): array {
		return $this->manifest;
	}

	public function getId(): string {
		return $this->manifest['id'];
	}

	public function getName(): string {
		return $this->manifest['name'];
	}

	public function getNamespace(): string {
		return $this->manifest['namespace'];
	}

	public function getVersion(): string {
		return $this->manifest['version'];
	}

	public function getType(): string {
		return $this->manifest['type'];
	}

	public function getAuthor(): string {
		return $this->manifest['author'];
	}

	public function getUrl(): string {
		return $this->manifest['url'];
	}

	public function getDescription(): string {
		return $this->manifest['description'];
	}

	public function getActions(): array {
		return $this->manifest['actions'];
	}

	public function getAssets(): array {
		return $this->manifest['assets'];
	}

	public function getConfig(): array {
		return $this->manifest['config'];
	}

	/**
	 * 设置模块配置并持久化到数据库。
	 * 同时更新内存中的 manifest 数据和数据库记录。
	 *
	 * @param array $config  配置键值对
	 * @return self  支持链式调用
	 */
	public function setConfig(array $config): self {
		$this->manifest['config'] = $config;

		// 通过 API 将配置持久化到数据库
		API::Module()->update([[
			'moduleid' => $this->moduleid,
			'config' => $config
		]]);

		return $this;
	}

	/**
	 * 获取单个模块配置选项的值。
	 *
	 * @param string $name     配置项名称
	 * @param mixed  $default  默认值（不存在时返回）
	 */
	public function getOption(string $name, mixed $default = null): mixed {
		return array_key_exists($name, $this->manifest['config']) ? $this->manifest['config'][$name] : $default;
	}

	/** @return string 模块在数据库中的唯一标识 */
	public function getModuleId(): string {
		return $this->moduleid;
	}

	/** @return string 模块相对路径 */
	public function getRelativePath(): string {
		return $this->relative_path;
	}

	/** @return array 模块翻译字符串（子类覆盖以提供多语言支持） */
	public function getTranslationStrings(): array {
		return [];
	}

	/**
	 * 动作执行前的事件处理器。
	 * 在控制器执行前触发，子类可覆盖以添加前置逻辑（如权限检查、资源初始化）。
	 *
	 * @param CAction $action  当前请求对应的控制器实例
	 */
	public function onBeforeAction(CAction $action): void {
	}

	/**
	 * 应用程序终止时的事件处理器。
	 * 在请求处理完成后触发（通过 register_shutdown_function 注册）。
	 * 子类可覆盖以执行清理、日志记录等操作。
	 *
	 * @param CAction $action  当前请求对应的控制器实例
	 */
	public function onTerminate(CAction $action): void {
	}
}
