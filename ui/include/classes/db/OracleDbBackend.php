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
 * Oracle 数据库后端实现类。
 *
 * 继承自 DbBackend，提供 Oracle 特定的数据库连接管理、版本检查、
 * 编码验证、SQL 生成和会话初始化功能。
 *
 * 与 MySQL/PostgreSQL 的关键差异：
 * - INSERT 语句：Oracle 不支持多行 VALUES，使用 BEGIN/END PL/SQL 块包装多条 INSERT
 * - 连接方式：使用 PHP oci8 扩展的 oci_connect() 函数
 * - 编码：检查 NLS_DATABASE_PARAMETERS 中的 NLS_CHARACTERSET 和 NLS_NCHAR_CHARACTERSET
 * - 安全连接：Oracle 不支持 TLS 加密连接（isConnectionSecure() 直接返回 false）
 * - 数字格式：会话级设置 NLS_NUMERIC_CHARACTERS 确保小数点使用 '.' 而非 ','
 * - 大对象处理：NCLOB/BLOB 字段使用 TO_NCLOB()/EMPTY_BLOB() Oracle 特有函数
 *
 * Database backend class for Oracle.
 */
class OracleDbBackend extends DbBackend {

	/**
	 * 检查 'dbversion' 表是否存在。
	 *
	 * 通过查询 Oracle 系统视图 all_tables 检查 DBVERSION 表（Oracle 中表名默认大写）。
	 *
	 * Check if 'dbversion' table exists.
	 *
	 * @return boolean  表存在返回 true
	 */
	protected function checkDbVersionTable() {
		$table_exists = DBfetch(DBselect("SELECT table_name FROM all_tables WHERE table_name='DBVERSION'"));

		if (!$table_exists) {
			$this->setError(_s('Unable to determine current Zabbix database version: %1$s.',
				_s('the table "%1$s" was not found', 'dbversion')
			));

			return false;
		}

		return true;
	}

	/**
	 * 检查当前连接是否为加密连接。
	 *
	 * Oracle 不支持 Zabbix 的 TLS 加密连接方式，始终返回 false。
	 *
	 * Check is current connection contain requested cipher list.
	 *
	 * @return bool  始终返回 false
	 */
	public function isConnectionSecure() {
		$this->setError('Secure connection for Oracle is not supported.');
		return false;
	}

	/**
	 * 创建与 Oracle 数据库服务器的连接。
	 *
	 * 连接字符串构建规则：
	 * - 有 host: //host[:port][/dbname]
	 * - 无 host 有 dbname: dbname（使用 tnsnames.ora 或 ezconnect）
	 * - 编码固定为 UTF8
	 *
	 * Create connection to database server.
	 *
	 * @param string $host         主机名
	 * @param string $port         端口号
	 * @param string $user         用户名
	 * @param string $password     密码
	 * @param string $dbname       数据库名称（SID 或服务名）
	 * @param string $schema       DB schema（Oracle 不使用此参数）
	 *
	 * @return resource|null       成功返回 oci8 连接资源，失败返回 null
	 */
	public function connect($host, $port, $user, $password, $dbname, $schema) {
		$connect = '';

		// 构建 Oracle 连接字符串
		if ($host) {
			// TCP 连接格式：//host:port/dbname
			$connect = '//'.$host.(($port) ? ':'.$port : '').(($dbname) ? '/'.$dbname : '');
		}
		elseif ($dbname) {
			// 使用 tnsnames.ora 中定义的名称或 ezconnect
			$connect = $dbname;
		}

		$resource = @oci_connect($user, $password, $connect, 'UTF8');

		if (!$resource) {
			$ociError = oci_error();
			$this->setError('Error connecting to database: '.$ociError['message']);
			return null;
		}

		return $resource;
	}

	/**
	 * 初始化 Oracle 数据库连接。
	 *
	 * 设置会话级 NLS 参数，确保小数点使用 '.' 格式（而非某些地区的 ',' 格式），
	 * 避免数字解析错误。
	 *
	 * Initialize connection.
	 *
	 * @return bool
	 */
	public function init() {
		// 设置数字小数点格式为 '.'，空格作千分位（不显示千分位）
		DBexecute('ALTER SESSION SET NLS_NUMERIC_CHARACTERS='.zbx_dbstr('. '));
	}

	/**
	 * 生成 Oracle 特有的 INSERT SQL 语句。
	 *
	 * Oracle 不支持标准的多行 VALUES 语法，因此使用 PL/SQL 匿名块包装多条 INSERT：
	 *   BEGIN
	 *     INSERT INTO table (...) VALUES (...);
	 *     INSERT INTO table (...) VALUES (...);
	 *   END;
	 *
	 * Create INSERT SQL query.
	 * Creation example:
	 *	BEGIN
	 *	INSERT INTO usrgrp (usrgrpid, name, gui_access, users_status, debug_mode)
	 *		VALUES ('20', 'admins', '1', '0', '1');
	 *	INSERT INTO usrgrp (usrgrpid, name, gui_access, users_status, debug_mode)
	 *		VALUES ('21', 'users', '0', '0', '0');
	 *  END;
	 *
	 * @param string $table   表名
	 * @param array  $fields  字段名数组
	 * @param array  $values  值数组
	 * @return string         PL/SQL BEGIN/END 块 SQL 语句
	 */
	public function createInsertQuery($table, array $fields, array $values) {
		$sql = 'BEGIN';
		$fields = '('.implode(',', $fields).')';
		foreach ($values as $row) {
			$sql .= ' INSERT INTO '.$table.' '.$fields.' VALUES ('.implode(',', array_values($row)).');';
		}
		$sql .= ' END;';

		return $sql;
	}

	/**
	 * 检查数据库编码设置。
	 *
	 * 通过查询 Oracle 的 NLS_DATABASE_PARAMETERS 视图验证字符集设置。
	 *
	 * Check database and table fields encoding.
	 *
	 * @return bool  编码合规返回 true
	 */
	public function checkEncoding() {
		return $this->checkDatabaseEncoding();
	}

	/**
	 * 检查数据库 schema 级别的字符集编码。
	 *
	 * 验证 NLS_CHARACTERSET 和 NLS_NCHAR_CHARACTERSET 参数是否为
	 * AL32UTF8 或 UTF8（对应 ORACLE_UTF8_CHARSET 和 ORACLE_CESU8_CHARSET）。
	 *
	 * Check database schema encoding. On error will set warning message.
	 *
	 * @return bool  编码合规返回 true
	 */
	protected function checkDatabaseEncoding() {
		$row = DBfetch(DBselect('SELECT value,parameter FROM NLS_DATABASE_PARAMETERS'.
			' WHERE '.dbConditionString('parameter', ['NLS_CHARACTERSET', 'NLS_NCHAR_CHARACTERSET']).
				' AND '.dbConditionString('value', [ORACLE_UTF8_CHARSET, ORACLE_CESU8_CHARSET], true)
		));

		if ($row) {
			$this->setWarning(_s('Incorrect parameter "%1$s" value: %2$s.', $row['parameter'],
				_s('"%1$s" instead "%2$s"', $row['value'], ORACLE_UTF8_CHARSET.', '.ORACLE_CESU8_CHARSET)
			));
		}

		return !$row;
	}
}
