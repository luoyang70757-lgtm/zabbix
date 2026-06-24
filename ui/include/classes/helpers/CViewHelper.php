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
 * CViewHelper - Zabbix 视图辅助类
 *
 * 处理 Zabbix UI 的视图相关操作：
 * - 表格数据行数的 sup 显示（如 </a>&nbsp;<sup>5</sup>）
 * - 布局模式（普通/全屏）的保存和加载
 * - 侧边栏模式（完整/紧凑/隐藏）的保存和加载
 */
class CViewHelper {

	/**
	 * 生成表格中数据数量的上标显示（如 "(num)" 格式）。
	 * 如果数量为 0 返回 null。
	 */
	public static function showNum($num) {
		if ($num == 0) { return null; }
		return [NBSP(), new CSup($num)];
	}

	/**
	 * 保存布局模式到用户配置。
	 */
	public static function saveLayoutMode($layout_mode) { CProfile::update('web.layout.mode', $layout_mode, PROFILE_TYPE_INT); }

	/**
	 * 从用户配置加载布局模式（默认 ZBX_LAYOUT_NORMAL）。
	 */
	public static function loadLayoutMode() { return (int) CProfile::get('web.layout.mode', ZBX_LAYOUT_NORMAL); }

	/**
	 * 保存侧边栏模式到用户配置。
	 */
	public static function saveSidebarMode($sidebar_mode) { CProfile::update('web.sidebar.mode', $sidebar_mode, PROFILE_TYPE_INT); }

	/**
	 * 从用户配置加载侧边栏模式（默认 ZBX_SIDEBAR_VIEW_MODE_FULL）。
	 */
	public static function loadSidebarMode() { return (int) CProfile::get('web.sidebar.mode', ZBX_SIDEBAR_VIEW_MODE_FULL); }
}
