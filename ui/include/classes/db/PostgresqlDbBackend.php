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
 * PostgreSQL 数据库后端实现类。
 *
 * 继承自 DbBackend，提供 PostgreSQL 特定的数据库连接管理、版本检查、
 * 编码验证、TLS 安全连接和 TimescaleDB 压缩检测功能。
 *
 * 连接管理：
 * - 使用 PHP pgsql 扩展的 pg_connect() 建立连接
 * - 支持 TLS/SSL 加密连接（通过 sslmode、sslcert、sslkey 等连接参数）
 * - 连接字符串由参数拼接而成，使用 pg_connect_escape() 转义
 *
 * 初始化：
 * - 设置 search_path 为指定 schema（默认为 public）
 * - PostgreSQL 9+ 版本设置 bytea_output=escape（保持二进制数据兼容）
 *
 * TimescaleDB 支持：
 * - isCompressed() 静态方法检测时序数据表的压缩状态
 * - 兼容 TimescaleDB 2.18.0 前后的两种不同的压缩统计函数
 *
 * Database backend class for PostgreSQL.
 */
class PostgresqlDbBackend extends DbBackend {

	/**
	 * 数据库名称。
	 *
	 * Database name.
	 *
	 * @var string
	 */
	protected $dbname = '';

	/**
	 * 数据库 schema（命名空间）。
	 *
	 * DB schema.
	 *
	 * @var string
	 */
	protected $schema = '';

	/**
	 * 连接用户名。
	 *
	 * User name.
	 *
	 * @var string
	 */
	protected $user = '';

	/**
	 * 检查 'dbversion' 表是否存在。
	 *
	 * 通过查询 PostgreSQL 系统视图 information_schema.tables 验证 dbversion 表。
	 *
	 * Check if 'dbversion' table exists.
	 *
	 * @return bool  表存在返回 true
	 */
	protected function checkDbVersionTable() {
		$table_exists = DBfetch(DBselect(
			'SELECT 1 FROM information_schema.tables'.
			' WHERE table_catalog='.zbx_dbstr($this->dbname).
				' AND table_schema='.zbx_dbstr($this->schema).
				' AND table_name='.zbx_dbstr('dbversion')
		));

		if (!$table_exists) {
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
	 * 同时检查数据库级别的编码和表级别的排序规则。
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
	 * 通过 pg_database 系统表查询当前数据库的字符集编码，
	 * 与 ZBX_DB_POSTGRESQL_ALLOWED_CHARSET 比较验证。
	 *
	 * Check database schema encoding. On error will set warning message.
	 *
	 * @param array $DB  数据库配置数组（同全局 $DB）
	 *
	 * @return bool  编码合规返回 true
	 */
	protected function checkDatabaseEncoding(array $DB) {
		$row = DBfetch(DBselect('SELECT pg_encoding_to_char(encoding) db_charset FROM pg_database'.
			' WHERE datname='.zbx_dbstr($DB['DATABASE'])
		));

		if ($row && $row['db_charset'] != ZBX_DB_POSTGRESQL_ALLOWED_CHARSET) {
			$this->setWarning(_s('Incorrect default charset for Zabbix database: %1$s.',
				_s('"%1$s" instead "%2$s"', $row['db_charset'], ZBX_DB_POSTGRESQL_ALLOWED_CHARSET)
			));
			return false;
		}

		return true;
	}

	/**
	 * 检查所有表的排序规则设置。
	 *
	 * 遍历 Zabbix schema 中所有表的 text/varchar 类型字段，
	 * 检查其排序规则（collation）是否为默认值。非默认排序规则视为编码问题。
	 *
	 * Check tables schema encoding. On error will set warning message.
	 *
	 * @param array $DB  数据库配置数组（同全局 $DB）
	 *
	 * @return bool  所有表排序规则合规返回 true
	 */
	protected function checkTablesEncoding(array $DB) {
		$schema = $DB['SCHEMA'] ? $DB['SCHEMA'] : 'public';
		$row = DBfetch(DBselect('SELECT oid FROM pg_namespace WHERE nspname='.zbx_dbstr($schema)));

		/**
		 * 获取 Zabbix 所有表中 text/varchar 字段的排序规则。
		 * 如果排序规则不是 default（即与数据库创建时相同），则认为存在编码问题。
		 *
		 * Getting all fields in all Zabbix tables to check for collation.
		 * If collation is not default (its mean collation is the same that was during db creation),
		 * than we consider it as error.
		 */
		$tables = DBfetchColumn(DBSelect('SELECT c.relname AS table_name FROM pg_attribute AS a'.
			' LEFT JOIN pg_class AS c ON c.relfilenode=a.attrelid'.
			' LEFT JOIN pg_collation AS l ON l.oid=a.attcollation'.
			' WHERE '.dbConditionInt('atttypid', [25, 1043]).  // text(25) 和 varchar(1043)
				' AND '.dbConditionInt('c.relnamespace', [$row['oid']]).
				' AND c.relam=0 AND '.dbConditionString('c.relname', array_keys(DB::getSchema())).
				' AND l.collname!='.zbx_dbstr('default')  // 仅找出排序规则非默认的字段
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
	 * 检查当前连接是否为 SSL 加密连接。
	 *
	 * 版本兼容策略：
	 * - PostgreSQL < 9.5：使用 SHOW ssl 命令
	 * - PostgreSQL >= 9.5：使用 pg_stat_ssl 视图与 pg_stat_activity 关联查询
	 *
	 * Check is current connection contain requested cipher list.
	 *
	 * @return bool  连接已加密返回 true
	 */
	public function isConnectionSecure() {
		$row = DBfetch(DBselect('SHOW server_version'));
		$is_secure = false;

		if (version_compare($row['server_version'], '9.5', '<')) {
			// PostgreSQL 9.5 之前使用 SHOW ssl 检测
			$row = DBfetch(DBselect('SHOW ssl'));
			$is_secure = ($row && $row['ssl'] === 'on');
		}
		else {
			// PostgreSQL 9.5+ 使用 pg_stat_ssl 视图
			$is_secure = (bool) DBfetch(DBselect('SELECT datname,usename,ssl,client_addr,cipher FROM pg_stat_ssl'.
				' JOIN pg_stat_activity ON pg_stat_ssl.pid=pg_stat_activity.pid'.
					' AND pg_stat_activity.usename='.zbx_dbstr($this->user)));
		}

		if (!$is_secure) {
			$this->setError('Error connecting to database. Connection is not secure.');
		}

		return $is_secure;
	}

	/**
	 * 创建与 PostgreSQL 数据库服务器的连接。
	 *
	 * 连接流程：
	 * 1. 保存连接参数（用户名、数据库名、schema）
	 * 2. 构建连接参数字典（host, port, user, password, dbname）
	 * 3. 如果启用 TLS，添加 SSL 相关参数（sslmode, sslkey, sslcert, sslrootcert）
	 * 4. 拼接参数字符串并使用 pg_connect() 连接
	 *
	 * Create connection to database server.
	 *
	 * @param string $host         主机名
	 * @param string $port         端口号
	 * @param string $user         用户名
	 * @param string $password     密码
	 * @param string $dbname       数据库名称
	 * @param string $schema       DB schema（默认为 public）
	 *
	 * @return resource|null       成功返回 pg 连接资源，失败返回 null
	 */
	public function connect($host, $port, $user, $password, $dbname, $schema) {
		$this->user = $user;
		$this->dbname = $dbname;
		$this->schema = ($schema) ? $schema : 'public';
		$params = compact(['host', 'port', 'user', 'password', 'dbname']);

		// 如果启用 TLS 并指定了 CA 证书文件，添加 SSL 连接参数
		if ($this->tls_encryption && (bool) $this->tls_ca_file) {
			$params += [
				'sslmode' => $this->tls_verify_host ? 'verify-full' : 'verify-ca',
				'sslkey' => $this->tls_key_file,
				'sslcert' => $this->tls_cert_file,
				'sslrootcert' => $this->tls_ca_file
			];
		}

		$conn_string = '';

		// 构建 PostgreSQL 连接字符串
		foreach ($params as $key => $param) {
			$conn_string .= ((bool) $param) ? $key.'=\''.pg_connect_escape($param).'\' ' : '';
		}

		$resource = @pg_connect($conn_string);

		if (!$resource) {
			$this->setError('Error connecting to database.');
			return null;
		}

		return $resource;
	}

	/**
	 * 初始化 PostgreSQL 数据库连接。
	 *
	 * 执行连接后的初始化设置：
	 * 1. 设置 search_path 为指定 schema（确保表可以在无 schema 前缀时被找到）
	 * 2. PostgreSQL 9+ 版本设置 bytea_output=escape（将 bytea 类型输出从 hex 改回 escape 格式）
	 *
	 * Initialize database connection.
	 *
	 * @return bool
	 */
	public function init() {
		global $DB;

		// 设置 schema 搜索路径
		$schema_set = DBexecute('SET search_path='.zbx_dbstr($this->schema));

		if (!$schema_set) {
			$this->setError(pg_last_error($DB['DB']));
			return false;
		}

		$pgsql_version = pg_parameter_status($DB['DB'], 'server_version');

		if ($pgsql_version !== false && (int) $pgsql_version >= 9) {
			// 将 bytea 输出格式从 hex（默认）改为 escape，以保持与旧版本兼容
			// change the output format for values of type bytea from hex (the default) to escape
			DBexecute('SET bytea_output=escape');
		}

		return true;
	}

	/**
	 * 检查指定的 TimescaleDB 超表是否包含压缩数据。
	 *
	 * 兼容 TimescaleDB 版本差异：
	 * - < 2.18.0: 使用 hypertable_compression_stats() 函数
	 * - >= 2.18.0: 使用 hypertable_columnstore_stats() 函数
	 *
	 * 前置条件：数据库扩展必须为 TimescaleDB (ZBX_DB_EXTENSION_TIMESCALEDB)。
	 *
	 * Check if tables have compressed data.
	 *
	 * @param array $tables  需要检查的表名列表
	 *
	 * @return bool  存在压缩数据返回 true
	 */
	public static function isCompressed(array $tables): bool {
		// 仅当使用 TimescaleDB 扩展时才检查压缩
		if (CHousekeepingHelper::get(CHousekeepingHelper::DB_EXTENSION) != ZBX_DB_EXTENSION_TIMESCALEDB) {
			return false;
		}

		// 获取 TimescaleDB 扩展版本，决定使用哪个统计函数
		$res = DBfetch(DBselect(
			'SELECT extversion'.
			' FROM pg_extension'.
			' WHERE extname='.zbx_dbstr(ZBX_DB_EXTENSION_TIMESCALEDB)
		));

		$stats_function = version_compare($res['extversion'], '2.18.0', '<')
			? 'hypertable_compression_stats'
			: 'hypertable_columnstore_stats';
		$chunk_queries = [];

		foreach ($tables as $table) {
			$chunk_queries[] = 'SELECT number_compressed_chunks'.
				' FROM '.$stats_function.'('.zbx_dbstr($table).')'.
				' WHERE number_compressed_chunks != 0';
		}

		$result = DBfetch(DBselect(implode(' UNION ', $chunk_queries)));

		return (bool) $result;
	}
}
