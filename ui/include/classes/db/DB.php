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
 * Zabbix 核心数据库操作类。
 *
 * 提供数据库操作的完整抽象层，包括以下核心功能：
 *
 * 1. 数据库连接管理：
 *    - getDbBackend(): 根据配置（$DB['TYPE']）自动选择对应的后端实现（MySQL/PostgreSQL/Oracle）
 *    - 懒加载单例模式，首次调用时实例化并缓存后端对象
 *
 * 2. Schema 管理：
 *    - getSchema(): 加载并缓存数据库 schema 定义（从 schema.inc.php）
 *    - getPk(): 获取表的主键字段名
 *    - hasField(): 检查表中是否存在指定字段
 *    - getFieldLength(): 获取字段的长度限制
 *    - getDefaults() / getDefault(): 获取字段默认值
 *    - Oracle 特殊处理：动态合并 dbversion_status 中的 schema 变更
 *
 * 3. CRUD 操作（查询构建）：
 *    - select() / makeSql(): 根据 options 数组构建并执行 SELECT 查询
 *      支持 output、filter、search、sortfield、sortorder、limit 等选项
 *    - insert() / insertBatch(): 批量插入数据，支持自动 ID 生成
 *    - update() / updateByPk(): 更新数据，支持分块处理防止死锁
 *    - delete(): 根据条件删除数据
 *    - save(): 自动判断新增或更新（有主键则更新，无则插入）
 *    - replace(): 全量替换——更新变更记录、删除多余记录
 *    - find(): 简单的条件查询封装
 *
 * 4. ID 预留机制：
 *    - reserveIds() / refreshIds(): 通过 ids 表管理主键 ID 分配
 *    使用数据库行锁（FOR UPDATE）确保并发安全
 *    - 当 ID 达到上限 ZBX_DB_MAX_ID 时自动刷新
 *
 * 5. 值类型校验：
 *    - checkValueTypes(): 插入/更新前根据 schema 定义校验字段值类型和长度
 *    支持 ID、INT、UINT、FLOAT、CHAR、TEXT、BLOB、CUID、NCLOB 等类型
 *    - 自动处理 NULL 与默认值的转换
 *    - Oracle NCLOB 字段自动分块（TO_NCLOB 拼接）
 *
 * 6. 查询优化与安全：
 *    - 批量操作分块处理（CHUNK_SIZE = 1000），防止单次 SQL 过大
 *    - UPDATE/DELETE 时对 ID 进行排序，防止死锁
 *    - 支持组合主键表的处理
 */
class DB {

	/** @var string schema 定义文件名 */
	const SCHEMA_FILE = 'schema.inc.php';

	// 错误码常量 —— 用于 DBException 的 $code 参数，方便上层按错误类型处理
	const DBEXECUTE_ERROR = 1;   // SQL 执行错误
	const RESERVEIDS_ERROR = 2;  // ID 预留失败（超过最大允许值）
	const SCHEMA_ERROR = 3;      // Schema 相关错误（表/字段不存在、类型不支持等）
	const INPUT_ERROR = 4;       // 输入参数错误
	const INIT_ERROR = 5;        // 初始化错误

	// 表类型常量
	const TABLE_TYPE_CONFIG = 1;   // 配置表
	const TABLE_TYPE_HISTORY = 2;  // 历史数据表

	// 字段类型常量（位掩码，支持组合判断）
	const FIELD_TYPE_INT = 0x0001;    // 有符号整数
	const FIELD_TYPE_CHAR = 0x0002;   // 字符串
	const FIELD_TYPE_ID = 0x0004;     // 数据库 ID（大整数）
	const FIELD_TYPE_FLOAT = 0x0008;  // 浮点数
	const FIELD_TYPE_UINT = 0x0010;   // 无符号整数
	const FIELD_TYPE_BLOB = 0x0020;   // 二进制大对象
	const FIELD_TYPE_TEXT = 0x0040;   // 长文本
	const FIELD_TYPE_CUID = 0x0080;   // 通用唯一标识符
	const FIELD_TYPE_NCLOB = 0x0100;  // Oracle NCLOB 类型

	// 支持 filter 操作的字段类型组合（筛选条件）
	const SUPPORTED_FILTER_TYPES = self::FIELD_TYPE_INT | self::FIELD_TYPE_CHAR | self::FIELD_TYPE_ID |
		self::FIELD_TYPE_FLOAT | self::FIELD_TYPE_UINT | self::FIELD_TYPE_CUID;

	// 支持 search（模糊搜索/LIKE）操作的字段类型组合
	const SUPPORTED_SEARCH_TYPES = self::FIELD_TYPE_CHAR | self::FIELD_TYPE_TEXT | self::FIELD_TYPE_CUID |
		self::FIELD_TYPE_NCLOB;

	/**
	 * 单次 SQL 请求中的最大 ID 数量（用于分块处理，防止 SQL 语句过长或锁竞争）。
	 *
	 * Maximum number of IDs per SQL request.
	 *
	 * @var int
	 */
	private const CHUNK_SIZE = 1000;

	/** @var array|null 数据库 schema 缓存（懒加载），首次调用 getSchema() 时从 schema.inc.php 加载 */
	private static $schema = null;

	/**
	 * 数据库后端实例（单例），根据 DB 类型自动选择 MysqlDbBackend/PostgresqlDbBackend/OracleDbBackend。
	 *
	 * @var DbBackend
	 */
	private static $dbBackend;

	/**
	 * 获取数据库后端实例（懒加载单例模式）。
	 *
	 * 根据全局 $DB['TYPE'] 配置自动选择对应的后端实现类。
	 * 首次调用时创建实例并缓存，后续调用直接返回已缓存的实例。
	 *
	 * Get necessary DB class.
	 *
	 * @return DbBackend
	 */
	public static function getDbBackend() {
		global $DB;

		if (!self::$dbBackend) {
			switch ($DB['TYPE']) {
				case ZBX_DB_MYSQL:
					self::$dbBackend = new MysqlDbBackend();
					break;
				case ZBX_DB_POSTGRESQL:
					self::$dbBackend = new PostgresqlDbBackend();
					break;
				case ZBX_DB_ORACLE:
					self::$dbBackend = new OracleDbBackend();
					break;
			}
		}

		return self::$dbBackend;
	}

	/**
	 * 统一抛出数据库异常。
	 *
	 * @param int    $code  错误码（使用类常量 DBEXECUTE_ERROR 等）
	 * @param string $error 错误描述
	 * @throws DBException
	 */
	private static function exception($code, $error) {
		throw new DBException($error, $code);
	}

	/**
	 * 为指定表预留主键 ID。
	 *
	 * ID 分配机制：
	 * 1. 使用 FOR UPDATE 行锁查询 ids 表，确保并发安全
	 * 2. 如果表中无记录，调用 refreshIds() 从实际表中获取最大 ID 后初始化
	 * 3. 如果 nextid + count > ZBX_DB_MAX_ID，刷新 ID 记录以回收已释放的 ID
	 * 4. 更新 ids 表中的 nextid 值
	 * 5. 返回起始 ID（nextid_old + 1）
	 *
	 * Reserve IDs for primary key of passed table.
	 * If record for table does not exist or value is out of range, ids record is created using maximum ID from table
	 * or minimum allowed value.
	 *
	 * @param string $table  表名
	 * @param int    $count  需要预留的 ID 数量
	 *
	 * @throws APIException
	 *
	 * @return string  起始 ID（作为字符串返回以支持大整数）
	 */
	public static function reserveIds(string $table, int $count): string {
		$table_schema = self::getSchema($table);
		$pk_field_name = $table_schema['key'];

		$sql = 'SELECT nextid'.
			' FROM ids'.
			' WHERE table_name='.zbx_dbstr($table).
				' AND field_name='.zbx_dbstr($pk_field_name).
			' FOR UPDATE';

		$resource = DBselect($sql);

		if ($resource === false) {
			self::exception(self::DBEXECUTE_ERROR, _('Database error occurred.'));
		}

		$res = DBfetch($resource);

		if (!$res) {
			return self::refreshIds($table, $count);
		}

		$max_nextid = bcadd($res['nextid'], $count, 0);

		if (bccomp($max_nextid, ZBX_DB_MAX_ID) == 1) {
			return self::refreshIds($table, $count);
		}

		$sql = 'UPDATE ids'.
			' SET nextid='.$max_nextid.
			' WHERE table_name='.zbx_dbstr($table).
				' AND field_name='.zbx_dbstr($pk_field_name);

		if (!DBexecute($sql)) {
			self::exception(self::DBEXECUTE_ERROR, _('Database error occurred.'));
		}

		return bcadd($res['nextid'], 1, 0);
	}

	/**
	 * 刷新指定表的 ID 记录。
	 *
	 * 流程：
	 * 1. 删除 ids 表中该表的旧记录
	 * 2. 从实际表中查询当前最大 ID
	 * 3. 以 (max_id + count) 作为新的 nextid 写入 ids 表
	 * 4. 返回起始 ID（max_id + 1）
	 *
	 * 当 ID 达到 ZBX_DB_MAX_ID 上限且仍有记录需要 ID 时，通过此方法回收已删除记录的空闲 ID。
	 *
	 * Refresh ID record for given table.
	 * Record is deleted and then created again with value of maximum ID from table or minimum allowed.
	 *
	 * @param string $table  表名
	 * @param int    $count  需要预留的 ID 数量
	 *
	 * @throws APIException
	 *
	 * @return string  起始 ID
	 */
	public static function refreshIds(string $table, int $count): string {
		$tableSchema = self::getSchema($table);
		$id_name = $tableSchema['key'];

		// when we reach the maximum ID, we try to refresh them to check if any IDs have been freed
		$sql = 'DELETE FROM ids WHERE table_name='.zbx_dbstr($table).' AND field_name='.zbx_dbstr($id_name);

		if (!DBexecute($sql)) {
			self::exception(self::DBEXECUTE_ERROR, _('Database error occurred.'));
		}

		$row = DBfetch(DBselect('SELECT MAX('.$id_name.') AS id FROM '.$table));

		$nextid = ($row && $row['id']) ? $row['id'] : 0;

		$maxNextId = bcadd($nextid, $count, 0);

		if (bccomp($maxNextId, ZBX_DB_MAX_ID) == 1) {
			self::exception(
				self::RESERVEIDS_ERROR, __METHOD__.' ID greater than maximum allowed for table "'.$table.'"'
			);
		}

		$sql = 'INSERT INTO ids (table_name,field_name,nextid)'.
				' VALUES ('.zbx_dbstr($table).','.zbx_dbstr($id_name).','.$maxNextId.')';

		if (!DBexecute($sql)) {
			self::exception(self::DBEXECUTE_ERROR, _('Database error occurred.'));
		}

		$nextid = bcadd($nextid, 1, 0);

		return $nextid;
	}

	/**
	 * 获取数据库 schema 定义数组。
	 *
	 * Schema 从 include/schema.inc.php 文件中加载，首次调用后缓存在 self::$schema 中。
	 * 可以获取整个数据库的 schema（$table = null）或指定表的 schema。
	 *
	 * Oracle 特殊处理：
	 * Oracle 在升级过程中可能通过 dbversion_status 动态修改字段类型和长度，
	 * 需要在加载 schema 后合并这些运行时变更。
	 *
	 * Returns an array describing the database schema.
	 *
	 * If the $table parameter is passed, the method will return the schema for the given table,
	 * otherwise - for the whole database.
	 *
	 * @param string|null $table  表名，为 null 时返回整个数据库 schema
	 *
	 * @throws DBException  如果指定的表不存在
	 *
	 * @return array
	 */
	public static function getSchema(?string $table = null): array {
		if (self::$schema === null) {
			$schema = include __DIR__.'/../../'.self::SCHEMA_FILE;

			global $DB;

			if ($DB['TYPE'] === ZBX_DB_ORACLE) {
				$config = DBfetch(DBselect('SELECT dbversion_status FROM config'));
				$dbversion_status = $config ? (array) json_decode($config['dbversion_status'], true) : [];

				foreach ($dbversion_status as $dbversion) {
					if (array_key_exists('schema_diff', $dbversion)
							&& array_key_exists('tables', $dbversion['schema_diff'])) {
						foreach ($dbversion['schema_diff']['tables'] as $table_name => $table_params) {
							foreach ($table_params['fields'] as $field_name => $field) {
								$schema[$table_name]['fields'][$field_name]['type'] = $field['type'];
								$schema[$table_name]['fields'][$field_name]['length'] = $field['length'];
							}
						}
					}
				}
			}

			self::$schema = $schema;
		}

		if ($table === null) {
			return self::$schema;
		}

		if (!array_key_exists($table, self::$schema)) {
			self::exception(self::SCHEMA_ERROR, _s('Table "%1$s" does not exist.', $table));
		}

		return self::$schema[$table];
	}

	/**
	 * Returns the names of the fields that are used as the primary key of the table.
	 *
	 * @param string $table_name
	 *
	 * @return string
	 */
	public static function getPk(string $table_name): string {
		$schema = self::getSchema($table_name);

		return $schema['key'];
	}

	/**
	 * Returns true if the table $tableName has the $fieldName field.
	 *
	 * @param string $tableName
	 * @param string $fieldName
	 *
	 * @return bool
	 */
	public static function hasField($tableName, $fieldName) {
		$schema = self::getSchema($tableName);

		return isset($schema['fields'][$fieldName]);
	}

	/**
	 * Returns length of the field.
	 *
	 * @param string $table_name
	 * @param string $field_name
	 *
	 * @return int
	 */
	public static function getFieldLength($table_name, $field_name) {
		global $DB;

		$schema = self::getSchema($table_name);

		if ($schema['fields'][$field_name]['type'] & self::FIELD_TYPE_TEXT) {
			return ($DB['TYPE'] == ZBX_DB_ORACLE) ? 2048 : 65535;
		}

		if ($schema['fields'][$field_name]['type'] & self::FIELD_TYPE_NCLOB) {
			return 65535;
		}

		return $schema['fields'][$field_name]['length'];
	}

	public static function getDefaults($table) {
		$table = self::getSchema($table);

		$defaults = [];
		foreach ($table['fields'] as $name => $field) {
			if (isset($field['default'])) {
				$defaults[$name] = $field['default'];
			}
		}
		return $defaults;
	}

	/**
	 * Returns the default value of the given field.
	 *
	 * @param string $table		name of the table
	 * @param string $field		name of the field
	 *
	 * @return string|null
	 */
	public static function getDefault($table, $field) {
		$table = self::getSchema($table);
		$field = $table['fields'][$field];

		return isset($field['default']) ? $field['default'] : null;
	}

	/**
	 * 比较新旧值，获取实际变更的字段。
	 *
	 * 根据字段类型使用不同的比较策略：
	 * - ID 类型：使用 bccomp() 精确比较大整数
	 * - INT/UINT/FLOAT 类型：使用 != 宽松比较
	 * - 其他类型（CHAR/TEXT 等）：使用 !== 严格比较
	 *
	 * 仅返回与旧值不同的字段，不存在的字段会被过滤掉。
	 *
	 * Get the updated values of a record by correctly comparing the new and old ones, taking field types into account.
	 *
	 * @param string $table_name  表名
	 * @param array  $new_values  新值数组
	 * @param array  $old_values  旧值数组
	 *
	 * @return array  仅包含变更字段的数组
	 */
	public static function getUpdatedValues(string $table_name, array $new_values, array $old_values): array {
		$updated_values = [];

		// Discard field names not existing in the target table.
		$fields = array_intersect_key(self::getSchema($table_name)['fields'], $new_values);

		foreach ($fields as $name => $spec) {
			if (!array_key_exists($name, $old_values)) {
				$updated_values[$name] = $new_values[$name];
				continue;
			}

			if ($spec['type'] & self::FIELD_TYPE_ID) {
				if (bccomp($new_values[$name], $old_values[$name]) != 0) {
					$updated_values[$name] = $new_values[$name];
				}
			}
			elseif ($spec['type'] & (self::FIELD_TYPE_INT | self::FIELD_TYPE_UINT | self::FIELD_TYPE_FLOAT)) {
				if ($new_values[$name] != $old_values[$name]) {
					$updated_values[$name] = $new_values[$name];
				}
			}
			elseif ($new_values[$name] !== $old_values[$name]) {
				$updated_values[$name] = $new_values[$name];
			}
		}

		return $updated_values;
	}

	/**
	 * 根据 schema 定义校验和转换字段值。
	 *
	 * 处理逻辑按字段类型分支：
	 * - NULL 值处理：可空字段写入 NULL，有默认值则使用默认值，否则报错
	 * - 引用字段（ref_table）：值为 '0' 且可空时转为 NULL
	 * - CHAR/CUID：检查字符串长度（mb_strlen），超长报错
	 * - ID/UINT：检查是否为纯数字（zbx_ctype_digit）
	 * - INT：检查是否为合法整数（zbx_is_int）
	 * - FLOAT：检查是否为数值（is_numeric）
	 * - TEXT：Oracle 限制 2048 字符，其他数据库 65535
	 * - NCLOB：Oracle 超过 ORACLE_MAX_STRING_SIZE 时分块拼接 TO_NCLOB()
	 * - BLOB：MySQL 用 zbx_dbstr，PostgreSQL 用 pg_escape_bytea，Oracle 不在此处理
	 *
	 * 所有通过校验的值最终通过 zbx_dbstr() 转义包裹。
	 *
	 * @param array $tableSchema  表的 schema 定义
	 * @param array $values       要校验的值数组（引用传递，校验后直接修改）
	 * @throws DBException        校验失败时抛出
	 */
	private static function checkValueTypes($tableSchema, &$values) {
		global $DB;

		foreach ($values as $field => $value) {
			// 过滤掉 schema 中不存在的字段
			if (!isset($tableSchema['fields'][$field])) {
				unset($values[$field]);
				continue;
			}

			// 引用字段：值为 '0' 且可空时转为 NULL（表示无引用）
			if (isset($tableSchema['fields'][$field]['ref_table'])) {
				if ($tableSchema['fields'][$field]['null']) {
					$values[$field] = ($values[$field] == '0') ? NULL : $values[$field];
				}
			}

			if (is_null($values[$field])) {
				// NULL 值：可空字段写 NULL，有默认值用默认值，否则报错
				if ($tableSchema['fields'][$field]['null']) {
					$values[$field] = 'NULL';
				}
				elseif (isset($tableSchema['fields'][$field]['default'])) {
					$values[$field] = zbx_dbstr($tableSchema['fields'][$field]['default']);
				}
				else {
					self::exception(self::DBEXECUTE_ERROR,
						_s('Field "%1$s" cannot be set to NULL.', $field)
					);
				}
			}
			else {
				// CHAR / CUID 类型：检查长度并转义
				if ($tableSchema['fields'][$field]['type'] & (self::FIELD_TYPE_CUID | self::FIELD_TYPE_CHAR)) {
					$length = mb_strlen($values[$field]);

					if ($length > $tableSchema['fields'][$field]['length']) {
						self::exception(self::SCHEMA_ERROR, _s('Value "%1$s" is too long for field "%2$s" - %3$d characters. Allowed length is %4$d characters.',
							$values[$field], $field, $length, $tableSchema['fields'][$field]['length']));
					}
					$values[$field] = zbx_dbstr($values[$field]);
				}
				// ID / UINT 类型：检查是否为纯数字
				elseif ($tableSchema['fields'][$field]['type'] & (self::FIELD_TYPE_ID | self::FIELD_TYPE_UINT)) {
					if (!zbx_ctype_digit($values[$field])) {
						self::exception(self::DBEXECUTE_ERROR, _s('Incorrect value "%1$s" for unsigned int field "%2$s".', $values[$field], $field));
					}
					$values[$field] = zbx_dbstr($values[$field]);
				}
				// INT 类型：检查是否为合法整数
				elseif ($tableSchema['fields'][$field]['type'] & self::FIELD_TYPE_INT) {
					if (!zbx_is_int($values[$field])) {
						self::exception(self::DBEXECUTE_ERROR, _s('Incorrect value "%1$s" for int field "%2$s".', $values[$field], $field));
					}
					$values[$field] = zbx_dbstr($values[$field]);
				}
				// FLOAT 类型：检查是否为数值
				elseif ($tableSchema['fields'][$field]['type'] & self::FIELD_TYPE_FLOAT) {
					if (!is_numeric($values[$field])) {
						self::exception(self::DBEXECUTE_ERROR, _s('Incorrect value "%1$s" for float field "%2$s".', $values[$field], $field));
					}
					$values[$field] = zbx_dbstr($values[$field]);
				}
				// TEXT 类型：Oracle 限制 2048 字符
				elseif ($tableSchema['fields'][$field]['type'] & self::FIELD_TYPE_TEXT) {
					if ($DB['TYPE'] == ZBX_DB_ORACLE) {
						$length = mb_strlen($values[$field]);

						if ($length > 2048) {
							self::exception(self::SCHEMA_ERROR, _s('Value "%1$s" is too long for field "%2$s" - %3$d characters. Allowed length is %4$d characters.',
								$values[$field], $field, $length, 2048));
						}
					}
					$values[$field] = zbx_dbstr($values[$field]);
				}
				// NCLOB 类型（Oracle 大文本）：超过最大长度时分块拼接
				elseif ($tableSchema['fields'][$field]['type'] & self::FIELD_TYPE_NCLOB) {
					// 使用 strlen 而非 mb_strlen，因为 Oracle 查询中字符串字面值最大为 4000 字节
					// Using strlen because 4000 bytes is largest possible string literal in oracle query.
					if ($DB['TYPE'] == ZBX_DB_ORACLE && strlen($values[$field]) > ORACLE_MAX_STRING_SIZE) {
						$chunks = zbx_dbstr(self::chunkMultibyteStr($values[$field], ORACLE_MAX_STRING_SIZE));
						$values[$field] = 'TO_NCLOB('.implode(') || TO_NCLOB(', $chunks).')';
					}
					else {
						$values[$field] = zbx_dbstr($values[$field]);
					}
				}
				// BLOB 类型：各数据库分别处理
				elseif ($tableSchema['fields'][$field]['type'] & self::FIELD_TYPE_BLOB) {
					switch ($DB['TYPE']) {
						case ZBX_DB_MYSQL:
							$values[$field] = zbx_dbstr($values[$field]);
							break;

						case ZBX_DB_POSTGRESQL:
							// PostgreSQL 使用 pg_escape_bytea 转义二进制数据
							$values[$field] = "'".pg_escape_bytea($DB['DB'], $values[$field])."'";
							break;

						case ZBX_DB_ORACLE:
							// Oracle BLOB 数据不在此处处理；参见 CImage.php 中的 Oracle BLOB 更新方式
							// Do nothing; Check CImage.php to see how to update BLOB data with ORACLE DB.
							break;
					}
				}
			}
		}
	}

	/**
	 * @param string $str
	 * @param int $chunk_size
	 *
	 * @return array
	 */
	public static function chunkMultibyteStr(string $str, int $chunk_size): array {
		$chunks = [];
		$offset = 0;
		$size = strlen($str);

		while ($offset < $size) {
			$chunk = mb_strcut($str, $offset, $chunk_size);
			$chunks[] = $chunk;
			$offset = strlen($chunk) + $offset;
		}

		return $chunks;
	}

	/**
	 * Returns the records that match the given criteria.
	 *
	 * @param string $tableName
	 * @param array $criteria   An associative array of field-value pairs, where value can be either a single value
	 *                          or an array (IN)
	 *
	 * @return array
	 */
	public static function find($tableName, array $criteria = []) {
		// build the WHERE part
		$sqlWhere = [];
		foreach ($criteria as $field => $value) {
			// check if the table has this field
			if (!self::hasField($tableName, $field)) {
				self::exception(self::DBEXECUTE_ERROR, _s('Table "%1$s" doesn\'t have a field named "%2$s".', $tableName, $field));
			}

			$sqlWhere[] = dbConditionString($field, zbx_toArray($value));
		}

		// build query
		$sql = 'SELECT * FROM '.$tableName;
		if ($sqlWhere) {
			$sql .= ' WHERE '.implode(' AND ', $sqlWhere);
		}

		return DBfetchArray(DBSelect($sql));
	}

	/**
	 * 向数据库插入数据。
	 *
	 * 插入前自动补全缺失的必填字段为默认值，然后调用 insertBatch() 批量插入。
	 *
	 * Insert data into DB.
	 *
	 * @param string $table   表名
	 * @param array  $values  要插入的数据（字段名 => 字段值的键值对数组）
	 * @param bool   $getids  是否返回自动生成的 ID
	 *
	 * @return array  插入记录 ID 的数组（键名与原数组保持一致）
	 */
	public static function insert($table, $values, $getids = true) {
		$table_schema = self::getSchema($table);
		$fields = array_reduce($values, 'array_merge', []);
		$fields = array_intersect_key($fields, $table_schema['fields']);

		foreach ($fields as $field => &$value) {
			$value = array_key_exists('default', $table_schema['fields'][$field])
				? $table_schema['fields'][$field]['default']
				: null;
		}
		unset($value);

		foreach ($values as $key => &$row) {
			$row = array_merge($fields, $row);
		}
		unset($row);

		return self::insertBatch($table, $values, $getids);
	}

	/**
	 * 获取 INSERT 时必填字段及其默认值。
	 *
	 * 不同数据库有不同的强制字段要求：
	 * - MySQL：TEXT 和 NCLOB 类型字段必须提供值（不能省略）
	 * - Oracle：BLOB 类型字段必须设为 EMPTY_BLOB()
	 *
	 * Returns the list of mandatory fields with default values for INSERT statements.
	 *
	 * @param array $table_schema  表的 schema 定义
	 *
	 * @return array  必填字段名 => 默认值 的数组
	 */
	private static function getMandatoryFields(array $table_schema): array {
		global $DB;

		$mandatory_fields = [];

		switch ($DB['TYPE']) {
			case ZBX_DB_MYSQL:
				foreach ($table_schema['fields'] as $name => $field) {
					if ($field['type'] & self::FIELD_TYPE_TEXT || $field['type'] & self::FIELD_TYPE_NCLOB) {
						$mandatory_fields += [$name => $field['default']];
					}
				}
				break;

			case ZBX_DB_ORACLE:
				foreach ($table_schema['fields'] as $name => $field) {
					if ($field['type'] & self::FIELD_TYPE_BLOB) {
						$mandatory_fields += [$name => 'EMPTY_BLOB()'];
					}
				}
		}

		return $mandatory_fields;
	}

	/**
	 * 为待插入的行自动生成主键 ID。
	 *
	 * ID 生成策略根据主键字段类型决定：
	 * - ID 类型（自增 ID）：调用 reserveIds() 预留连续 ID 块
	 * - CUID 类型：调用 CCuid::generate() 生成通用唯一标识符
	 *
	 * Add IDs to inserted rows.
	 *
	 * @param string $table   表名
	 * @param array  $values  待插入的数据（引用传递，会添加主键字段）
	 *
	 * @return array  生成 ID 的数组（键名与原数组保持一致）
	 */
	private static function addIds(string $table, array &$values): array {
		$table_schema = self::getSchema($table);
		$resultids = [];

		if ($table_schema['fields'][$table_schema['key']]['type'] & self::FIELD_TYPE_ID) {
			$id = self::reserveIds($table, count($values));
		}

		foreach ($values as $key => &$row) {
			if ($table_schema['fields'][$table_schema['key']]['type'] & self::FIELD_TYPE_ID) {
				$resultids[$key] = $id;
				$row = [$table_schema['key'] => $id] + $row;
				$id = bcadd($id, 1, 0);
			}
			elseif ($table_schema['fields'][$table_schema['key']]['type'] & self::FIELD_TYPE_CUID) {
				$id = CCuid::generate();
				$resultids[$key] = $id;
				$row = [$table_schema['key'] => $id] + $row;
			}
		}
		unset($row);

		return $resultids;
	}

	/**
	 * 批量插入数据到数据库。
	 *
	 * 完整流程：
	 * 1. 如果 $getids 为 true，调用 addIds() 生成主键
	 * 2. 补全数据库特定的必填字段（getMandatoryFields）
	 * 3. 调用 checkValueTypes() 校验和转义所有值
	 * 4. 调用 uppercaseValues() 处理大写字段
	 * 5. 通过后端（DbBackend）生成 INSERT SQL 并执行
	 *
	 * Insert batch data into DB.
	 *
	 * @param string $table   表名
	 * @param array  $values  要插入的数据（二维数组，每个子数组为一行）
	 * @param bool   $getids  是否返回自动生成的 ID
	 *
	 * @return array  插入记录 ID 的数组
	 */
	public static function insertBatch($table, $values, $getids = true) {
		if (empty($values)) {
			return true;
		}

		$resultids = [];
		$table_schema = self::getSchema($table);
		$mandatory_fields = self::getMandatoryFields($table_schema);

		if ($getids) {
			$resultids = self::addIds($table, $values);
		}

		foreach ($values as &$row) {
			$row += $mandatory_fields;

			self::checkValueTypes($table_schema, $row);
			self::uppercaseValues($table, $row);
		}
		unset($row);

		$sql = self::getDbBackend()->createInsertQuery($table, array_keys(reset($values)), $values);

		if (!DBexecute($sql)) {
			self::exception(self::DBEXECUTE_ERROR, _s('SQL statement execution has failed "%1$s".', $sql));
		}

		return $resultids;
	}

	/**
	 * 更新数据库中的数据。
	 *
	 * 根据 WHERE 条件类型选择三种更新策略之一：
	 * 1. 组合主键表：直接使用 WHERE 条件更新（updateByConditions）
	 * 2. 仅通过主键更新：按主键批量分块更新（updateByPkIds），每 CHUNK_SIZE 条一批
	 * 3. 其他条件：先 SELECT 符合条件的行获取主键，再按主键批量更新（updateExistingRowsByPkIds）
	 *
	 * 策略 3 的设计原因：避免 WHERE 条件锁住过多行导致死锁或性能问题。
	 *
	 * Update data in DB.
	 *
	 * @param string $table_name                    表名
	 * @param array  $upd_requests                  更新请求数组
	 * @param array  $upd_requests[]['values']      SET 子句的字段名 => 字段值键值对
	 * @param array  $upd_requests[]['where']       WHERE 子句的字段名 => 字段值键值对
	 */
	public static function update(string $table_name, array $upd_requests): void {
		if (!$upd_requests) {
			return;
		}

		$table_schema = self::getSchema($table_name);

		$upd_requests = zbx_toArray($upd_requests);

		foreach ($upd_requests as $upd_request) {
			self::validateUpdValues($table_name, $table_schema, $upd_request);
			self::validateUpdConditions($table_name, $table_schema, $upd_request);

			if (self::hasCompositePk($table_schema)) {
				self::updateByConditions($table_name, $upd_request);
			}
			elseif (count($upd_request['where']) == 1 && array_key_exists($table_schema['key'], $upd_request['where'])) {
				self::updateByPkIds($table_name, $upd_request);
			}
			else {
				self::updateExistingRowsByPkIds($table_name, $upd_request, $table_schema['key']);
			}
		}
	}

	/**
	 * 验证更新操作的 VALUES 部分。
	 *
	 * 检查 values 是否存在且非空，并对值进行类型校验和转义。
	 */
	private static function validateUpdValues(string $table_name, array $table_schema, array &$upd_request): void {
		if (!array_key_exists('values', $upd_request) || !$upd_request['values']) {
			self::exception(self::DBEXECUTE_ERROR,
				_s('Cannot perform update statement on table "%1$s" without values.', $table_name)
			);
		}

		self::checkValueTypes($table_schema, $upd_request['values']);
		self::uppercaseValues($table_name, $upd_request['values']);
	}

	/**
	 * 验证更新操作的 WHERE 条件部分。
	 *
	 * 检查 where 是否存在且非空，验证字段名和值的有效性。
	 * 关键优化：对 WHERE 条件中的值进行排序（sort），防止两个事务相互依赖时产生死锁。
	 */
	private static function validateUpdConditions(string $table_name, array $table_schema, array &$upd_request): void {
		if (!array_key_exists('where', $upd_request) || !$upd_request['where']) {
			self::exception(self::DBEXECUTE_ERROR,
				_s('Cannot perform update statement on table "%1$s" without where condition.', $table_name)
			);
		}

		foreach ($upd_request['where'] as $field => &$values) {
			if (!array_key_exists($field, $table_schema['fields']) || $values === null) {
				self::exception(self::DBEXECUTE_ERROR,
					_s('Incorrect field "%1$s" name or value in where statement for table "%2$s".', $field, $table_name)
				);
			}

			$values = zbx_toArray($values);
			// 对 ID 排序，防止两个事务互相等待对方锁定的行而导致死锁
			sort($values); // Sorting IDs to prevent deadlocks when two transactions depend on each other.
		}
		unset($values);
	}

	/**
	 * 策略 1：直接使用 WHERE 条件更新（适用于组合主键表）。
	 *
	 * 将 where 条件构建为 SQL WHERE 子句后直接执行 UPDATE。
	 */
	private static function updateByConditions(string $table_name, array $upd_request): void {
		$sql_where = [];

		foreach ($upd_request['where'] as $field => $values) {
			$sql_where[] = dbConditionString($field, $values);
		}

		$sql = 'UPDATE '.$table_name.
			' SET '.self::getUpdSqlValues($upd_request).
			' WHERE '.implode(' AND ', $sql_where);

		if (!DBexecute($sql)) {
			self::exception(self::DBEXECUTE_ERROR, _s('SQL statement execution has failed "%1$s".', $sql));
		}
	}

	/**
	 * 策略 2：按主键 ID 批量分块更新。
	 *
	 * 当 WHERE 条件只有一个主键字段时使用。将 ID 按 CHUNK_SIZE 分块，
	 * 每块执行一次 UPDATE ... WHERE id IN (...) 查询，避免单次 SQL 过大。
	 */
	private static function updateByPkIds(string $table_name, array $upd_request): void {
		$sql_values = self::getUpdSqlValues($upd_request);
		$pk_field_name = key($upd_request['where']);

		$chunkids = [];

		foreach ($upd_request['where'][$pk_field_name] as $id) {
			$chunkids[] = $id;

			if (count($chunkids) == self::CHUNK_SIZE) {
				self::updateByIdField($table_name, $sql_values, $pk_field_name, $chunkids);

				$chunkids = [];
			}
		}

		// 处理不足 CHUNK_SIZE 的剩余 ID
		if ($chunkids) {
			self::updateByIdField($table_name, $sql_values, $pk_field_name, $chunkids);
		}
	}

	/**
	 * 策略 3：先查询符合条件的行获取主键，再按主键批量更新。
	 *
	 * 当 WHERE 条件不是纯主键过滤时使用此策略。
	 * 先 SELECT 获取所有符合条件行的主键，然后按 CHUNK_SIZE 分块执行 UPDATE。
	 * 这样做可以：1) 避免 WHERE 条件锁住过多行；2) 确保只更新实际存在的行。
	 */
	private static function updateExistingRowsByPkIds(string $table_name, array $upd_request,
			string $pk_field_name): void {
		$options = [
			'output' => [$pk_field_name],
			'filter' => $upd_request['where'],
			'sortfield' => [$pk_field_name]
		];
		$resource = DBselect(self::makeSql($table_name, $options));

		$sql_values = self::getUpdSqlValues($upd_request);
		$chunkids = [];

		while ($pk_row = DBfetch($resource)) {
			$chunkids[] = $pk_row[$pk_field_name];

			if (count($chunkids) == self::CHUNK_SIZE) {
				self::updateByIdField($table_name, $sql_values, $pk_field_name, $chunkids);

				$chunkids = [];
			}
		}

		if ($chunkids) {
			self::updateByIdField($table_name, $sql_values, $pk_field_name, $chunkids);
		}
	}

	private static function getUpdSqlValues(array $upd_request): string {
		$sql_values = '';

		foreach ($upd_request['values'] as $field_name => $value) {
			if ($sql_values !== '') {
				$sql_values .= ',';
			}

			$sql_values .= $field_name.'='.$value;
		}

		return $sql_values;
	}

	private static function updateByIdField(string $table_name, string $sql_values, string $id_field_name,
			array $ids): void {
		$sql = 'UPDATE '.$table_name.
			' SET '.$sql_values.
			' WHERE '.dbConditionId($id_field_name, $ids);

		if (!DBexecute($sql)) {
			self::exception(self::DBEXECUTE_ERROR, _s('SQL statement execution has failed "%1$s".', $sql));
		}
	}

	/**
	 * Updates the values by the given PK.
	 *
	 * @param string $tableName
	 * @param string $pk
	 * @param array  $values
	 *
	 * @return bool
	 */
	public static function updateByPk($tableName, $pk, array $values) {
		return self::update($tableName, [
			'where' => [self::getPk($tableName) => $pk],
			'values' => $values
		]);
	}

	/**
	 * 保存记录到数据库（自动判断新增或更新）。
	 *
	 * 判断逻辑：
	 * - 记录中有主键值：执行 UPDATE
	 * - 记录中无主键值：执行 INSERT，并返回生成的 ID
	 *
	 * Saves the given records to the database. If the record has the primary key set, it is updated, otherwise - a new
	 * record is inserted. For new records the newly generated PK is added to the result.
	 *
	 * @param string $tableName  表名
	 * @param array  $data       要保存的记录数组
	 *
	 * @return array  传入的记录，新记录已添加生成的主键
	 */
	public static function save($tableName, array $data) {
		$pk = self::getPk($tableName);

		$newRecords = [];
		foreach ($data as $key => $record) {
			// if the pk is set - update the record
			if (isset($record[$pk])) {
				self::updateByPk($tableName, $record[$pk], $record);
			}
			// if no pk is set, create the record later
			else {
				$newRecords[$key] = $data[$key];
			}
		}

		// insert the new records
		if ($newRecords) {
			$newIds = self::insert($tableName, $newRecords);
			foreach ($newIds as $key => $id) {
				$data[$key][$pk] = $id;
			}
		}

		return $data;
	}

	/**
	 * 全量替换记录：用新记录集合替换旧记录集合。
	 *
	 * 处理逻辑：
	 * 1. 遍历新记录，与旧记录比较：
	 *    - 新记录无主键 或 与旧记录不同：标记为需保存（新增或更新）
	 *    - 新旧相同：保持不变
	 * 2. 从旧记录集合中移除在新记录中存在的项，剩余的将被删除
	 * 3. 保存所有变更的记录（save）
	 * 4. 删除在新记录中不存在的旧记录
	 *
	 * Replaces the records given in $oldRecords with the ones in $newRecords.
	 *
	 * If a record with the same primary key as a new one already exists in the old records, the record is updated
	 * only if they are different. For new records the newly generated PK is added to the result. Old records that are
	 * not present in the new records are deleted.
	 *
	 * All of the records must have the primary key defined.
	 *
	 * @param string $tableName   表名
	 * @param array  $oldRecords  旧记录集合
	 * @param array  $newRecords  新记录集合
	 *
	 * @return array  新记录集合（新插入记录已添加生成的主键）
	 */
	public static function replace($tableName, array $oldRecords, array $newRecords) {
		$pk = self::getPk($tableName);
		$oldRecords = zbx_toHash($oldRecords, $pk);

		$modifiedRecords = [];
		foreach ($newRecords as $key => $record) {
			// if it's a new or modified record - save it later
			if (!isset($record[$pk]) || self::recordModified($tableName, $oldRecords[$record[$pk]], $record)) {
				$modifiedRecords[$key] = $record;
			}

			// remove the existing records from the collection, the remaining ones will be deleted
			if(isset($record[$pk])) {
				unset($oldRecords[$record[$pk]]);
			}
		}

		// save modified records
		if ($modifiedRecords) {
			$modifiedRecords = self::save($tableName, $modifiedRecords);

			// add the new IDs to the new records
			foreach ($modifiedRecords as $key => $record) {
				$newRecords[$key][$pk] = $record[$pk];
			}
		}

		// delete remaining records
		if ($oldRecords) {
			self::delete($tableName, [
				$pk => array_keys($oldRecords)
			]);
		}

		return $newRecords;
	}

	/**
	 * 比较两条记录是否不同。
	 *
	 * 仅比较两记录中共有的字段，将值转为字符串后严格比较。任一字段值不同即返回 true。
	 *
	 * Compares the fields, that are present in both records, and returns true if any of the values differ.
	 *
	 * @param string $tableName  表名
	 * @param array  $oldRecord  旧记录
	 * @param array  $newRecord  新记录
	 *
	 * @return bool  有差异返回 true
	 */
	public static function recordModified($tableName, array $oldRecord, array $newRecord) {
		foreach ($oldRecord as $field => $value) {
			if (self::hasField($tableName, $field)
					&& isset($newRecord[$field])
					&& (string) $value !== (string) $newRecord[$field]) {
				return true;
			}
		}

		return false;
	}

	/**
	 * 从数据库中删除数据。
	 *
	 * 使用与 update() 相同的三种策略选择逻辑：
	 * 1. 组合主键：直接按条件删除
	 * 2. 仅主键过滤：按主键分块删除
	 * 3. 其他条件：先 SELECT 获取主键，再按主键分块删除
	 *
	 * 用法示例：
	 *   DB::delete('items', ['itemid' => [1, 8, 6]]);
	 *   // DELETE FROM items WHERE itemid IN (1,8,6)
	 *
	 *   DB::delete('items', ['itemid' => [1], 'templateid' => [10, 21]]);
	 *   // DELETE FROM items WHERE itemid=1 AND templateid IN (10,21)
	 *
	 * Delete data from DB.
	 *
	 * Example:
	 * DB::delete('items', ['itemid' => [1, 8, 6]]);
	 * DELETE FROM items WHERE itemid IN (1,8,6)
	 *
	 * DB::delete('items', ['itemid' => [1], 'templateid' => [10, 21]]);
	 * DELETE FROM items WHERE itemid=1 AND templateid IN (10,21)
	 *
	 * @param string $table_name      表名
	 * @param array  $del_conditions  删除条件（字段名 => 值/值数组）
	 */
	public static function delete(string $table_name, array $del_conditions): void {
		$table_schema = self::getSchema($table_name);

		self::validateDelConditions($table_name, $table_schema, $del_conditions);

		if (self::hasCompositePk($table_schema)) {
			self::deleteByConditions($table_name, $del_conditions);
		}
		elseif (array_key_exists($table_schema['key'], $del_conditions) && count($del_conditions) == 1) {
			self::deleteByPkIds($table_name, $del_conditions);
		}
		else {
			self::deleteExistingRowsByPkIds($table_name, $del_conditions, $table_schema['key']);
		}
	}

	/**
	 * 验证删除操作的 WHERE 条件。
	 *
	 * 确保条件非空、字段名有效、值不为 null。同时对 ID 值排序防止死锁。
	 */
	private static function validateDelConditions(string $table_name, array $table_schema,
			array &$del_conditions): void {
		if (!$del_conditions) {
			self::exception(self::DBEXECUTE_ERROR,
				_s('Cannot perform delete statement on table "%1$s" without where condition.', $table_name)
			);
		}

		foreach ($del_conditions as $field => &$values) {
			if (!array_key_exists($field, $table_schema['fields']) || $values === null) {
				self::exception(self::DBEXECUTE_ERROR,
					_s('Incorrect field "%1$s" name or value in where statement for table "%2$s".', $field, $table_name)
				);
			}

			$values = zbx_toArray($values);
			// 对 ID 排序，防止死锁
			sort($values); // Sorting IDs to prevent deadlocks when two transactions depend on each other.
		}
		unset($values);
	}

	/**
	 * 检查表是否有组合主键（主键字段名中包含逗号）。
	 *
	 * @param array $table_schema  表的 schema 定义
	 * @return bool                是组合主键返回 true
	 */
	private static function hasCompositePk(array $table_schema): bool {
		return strpos($table_schema['key'], ',') !== false;
	}

	/**
	 * 删除策略 1：直接按条件删除（适用于组合主键表）。
	 */
	private static function deleteByConditions(string $table_name, array $del_conditions): void {
		$sql_where = [];

		foreach ($del_conditions as $field => $values) {
			$sql_where[] = dbConditionString($field, $values);
		}

		$sql = 'DELETE FROM '.$table_name.
			' WHERE '.implode(' AND ', $sql_where);

		if (!DBexecute($sql)) {
			self::exception(self::DBEXECUTE_ERROR, _s('SQL statement execution has failed "%1$s"', $sql));
		}
	}

	/**
	 * 删除策略 2：按主键 ID 分块删除。
	 *
	 * 当删除条件仅包含主键字段时使用，按 CHUNK_SIZE 分块执行 DELETE ... WHERE id IN (...)。
	 */
	private static function deleteByPkIds(string $table_name, array $del_conditions): void {
		$pk_field_name = key($del_conditions);

		$chunkids = [];

		foreach ($del_conditions[$pk_field_name] as $id) {
			$chunkids[] = $id;

			if (count($chunkids) == self::CHUNK_SIZE) {
				self::deleteByIdField($table_name, $pk_field_name, $chunkids);

				$chunkids = [];
			}
		}

		// 处理不足 CHUNK_SIZE 的剩余 ID
		if ($chunkids) {
			self::deleteByIdField($table_name, $pk_field_name, $chunkids);
		}
	}

	/**
	 * 删除策略 3：先查询符合条件的行获取主键，再按主键批量删除。
	 *
	 * 当 WHERE 条件不是纯主键过滤时使用。先 SELECT 获取所有符合条件行的主键，
	 * 然后按 CHUNK_SIZE 分块执行 DELETE，避免锁住过多行。
	 */
	private static function deleteExistingRowsByPkIds(string $table_name, array $del_conditions,
			string $pk_field_name): void {
		$options = [
			'output' => [$pk_field_name],
			'filter' => $del_conditions,
			'sortfield' => [$pk_field_name]
		];
		$resource = DBselect(self::makeSql($table_name, $options));

		$chunkids = [];

		while ($row = DBfetch($resource)) {
			$chunkids[] = $row[$pk_field_name];

			if (count($chunkids) == self::CHUNK_SIZE) {
				self::deleteByIdField($table_name, $pk_field_name, $chunkids);

				$chunkids = [];
			}
		}

		if ($chunkids) {
			self::deleteByIdField($table_name, $pk_field_name, $chunkids);
		}
	}

	/**
	 * 按 ID 字段执行单批次删除（内部方法，由策略方法按需调用）。
	 *
	 * @param string $table_name     表名
	 * @param string $id_field_name  ID 字段名
	 * @param array  $ids            要删除的 ID 列表
	 */
	private static function deleteByIdField(string $table_name, string $id_field_name, array $ids): void {
		$sql = 'DELETE FROM '.$table_name.
			' WHERE '.dbConditionId($id_field_name, $ids);

		if (!DBexecute($sql)) {
			self::exception(self::DBEXECUTE_ERROR, _s('SQL statement execution has failed "%1$s"', $sql));
		}
	}

	/**
	 * 根据 options 数组构建 SELECT SQL 语句。
	 *
	 * 支持的 options 键：
	 * - output: 要返回的字段数组
	 * - countOutput: 是否返回 COUNT(*) 行数
	 * - filter: 过滤条件（字段名 => 值）
	 * - search: 模糊搜索条件（字段名 => 搜索模式）
	 * - startSearch: 搜索是否匹配开头（true）还是任意位置（false）
	 * - searchByAny: 多个搜索条件用 OR（true）还是 AND（false）连接
	 * - sortfield: 排序字段数组
	 * - sortorder: 排序方向数组（ZBX_SORT_UP / ZBX_SORT_DOWN）
	 * - limit: 结果集限制
	 * - preservekeys: 是否用主键作为结果数组的键
	 *
	 * 还支持通过 {主键名}s 键直接传入主键 ID 列表（如 itemid 的 items）。
	 *
	 * @param string      $table_name  表名
	 * @param array       $options     查询选项（引用传递）
	 * @param string|null $table_alias 表别名
	 *
	 * @return string  完整的 SELECT SQL 语句
	 */
	public static function makeSql($table_name, array &$options, $table_alias = null) {
		$defaults = [
			'output' => [],
			'countOutput' => false,
			'filter' => [],
			'search' => [],
			'startSearch' => false,
			'searchByAny' => false,
			'sortfield' => [],
			'sortorder' => [],
			'limit' => null,
			'preservekeys' => false
		];

		if ($array_diff = array_diff_key($options, $defaults)) {
			unset($array_diff[self::getPk($table_name).'s']);
			if ($array_diff) {
				self::exception(self::SCHEMA_ERROR,
					vsprintf('%s: unsupported option "%s".', [__FUNCTION__, key($array_diff)])
				);
			}
		}

		$options = zbx_array_merge($defaults, $options);

		$sql_parts = self::createSelectQueryParts($table_name, $options, $table_alias);

		return 'SELECT '.implode(',', $sql_parts['select']).
				' FROM '.implode(',', $sql_parts['from']).
				($sql_parts['where'] ? ' WHERE '.implode(' AND ', $sql_parts['where']) : '').
				($sql_parts['order'] ? ' ORDER BY '.implode(',', $sql_parts['order']) : '');
	}

	/**
	 * 执行 SELECT 查询并返回结果。
	 *
	 * 通过 makeSql() 构建 SQL，执行查询后根据选项格式化结果：
	 * - countOutput 为 true 时仅返回行数
	 * - preservekeys 为 true 时以主键值作为结果数组的键
	 * - 默认以索引数组返回，仅包含 output 指定的字段
	 *
	 * @param string      $table_name  表名
	 * @param array       $options     查询选项（参见 makeSql）
	 * @param string|null $table_alias 表别名
	 *
	 * @return array  查询结果数组或行数
	 */
	public static function select($table_name, array $options, $table_alias = null) {
		$db_result = DBSelect(self::makeSql($table_name, $options, $table_alias), $options['limit']);

		if ($options['countOutput']) {
			return DBfetch($db_result)['rowscount'];
		}

		$result = [];
		$field_names = array_flip($options['output']);

		if ($options['preservekeys']) {
			$pk = self::getPk($table_name);

			while ($db_row = DBfetch($db_result)) {
				$result[$db_row[$pk]] = array_intersect_key($db_row, $field_names);
			}
		}
		else {
			while ($db_row = DBfetch($db_result)) {
				$result[] = array_intersect_key($db_row, $field_names);
			}
		}

		return $result;
	}

	/**
	 * Returns the table name with the table alias.
	 *
	 * @param string $table_name
	 * @param string $table_alias
	 *
	 * @return string
	 */
	private static function tableId($table_name, $table_alias = null) {
		return($table_alias !== null) ? $table_name.' '.$table_alias : $table_name;
	}

	/**
	 * Prepends the table alias to the given field name.
	 *
	 * @param string $field_name
	 * @param string $table_alias
	 *
	 * @return string
	 */
	private static function fieldId($field_name, $table_alias = null) {
		return ($table_alias !== null) ? $table_alias.'.'.$field_name : $field_name;
	}

	/**
	 * 将字段名转换为大写表达式，或替换为预计算的大写字段。
	 *
	 * 优化策略：对于 name 和 name_resolved 字段，如果表中存在对应的 *_upper 预计算字段
	 * （如 name_upper、name_resolved_upper），直接使用预计算字段以避免实时 UPPER() 函数调用；
	 * 否则使用 UPPER(field) 表达式。
	 *
	 * Convert field to uppercase or substitute it with its pre-upcased variant.
	 *
	 * @param string      $field_name   字段名
	 * @param string      $table_name   表名
	 * @param string|null $table_alias  表别名
	 *
	 * @return string  SQL 中的大写表达式
	 */
	public static function uppercaseField(string $field_name, string $table_name, ?string $table_alias = null): string {
		if ($table_alias === null) {
			$table_alias = $table_name;
		}

		if ($field_name === 'name' && self::hasField($table_name, 'name_upper')) {
			return $table_alias.'.name_upper';
		}

		if ($field_name === 'name_resolved' && self::hasField($table_name, 'name_resolved_upper')) {
			return $table_alias.'.name_resolved_upper';
		}

		return 'UPPER('.$table_alias.'.'.$field_name.')';
	}

	/**
	 * 将字段值转换为大写（用于 INSERT/UPDATE 时同步预计算的 _upper 字段）。
	 *
	 * 如果表中存在 name_resolved_upper 预计算字段，则自动将 name_resolved 的值包装为 UPPER() 调用。
	 *
	 * Convert field values to uppercase.
	 *
	 * @param string $table_name  表名
	 * @param array  $values      字段值数组（引用传递）
	 */
	public static function uppercaseValues(string $table_name, array &$values): void {
		if (array_key_exists('name_resolved', $values) && self::hasField($table_name, 'name_resolved_upper')) {
			$values['name_resolved_upper'] = 'UPPER('.$values['name_resolved'].')';
		}
	}

	/**
	 * 根据 options 构建 SQL 各部分的数组。
	 *
	 * SQL 构建按顺序分四步：
	 * 1. applyQueryOutputOptions: 构建 SELECT 子句（字段列表或 COUNT）
	 * 2. applyQueryFilterOptions: 构建 WHERE 子句（filter 条件 + 主键条件）
	 * 3. applyQuerySearchOptions: 追加搜索条件（LIKE 模糊匹配）
	 * 4. applyQuerySortOptions: 构建 ORDER BY 子句
	 *
	 * 返回包含 select、from、where、order 四个部分的数组。
	 *
	 * Builds an SQL parts array from the given options.
	 *
	 * @param string      $table_name  表名
	 * @param array       $options     查询选项
	 * @param string|null $table_alias 表别名
	 *
	 * @return array  包含 select/from/where/order 键的 SQL 部件数组
	 */
	private static function createSelectQueryParts($table_name, array $options, $table_alias = null) {
		$sql_parts = [
			'select' => [],
			'from' => [self::tableId($table_name, $table_alias)],
			'where' => [],
			'order' => []
		];

		// add output options
		$sql_parts = self::applyQueryOutputOptions($table_name, $options, $table_alias, $sql_parts);

		// add filter options
		$sql_parts = self::applyQueryFilterOptions($table_name, $options, $table_alias, $sql_parts);

		// add search options
		$sql_parts = self::applyQuerySearchOptions($table_name, $options, $table_alias, $sql_parts);

		// add sort options
		$sql_parts = self::applyQuerySortOptions($table_name, $options, $table_alias, $sql_parts);

		return $sql_parts;
	}

	/**
	 * 应用查询的输出选项（SELECT 子句构建）。
	 *
	 * - countOutput 为 true 时：SELECT COUNT(*) AS rowscount
	 * - 否则：SELECT 主键 + output 中指定的字段
	 *   注意：主键总是被自动加入 SELECT 列表，以确保后续操作能识别行
	 *
	 * Modifies the SQL parts to implement all of the output related options.
	 *
	 * @param string      $table_name   表名
	 * @param array       $options      查询选项
	 * @param string|null $table_alias  表别名
	 * @param array       $sql_parts    当前 SQL 部件数组
	 *
	 * @throws APIException
	 * @throws DBException
	 * @return array  更新后的 SQL 部件数组
	 */
	private static function applyQueryOutputOptions($table_name, array $options, $table_alias, array $sql_parts) {
		if ($options['countOutput']) {
			$sql_parts['select'][] = 'COUNT('.self::fieldId('*', $table_alias).') AS rowscount';
		}
		else {
			$table_schema = self::getSchema($table_name);
			$select = [];
			$select[self::fieldId(self::getPk($table_name), $table_alias)] = true;

			foreach ($options['output'] as $field_name) {
				if (!array_key_exists($field_name, $table_schema['fields'])) {
					self::exception(self::SCHEMA_ERROR,
						vsprintf('%s: field "%s.%s" does not exist.', [__FUNCTION__, $table_name, $field_name])
					);
				}

				$select[self::fieldId($field_name, $table_alias)] = true;
			}

			$sql_parts['select'] = array_keys($select);
		}

		return $sql_parts;
	}

	/**
	 * 应用查询的过滤选项（WHERE 子句构建）。
	 *
	 * 处理两种过滤方式：
	 * 1. 主键批量过滤：通过 {pk}s 选项（如 itemids）传入主键 ID 列表
	 *    - ID 类型用 dbConditionId（大整数 IN 条件）
	 *    - INT/UINT 类型用 dbConditionInt（整数 IN 条件）
	 *    - 其他类型用 dbConditionString（字符串 IN 条件）
	 * 2. 通用 filter 过滤：通过 filter 选项传入字段-值映射，委托 dbFilter() 处理
	 *
	 * Modifies the SQL parts to implement all the filter related options.
	 *
	 * @param string      $table_name   表名
	 * @param array       $options      查询选项
	 * @param string|null $table_alias  表别名
	 * @param array       $sql_parts    当前 SQL 部件数组
	 *
	 * @throws APIException
	 * @return array  更新后的 SQL 部件数组
	 */
	private static function applyQueryFilterOptions($table_name, array $options, $table_alias, array $sql_parts) {
		$table_schema = self::getSchema($table_name);
		$pk = self::getPk($table_name);
		$pk_option = $pk.'s';

		// pks
		if (array_key_exists($pk_option, $options)) {
			if (!is_array($options[$pk_option])) {
				$options[$pk_option] = [$options[$pk_option]];
			}

			$field_schema = $table_schema['fields'][$pk];
			$field_name = self::fieldId($pk, $table_alias);

			if ($field_schema['type'] & self::FIELD_TYPE_ID) {
				$sql_parts['where'][] = dbConditionId($field_name, $options[$pk_option]);
			}
			elseif ($field_schema['type'] & (self::FIELD_TYPE_INT | self::FIELD_TYPE_UINT)) {
				$sql_parts['where'][] = dbConditionInt($field_name, $options[$pk_option]);
			}
			else {
				$sql_parts['where'][] = dbConditionString($field_name, $options[$pk_option]);
			}
		}

		// filters
		if (is_array($options['filter'])) {
			$sql_parts = self::dbFilter($table_name, $options, $table_alias, $sql_parts);
		}

		return $sql_parts;
	}

	/**
	 * 应用查询的搜索选项（LIKE 模糊搜索条件）。
	 *
	 * 搜索特性：
	 * - startSearch: true 时搜索开头匹配（'value%'），false 时任意位置匹配（'%value%'）
	 * - searchByAny: true 时多个搜索条件用 OR 连接，false 时用 AND 连接
	 * - 搜索值中 !、%、_ 字符会被转义（LIKE 通配符转义）
	 * - 使用 UPPER() 进行大小写不敏感搜索
	 * - Oracle NCLOB 字段超长时自动分块拼接 TO_NCLOB()
	 *
	 * Modifies the SQL parts to implement all of the search related options.
	 *
	 * @param string      $table_name   表名
	 * @param array       $options      查询选项
	 * @param string|null $table_alias  表别名
	 * @param array       $sql_parts    当前 SQL 部件数组
	 *
	 * @throws APIException
	 * @throws DBException
	 * @return array  更新后的 SQL 部件数组
	 */
	private static function applyQuerySearchOptions($table_name, array $options, $table_alias, array $sql_parts) {
		global $DB;

		$table_schema = self::getSchema($table_name);

		$start = $options['startSearch'] ? '' : '%';
		$glue = $options['searchByAny'] ? ' OR ' : ' AND ';

		$search = [];

		foreach ($options['search'] as $field_name => $patterns) {
			if (!array_key_exists($field_name, $table_schema['fields'])) {
				self::exception(self::SCHEMA_ERROR,
					vsprintf('%s: field "%s.%s" does not exist.', [__FUNCTION__, $table_name, $field_name])
				);
			}

			$field_schema = $table_schema['fields'][$field_name];

			if (($field_schema['type'] & self::SUPPORTED_SEARCH_TYPES) == 0) {
				self::exception(self::SCHEMA_ERROR,
					vsprintf('%s: field "%s.%s" has an unsupported type.', [__FUNCTION__, $table_name, $field_name])
				);
			}

			if ($patterns === null) {
				continue;
			}

			foreach ((array) $patterns as $pattern) {
				// escaping parameter that is about to be used in LIKE statement
				$pattern = mb_strtoupper(strtr($pattern, ['!' => '!!', '%' => '!%', '_' => '!_']));
				$pattern = $start.$pattern.'%';

				if ($DB['TYPE'] == ZBX_DB_ORACLE && $field_schema['type'] & self::FIELD_TYPE_NCLOB
						&& strlen($pattern) > ORACLE_MAX_STRING_SIZE) {
					$chunks = zbx_dbstr(self::chunkMultibyteStr($pattern, ORACLE_MAX_STRING_SIZE));
					$pattern = 'TO_NCLOB('.implode(') || TO_NCLOB(', $chunks).')';
				}
				else {
					$pattern = zbx_dbstr($pattern);
				}

				$search[] = self::uppercaseField($field_name, $table_name, $table_alias).' LIKE '.$pattern." ESCAPE '!'";
			}
		}

		if ($search) {
			$sql_parts['where'][] = ($options['searchByAny'] && count($search) > 1)
				? '('.implode($glue, $search).')'
				: implode($glue, $search);
		}

		return $sql_parts;
	}

	/**
	 * 将 filter 选项中的条件转换为 SQL WHERE 子句。
	 *
	 * 根据字段类型选择不同的条件构建函数：
	 * - ID 类型：dbConditionId()
	 * - INT/UINT 类型：dbConditionInt()
	 * - 其他类型（CHAR/CUID/FLOAT）：dbConditionString()
	 *
	 * 多个 filter 条件用 AND 连接。值为 null 的过滤条件被跳过。
	 *
	 * Apply filter conditions to sql built query.
	 *
	 * @param string      $table_name   表名
	 * @param array       $options      查询选项
	 * @param string|null $table_alias  表别名
	 * @param array       $sql_parts    当前 SQL 部件数组
	 *
	 * @throws APIException
	 * @throws DBException
	 * @return array  更新后的 SQL 部件数组
	 */
	private static function dbFilter($table_name, $options, $table_alias, $sql_parts) {
		$table_schema = self::getSchema($table_name);
		$filter = [];

		foreach ($options['filter'] as $field_name => $value) {
			if (!array_key_exists($field_name, $table_schema['fields'])) {
				self::exception(self::SCHEMA_ERROR,
					vsprintf('%s: field "%s.%s" does not exist.', [__FUNCTION__, $table_name, $field_name])
				);
			}

			$field_schema = $table_schema['fields'][$field_name];

			if (($field_schema['type'] & self::SUPPORTED_FILTER_TYPES) == 0) {
				self::exception(self::SCHEMA_ERROR,
					vsprintf('%s: field "%s.%s" has an unsupported type.', [__FUNCTION__, $table_name, $field_name])
				);
			}

			if ($value === null) {
				continue;
			}

			if (!is_array($value)) {
				$value = [$value];
			}

			if ($field_schema['type'] & self::FIELD_TYPE_ID) {
				$filter[] = dbConditionId(self::fieldId($field_name, $table_alias), $value);
			}
			elseif ($field_schema['type'] & (self::FIELD_TYPE_INT | self::FIELD_TYPE_UINT)) {
				$filter[] = dbConditionInt(self::fieldId($field_name, $table_alias), $value);
			}
			else {
				$filter[] = dbConditionString(self::fieldId($field_name, $table_alias), $value);
			}
		}

		if ($filter) {
			$sql_parts['where'][] = implode(' AND ', $filter);
		}

		return $sql_parts;
	}

	/**
	 * 应用查询的排序选项（ORDER BY 子句构建）。
	 *
	 * 遍历 sortfield 数组，对每个字段检查是否存在对应的 sortorder。
	 * 排序方向由 ZBX_SORT_DOWN 常量控制，默认为升序（ASC）。
	 *
	 * Modifies the SQL parts to implement all of the sorting related options.
	 *
	 * @param string      $table_name   表名
	 * @param array       $options      查询选项
	 * @param string|null $table_alias  表别名
	 * @param array       $sql_parts    当前 SQL 部件数组
	 *
	 * @throws APIException
	 * @throws DBException
	 * @return array  更新后的 SQL 部件数组
	 */
	private static function applyQuerySortOptions($table_name, array $options, $table_alias, array $sql_parts) {
		$table_schema = self::getSchema($table_name);

		foreach ($options['sortfield'] as $index => $field_name) {
			if (!array_key_exists($field_name, $table_schema['fields'])) {
				self::exception(self::SCHEMA_ERROR,
					vsprintf('%s: field "%s.%s" does not exist.', [__FUNCTION__, $table_name, $field_name])
				);
			}

			$sortorder = '';
			if (array_key_exists($index, $options['sortorder']) && $options['sortorder'][$index] == ZBX_SORT_DOWN) {
				$sortorder = ' '.ZBX_SORT_DOWN;
			}

			$sql_parts['order'][] = self::fieldId($field_name, $table_alias).$sortorder;
		}

		return $sql_parts;
	}
}
