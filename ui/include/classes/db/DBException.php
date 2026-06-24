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
 * 数据库异常类。
 *
 * 继承自 PHP 内置 Exception，用于表示 Zabbix 数据库操作中发生的各类错误。
 * 配合 DB 类中的错误码常量（DBEXECUTE_ERROR、SCHEMA_ERROR 等）使用，
 * 通过 $code 参数区分异常类型，便于上层调用者根据错误码进行差异化处理。
 *
 * 使用示例：
 *   throw new DBException('Table does not exist', DB::SCHEMA_ERROR);
 */
class DBException extends Exception {}
