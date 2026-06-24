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
 * 导入读取器抽象基类
 *
 * 所有导入格式读取器的基类。子类实现 read() 方法，
 * 将导入文件的字符串内容解析为 PHP 数组。支持 XML、JSON、YAML 格式。
 */
abstract class CImportReader {

	/**
	 * Convert string with data in format supported by reader to php array.
	 *
	 * @abstract
	 *
	 * @param $string
	 *
	 * @return array
	 */
	abstract public function read($string);
}
