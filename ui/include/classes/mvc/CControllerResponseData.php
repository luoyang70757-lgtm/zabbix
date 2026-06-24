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
 * 数据响应类 —— 最常见的控制器响应类型。
 *
 * 控制器完成业务逻辑后，将数据封装为此类返回。
 * 上层调度器（通常是 index.php / zabbix.php）会根据此对象：
 *   - 调用 CView 渲染视图模板。
 *   - 将渲染结果嵌入指定的 Layout 布局中。
 *   - 设置页面标题（$title）。
 *
 * 特殊场景：
 *   - disableView() 用于 AJAX 请求场景：只输出布局壳子，不渲染具体视图内容。
 *   - setFileName() 用于文件下载场景（如 CSV 导出），设置下载文件名。
 */
class CControllerResponseData extends CControllerResponse {

	/** @var mixed 视图渲染所需的数据（数组或对象，传递给 CView） */
	private $data;

	/** @var string 页面标题（显示在浏览器标签栏） */
	private string $title = '';

	/** @var string|null 下载文件名（用于 CSV/导出等文件下载场景） */
	private $file_name = null;

	/**
	 * @var bool $view_enabled  true  = 渲染布局 + 视图内容；
	 *                          false = 仅渲染布局外壳（常用于 AJAX 刷新局部页面）。
	 */
	private $view_enabled = true;

	/**
	 * @param mixed $data 视图渲染数据
	 */
	public function __construct($data) {
		$this->data = $data;
	}

	/**
	 * 获取视图渲染数据。
	 *
	 * @return mixed
	 */
	public function getData() {
		return $this->data;
	}

	/**
	 * 设置页面标题。
	 *
	 * @param string $title
	 */
	public function setTitle(string $title) {
		$this->title = $title;
	}

	/**
	 * 获取页面标题。
	 *
	 * @return string
	 */
	public function getTitle(): string {
		return $this->title;
	}

	/**
	 * 设置下载文件名（用于 CSV 导出等场景，浏览器会以此名称保存文件）。
	 *
	 * @param string $file_name
	 */
	public function setFileName($file_name) {
		$this->file_name = $file_name;
	}

	/**
	 * 获取下载文件名。
	 *
	 * @return string|null
	 */
	public function getFileName() {
		return $this->file_name;
	}

	/**
	 * 禁用视图内容渲染。
	 *
	 * 调用后仅输出布局外壳（Layout），不渲染具体视图。
	 * 典型场景：AJAX 弹窗请求只需要 JSON 布局，不需要 HTML 视图主体。
	 *
	 * @return $this
	 */
	public function disableView() {
		$this->view_enabled = false;

		return $this;
	}

	/**
	 * 检查视图渲染是否启用。
	 *
	 * @return bool
	 */
	public function isViewEnabled() {
		return $this->view_enabled;
	}
}
