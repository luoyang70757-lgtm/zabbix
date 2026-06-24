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
 * 标准 AJAX 响应生成类
 *
 * 用于在 Zabbix 前端中生成统一的 AJAX JSON 响应格式。
 * 支持两种响应模式：
 * - 成功模式：返回 {result: true, data: {...}}
 * - 错误模式：返回 {result: false, errors: [{error: "..."}]}
 *
 * 设计特点：一旦调用了 error() 方法，后续的 success() 调用将被忽略，
 * 确保一旦发生错误，响应中一定包含错误信息而非成功数据。
 * 错误可以被累积，最终响应中会包含所有错误。
 */
class CAjaxResponse {

	/** @var bool 响应结果标记，一旦设为 false 则不会被 success() 重置 */
	private $_result = true;
	/** @var array 成功时的响应数据 */
	private $_data = [];
	/** @var array 错误列表，每个元素是 ['error' => '错误文本'] 格式 */
	private $_errors = [];

	public function __construct($data = null) {
		if ($data !== null) {
			$this->success($data);
		}
	}

	/**
	 * 向 AJAX 响应中添加错误。所有错误在响应的 'errors' 部分以数组形式返回。
	 *
	 * @param string $error 错误文本
	 */
	public function error($error) {
		$this->_result = false;
		$this->_errors[] = ['error' => $error];
	}

	/**
	 * 设置成功时返回的数据。
	 * 如果之前已经添加过错误，此方法不会执行任何操作（保护错误状态不被覆盖）。
	 *
	 * @param array $data
	 */
	public function success(array $data) {
		if ($this->_result) {
			$this->_data = $data;
		}
	}

	/**
	 * 输出 AJAX 响应 JSON。
	 * 如果存在错误，'result' 为 false 并返回 errors 数组；否则返回 true 并携带 data。
	 */
	public function send() {
		echo json_encode($this->_result
			? ['result' => true, 'data' => $this->_data]
			: ['result' => false, 'errors' => $this->_errors]
		);
	}
}
