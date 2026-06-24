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

/**
 * 旧版 Action 适配器类。
 *
 * Zabbix 的前端经历了从旧式 PHP 脚本直接访问（如 chart.php, history.php 等）
 * 到现代 MVC 架构的迁移。CLegacyAction 充当两者的桥梁：
 *
 *   1. 在 CRouter 的路由表中，所有旧式 .php 入口（如 'chart.php'、'history.php'）
 *      被映射到 CLegacyAction。
 *   2. CLegacyAction 重写了 checkPermissions()，将旧式脚本名映射到对应的
 *      现代权限角色规则（CRoleHelper），实现权限统一管理。
 *   3. 重写了 doAction() 为空操作 —— 因为旧版脚本实际由 include 机制执行，
 *      控制器只是权限网关，不执行业务逻辑。
 *   4. 禁用了 CSRF 校验 —— 旧版脚本有自己的 CSRF 处理方式。
 *
 * 这样既保持了旧版脚本的兼容性，又让它们经过同一个 MVC 调度入口和权限检查流程。
 */
class CLegacyAction extends CAction {

	/**
	 * 初始化：禁用 CSRF 校验。
	 *
	 * 旧版脚本使用自行管理的 CSRF 验证方式，不适用统一的 CSRF 校验。
	 */
	protected function init(): void {
		$this->disableCsrfValidation();
	}

	/**
	 * 空操作 —— 旧版脚本的实际执行在 init/checkPermissions 之后
	 * 由上级调度器 include 旧版 PHP 文件完成。
	 */
	public function doAction(): void {
	}

	/**
	 * 输入校验 —— 始终返回 true。
	 *
	 * 唯一的特殊处理：host_prototypes.php 支持 formdata_json 参数，
	 * 将 JSON 数据解码并入 $_REQUEST，与 CController::getFormInput() 逻辑一致。
	 *
	 * @return bool
	 */
	public function checkInput(): bool {
		if ($this->getAction() === 'host_prototypes.php' && array_key_exists('formdata_json', $_REQUEST)) {
			$_REQUEST = json_decode($_REQUEST['formdata_json'], true);
		}

		return true;
	}

	/**
	 * 权限校验 —— 将旧版脚本名映射到现代权限系统。
	 *
	 * 逻辑分层：
	 *   - 最内层：上下文敏感映射 —— 当 URL 的 context 参数为 'host' 或 'template' 时，
	 *     将 graphs.php / host_discovery.php / httpconf.php / host_prototypes.php
	 *     的权限检查重定向到 host.list 或 template.list，确保左侧菜单正确隐藏。
	 *   - 中间层：基于用户类型的硬拒绝列表 —— 不同用户类型有不同级别的脚本访问黑名单。
	 *   - 最外层：基于角色规则（CRoleHelper）的细粒度检查 —— 将旧脚本名映射到
	 *     对应的角色权限常量，调用 checkAccess() 验证。
	 *
	 * @return bool
	 */
	public function checkPermissions(): bool {
		$user_type = $this->getUserType();
		$denied = [];
		$action = $this->getAction();

		/*
		 * 上下文敏感的重写：当用户在主机或模板的子页面（如监控项、触发器）中时，
		 * 将旧版 action 重写为对应的列表 action。这样可以确保在用户无权访问主机/模板时
		 * 正确隐藏左侧菜单并显示错误提示。
		 */
		if (in_array(getRequest('context', ''), ['host', 'template'])
				&& in_array($action, ['graphs.php', 'host_discovery.php', 'httpconf.php', 'host_prototypes.php'])) {
			$action = (getRequest('context') === 'host') ? 'host.list' : 'template.list';
		}

		// 基于用户类型的硬拒绝（未登录或超级受限用户）。
		if ($user_type < USER_TYPE_ZABBIX_USER) {
			$denied = ['chart.php', 'chart2.php', 'chart3.php', 'chart4.php', 'chart6.php', 'chart7.php', 'history.php',
				'hostinventories.php', 'hostinventoriesoverview.php', 'httpdetails.php', 'image.php', 'imgstore.php',
				'jsrpc.php', 'map.php', 'tr_events.php', 'sysmap.php', 'sysmaps.php', 'report2.php'
			];
		}

		// Zabbix User 级别的额外限制：无权访问配置管理相关页面。
		if ($user_type < USER_TYPE_ZABBIX_ADMIN) {
			$denied = array_merge($denied, ['graphs.php', 'host_discovery.php', 'host_prototypes.php', 'host.list',
				'httpconf.php', 'report4.php', 'template.list'
			]);
		}

		if (in_array($action, $denied)) {
			return false;
		}

		// 基于角色规则（Role）的细粒度权限检查。
		$rule_actions = [];

		// 普通用户（Zabbix User）及以上可见的监控/报表页面。
		if (in_array($user_type, [USER_TYPE_ZABBIX_USER, USER_TYPE_ZABBIX_ADMIN, USER_TYPE_SUPER_ADMIN])) {
			$rule_actions = [
				CRoleHelper::UI_MONITORING_HOSTS => ['httpdetails.php'],
				CRoleHelper::UI_MONITORING_LATEST_DATA => ['history.php'],
				CRoleHelper::UI_MONITORING_MAPS => ['image.php', 'map.php', 'sysmap.php', 'sysmaps.php'],
				CRoleHelper::UI_MONITORING_PROBLEMS => ['tr_events.php'],
				CRoleHelper::UI_INVENTORY_HOSTS => ['hostinventories.php'],
				CRoleHelper::UI_INVENTORY_OVERVIEW => ['hostinventoriesoverview.php'],
				CRoleHelper::UI_REPORTS_AVAILABILITY_REPORT => ['report2.php']
			];
		}

		// 管理员及以上可见的配置/管理页面。
		if ($user_type == USER_TYPE_ZABBIX_ADMIN || $user_type == USER_TYPE_SUPER_ADMIN) {
			$rule_actions += [
				CRoleHelper::UI_CONFIGURATION_HOSTS => ['host.list'],
				CRoleHelper::UI_CONFIGURATION_TEMPLATES => ['template.list'],
				CRoleHelper::UI_REPORTS_NOTIFICATIONS => ['report4.php']
			];
		}

		// 在角色规则映射中查找当前 action，找到则调用 checkAccess。
		foreach ($rule_actions as $rule_name => $actions) {
			if (in_array($action, $actions)) {
				return $this->checkAccess($rule_name);
			}
		}

		// 不在任何限制规则中的 action 默认允许访问。
		return true;
	}
}
