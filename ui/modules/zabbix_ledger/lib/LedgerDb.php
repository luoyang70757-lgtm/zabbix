<?php
/**
 * 设备台账模块 — 数据库操作层
 *
 * 同时支持 PostgreSQL 和 MySQL。
 * 自动从 Zabbix 全局 $DB 配置检测数据库类型，生成对应 SQL 语法。
 *
 * 数据表（首次访问自动创建）：
 *   ledger_fields       — 自定义字段定义
 *   ledger_devices      — 设备记录（仅 ID + 时间戳）
 *   ledger_field_values — EAV 模式字段值（级联删除）
 */

namespace Modules\ZabbixLedger\Lib;

require_once __DIR__ . '/AuditLog.php';

class LedgerDb {

    /** @var \PDO|null 共享的 PDO 数据库连接，单例复用 */
    private static ?\PDO $pdo = null;

    /** @var string|null 缓存数据库类型 */
    private static ?string $dbType = null;

    // ─────────────────────────────────────────────
    //  数据库类型检测
    // ─────────────────────────────────────────────

    public static function dbType(): string {
        if (self::$dbType === null) {
            global $DB;
            self::$dbType = isset($DB['TYPE']) && $DB['TYPE'] === 'MYSQL' ? 'MYSQL' : 'POSTGRESQL';
        }
        return self::$dbType;
    }

    public static function isMysql(): bool {
        return self::dbType() === 'MYSQL';
    }

    public static function isPostgres(): bool {
        return self::dbType() === 'POSTGRESQL';
    }

    // ─────────────────────────────────────────────
    //  SQL 语法适配
    // ─────────────────────────────────────────────

    private static function serialType(): string {
        return self::isMysql() ? 'BIGINT AUTO_INCREMENT' : 'BIGSERIAL';
    }

    private static function likeOp(): string {
        return self::isMysql() ? 'LIKE' : 'ILIKE';
    }

    /**
     * 执行 INSERT 并返回完整记录
     */
    private static function insertAndFetch(\PDO $pdo, string $table, array $columns, array $params, string $pk = 'field_id'): array {
        $cols = implode(',', $columns);
        $vals = implode(',', array_map(fn($c) => ":{$c}", $columns));
        if (self::isPostgres()) {
            $stmt = $pdo->prepare("INSERT INTO {$table} ({$cols}) VALUES ({$vals}) RETURNING *");
            $stmt->execute($params);
            return $stmt->fetch();
        }
        $stmt = $pdo->prepare("INSERT INTO {$table} ({$cols}) VALUES ({$vals})");
        $stmt->execute($params);
        $id = (int)$pdo->lastInsertId();
        $q = $pdo->prepare("SELECT * FROM {$table} WHERE {$pk}=?");
        $q->execute([$id]);
        return $q->fetch();
    }

    /**
     * 执行 UPDATE 并返回完整记录
     */
    private static function updateAndFetch(\PDO $pdo, string $table, array $columns, array $params, string $pk = 'field_id'): array {
        if (self::isPostgres()) {
            $set = implode(',', array_map(fn($c) => "{$c}=:{$c}", $columns));
            $sql = "UPDATE {$table} SET {$set} WHERE {$pk}=:{$pk} RETURNING *";
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            return $stmt->fetch();
        }
        // MySQL: UPDATE then SELECT
        $set = implode(',', array_map(fn($c) => "{$c}=:{$c}", $columns));
        $sql = "UPDATE {$table} SET {$set} WHERE {$pk}=:{$pk}";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $id = (int)$params[$pk];
        $q = $pdo->prepare("SELECT * FROM {$table} WHERE {$pk}=?");
        $q->execute([$id]);
        return $q->fetch();
    }

    private static function upsertValue(\PDO $pdo, string $table, int $deviceId, int $fieldId, string $value): void {
        $upd = $pdo->prepare("UPDATE {$table} SET value=? WHERE device_id=? AND field_id=?");
        $upd->execute([$value, $deviceId, $fieldId]);
        if ($upd->rowCount() === 0) {
            $ins = $pdo->prepare("INSERT INTO {$table} (device_id,field_id,value) VALUES (?,?,?)");
            $ins->execute([$deviceId, $fieldId, $value]);
        }
    }

    private static function upsertSql(string $table): string {
        if (self::isPostgres()) {
            return "INSERT INTO {$table} (device_id,field_id,value) VALUES (:d,:f,:v) ON CONFLICT (device_id,field_id) DO UPDATE SET value=EXCLUDED.value";
        }
        return "INSERT INTO {$table} (device_id,field_id,value) VALUES (:d,:f,:v) ON DUPLICATE KEY UPDATE value=VALUES(value)";
    }

    // ─────────────────────────────────────────────
    //  PDO 连接
    // ─────────────────────────────────────────────

    public static function getPdo(): \PDO {
        if (self::$pdo !== null) return self::$pdo;

        global $DB;

        $host     = $DB['SERVER'] ?? '127.0.0.1';
        $dbname   = $DB['DATABASE'] ?? 'zabbix';
        $user     = $DB['USER'] ?? 'zabbix';
        $password = $DB['PASSWORD'] ?? '';
        $schema   = $DB['SCHEMA'] ?? '';

        if (self::isMysql()) {
            $port = (!empty($DB['PORT']) && $DB['PORT'] !== '0') ? $DB['PORT'] : '3306';
            $dsn = "mysql:host={$host};port={$port};dbname={$dbname};charset=utf8";
            self::$pdo = new \PDO($dsn, $user, $password, [
                \PDO::ATTR_ERRMODE            => \PDO::ERRMODE_EXCEPTION,
                \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
                \PDO::ATTR_EMULATE_PREPARES   => false,
            ]);
        } else {
            $port = (!empty($DB['PORT']) && $DB['PORT'] !== '0') ? $DB['PORT'] : '5432';
            $dsn = "pgsql:host={$host};port={$port};dbname={$dbname}";
            self::$pdo = new \PDO($dsn, $user, $password, [
                \PDO::ATTR_ERRMODE            => \PDO::ERRMODE_EXCEPTION,
                \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
                \PDO::ATTR_EMULATE_PREPARES   => false,
            ]);
            if ($schema !== '') {
                self::$pdo->exec("SET search_path TO {$schema}, public");
            }
        }

        return self::$pdo;
    }

    // ─────────────────────────────────────────────
    //  自动建表
    // ─────────────────────────────────────────────

    public static function install(): void {
        $pdo = self::getPdo();
        $serial = self::serialType();

        $pdo->exec("CREATE TABLE IF NOT EXISTS ledger_fields (
            field_id    {$serial} PRIMARY KEY,
            name        VARCHAR(128) NOT NULL,
            field_type  VARCHAR(16) NOT NULL DEFAULT 'text',
            sort_order  INTEGER NOT NULL DEFAULT 0,
            options     TEXT DEFAULT NULL,
            required    INTEGER NOT NULL DEFAULT 0,
            mode        VARCHAR(16) NOT NULL DEFAULT 'offline',
            is_pk       INTEGER NOT NULL DEFAULT 0,
            created_at  TIMESTAMP NOT NULL DEFAULT NOW()
        )");

        // 兼容已有表：is_pk 列可能不存在
        try {
            $pdo->exec("ALTER TABLE ledger_fields ADD COLUMN IF NOT EXISTS is_pk INTEGER NOT NULL DEFAULT 0");
        } catch (\Throwable $e) {
            try {
                $pdo->exec("ALTER TABLE ledger_fields ADD COLUMN is_pk INTEGER NOT NULL DEFAULT 0");
            } catch (\Throwable $e2) {}
        }

        $pdo->exec("CREATE TABLE IF NOT EXISTS ledger_devices (
            device_id   {$serial} PRIMARY KEY,
            created_at  TIMESTAMP NOT NULL DEFAULT NOW(),
            updated_at  TIMESTAMP NOT NULL DEFAULT NOW()
        )");

        $pdo->exec("CREATE TABLE IF NOT EXISTS ledger_field_values (
            value_id    {$serial} PRIMARY KEY,
            device_id   BIGINT NOT NULL,
            field_id    BIGINT NOT NULL,
            value       TEXT DEFAULT '',
            UNIQUE (device_id, field_id)
        )");

        // 外键 + 唯一约束
        if (self::isMysql()) {
            try { $pdo->exec("ALTER TABLE ledger_field_values ADD CONSTRAINT fk_lv_device FOREIGN KEY (device_id) REFERENCES ledger_devices(device_id) ON DELETE CASCADE"); } catch (\Throwable $e) {}
            try { $pdo->exec("ALTER TABLE ledger_field_values ADD CONSTRAINT fk_lv_field FOREIGN KEY (field_id) REFERENCES ledger_fields(field_id) ON DELETE CASCADE"); } catch (\Throwable $e) {}
        } else {
            try { $pdo->exec("ALTER TABLE ledger_field_values ADD CONSTRAINT fk_lv_device FOREIGN KEY (device_id) REFERENCES ledger_devices(device_id) ON DELETE CASCADE"); } catch (\Throwable $e) {}
            try { $pdo->exec("ALTER TABLE ledger_field_values ADD CONSTRAINT fk_lv_field FOREIGN KEY (field_id) REFERENCES ledger_fields(field_id) ON DELETE CASCADE"); } catch (\Throwable $e) {}
        }
        try {
            $pdo->exec("CREATE UNIQUE INDEX IF NOT EXISTS uk_ldev_field ON ledger_field_values (device_id, field_id)");
        } catch (\Throwable $e) {
            try { $pdo->exec("ALTER TABLE ledger_field_values ADD CONSTRAINT uk_ldev_field UNIQUE (device_id, field_id)"); } catch (\Throwable $e2) {}
        }
        // 兼容已有旧表：直接添加 UNIQUE 约束
        try { $pdo->exec("ALTER TABLE ledger_field_values ADD CONSTRAINT uk_ldev_field_mig UNIQUE (device_id, field_id)"); } catch (\Throwable $e) {}

        // 清理孤儿值 + 外键约束
        try { $pdo->exec("DELETE FROM ledger_field_values WHERE device_id NOT IN (SELECT device_id FROM ledger_devices)"); } catch (\Throwable $e) {}
        try { $pdo->exec("ALTER TABLE ledger_field_values ADD CONSTRAINT fk_lv_device_cascade FOREIGN KEY (device_id) REFERENCES ledger_devices(device_id) ON DELETE CASCADE"); } catch (\Throwable $e) {}

        // 配置表
        $pdo->exec("CREATE TABLE IF NOT EXISTS ledger_config (
            key_name    VARCHAR(64) PRIMARY KEY,
            value       TEXT DEFAULT ''
        )");
        // 默认插入 fields_locked=false（仅首次）
        try {
            $pdo->exec("INSERT INTO ledger_config (key_name, value) VALUES ('fields_locked', '0')");
        } catch (\Throwable $e) {}

        // 审计日志表
        \Modules\ZabbixLedger\Lib\AuditLog::install();
    }

    // ══════════════════════════════════════
    //  自定义字段 CRUD
    // ══════════════════════════════════════

    /** 获取指定模式下的所有自定义字段，按 sort_order 排序 */
    public static function getFields(string $mode = 'offline'): array {
        $stmt = self::getPdo()->prepare('SELECT * FROM ledger_fields WHERE mode=? ORDER BY sort_order, field_id');
        $stmt->execute([$mode]);
        return $stmt->fetchAll();
    }

    /** 新增或更新字段，有 field_id 则更新，无则新增 */
    public static function saveField(array $field, string $mode = 'offline'): array {
        $pdo = self::getPdo();

        if (!empty($field['field_id'])) {
            return self::updateAndFetch($pdo, 'ledger_fields',
                ['name', 'field_type', 'options', 'required', 'is_pk', 'field_id'],
                [
                    'field_id'   => (int)$field['field_id'],
                    'name'       => $field['name'],
                    'field_type' => $field['field_type'] ?? 'text',
                    'options'    => $field['options'] ?? null,
                    'required'   => (int)($field['required'] ?? 0),
                    'is_pk'      => (int)($field['is_pk'] ?? 0),
                    ], 'field_id');
        }

        // 重名校验
        $exist = $pdo->prepare("SELECT COUNT(*) FROM ledger_fields WHERE name=? AND mode=?");
        $exist->execute([$field['name'], $mode]);
        if ((int)$exist->fetchColumn() > 0) {
            throw new \RuntimeException("Field name '{$field['name']}' already exists");
        }

        $max = (int)$pdo->query("SELECT COALESCE(MAX(sort_order),-1) FROM ledger_fields WHERE mode='{$mode}'")->fetchColumn();
        return self::insertAndFetch($pdo, 'ledger_fields',
            ['name', 'field_type', 'sort_order', 'options', 'required', 'is_pk', 'mode'],
            [
                'name'       => $field['name'],
                'field_type' => $field['field_type'] ?? 'text',
                'sort_order' => $max + 1,
                'options'    => $field['options'] ?? null,
                'required'   => (int)($field['required'] ?? 0),
                'is_pk'      => (int)($field['is_pk'] ?? 0),
                'mode'       => $mode,
            ], 'field_id');
    }

    /** 删除单个字段 */
    public static function deleteField(int $id): bool {
        $pdo = self::getPdo();
        $check = $pdo->prepare("SELECT COUNT(*) FROM ledger_field_values WHERE field_id=? AND value IS NOT NULL AND value != ''");
        $check->execute([$id]);
        if ((int)$check->fetchColumn() > 0) {
            throw new \RuntimeException("无法删除：该字段存在非空数据");
        }
        $stmt = $pdo->prepare('DELETE FROM ledger_fields WHERE field_id=?');
        $stmt->execute([$id]);
        return $stmt->rowCount() > 0;
    }

    /** 批量删除多个字段 */
    public static function batchDeleteFields(array $ids): int {
        $pdo = self::getPdo();
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $check = $pdo->prepare("SELECT DISTINCT field_id FROM ledger_field_values WHERE field_id IN ({$ph}) AND value IS NOT NULL AND value != ''");
        $check->execute($ids);
        $withData = $check->fetchAll(\PDO::FETCH_COLUMN);
        $deletable = array_diff($ids, $withData);
        if (empty($deletable)) return 0;
        $p = implode(',', array_fill(0, count($deletable), '?'));
        $stmt = $pdo->prepare("DELETE FROM ledger_fields WHERE field_id IN ({$p})");
        $stmt->execute(array_values($deletable));
        return $stmt->rowCount();
    }

    /** 重新排序字段 */
    public static function reorderFields(array $orderedIds, string $mode = 'offline'): bool {
        $stmt = self::getPdo()->prepare('UPDATE ledger_fields SET sort_order=? WHERE field_id=? AND mode=?');
        foreach ($orderedIds as $i => $id) $stmt->execute([$i, (int)$id, $mode]);
        return true;
    }

    /** 批量创建字段 */
    public static function batchCreateFields(array $defs, string $mode = 'offline'): array {
        $pdo = self::getPdo();

        // 加载已有字段名用于重名校验
        $stmt_existing = $pdo->prepare("SELECT name FROM ledger_fields WHERE mode=?");
        $stmt_existing->execute([$mode]);
        $existingNames = array_flip(array_map('strtolower', $stmt_existing->fetchAll(\PDO::FETCH_COLUMN)));

        $max = (int)$pdo->query("SELECT COALESCE(MAX(sort_order),-1) FROM ledger_fields WHERE mode='{$mode}'")->fetchColumn();
        $created = [];

        $stmt = $pdo->prepare("INSERT INTO ledger_fields (name,field_type,sort_order,options,required,is_pk,mode) VALUES (:n,:t,:o,:opt,:r,:is_pk,:mode)");
        foreach ($defs as $i => $d) {
            $name = $d['name'];
            if (isset($existingNames[strtolower($name)])) continue; // 跳过重名字段
            $stmt->execute([
                'n'         => $d['name'],
                't'         => $d['field_type'] ?? 'text',
                'o'         => $max + 1 + $i,
                'opt'       => $d['options'] ?? null,
                'r'         => (int)($d['required'] ?? 0),
                'is_pk'     => (int)($d['is_pk'] ?? 0),
                'mode'      => $mode,
            ]);
            $id = (int)$pdo->lastInsertId();
            $q = $pdo->prepare("SELECT * FROM ledger_fields WHERE field_id=?");
            $q->execute([$id]);
            $created[] = $q->fetch();
        }
        return $created;
    }

    // ══════════════════════════════════════
    //  设备 CRUD
    // ══════════════════════════════════════

    /** 获取设备总数，支持搜索过滤 */
    public static function getDeviceCount(string $search = ''): int {
        $pdo = self::getPdo();
        $like = self::likeOp();
        $where = [];
        $bindings = [];

        if ($search !== '') {
            $where[] = "fv.value {$like} :s";
            $bindings['s'] = '%' . $search . '%';
        }

        if (empty($where)) return (int)$pdo->query("SELECT COUNT(*) FROM ledger_devices")->fetchColumn();

        $sql = 'SELECT COUNT(DISTINCT d.device_id) FROM ledger_devices d';
        if ($search !== '') $sql .= ' LEFT JOIN ledger_field_values fv ON d.device_id=fv.device_id';
        $sql .= ' WHERE ' . implode(' AND ', $where);
        $stmt = $pdo->prepare($sql);
        $stmt->execute($bindings);
        return (int)$stmt->fetchColumn();
    }

    /**
     * 获取设备列表（分页 + 搜索 + 排序）
     */
    public static function getDevices(array $params = []): array {
        $pdo = self::getPdo();
        $like = self::likeOp();

        $search    = $params['search'] ?? '';
        $sort      = $params['sort'] ?? 'device_id';
        $sortorder = strtoupper($params['sortorder'] ?? 'ASC');
        $limit     = $params['limit'] ?? 10;
        $offset    = $params['offset'] ?? 0;

        if (!in_array($sortorder, ['ASC', 'DESC'])) $sortorder = 'ASC';
        if (!in_array($sort, ['device_id', 'created_at', 'updated_at'])) $sort = 'device_id';

        $sql = 'SELECT DISTINCT d.device_id, d.created_at, d.updated_at FROM ledger_devices d';
        $joins = [];
        $where = [];
        $bindings = [];

        if ($search !== '') {
            $joins[] = 'LEFT JOIN ledger_field_values fv ON d.device_id=fv.device_id';
            $where[] = "fv.value {$like} :s";
            $bindings['s'] = '%' . $search . '%';
        }

        $sql .= ' ' . implode(' ', $joins);
        if (!empty($where)) $sql .= ' WHERE ' . implode(' AND ', $where);
        $sql .= " ORDER BY d.{$sort} {$sortorder} LIMIT :l OFFSET :o";

        $stmt = $pdo->prepare($sql);
        foreach ($bindings as $k => $v) $stmt->bindValue($k, $v);
        $stmt->bindValue('l', (int)$limit, \PDO::PARAM_INT);
        $stmt->bindValue('o', (int)$offset, \PDO::PARAM_INT);
        $stmt->execute();
        $devices = $stmt->fetchAll();

        if (empty($devices)) return [];

        // 批量获取字段值
        $ids = array_column($devices, 'device_id');
        $map = [];
        if (!empty($ids)) {
            $ph = implode(',', array_fill(0, count($ids), '?'));
            $fv = $pdo->prepare("SELECT device_id, field_id, value FROM ledger_field_values WHERE device_id IN ({$ph})");
            $fv->execute($ids);
            foreach ($fv->fetchAll() as $r) $map[$r['device_id']][$r['field_id']] = $r['value'];
        }

        foreach ($devices as &$d) {
            $d['field_values'] = $map[$d['device_id']] ?? [];
        }
        unset($d);

        return $devices;
    }

    /** 获取单条设备记录 */
    public static function getDevice(int $id): ?array {
        $pdo = self::getPdo();
        $stmt = $pdo->prepare('SELECT * FROM ledger_devices WHERE device_id=?');
        $stmt->execute([$id]);
        $d = $stmt->fetch();
        if (!$d) return null;

        $fv = $pdo->prepare('SELECT field_id, value FROM ledger_field_values WHERE device_id=?');
        $fv->execute([$id]);
        $d['field_values'] = [];
        foreach ($fv->fetchAll() as $r) $d['field_values'][$r['field_id']] = $r['value'];
        return $d;
    }

    /** 新增或更新设备，同时保存自定义字段值 */
    public static function saveDevice(array $device): array {
        $pdo = self::getPdo();
        $fieldValues = $device['field_values'] ?? [];

        if (!empty($device['device_id'])) {
            $saved = self::updateAndFetch($pdo, 'ledger_devices',
                ['device_id'],
                ['device_id' => (int)$device['device_id']],
                'device_id');
        } else {
            if (self::isPostgres()) {
                $stmt = $pdo->prepare("INSERT INTO ledger_devices DEFAULT VALUES RETURNING *");
                $stmt->execute();
                $saved = $stmt->fetch();
            } else {
                $stmt = $pdo->prepare("INSERT INTO ledger_devices () VALUES ()");
                $stmt->execute();
                $id = (int)$pdo->lastInsertId();
                $q = $pdo->prepare("SELECT * FROM ledger_devices WHERE device_id=?");
                $q->execute([$id]);
                $saved = $q->fetch();
            }
        }

        if (!empty($fieldValues)) {
            foreach ($fieldValues as $fid => $val) {
                self::upsertValue($pdo, 'ledger_field_values', (int)$saved['device_id'], (int)$fid, $val);
            }
        }

        $saved['field_values'] = $fieldValues;
        return $saved;
    }

    /** 删除单条设备 */
    public static function deleteDevice(int $id): bool {
        $stmt = self::getPdo()->prepare('DELETE FROM ledger_devices WHERE device_id=?');
        $stmt->execute([$id]);
        return $stmt->rowCount() > 0;
    }

    /** 批量删除多条设备 */
    public static function batchDeleteDevices(array $ids): int {
        $p = implode(',', array_fill(0, count($ids), '?'));
        $stmt = self::getPdo()->prepare("DELETE FROM ledger_devices WHERE device_id IN ({$p})");
        $stmt->execute($ids);
        return $stmt->rowCount();
    }

    // ══════════════════════════════════════
    //  批量导入
    // ══════════════════════════════════════

    /**
     * 批量导入设备，支持主键去重
     * @return array ['imported' => int, 'skipped' => int, 'errors' => array]
     */
    public static function importDevices(array $rows, array $fieldMap): array {
        $pdo = self::getPdo();
        $imported = 0;
        $skipped  = 0;
        $errors   = [];

        // 查找主键字段
        $pkFieldId = null;
        try {
            $pkFieldId = (int)$pdo->query("SELECT field_id FROM ledger_fields WHERE is_pk=1 AND mode='offline' LIMIT 1")->fetchColumn();
        } catch (\Throwable $e) {}

        // 预加载 PK 值
        $existingPkValues = [];
        if ($pkFieldId > 0) {
            try {
                $stmt = $pdo->prepare("SELECT DISTINCT value FROM ledger_field_values WHERE field_id=? AND value IS NOT NULL AND value!=''");
                $stmt->execute([$pkFieldId]);
                foreach ($stmt->fetchAll(\PDO::FETCH_COLUMN) as $val) {
                    $existingPkValues[$val] = true;
                }
            } catch (\Throwable $e) { $pkFieldId = null; }
        }

        // 检查 PK 映射
        $pkMapColumn = null;
        if ($pkFieldId > 0) {
            foreach ($fieldMap as $col => $fid) {
                if ($fid === $pkFieldId) { $pkMapColumn = $col; break; }
            }
        }

        $pdo->beginTransaction();
        try {
            foreach ($rows as $i => $row) {
                $sp = "lsp_{$i}";
                $pdo->exec("SAVEPOINT {$sp}");
                try {
                    // PK 去重
                    if ($pkMapColumn !== null && isset($row[$pkMapColumn])) {
                        $pkVal = trim((string)$row[$pkMapColumn]);
                        if ($pkVal !== '' && isset($existingPkValues[$pkVal])) {
                            $errors[] = "Row " . ($i + 1) . ": duplicate PK value '" . substr($pkVal, 0, 80) . "', skipped";
                            $skipped++;
                            $pdo->exec("ROLLBACK TO SAVEPOINT {$sp}");
                            continue;
                        }
                    }

                    // 插入设备
                    if (self::isPostgres()) {
                        $stmt = $pdo->prepare("INSERT INTO ledger_devices DEFAULT VALUES RETURNING device_id");
                    } else {
                        $stmt = $pdo->prepare("INSERT INTO ledger_devices () VALUES ()");
                    }
                    $stmt->execute();
                    $deviceId = (int)$pdo->lastInsertId();
                    $hasData = false;

                    // 写入字段值
                    foreach ($row as $col => $value) {
                        $val = trim((string)$value);
                        $target = $fieldMap[$col] ?? null;
                        if ($target === null || $val === '' || !is_int($target)) continue;
                        self::upsertValue($pdo, 'ledger_field_values', (int)$deviceId, $target, $val);
                        $hasData = true;
                    }

                    if (!$hasData) {
                        $pdo->prepare("DELETE FROM ledger_devices WHERE device_id=?")->execute([$deviceId]);
                        $errors[] = "Row " . ($i + 1) . ": no mapped data, skipped";
                    } else {
                        $imported++;
                        if ($pkMapColumn !== null && isset($row[$pkMapColumn])) {
                            $pkVal = trim((string)$row[$pkMapColumn]);
                            if ($pkVal !== '') $existingPkValues[$pkVal] = true;
                        }
                    }
                } catch (\Throwable $e) {
                    $pdo->exec("ROLLBACK TO SAVEPOINT {$sp}");
                    $errors[] = "Row " . ($i + 1) . ": " . $e->getMessage();
                    continue;
                }
            }
            $pdo->commit();
        } catch (\Throwable $e) {
            $pdo->rollBack();
            $errors[] = $e->getMessage();
        }

        return ['imported' => $imported, 'skipped' => $skipped, 'errors' => $errors];
    }

    // ══════════════════════════════════════
    //  配置管理
    // ══════════════════════════════════════

    public static function getConfig(string $key, string $default = ''): string {
        try {
            $stmt = self::getPdo()->prepare("SELECT value FROM ledger_config WHERE key_name=?");
            $stmt->execute([$key]);
            $row = $stmt->fetch();
            return $row ? $row['value'] : $default;
        } catch (\Throwable $e) {
            return $default;
        }
    }

    public static function setConfig(string $key, string $value): bool {
        try {
            $pdo = self::getPdo();
            if (self::isPostgres()) {
                $stmt = $pdo->prepare("INSERT INTO ledger_config (key_name, value) VALUES (?, ?) ON CONFLICT (key_name) DO UPDATE SET value=EXCLUDED.value");
            } else {
                $stmt = $pdo->prepare("INSERT INTO ledger_config (key_name, value) VALUES (?, ?) ON DUPLICATE KEY UPDATE value=?");
            }
            $stmt->execute(self::isMysql() ? [$key, $value, $value] : [$key, $value]);
            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }
}
