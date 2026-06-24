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
 * CUploadFile - Zabbix 文件上传辅助类
 *
 * 封装 PHP 文件上传功能，提供对 $_FILES 数组中单个上传文件的面向对象操作。
 * 在构造函数中接受 $_FILES 中单个文件条目，并验证 file_uploads 是否启用。
 *
 * 主要功能：
 * - 读取上传文件内容（getContent）
 * - 获取文件扩展名（getExtension）
 * - 检查文件是否上传成功（isValid）
 * - 验证图片文件大小（validateImageSize，限制 ZBX_MAX_IMAGE_SIZE）
 * - 获取文件上传错误信息（getErrorMessage）
 * - 获取 PHP 配置中的最大上传文件大小（getMaxUploadSize）
 */
class CUploadFile {

	/** @var string 上传文件的原始文件名 */
	protected $name;
	/** @var string 上传文件的 MIME 类型 */
	protected $type;
	/** @var string 上传文件的临时路径 */
	protected $tmp_name;
	/** @var int 上传错误码（对应 PHP UPLOAD_ERR_* 常量） */
	protected $error;
	/** @var int 上传文件大小（字节） */
	protected $size;

	/**
	 * 获取 php.ini 中 upload_max_filesize 的值（字节）。
	 * 如果未配置则返回 PHP 默认值 2M。
	 *
	 * @return int
	 */
	static public function getMaxUploadSize() {
		$maxSize = trim(ini_get('upload_max_filesize'));

		if ($maxSize === '') {
			$maxSize = '2M'; // PHP 默认值
		}

		return str2mem($maxSize);
	}

	/**
	 * 构造函数：接受 $_FILES 全局变量中的单个文件条目。
	 * 如果 php.ini 中 file_uploads 被禁用，则抛出异常。
	 *
	 * @throws Exception 当 file_uploads 被禁用时
	 *
	 * @param $file $_FILES['field_name'] 数组
	 */
	public function __construct($file) {
		if (!ini_get('file_uploads')) {
			throw new Exception(_('Unable to upload file because "file_uploads" is disabled.'));
		}

		$this->name = $file['name'];
		$this->type = $file['type'];
		$this->tmp_name = $file['tmp_name'];
		$this->error = $file['error'];
		$this->size = $file['size'];
	}

	/**
	 * 获取上传文件的内容（读取临时文件）。
	 *
	 * @throws Exception 当文件上传有错误时
	 * @return string
	 */
	public function getContent() {
		if (!$this->isValid()) {
			throw new Exception($this->getErrorMessage());
		}

		return file_get_contents($this->tmp_name);
	}

	/**
	 * 获取上传文件的扩展名。
	 *
	 * @throws Exception 当文件上传有错误时
	 * @return string
	 */
	public function getExtension() {
		if (!$this->isValid()) {
			throw new Exception($this->getErrorMessage());
		}

		return pathinfo($this->name, PATHINFO_EXTENSION);
	}

	/**
	 * 获取上传文件的大小（字节）。
	 *
	 * @return int
	 */
	public function getSize() {
		return $this->size;
	}

	/**
	 * 获取文件上传错误码。
	 *
	 * @return int
	 */
	public function getError() {
		return $this->error;
	}

	/**
	 * 检查文件是否上传成功（无错误）。
	 *
	 * @return bool
	 */
	public function isValid() {
		return ($this->error == UPLOAD_ERR_OK);
	}

	/**
	 * 验证图片文件大小是否超过 ZBX_MAX_IMAGE_SIZE 限制。
	 * 同时检查 PHP 层面的 UPLOAD_ERR_INI_SIZE 错误（超过 php.ini 限制）。
	 *
	 * @throws Exception 当图片大小超过限制时
	 */
	public function validateImageSize() {
		if ($this->error === UPLOAD_ERR_INI_SIZE || $this->size > ZBX_MAX_IMAGE_SIZE) {
			throw new Exception(_s('Image size must be less than %1$s.', convertUnits([
				'value' => ZBX_MAX_IMAGE_SIZE,
				'units' => 'B'
			])));
		}
	}

	/**
	 * 检查文件是否被上传过（可能有错误，但不是"没有文件上传"状态）。
	 * 与 isValid() 的区别：isValid() 要求无错误，wasUploaded() 只要不是 UPLOAD_ERR_NO_FILE 即可。
	 *
	 * @return bool
	 */
	public function wasUploaded() {
		return ($this->error != UPLOAD_ERR_NO_FILE);
	}

	/**
	 * 根据错误码获取对应的错误消息。
	 * 支持的错误类型：
	 * - UPLOAD_ERR_OK：无错误
	 * - UPLOAD_ERR_INI_SIZE：文件超过 php.ini 限制
	 * - UPLOAD_ERR_NO_FILE：没有文件被上传
	 * - 其他：未知错误
	 *
	 * @return string
	 */
	protected function getErrorMessage() {
		switch ($this->error) {
			case UPLOAD_ERR_OK:
				return '';

			case UPLOAD_ERR_INI_SIZE:
				return _s('File is too big, max upload size is %1$s bytes.', self::getMaxUploadSize());

			case UPLOAD_ERR_NO_FILE:
				return _('No file was uploaded.');

			default:
				return _('Incorrect file upload.');
		}
	}
}
