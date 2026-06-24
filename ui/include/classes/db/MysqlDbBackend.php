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
 * MySQL 数据库后端实现类。
 *
 * 继承自 DbBackend，提供 MySQL/MariaDB 特定的数据库连接管理、版本检查、
 * 编码验证和连接初始化功能。
 *
 * 连接管理：
 * - 使用 PHP mysqli 扩展建立连接
 * - 支持 TLS/SSL 加密连接（通过 mysqli_ssl_set）
 * - 连接后自动设置 autocommit 模式
 *
 * 编码验证：
 * - 检查数据库默认字符集是否为 ZBX_DB_MYSQL_ALLOWED_CHARSETS 允许的值
 * - 检查所有 Zabbix 表的字符集和排序规则是否合规
 *
 * 初始化：
 * - 关闭 innodb_snapshot_isolation（如果存在该变量）
 * - 设置连接字符集为 utf8mb4（回退到 utf8/utf8mb3）
 *
 * Database backend class for MySQL.
 */
class MysqlDbBackend extends DbBackend {

	/**
	 * 检查 'dbversion' 表是否存在。
	 *
	 * 通过尝试查询 dbversion 表来判断，如果查询抛出异常说明表不存在。
	 *
	 * Check if 'dbversion' table exists.
	 *
	 * @return bool  表存在返回 true
	 */
	protected function checkDbVersionTable() {
		global $DB;

		try {
			mysqli_query($DB['DB'], 'SELECT NULL FROM dbversion LIMIT 1');
		}
		catch (mysqli_sql_exception $e) {
			$this->setError(_s('Unable to determine current Zabbix database version: %1$s.',
				_s('the table "%1$s" was not found', 'dbversion')
			));

			return false;
		}

		return true;
	}

	/**
	 * 检查数据库及表字段的编码设置。
	 *
	 * 同时检查数据库级别的字符集和表级别的字符集/排序规则。
	 *
	 * Check database and table fields encoding.
	 *
	 * @return bool  编码合规返回 true
	 */
	public function checkEncoding() {
		global $DB;

		return $this->checkDatabaseEncoding($DB) && $this->checkTablesEncoding($DB);
	}

	/**
	 * 检查数据库 schema 的编码设置。
	 *
	 * 从 information_schema.schemata 中查询当前数据库的默认字符集，
	 * 验证是否在 ZBX_DB_MYSQL_ALLOWED_CHARSETS 白名单中。
	 * 编码不匹配时设置警告消息。
	 *
	 * Check database schema encoding. On error will set warning message.
	 *
	 * @param array $DB  数据库配置数组（同全局 $DB）
	 *
	 * @return bool  编码合规返回 true
	 */
	protected function checkDatabaseEncoding(array $DB) {
		$row = DBfetch(DBselect('SELECT default_character_set_name db_charset FROM information_schema.schemata'.
			' WHERE schema_name='.zbx_dbstr($DB['DATABASE'])
		));

		if ($row && !in_array(strtoupper($row['db_charset']), ZBX_DB_MYSQL_ALLOWED_CHARSETS)) {
			$this->setWarning(_s('Incorrect default charset for Zabbix database: %1$s.',
				_s('"%1$s" instead "%2$s"', $row['db_charset'], implode(', ', ZBX_DB_MYSQL_ALLOWED_CHARSETS))
			));
			return false;
		}

		return true;
	}

	/**
	 * 检查所有表的编码设置。
	 *
	 * 在 information_schema.columns 中查找 Zabbix 表里 text/varchar/longtext 类型字段，
	 * 检查其字符集和排序规则是否在允许列表中。
	 * 注意：对 table_name 使用别名以确保字段名小写。
	 *
	 * Check tables schema encoding. On error will set warning message.
	 *
	 * @param array $DB  数据库配置数组（同全局 $DB）
	 *
	 * @return bool  所有表编码合规返回 true
	 */
	protected function checkTablesEncoding(array $DB) {
		// 对 table_name 使用别名以确保返回字段名为小写
		// Aliasing table_name to ensure field name is lowercase.
		$tables = DBfetchColumn(DBSelect('SELECT table_name AS table_name FROM information_schema.columns'.
			' WHERE table_schema='.zbx_dbstr($DB['DATABASE']).
				' AND '.dbConditionString('table_name', array_keys(DB::getSchema())).
				' AND '.dbConditionString('data_type', ['text', 'varchar', 'longtext']).
				' AND ('.
					// 检查字段的字符集和排序规则是否在允许范围内
					dbConditionString('UPPER(character_set_name)', ZBX_DB_MYSQL_ALLOWED_CHARSETS, true).
					' OR '.dbConditionString('collation_name', ZBX_DB_MYSQL_ALLOWED_COLLATIONS, true).
				')'
		), 'table_name');

		if ($tables) {
			$tables = array_unique($tables);
			$this->setWarning(_n('Unsupported charset or collation for table: %1$s.',
				'Unsupported charset or collation for tables: %1$s.',
				implode(', ', $tables), implode(', ', $tables), count($tables)
			));
			return false;
		}

		return true;
	}

	/**
	 * 检查当前连接是否为加密连接。
	 *
	 * 通过 SHOW STATUS LIKE 'ssl_cipher' 查询当前连接的 SSL 加密套件。
	 *
	 * Check is current connection contain requested cipher list.
	 *
	 * @return bool  连接已加密返回 true
	 */
	public function isConnectionSecure() {
		$row = DBfetch(DBselect("SHOW STATUS LIKE 'ssl_cipher'"));

		if (!$row || !$row['Value']) {
			$this->setError('Error connecting to database. Empty cipher.');
			return false;
		}

		return true;
	}

	/**
	 * 创建与 MySQL 数据库服务器的连接。
	 *
	 * 连接流程：
	 * 1. 启用 mysqli 异常报告模式
	 * 2. 初始化 mysqli 资源
	 * 3. 如果启用了 TLS，配置 SSL 证书和密钥
	 * 4. 执行真实连接
	 * 5. 设置 autocommit 模式
	 *
	 * Create connection to database server.
	 *
	 * @param string $host         主机名
	 * @param string $port         端口号
	 * @param string $user         用户名
	 * @param string $password     密码
	 * @param string $dbname       数据库名称
	 * @param string $schema       DB schema（MySQL 不使用）
	 *
	 * @return mysqli|null         成功返回 mysqli 连接对象，失败返回 null
	 */
	public function connect($host, $port, $user, $password, $dbname, $schema): ?mysqli {
		// 启用异常模式以便捕获连接错误
		mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

		$resource = mysqli_init();

		if ($resource === false) {
			return null;
		}

		// 配置 TLS/SSL 加密连接
		if ($this->tls_encryption) {
			$cipher_suit = $this->tls_cipher_list !== '' ? $this->tls_cipher_list : null;
			$resource->ssl_set($this->tls_key_file, $this->tls_cert_file, $this->tls_ca_file, null, $cipher_suit);

			$tls_mode = MYSQLI_CLIENT_SSL;
		}
		else {
			$tls_mode = 0;
		}

		try {
			@$resource->real_connect($host, $user, $password, $dbname, $port, null, $tls_mode);
		}
		catch (mysqli_sql_exception $e) {
			$this->setError($e->getMessage());

			return null;
		}

		// 确保自动提交模式开启
		if ($resource->autocommit(true) === false) {
			$this->setError('Error setting auto commit.');

			return null;
		}

		return $resource;
	}

	/**
	 * 设置连接字符集。
	 *
	 * @param string $charset  字符集名称（如 utf8mb4）
	 * @return bool            设置成功返回 true
	 */
	private function setCharset($charset) {
		global $DB;

		try {
			mysqli_set_charset($DB['DB'], $charset);
		}
		catch (mysqli_sql_exception $e) {
			return false;
		}

		return true;
	}

	/**
	 * 初始化 MySQL 数据库连接。
	 *
	 * 执行连接后的初始化设置：
	 * 1. 关闭 innodb_snapshot_isolation（防止快照隔离导致的读写不一致）
	 * 2. 按优先级尝试设置字符集：utf8mb4 -> utf8 -> utf8mb3
	 *
	 * Initialize connection.
	 *
	 * @return bool
	 */
	public function init() {
		// 关闭 InnoDB 快照隔离以确保读写一致性
		$db_innodb_snapshot_isolation = DBfetch(DBselect("SHOW VARIABLES LIKE 'innodb_snapshot_isolation'"));
		if ($db_innodb_snapshot_isolation && $db_innodb_snapshot_isolation['Value'] !== 'OFF') {
			DBexecute("SET innodb_snapshot_isolation='OFF'");
		}

		// 设置连接字符集，按优先级降级尝试
		if (!$this->setCharset('utf8mb4') && !$this->setCharset('utf8') && !$this->setCharset('utf8mb3')) {
			$this->setError(_('Cannot set charset.'));
		}
	}
}
