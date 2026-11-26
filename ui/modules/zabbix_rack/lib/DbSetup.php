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

    private static $placeholderColumns = [
        'placeholderid' => 'bigint',
        'rackid' => 'bigint',
        'name' => 'varchar(100)',
        'type' => 'varchar(50)',
        'u_start' => 'int',
        'u_end' => 'int',
        'description' => 'text',
        'created_at' => 'timestamp',
        'updated_at' => 'timestamp'
    ];

    private static $deviceColumns = [
        'deviceid' => 'bigint',
        'name' => 'varchar(100)',
        'type' => 'varchar(50)',
        'description' => 'text',
        'created_at' => 'timestamp',
        'updated_at' => 'timestamp'
    ];

    private static $placementColumns = [
        'placementid' => 'bigint',
        'deviceid' => 'bigint',
        'rackid' => 'bigint',
        'u_start' => 'int',
        'u_end' => 'int',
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

                // 以下表为后续版本新增，单独确保存在
                $ensure = [
                    'rack_placeholder' => self::$placeholderColumns,
                    'rack_device' => self::$deviceColumns,
                    'rack_device_placement' => self::$placementColumns
                ];
                foreach ($ensure as $table => $columns) {
                    if (!self::tableExists($table)) {
                        self::createTables();
                    } else {
                        self::checkColumns($table, $columns);
                    }
                }

                // 旧版占位表数据迁移到「设备 + 位置」模型
                self::migrateLegacyPlaceholders();
            }
        } catch (\Exception $e) {
            error_log('DbSetup::checkTables error: '.$e->getMessage());
        }
    }

    /**
     * 把旧版 rack_placeholder 的记录迁移成 设备+位置
     *
     * 仅当存在旧数据且尚未迁移时执行一次。
     */
    private static function migrateLegacyPlaceholders(): void {
        if (!self::tableExists('rack_placeholder')) {
            return;
        }

        $row = DBfetch(DBselect('SELECT COUNT(*) AS cnt FROM rack_placeholder'));
        if (!$row || (int)$row['cnt'] === 0) {
            return;
        }

        try {
            $result = DBselect('SELECT placeholderid, rackid, name, type, u_start, u_end, description, created_at, updated_at FROM rack_placeholder');
            while ($ph = DBfetch($result)) {
                $now = $ph['created_at'] ?: date('Y-m-d H:i:s O');
                $deviceId = get_dbid('rack_device', 'deviceid');
                if ($deviceId <= 0) {
                    break;
                }
                DBexecute(
                    'INSERT INTO rack_device (deviceid, name, type, description, created_at, updated_at)'.
                    ' VALUES ('.(int)$deviceId.','.zbx_dbstr($ph['name']).','.zbx_dbstr($ph['type']).','.
                    zbx_dbstr((string)$ph['description']).','.zbx_dbstr($now).','.zbx_dbstr($now).')'
                );

                $placementId = get_dbid('rack_device_placement', 'placementid');
                if ($placementId <= 0) {
                    break;
                }
                DBexecute(
                    'INSERT INTO rack_device_placement (placementid, deviceid, rackid, u_start, u_end, description, created_at, updated_at)'.
                    ' VALUES ('.(int)$placementId.','.(int)$deviceId.','.(int)$ph['rackid'].','.
                    (int)$ph['u_start'].','.(int)$ph['u_end'].','.zbx_dbstr('').','.
                    zbx_dbstr($now).','.zbx_dbstr($now).')'
                );

                DBexecute('DELETE FROM rack_placeholder WHERE placeholderid='.(int)$ph['placeholderid']);
            }
            error_log('DbSetup::migrateLegacyPlaceholders - legacy placeholders converted');
        } catch (\Exception $e) {
            error_log('DbSetup::migrateLegacyPlaceholders error: '.$e->getMessage());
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

        DBexecute("CREATE TABLE IF NOT EXISTS rack_placeholder (
            placeholderid bigint DEFAULT 0 NOT NULL,
            rackid bigint DEFAULT 0 NOT NULL,
            name varchar(100) DEFAULT '' NOT NULL,
            type varchar(50) DEFAULT 'patch_panel' NOT NULL,
            u_start integer DEFAULT 1 NOT NULL,
            u_end integer DEFAULT 1 NOT NULL,
            description text DEFAULT '' NOT NULL,
            created_at timestamp with time zone,
            updated_at timestamp with time zone,
            PRIMARY KEY (placeholderid),
            FOREIGN KEY (rackid) REFERENCES rack_rack(rackid) ON DELETE CASCADE
        )");

        DBexecute("CREATE TABLE IF NOT EXISTS rack_device (
            deviceid bigint DEFAULT 0 NOT NULL,
            name varchar(100) DEFAULT '' NOT NULL,
            type varchar(50) DEFAULT 'patch_panel' NOT NULL,
            description text DEFAULT '' NOT NULL,
            created_at timestamp with time zone,
            updated_at timestamp with time zone,
            PRIMARY KEY (deviceid)
        )");

        DBexecute("CREATE TABLE IF NOT EXISTS rack_device_placement (
            placementid bigint DEFAULT 0 NOT NULL,
            deviceid bigint DEFAULT 0 NOT NULL,
            rackid bigint DEFAULT 0 NOT NULL,
            u_start integer DEFAULT 1 NOT NULL,
            u_end integer DEFAULT 1 NOT NULL,
            description text DEFAULT '' NOT NULL,
            created_at timestamp with time zone,
            updated_at timestamp with time zone,
            PRIMARY KEY (placementid),
            FOREIGN KEY (deviceid) REFERENCES rack_device(deviceid) ON DELETE CASCADE,
            FOREIGN KEY (rackid) REFERENCES rack_rack(rackid) ON DELETE CASCADE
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

        DBexecute("CREATE TABLE IF NOT EXISTS rack_placeholder (
            placeholderid bigint unsigned NOT NULL DEFAULT 0,
            rackid bigint unsigned NOT NULL DEFAULT 0,
            name varchar(100) NOT NULL DEFAULT '',
            type varchar(50) NOT NULL DEFAULT 'patch_panel',
            u_start int NOT NULL DEFAULT 1,
            u_end int NOT NULL DEFAULT 1,
            description text NOT NULL,
            created_at datetime DEFAULT NULL,
            updated_at datetime DEFAULT NULL,
            PRIMARY KEY (placeholderid),
            KEY rackid (rackid),
            FOREIGN KEY (rackid) REFERENCES rack_rack(rackid) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        DBexecute("CREATE TABLE IF NOT EXISTS rack_device (
            deviceid bigint unsigned NOT NULL DEFAULT 0,
            name varchar(100) NOT NULL DEFAULT '',
            type varchar(50) NOT NULL DEFAULT 'patch_panel',
            description text NOT NULL,
            created_at datetime DEFAULT NULL,
            updated_at datetime DEFAULT NULL,
            PRIMARY KEY (deviceid)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        DBexecute("CREATE TABLE IF NOT EXISTS rack_device_placement (
            placementid bigint unsigned NOT NULL DEFAULT 0,
            deviceid bigint unsigned NOT NULL DEFAULT 0,
            rackid bigint unsigned NOT NULL DEFAULT 0,
            u_start int NOT NULL DEFAULT 1,
            u_end int NOT NULL DEFAULT 1,
            description text NOT NULL,
            created_at datetime DEFAULT NULL,
            updated_at datetime DEFAULT NULL,
            PRIMARY KEY (placementid),
            KEY deviceid (deviceid),
            KEY rackid (rackid),
            FOREIGN KEY (deviceid) REFERENCES rack_device(deviceid) ON DELETE CASCADE,
            FOREIGN KEY (rackid) REFERENCES rack_rack(rackid) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }

    /**
     * 自动从 config.json 迁移数据到数据库
     * 当 rooms 表为空且 config.json 存在数据时触发
     *
     * @return bool 是否有数据被迁移
     */
    public static function autoMigrate(): bool {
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

        // 先算出待插入的条目；仅当确实有待迁移数据时才备份，避免每次请求都生成备份
        $now = date('Y-m-d H:i:s O');
        $migrated = 0;
        $skipped = 0;

        try {
            // 第1步：筛选出需要新增的机房，按“名称”去重（已存在则复用，不重复插入）
            $roomsToInsert = [];
            $roomIdMap = [];
            foreach ($config['rooms'] as $room) {
                $name = (string)($room['name'] ?? '');
                if ($name === '') {
                    continue;
                }

                $existingId = self::findRoomIdByName($name);
                if ($existingId > 0) {
                    $roomIdMap[$room['id'] ?? $name] = $existingId;
                    $skipped++;
                    continue;
                }

                $roomsToInsert[] = [$room, $name];
                // 新机房 ID 在真正插入时分配，先用名称占位映射
                $roomIdMap[$room['id'] ?? $name] = 0;
            }

            // 第2步：筛选出需要新增的机柜，按“机房+名称”去重
            $racksToInsert = [];
            foreach ($config['racks'] as $rack) {
                $name = (string)($rack['name'] ?? '');
                if ($name === '') {
                    continue;
                }

                $roomId = 0;
                if (!empty($rack['room_id']) && isset($roomIdMap[$rack['room_id']])) {
                    $roomId = $roomIdMap[$rack['room_id']];
                }
                elseif (!empty($rack['room_name'])) {
                    $roomId = self::findRoomIdByName((string)$rack['room_name']);
                }

                // 只有机房已确定时才用 DB 去重；新机房（roomId=0）的机柜随后插入
                if ($roomId > 0 && self::findRackId($roomId, $name) > 0) {
                    $skipped++;
                    continue;
                }

                $racksToInsert[] = [$rack, $name, $roomId];
            }

            if (!$roomsToInsert && !$racksToInsert) {
                return false;   // 无待迁移数据，不写备份也不改库
            }

            // 确实有待迁移数据，先备份现有数据
            self::backupExistingData();

            // 插入新机房
            foreach ($roomsToInsert as [$room, $name]) {
                $newRoomId = self::getOrCreateId('rack_room', 'roomid');
                DBexecute(
                    'INSERT INTO rack_room (roomid, name, description, created_at, updated_at)'.
                    ' VALUES ('.(int)$newRoomId.','.
                    zbx_dbstr($name).','.
                    zbx_dbstr($room['description'] ?? '').','.
                    zbx_dbstr($room['created_at'] ?? $now).','.
                    zbx_dbstr($room['updated_at'] ?? $now).')'
                );
                $roomIdMap[$room['id'] ?? $name] = $newRoomId;
                $migrated++;
            }

            // 插入新机柜（新机房的机柜需要用刚分配的 ID 重新解析）
            foreach ($racksToInsert as [$rack, $name, $roomId]) {
                if ($roomId === 0 && !empty($rack['room_id']) && isset($roomIdMap[$rack['room_id']])) {
                    $roomId = $roomIdMap[$rack['room_id']];
                }

                $newRackId = self::getOrCreateId('rack_rack', 'rackid');
                DBexecute(
                    'INSERT INTO rack_rack (rackid, roomid, name, height, description, created_at, updated_at)'.
                    ' VALUES ('.(int)$newRackId.','.
                    (int)$roomId.','.
                    zbx_dbstr($name).','.
                    (int)($rack['height'] ?? 42).','.
                    zbx_dbstr($rack['description'] ?? '').','.
                    zbx_dbstr($rack['created_at'] ?? $now).','.
                    zbx_dbstr($rack['updated_at'] ?? $now).')'
                );
                $migrated++;
            }

            error_log("DbSetup::autoMigrate - migrated $migrated records, skipped $skipped existing records");
        } catch (\Exception $e) {
            error_log('DbSetup::autoMigrate error: '.$e->getMessage());
            return false;
        }

        return $migrated > 0;
    }

    /**
     * 按名称查找机房 ID
     */
    private static function findRoomIdByName(string $name): int {
        $row = DBfetch(DBselect('SELECT roomid FROM rack_room WHERE name='.zbx_dbstr($name).' LIMIT 1'));
        return ($row && isset($row['roomid'])) ? (int)$row['roomid'] : 0;
    }

    /**
     * 按机房+名称查找机柜 ID
     */
    private static function findRackId(int $roomId, string $name): int {
        $row = DBfetch(DBselect(
            'SELECT rackid FROM rack_rack WHERE roomid='.(int)$roomId.' AND name='.zbx_dbstr($name).' LIMIT 1'
        ));
        return ($row && isset($row['rackid'])) ? (int)$row['rackid'] : 0;
    }

    /**
     * 迁移前把现有 rack_room / rack_rack 数据备份为 JSON
     *
     * 仅在库中已有数据时才生成；写入失败只记录日志，不阻断迁移。
     */
    private static function backupExistingData(): void {
        try {
            $rooms = [];
            $result = DBselect('SELECT roomid, name, description FROM rack_room');
            while ($row = DBfetch($result)) {
                $rooms[] = $row;
            }

            $racks = [];
            $result = DBselect('SELECT rackid, roomid, name, height, description FROM rack_rack');
            while ($row = DBfetch($result)) {
                $racks[] = $row;
            }

            $placeholders = [];
            if (self::tableExists('rack_placeholder')) {
                $result = DBselect('SELECT placeholderid, rackid, name, type, u_start, u_end, description FROM rack_placeholder');
                while ($row = DBfetch($result)) {
                    $placeholders[] = $row;
                }
            }

            $devices = [];
            if (self::tableExists('rack_device')) {
                $result = DBselect('SELECT deviceid, name, type, description FROM rack_device');
                while ($row = DBfetch($result)) {
                    $devices[] = $row;
                }
            }

            $placements = [];
            if (self::tableExists('rack_device_placement')) {
                $result = DBselect('SELECT placementid, deviceid, rackid, u_start, u_end, description FROM rack_device_placement');
                while ($row = DBfetch($result)) {
                    $placements[] = $row;
                }
            }

            if (!$rooms && !$racks && !$placeholders && !$devices && !$placements) {
                return;
            }

            $dir = dirname(__DIR__) . '/data/backup';
            if (!is_dir($dir)) {
                @mkdir($dir, 0775, true);
            }
            if (!is_dir($dir)) {
                error_log('DbSetup::backupExistingData - backup dir not writable, skipped');
                return;
            }

            $file = $dir.'/rack-backup-'.date('Ymd-His').'.json';
            $json = json_encode(
                [
                    'rooms' => $rooms,
                    'racks' => $racks,
                    'placeholders' => $placeholders,
                    'devices' => $devices,
                    'placements' => $placements
                ],
                JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT
            );
            if (@file_put_contents($file, $json) !== false) {
                error_log('DbSetup::backupExistingData - backup written to '.$file);
            }
        } catch (\Exception $e) {
            error_log('DbSetup::backupExistingData error: '.$e->getMessage());
        }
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
