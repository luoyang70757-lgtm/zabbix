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
 * 数据库后端抽象基类。
 *
 * 为 Zabbix 支持的三种数据库（MySQL、PostgreSQL、Oracle）定义统一接口。
 * 子类（MysqlDbBackend、PostgresqlDbBackend、OracleDbBackend）各自实现具体数据库的连接、
 * 版本检查、编码验证和 SQL 生成逻辑。
 *
 * 数据库连接管理职责：
 * - connect(): 建立与数据库服务器的连接（各子类实现不同）
 * - checkDbVersion(): 验证数据库版本与前端版本匹配
 * - checkConfig(): 验证 config 表的完整性
 * - checkEncoding(): 验证数据库和表的字符集编码
 *
 * TLS/SSL 安全连接支持：
 * - 通过 setConnectionSecurity() 配置 TLS 证书、密钥和 CA 文件路径
 * - 各子类在 connect() 中使用这些配置建立加密连接
 *
 * 查询构建职责：
 * - createInsertQuery(): 生成多行 INSERT 语句（Oracle 子类重写为 BEGIN/END 块语法）
 *
 * Abstract database backend class.
 */
abstract class DbBackend {

	/** @var string 警告消息 */
	protected $warning;

	/**
	 * 错误消息。
	 *
	 * Error message.
	 *
	 * @var string
	 */
	protected $error;

	/**
	 * 是否启用 TLS 加密连接。
	 *
	 * TLS encryption on/off.
	 *
	 * @var bool
	 */
	protected $tls_encryption = false;

	/**
	 * TLS 私钥文件路径。
	 *
	 * Path to TLS key file.
	 *
	 * @var string
	 */
	protected $tls_key_file = '';

	/**
	 * TLS 证书文件路径。
	 *
	 * Path to TLS cert file.
	 *
	 * @var string
	 */
	protected $tls_cert_file = '';

	/**
	 * TLS CA 证书文件路径。
	 *
	 * Path to TLS ca file.
	 *
	 * @var string
	 */
	protected $tls_ca_file = '';

	/**
	 * 是否需要验证主机名（TLS 连接时）。
	 *
	 * True - need host verification..
	 *
	 * @var bool
	 */
	protected $tls_verify_host = true;

	/**
	 * TLS 连接所需的加密套件模式。
	 *
	 * Connection required cipher pattern.
	 *
	 * @var string
	 */
	protected $tls_cipher_list = '';

	/**
	 * 设置数据库连接的 TLS/SSL 安全选项。
	 *
	 * Set TLS specific options for db connection.
	 *
	 * @param string $key_file       TLS 私钥文件路径
	 * @param string $cert_file      TLS 证书文件路径
	 * @param string $ca_file        TLS CA 证书文件路径
	 * @param bool   $verify_host    是否需要主机名验证
	 * @param string $cipher_list    加密套件列表
	 */
	public function setConnectionSecurity($key_file, $cert_file, $ca_file, $verify_host, $cipher_list) {
		$this->tls_encryption = true;
		$this->tls_key_file = $key_file;
		$this->tls_cert_file = $cert_file;
		$this->tls_ca_file = $ca_file;
		$this->tls_verify_host = $verify_host;
		$this->tls_cipher_list = $cipher_list;
	}

	/**
	 * 检查 'dbversion' 表是否存在。
	 *
	 * 各子类需根据各自数据库的系统表/视图实现具体的检查逻辑。
	 *
	 * Check if 'dbversion' table exists.
	 *
	 * @return boolean
	 */
	abstract protected function checkDbVersionTable();

	/**
	 * 创建与数据库服务器的连接。
	 *
	 * 各子类根据数据库类型使用不同的 PHP 扩展（mysqli、pg_connect、oci_connect）实现。
	 *
	 * Create connection to database server.
	 *
	 * @param string $host         主机名
	 * @param string $port         端口号
	 * @param string $user         用户名
	 * @param string $password     密码
	 * @param string $dbname       数据库名称
	 * @param string $schema       数据库 schema
	 *
	 * @return resource|null       成功返回连接资源，失败返回 null
	 */
	abstract public function connect($host, $port, $user, $password, $dbname, $schema);

	/**
	 * 检查已连接数据库的版本是否与前端要求的版本匹配。
	 *
	 * 通过查询 dbversion 表获取当前数据库版本，与常量 ZABBIX_DB_VERSION 比较。
	 * 版本不匹配时设置错误消息并返回 false。
	 *
	 * Check if connected database version matches with frontend version.
	 *
	 * @return bool  版本匹配返回 true，否则 false
	 */
	public function checkDbVersion() {
		if (!$this->checkDbVersionTable()) {
			return false;
		}

		$version = DBfetch(DBselect('SELECT dv.mandatory FROM dbversion dv'));

		if ($version['mandatory'] != ZABBIX_DB_VERSION) {
			$this->setError(_s('The Zabbix database version does not match current requirements. Your database version: %1$s. Required version: %2$s. Please contact your system administrator.',
				$version['mandatory'], ZABBIX_DB_VERSION
			));

			return false;
		}

		return true;
	}

	/**
	 * 检查 config 配置表的完整性。
	 *
	 * 通过查询 config 表是否存在数据来验证数据库配置是否可读。
	 *
	 * Check the integrity of the table "config".
	 *
	 * @return bool
	 */
	public function checkConfig() {
		if (!DBfetch(DBselect('SELECT NULL FROM config c'))) {
			$this->setError(_('Unable to select configuration.'));
			return false;
		}

		return true;
	}

	/**
	 * 生成 INSERT SQL 语句（MySQL/PostgreSQL 通用格式）。
	 *
	 * 生成多行 VALUES 的批量插入语句，例如：
	 *   INSERT INTO items (itemid,name,key_,type)
	 *   VALUES ('10201','agent.hostname','agent.hostname',1),('10202','agent.ping','agent.ping',1);
	 *
	 * 注意：OracleDbBackend 会重写此方法，使用 BEGIN/END 块语法代替。
	 *
	 * Create INSERT SQL query for MySQL, PostgreSQL.
	 * Creation example:
	 *	INSERT INTO items (itemid,name,key_,type)
	 *	VALUES ('10201','agent.hostname','agent.hostname',1),('10202','agent.ping','agent.ping',1);
	 *
	 * @param string $table   表名
	 * @param array  $fields  字段名数组
	 * @param array  $values  值数组（二维数组，每个子数组为一行）
	 *
	 * @return string  完整的 INSERT SQL 语句
	 */
	public function createInsertQuery($table, array $fields, array $values) {
		$sql = 'INSERT INTO '.$table.' ('.implode(',', $fields).') VALUES ';

		foreach ($values as $row) {
			$sql .= '('.implode(',', array_values($row)).'),';
		}

		// 移除末尾多余的逗号
		$sql = substr($sql, 0, -1);

		return $sql;
	}

	/**
	 * 设置错误消息字符串。
	 *
	 * Set error string.
	 *
	 * @param string $error  错误描述
	 */
	public function setError($error) {
		$this->error = $error;
	}

	/**
	 * 获取错误消息，无错误时返回 null。
	 *
	 * Return error or null if no error occurred.
	 *
	 * @return mixed
	 */
	public function getError() {
		return $this->error;
	}

	/**
	 * 检查数据库及表字段的编码设置。
	 *
	 * 各子类需实现数据库特定的编码检查逻辑。
	 *
	 * Check database and table fields encoding.
	 *
	 * @return bool
	 */
	abstract public function checkEncoding();

	/**
	 * 设置警告消息。
	 *
	 * Set warning message.
	 *
	 * @param string $message  警告描述
	 */
	public function setWarning($message) {
		$this->warning = $message;
	}

	/**
	 * 获取警告消息。
	 *
	 * Get warning message.
	 *
	 * @return mixed
	 */
	public function getWarning() {
		return $this->warning;
	}
}
