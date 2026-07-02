<?php
/**
 * 数据库安装和迁移工具
 * 兼容 MySQL / PostgreSQL，自动建表和字段，从 config.json 迁移旧数据
 *
 * 工作流程：
 * 1. Module::init() → checkTables() → 检测 rack_room 表是否存在
 * 2. 如果表不存在，根据 DB 类型执行对应的 CREATE TABLE SQL
 * 3. 如果表存在但缺少字段，执行 ALTER TABLE 补充
 * 4. autoMigrate() 在表就绪后将 config.json 中的数据导入 DB
 */

namespace Modules\ZabbixRack\Lib;

class DbSetup {

    // 需要创建的表定义（字段名 → 类型，用于版本升级检测）
    private static $roomColumns = [
        'roomid' => 'bigint',
        'name' => 'varchar(100)',
        'description' => 'text',
        'created_at' => 'timestamp',
        'updated_at' => 'timestamp'
    ];

    private static $rackColumns = [
        'rackid' => 'bigint',
        'roomid' => 'bigint',
        'name' => 'varchar(100)',
        'height' => 'int',
        'description' => 'text',
        'created_at' => 'timestamp',
        'updated_at' => 'timestamp'
    ];

    /**
     * 检查并创建数据库表（如果不存在）
     * 也会检查已有表是否缺少字段（升级兼容）
     */
    public static function checkTables(): void {
        try {
            if (!self::tableExists('rack_room')) {
                self::createTables();
            } else {
                // 表已存在，检查是否有新字段需要补充
                self::checkColumns('rack_room', self::$roomColumns);
                self::checkColumns('rack_rack', self::$rackColumns);
            }
        } catch (\Exception $e) {
            error_log('DbSetup::checkTables error: '.$e->getMessage());
        }
    }

    /**
     * 检查表是否存在（兼容 MySQL / PostgreSQL / Oracle）
     */
    private static function tableExists(string $tableName): bool {
        global $DB;

        try {
            switch ($DB['TYPE']) {
                case ZBX_DB_POSTGRESQL:
                    // information_schema.tables 默认只返回当前数据库中
                    // 用户有权限的表，无需过滤 table_catalog
                    $row = DBfetch(DBselect(
                        "SELECT 1 FROM information_schema.tables".
                        " WHERE table_name=".zbx_dbstr($tableName).
                        " AND table_schema=".zbx_dbstr($DB['SCHEMA'] ?: 'public')
                    ));
                    return (bool)$row;

                case ZBX_DB_MYSQL:
                default:
                    $row = DBfetch(DBselect("SHOW TABLES LIKE ".zbx_dbstr($tableName)));
                    return (bool)$row;
            }
        } catch (\Exception $e) {
            return false;
        }
    }

    /**
     * 检查并补充缺失的字段（升级兼容）
     */
    private static function checkColumns(string $tableName, array $columns): void {
        global $DB;

        try {
            $existingColumns = [];
            switch ($DB['TYPE']) {
                case ZBX_DB_POSTGRESQL:
                    $result = DBselect(
                        "SELECT column_name, data_type FROM information_schema.columns".
                        " WHERE table_name=".zbx_dbstr($tableName).
                        " AND table_schema=".zbx_dbstr($DB['SCHEMA'] ?: 'public')
                    );
                    while ($row = DBfetch($result)) {
                        $existingColumns[$row['column_name']] = $row['data_type'];
                    }
                    break;

                case ZBX_DB_MYSQL:
                default:
                    $result = DBselect("SHOW COLUMNS FROM ".$tableName);
                    while ($row = DBfetch($result)) {
                        $existingColumns[$row['Field']] = $row['Type'];
                    }
                    break;
            }

            // 检查是否有缺失的字段
            foreach ($columns as $colName => $colType) {
                if (!isset($existingColumns[$colName])) {
                    self::addColumn($tableName, $colName, $colType);
                }
            }
        } catch (\Exception $e) {
            error_log('DbSetup::checkColumns error: '.$e->getMessage());
        }
    }

    /**
     * 添加单个字段（升级兼容）
     */
    private static function addColumn(string $table, string $column, string $type): void {
        global $DB;

        if ($DB['TYPE'] == ZBX_DB_POSTGRESQL) {
            DBexecute("ALTER TABLE $table ADD COLUMN $column $type");
        } else {
            DBexecute("ALTER TABLE $table ADD $column $type");
        }
    }

    /**
     * 创建 rack_room 和 rack_rack 表
     */
    private static function createTables(): void {
        global $DB;

        try {
            if ($DB['TYPE'] == ZBX_DB_POSTGRESQL) {
                self::createPostgresqlTables();
            } elseif ($DB['TYPE'] == ZBX_DB_MYSQL) {
                self::createMysqlTables();
            } else {
                // 默认 PostgreSQL 语法
                self::createPostgresqlTables();
            }
        } catch (\Exception $e) {
            error_log('DbSetup::createTables error: '.$e->getMessage());
        }
    }

    /**
     * PostgreSQL 建表
     */
    private static function createPostgresqlTables(): void {
        DBexecute("CREATE TABLE IF NOT EXISTS rack_room (
            roomid bigint DEFAULT 0 NOT NULL,
            name varchar(100) DEFAULT '' NOT NULL,
            description text DEFAULT '' NOT NULL,
            created_at timestamp with time zone,
            updated_at timestamp with time zone,
            PRIMARY KEY (roomid)
        )");

        DBexecute("CREATE TABLE IF NOT EXISTS rack_rack (
            rackid bigint DEFAULT 0 NOT NULL,
            roomid bigint DEFAULT 0 NOT NULL,
            name varchar(100) DEFAULT '' NOT NULL,
            height integer DEFAULT 42 NOT NULL,
            description text DEFAULT '' NOT NULL,
            created_at timestamp with time zone,
            updated_at timestamp with time zone,
            PRIMARY KEY (rackid),
            FOREIGN KEY (roomid) REFERENCES rack_room(roomid) ON DELETE CASCADE
        )");
    }

    /**
     * MySQL 建表
     */
    private static function createMysqlTables(): void {
        DBexecute("CREATE TABLE IF NOT EXISTS rack_room (
            roomid bigint unsigned NOT NULL DEFAULT 0,
            name varchar(100) NOT NULL DEFAULT '',
            description text NOT NULL,
            created_at datetime DEFAULT NULL,
            updated_at datetime DEFAULT NULL,
            PRIMARY KEY (roomid)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        DBexecute("CREATE TABLE IF NOT EXISTS rack_rack (
            rackid bigint unsigned NOT NULL DEFAULT 0,
            roomid bigint unsigned NOT NULL DEFAULT 0,
            name varchar(100) NOT NULL DEFAULT '',
            height int NOT NULL DEFAULT 42,
            description text NOT NULL,
            created_at datetime DEFAULT NULL,
            updated_at datetime DEFAULT NULL,
            PRIMARY KEY (rackid),
            KEY roomid (roomid),
            FOREIGN KEY (roomid) REFERENCES rack_room(roomid) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }

    /**
     * 自动从 config.json 迁移数据到数据库
     * 当 rooms 表为空且 config.json 存在数据时触发
     *
     * @return bool 是否有数据被迁移
     */
    public static function autoMigrate(): bool {
        // 检查 DB 是否已有数据
        $row = DBfetch(DBselect('SELECT COUNT(*) AS cnt FROM rack_room'));
        if ($row && $row['cnt'] > 0) {
            return false; // 已有数据，无需迁移
        }

        // 读取 config.json
        $configFile = dirname(__DIR__) . '/data/config.json';
        if (!file_exists($configFile)) {
            return false;
        }

        $content = file_get_contents($configFile);
        if ($content === false) {
            return false;
        }

        $config = json_decode($content, true);
        if (!is_array($config) || !isset($config['rooms']) || !isset($config['racks'])) {
            return false;
        }

        $now = date('Y-m-d H:i:s O');
        $migrated = 0;

        try {
            // 第1步：迁移机房并建立旧ID → 新ID的映射
            $roomIdMap = [];
            foreach ($config['rooms'] as $room) {
                $newRoomId = self::getOrCreateId('rack_room', 'roomid');
                DBexecute(
                    'INSERT INTO rack_room (roomid, name, description, created_at, updated_at)'.
                    ' VALUES ('.(int)$newRoomId.','.
                    zbx_dbstr($room['name'] ?? '').','.
                    zbx_dbstr($room['description'] ?? '').','.
                    zbx_dbstr($room['created_at'] ?? $now).','.
                    zbx_dbstr($room['updated_at'] ?? $now).')'
                );
                $roomIdMap[$room['id']] = $newRoomId;
                $migrated++;
            }

            // 第2步：迁移机柜，通过映射找到正确的 roomid
            foreach ($config['racks'] as $rack) {
                $roomId = 0;
                if (!empty($rack['room_id']) && isset($roomIdMap[$rack['room_id']])) {
                    $roomId = $roomIdMap[$rack['room_id']];
                }

                $newRackId = self::getOrCreateId('rack_rack', 'rackid');
                DBexecute(
                    'INSERT INTO rack_rack (rackid, roomid, name, height, description, created_at, updated_at)'.
                    ' VALUES ('.(int)$newRackId.','.
                    (int)$roomId.','.
                    zbx_dbstr($rack['name'] ?? '').','.
                    (int)($rack['height'] ?? 42).','.
                    zbx_dbstr($rack['description'] ?? '').','.
                    zbx_dbstr($rack['created_at'] ?? $now).','.
                    zbx_dbstr($rack['updated_at'] ?? $now).')'
                );
                $migrated++;
            }

            error_log("DbSetup::autoMigrate - migrated $migrated records from config.json");
        } catch (\Exception $e) {
            error_log('DbSetup::autoMigrate error: '.$e->getMessage());
            return false;
        }

        return $migrated > 0;
    }

    /**
     * 获取新 ID（通过 get_dbid 或手动计算）
     */
    private static function getOrCreateId(string $table, string $field): int {
        // 先尝试用 get_dbid 从 ids 表获取
        $id = get_dbid($table, $field);
        if ($id > 0) {
            return (int)$id;
        }

        // 如果 get_dbid 返回 0（新表），获取当前最大 ID
        $row = DBfetch(DBselect('SELECT COALESCE(MAX('.$field.'), 0) + 1 AS nextid FROM '.$table));
        return $row ? (int)$row['nextid'] : 1;
    }
}
