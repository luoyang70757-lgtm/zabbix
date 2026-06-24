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


use CController as CAction;

use Zabbix\Core\{
	CModule,
	CWidget
};

/**
 * Zabbix 模块管理器
 *
 * final 类，负责用户模块（插件）的完整生命周期管理：
 * 清单加载、冲突检测、实例化、初始化、动作路由、事件分发。
 *
 * 模块系统架构：
 * - 模块位于 /modules/ 目录下，每个模块是一个独立子目录
 * - 每个模块必须包含 manifest.json 清单文件
 * - 可选提供 Module.php 或 Widget.php 自定义类
 *
 * 加载流程：
 * 1. addModule() - 从数据库获取启用的模块，加载 manifest.json
 * 2. checkConflicts() - 检测模块间的 ID/命名空间/动作冲突
 * 3. initModules() - 实例化模块类，调用 init()
 * 4. initModuleManager() - 注册模块命名空间到自动加载器
 *
 * 冲突检测机制：
 * - ID 冲突：两个模块不能使用相同的 ID
 * - 命名空间冲突：两个模块不能声明相同的命名空间
 * - 动作冲突：两个模块不能注册相同的动作名称
 * - 冲突的模块会被排除，不参与后续加载
 *
 * 安全设计：
 * - 只加载数据库中状态为启用的模块
 * - 检查用户角色权限（CWebUser::checkAccess）
 * - 检查 manifest 版本兼容性
 * - 检查命名空间格式合法性
 */
final class CModuleManager {

	/** 支持的最低清单版本 */
	private const MIN_MANIFEST_VERSION = 2;

	/** 支持的最高清单版本 */
	private const MAX_MANIFEST_VERSION = 2;

	/** 模块根目录路径 */
	private string $root_path;

	/** 当前请求的动作名称 */
	private string $action_name;

	/** 已添加模块的清单数据，键为相对路径 */
	private array $manifests = [];

	/** 已添加模块的数据库 moduleid，键为相对路径 */
	private array $moduleids = [];

	/** 已实例化并初始化的模块列表，键为模块 ID */
	private array $modules = [];

	/** 模块初始化过程中产生的错误信息列表 */
	private array $errors = [];

	/**
	 * @param string $root_path  Root path of modules.
	 */
	public function __construct(string $root_path) {
		$this->root_path = $root_path;
	}

	/**
	 * 添加模块并准备其清单数据。
	 *
	 * @param string      $relative_path  模块相对路径
	 * @param string|null $moduleid       数据库中的模块 ID
	 * @param string|null $id             存储的模块 ID，用于校验清单中的 ID 是否匹配
	 * @param array|null  $config         覆盖配置（用于替代清单文件中的默认配置）
	 *
	 * @return array|null  成功返回清单数据，失败（清单无效或 ID 不匹配）返回 null
	 */
	public function addModule(string $relative_path, ?string $moduleid = null, ?string $id = null,
			?array $config = null): ?array {

		$manifest = $this->loadManifest($relative_path);

		// 清单文件无效，忽略此模块
		if ($manifest === null) {
			return null;
		}

		// ID 不匹配（模块可能已被替换），忽略
		if ($id !== null && $manifest['id'] !== $id) {
			return null;
		}

		// 使用提供的覆盖配置
		if (is_array($config)) {
			$manifest['config'] = $config;
		}

		$this->manifests[$relative_path] = $manifest;
		$this->moduleids[$relative_path] = $moduleid;

		return $manifest;
	}

	/**
	 * 初始化所有非冲突模块。
	 *
	 * 流程：
	 * 1. 执行冲突检测
	 * 2. 排除冲突的模块
	 * 3. 逐个实例化模块类（优先使用模块自定义类，否则使用基类）
	 * 4. 调用模块的 init() 方法
	 * 5. 收集初始化过程中的所有错误
	 */
	public function initModules(): void {
		[
			'conflicts' => $this->errors,
			'conflicting_manifests' => $conflicting_manifests
		] = $this->checkConflicts();

		// 排除冲突的模块，只初始化无冲突的模块
		$non_conflicting_manifests = array_diff_key($this->manifests, array_flip($conflicting_manifests));

		foreach ($non_conflicting_manifests as $relative_path => $manifest) {
			// 根据类型确定基类和用户类名
			$base_classname = $manifest['type'] === CModule::TYPE_WIDGET ? CWidget::class : CModule::class;
			$classname = $manifest['type'] === CModule::TYPE_WIDGET ? 'Widget' : 'Module';

			$module_class = $base_classname;

			try {
				// 如果模块提供了自定义类文件，使用自定义类
				if (is_file($this->root_path.'/'.$relative_path.'/'.$classname.'.php')) {
					$module_class = implode('\\', [$manifest['namespace'], $classname]);

					if (!class_exists($module_class)) {
						$this->errors[] = _s('Wrong %1$s.php class name for module located at %2$s.', $classname,
							$relative_path
						);

						return;
					}
				}

				/** @var CModule $instance */
				$instance = new $module_class($manifest, $this->moduleids[$relative_path], $relative_path);

				// 验证实例是预期基类的子类
				if ($instance instanceof $base_classname) {
					$instance->init();

					$this->modules[$instance->getId()] = $instance;
				}
				else {
					$this->errors[] = _s('%1$s.php class must extend %2$s for module located at %3$s.',
						$classname, $base_classname, $relative_path
					);
				}
			}
			catch (Throwable $e) {
				$this->errors[] = _s('%1$s - thrown by module located at %2$s.', $e->getMessage(), $relative_path);
			}
		}
	}

	/**
	 * Get initialized modules.
	 */
	public function getModules(): array {
		return $this->modules;
	}

	public function setActionName(string $action_name): self {
		$this->action_name = $action_name;

		return $this;
	}

	/**
	 * Get loaded module instance associated with action.
	 *
	 * @return CModule|null
	 */
	public function getActionModule(): ?CModule {
		/** @var CModule $module */
		foreach ($this->modules as $module) {
			if (array_key_exists($this->action_name, $module->getActions())) {
				return $module;
			}
		}

		return null;
	}

	/**
	 * Get initialized widget modules.
	 */
	public function getWidgets(): array {
		$widgets = [];

		/** @var CWidget $widget */
		foreach ($this->modules as $widget) {
			if (!($widget instanceof CWidget)) {
				continue;
			}
			$widgets[$widget->getId()] = $widget;
		}

		return $widgets;
	}

	public function getWidgetsDefaults(): array {
		$widget_defaults = [];

		/** @var CWidget $widget */
		foreach (APP::ModuleManager()->getWidgets() as $widget) {
			$widget_defaults[$widget->getId()] = $widget->getDefaults();
		}

		return $widget_defaults;
	}

	public function getModule($module_id): ?CModule {
		if (!array_key_exists($module_id, $this->modules)) {
			return null;
		}

		return $this->modules[$module_id];
	}

	public function getManifests(): array {
		return $this->manifests;
	}

	/**
	 * Get namespaces of all added modules.
	 */
	public function getNamespaces(): array {
		$namespaces = [];

		foreach ($this->manifests as $relative_path => $manifest) {
			$namespaces[$manifest['namespace']] = [$this->root_path.'/'.$relative_path];
		}

		return $namespaces;
	}

	/**
	 * Get actions of all initialized modules.
	 */
	public function getActions(): array {
		$actions = [];

		/** @var CModule $module */
		foreach ($this->modules as $module) {
			foreach ($module->getActions() as $name => $data) {
				$actions[$name] = [
					'class' => implode('\\', [$module->getNamespace(), 'Actions',
						str_replace('/', '\\', $data['class'])
					]),
					'layout' => array_key_exists('layout', $data) ? $data['layout'] : 'layout.htmlpage',
					'view' => array_key_exists('view', $data) ? $data['view'] : null
				];
			}
		}

		return $actions;
	}

	public function getAssets(): array {
		$assets = [];

		/** @var CModule $module */
		foreach ($this->modules as $module) {
			if ($module->getType() === CModule::TYPE_WIDGET && !CRouter::isDashboardAction($this->action_name)) {
				continue;
			}

			$assets[$module->getId()] = $module->getAssets();
		}

		return $assets;
	}

	/**
	 * Get errors encountered while module initialization.
	 */
	public function getErrors(): array {
		return $this->errors;
	}

	/**
	 * Check added modules for conflicts.
	 *
	 * @return array  Lists of conflicts and conflicting modules.
	 */
	public function checkConflicts(): array {
		$ids = [];
		$namespaces = [];
		$actions = [];

		foreach ($this->manifests as $relative_path => $manifest) {
			$ids[$manifest['id']][] = $relative_path;
			$namespaces[$manifest['namespace']][] = $relative_path;
			foreach (array_keys($manifest['actions']) as $action_name) {
				$actions[$action_name][] = $relative_path;
			}
		}

		foreach (['ids', 'namespaces', 'actions'] as $var) {
			$$var = array_filter($$var, static function($list) {
				return count($list) > 1;
			});
		}

		$conflicts = [];
		$conflicting_manifests = [];

		foreach ($ids as $id => $relative_paths) {
			$conflicts[] = _s('Identical ID (%1$s) is used by modules located at %2$s.', $id,
				implode(', ', $relative_paths)
			);
			$conflicting_manifests = array_merge($conflicting_manifests, $relative_paths);
		}

		foreach ($namespaces as $namespace => $relative_paths) {
			$conflicts[] = _s('Identical namespace (%1$s) is used by modules located at %2$s.', $namespace,
				implode(', ', $relative_paths)
			);
			$conflicting_manifests = array_merge($conflicting_manifests, $relative_paths);
		}

		$relative_paths = array_unique(array_reduce($actions, static function($carry, $item) {
			return array_merge($carry, $item);
		}, []));

		if ($relative_paths) {
			$conflicts[] = _s('Identical actions are used by modules located at %1$s.', implode(', ', $relative_paths));
			$conflicting_manifests = array_merge($conflicting_manifests, $relative_paths);
		}

		$this->errors = $conflicts;

		return [
			'conflicts' => $conflicts,
			'conflicting_manifests' => array_unique($conflicting_manifests)
		];
	}

	/**
	 * 向所有已加载的模块发布事件。
	 * 负责处理当前请求的模块最后接收事件（确保其作为主要模块可以覆盖其他模块的行为）。
	 *
	 * @param CAction $action  当前请求对应的控制器实例
	 * @param string  $event   事件名称（方法名，如 'onBeforeAction'、'onTerminate'）
	 */
	public function publishEvent(CAction $action, string $event): void {
		$action_module = $this->getActionModule();

		// 非责任模块先接收事件
		foreach ($this->modules as $module) {
			if ($module != $action_module) {
				$module->$event($action);
			}
		}

		// 责任模块最后接收事件（给予覆盖优先级）
		if ($action_module) {
			$action_module->$event($action);
		}
	}

	/**
	 * 加载并解析模块清单文件 (manifest.json)。
	 *
	 * 验证项目：
	 * - 路径格式（必须有 2 级：厂商/模块名）
	 * - 文件存在且可读
	 * - JSON 格式有效
	 * - 必需字段齐全（manifest_version, id, name, namespace, version）
	 * - manifest_version 在支持范围内
	 * - id 和 name 不能为空
	 * - namespace 只能包含字母、数字、下划线
	 * - type 必须为 'module' 或 'widget'
	 *
	 * 命名空间规则：最终的命名空间由路径第一段（首字母大写）+ 清单中的 namespace 组成。
	 * 例如路径 "vendor/mymodule"，namespace="Module"，最终为 "Vendor\Module"。
	 *
	 * @param string $relative_path  模块相对路径（格式：vendor/module_name）
	 *
	 * @return array|null  成功返回清单数据，失败返回 null
	 */
	private function loadManifest(string $relative_path): ?array {
		$relative_path_parts = explode('/', $relative_path, 2);

		// 路径必须有两级（厂商/模块名）
		if (count($relative_path_parts) != 2) {
			return null;
		}

		$manifest_file_name = $this->root_path.'/'.$relative_path.'/manifest.json';

		if (!is_file($manifest_file_name) || !is_readable($manifest_file_name)) {
			return null;
		}

		$manifest = file_get_contents($manifest_file_name);

		if ($manifest === false) {
			return null;
		}

		$manifest = json_decode($manifest, true);

		if (!is_array($manifest)) {
			return null;
		}

		// 验证必需字段是否存在
		if (array_diff_key(array_flip(['manifest_version', 'id', 'name', 'namespace', 'version']), $manifest)) {
			return null;
		}

		// 验证清单版本号兼容性
		if (!is_numeric($manifest['manifest_version']) || $manifest['manifest_version'] < self::MIN_MANIFEST_VERSION
				|| $manifest['manifest_version'] > self::MAX_MANIFEST_VERSION) {
			return null;
		}

		if (trim($manifest['id']) === '' || trim($manifest['name']) === '') {
			return null;
		}

		// 验证命名空间格式（仅允许字母、数字、下划线）
		if (!preg_match('/^[0-9a-z_]+$/i', $manifest['namespace'])) {
			return null;
		}

		// 构造完整的命名空间：首字母大写的路径前缀 + 清单命名空间
		$manifest['namespace'] = ucfirst($relative_path_parts[0]).'\\'.$manifest['namespace'];

		// 验证模块类型
		if (array_key_exists('type', $manifest)
				&& !in_array($manifest['type'], [CModule::TYPE_MODULE, CModule::TYPE_WIDGET], true)) {
			return null;
		}

		// 填充默认值，确保所有可选字段存在
		$manifest += [
			'type' => CModule::TYPE_MODULE,
			'author' => '',
			'url' => '',
			'description' => '',
			'actions' => [],
			'assets' => [],
			'config' => []
		];

		$manifest['assets'] += [
			'css' => [],
			'js' => []
		];

		// 小组件类型需要额外的 widget 配置默认值
		if ($manifest['type'] === CModule::TYPE_WIDGET) {
			if (!array_key_exists('widget', $manifest)) {
				$manifest['widget'] = [];
			}

			$manifest['widget'] += [
				'name' => '',
				'form_class' => CWidget::DEFAULT_FORM_CLASS,
				'js_class' => CWidget::DEFAULT_JS_CLASS,
				'in' => [],
				'out' => [],
				'size' => CWidget::DEFAULT_SIZE,
				'refresh_rate' => CWidget::DEFAULT_REFRESH_RATE
			];
		}

		return $manifest;
	}
}
