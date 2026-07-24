<?php
/**
 * IP地址管理模块 — 数据库操作层
 *
 * 同时支持 PostgreSQL 和 MySQL。
 * 自动从 Zabbix 全局 $DB 配置检测数据库类型，生成对应 SQL 语法。
 *
 * 两个子页面使用完全独立的数据表：
 *   planning（IP总体规划）→ ipam_planning_*
 *   domain（IP域名管理）  → ipam_domain_*
 *
 * 数据表（首次访问自动创建）：
 *   {prefix}_fields       — 自定义字段定义
 *   {prefix}_items        — IP记录（仅 ID + 时间戳）
 *   {prefix}_values       — EAV 模式字段值（级联删除）
 */

namespace Modules\ZabbixIpam\Lib;

require_once __DIR__ . '/AuditLog.php';

class IpamDb {

    /** @var \PDO|null 共享的 PDO 数据库连接，单例复用 */
    private static ?\PDO $pdo = null;

    /** @var string|null 缓存数据库类型 */
    private static ?string $dbType = null;

    // ─────────────────────────────────────────────
    //  数据库类型检测
    // ─────────────────────────────────────────────

    /**
     * 获取数据库类型，从 Zabbix 全局 $DB 配置读取
     * @return string 'MYSQL' 或 'POSTGRESQL'
     */
    public static function dbType(): string {
        if (self::$dbType === null) {
            global $DB;
            self::$dbType = isset($DB['TYPE']) && $DB['TYPE'] === 'MYSQL' ? 'MYSQL' : 'POSTGRESQL';
        }
        return self::$dbType;
    }

    /** 是否为 MySQL */
    public static function isMysql(): bool {
        return self::dbType() === 'MYSQL';
    }

    /** 是否为 PostgreSQL */
    public static function isPostgres(): bool {
        return self::dbType() === 'POSTGRESQL';
    }

    // ─────────────────────────────────────────────
    //  SQL 语法适配器
    // ─────────────────────────────────────────────

    /** 自增主键类型 */
    private static function serialType(): string {
        return self::isMysql() ? 'BIGINT AUTO_INCREMENT' : 'BIGSERIAL';
    }

    /** 大小写不敏感 LIKE 运算符 */
    private static function likeOp(): string {
        return self::isMysql() ? 'LIKE' : 'ILIKE';
    }

    /**
     * 构建 INSERT 语句，兼容两数据库的 RETURNING 语法
     * @param  string $table   表名
     * @param  array  $columns 列名
     * @param  string $pk      主键列名（MySQL 需要回查）
     * @return string 完整 SQL
     */
    private static function insertSql(string $table, array $columns, string $pk = 'field_id'): string {
        $cols = implode(',', $columns);
        $vals = implode(',', array_map(fn($c) => ":{$c}", $columns));
        if (self::isPostgres()) {
            return "INSERT INTO {$table} ({$cols}) VALUES ({$vals}) RETURNING *";
        }
        return "INSERT INTO {$table} ({$cols}) VALUES ({$vals})";
    }

    /**
     * 构建 UPDATE 语句
     * @param  string $table   表名
     * @param  array  $columns 列名
     * @param  string $pk      主键列名（用于 WHERE）
     * @return string 完整 SQL
     */
    private static function updateSql(string $table, array $columns, string $pk = 'field_id'): string {
        $set = implode(',', array_map(fn($c) => "{$c}=:{$c}", $columns));
        if (self::isPostgres()) {
            return "UPDATE {$table} SET {$set} WHERE {$pk}=:{$pk} RETURNING *";
        }
        return "UPDATE {$table} SET {$set} WHERE {$pk}=:{$pk}";
    }

    /**
     * 执行 INSERT 并返回完整记录
     */
    private static function insertAndFetch(\PDO $pdo, string $table, array $columns, array $params, string $pk = 'field_id'): array {
        if (self::isPostgres()) {
            $sql = self::insertSql($table, $columns, $pk);
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            return $stmt->fetch();
        }

        // MySQL: INSERT then fetch
        $sql = self::insertSql($table, $columns, $pk);
        $stmt = $pdo->prepare($sql);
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
            $sql = self::updateSql($table, $columns, $pk);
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

    /**
     * 构建 UPSERT（INSERT ON CONFLICT / ON DUPLICATE KEY）
     */
    private static function upsertSql(string $table): string {
        if (self::isPostgres()) {
            return "INSERT INTO {$table} (item_id,field_id,value) VALUES (:d,:f,:v) ON CONFLICT (item_id,field_id) DO UPDATE SET value=EXCLUDED.value";
        }
        return "INSERT INTO {$table} (item_id,field_id,value) VALUES (:d,:f,:v) ON DUPLICATE KEY UPDATE value=VALUES(value)";
    }

    /**
     * 执行 UPSERT，先 UPDATE 后 INSERT（兼容无唯一约束的场景）
     */
    private static function upsertValue(\PDO $pdo, string $table, int $itemId, int $fieldId, string $value): void {
        $upd = $pdo->prepare("UPDATE {$table} SET value=? WHERE item_id=? AND field_id=?");
        $upd->execute([$value, $itemId, $fieldId]);
        if ($upd->rowCount() === 0) {
            $ins = $pdo->prepare("INSERT INTO {$table} (item_id,field_id,value) VALUES (?,?,?)");
            $ins->execute([$itemId, $fieldId, $value]);
        }
    }

    // ─────────────────────────────────────────────
    //  PDO 连接
    // ─────────────────────────────────────────────

    /**
     * 获取或创建 PDO 连接，自动适配 MySQL / PostgreSQL
     */
    public static function getPdo(): \PDO {
        if (self::$pdo !== null) {
            return self::$pdo;
        }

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
    //  表名映射
    // ─────────────────────────────────────────────

    /**
     * 根据 mode 返回对应的一组表名
     * @param  string $mode 'planning' | 'domain' | 'f5map'
     * @return object { fields, items, values }
     */
    private static function tables(string $mode): object {
        $prefix = match ($mode) {
            'domain' => 'ipam_domain',
            'f5map'  => 'ipam_f5map',
            default  => 'ipam_planning',
        };
        return (object)[
            'fields' => "{$prefix}_fields",
            'items'  => "{$prefix}_items",
            'values' => "{$prefix}_values",
        ];
    }

    // ─────────────────────────────────────────────
    //  自动建表
    // ─────────────────────────────────────────────

    /**
     * 自动创建数据表（幂等操作），支持 MySQL 和 PostgreSQL
     */
    public static function install(): void {
        $pdo = self::getPdo();
        $serial = self::serialType();

        foreach (['planning', 'domain', 'f5map'] as $mode) {
            $t = self::tables($mode);

            $fieldsTable = "CREATE TABLE IF NOT EXISTS {$t->fields} (
                field_id    {$serial} PRIMARY KEY,
                name        VARCHAR(128) NOT NULL,
                field_type  VARCHAR(16) NOT NULL DEFAULT 'text',
                sort_order  INTEGER NOT NULL DEFAULT 0,
                options     TEXT DEFAULT NULL,
                required    INTEGER NOT NULL DEFAULT 0,
                created_at  TIMESTAMP NOT NULL DEFAULT NOW()
            )";

            $itemsTable = "CREATE TABLE IF NOT EXISTS {$t->items} (
                item_id     {$serial} PRIMARY KEY,
                created_at  TIMESTAMP NOT NULL DEFAULT NOW(),
                updated_at  TIMESTAMP NOT NULL DEFAULT NOW()
            )";

            $valuesTable = "CREATE TABLE IF NOT EXISTS {$t->values} (
                value_id    {$serial} PRIMARY KEY,
                item_id     BIGINT NOT NULL,
                field_id    BIGINT NOT NULL,
                value       TEXT DEFAULT '',
                UNIQUE (item_id, field_id)
            )";

            $pdo->exec($fieldsTable);
            $pdo->exec($itemsTable);
            $pdo->exec($valuesTable);

            // MySQL: FK + UNIQUE via ALTER TABLE
            if (self::isMysql()) {
                try {
                    $pdo->exec("ALTER TABLE {$t->values} ADD CONSTRAINT fk_v_item FOREIGN KEY (item_id) REFERENCES {$t->items}(item_id) ON DELETE CASCADE");
                } catch (\Throwable $e) {}
                try {
                    $pdo->exec("ALTER TABLE {$t->values} ADD CONSTRAINT fk_v_field FOREIGN KEY (field_id) REFERENCES {$t->fields}(field_id) ON DELETE CASCADE");
                } catch (\Throwable $e) {}
            }

            // UNIQUE(item_id, field_id) — ON CONFLICT 依赖此约束
            try {
                $pdo->exec("CREATE UNIQUE INDEX IF NOT EXISTS uk_item_field ON {$t->values} (item_id, field_id)");
            } catch (\Throwable $e) {
                try {
                    $pdo->exec("ALTER TABLE {$t->values} ADD CONSTRAINT uk_item_field UNIQUE (item_id, field_id)");
                } catch (\Throwable $e2) {}
            }
            // 兼容已有旧表：直接添加 UNIQUE 约束（表已存在且缺少约束时）
            try {
                $pdo->exec("ALTER TABLE {$t->values} ADD CONSTRAINT uk_item_field_mig UNIQUE (item_id, field_id)");
            } catch (\Throwable $e) {}
        }

        // 清理孤儿值 + 外键约束
        foreach (['planning', 'domain', 'f5map'] as $mm) {
            $tt = self::tables($mm);
            try { $pdo->exec("DELETE FROM {$tt->values} WHERE item_id NOT IN (SELECT item_id FROM {$tt->items})"); } catch (\Throwable $e) {}
            try { $pdo->exec("ALTER TABLE {$tt->values} ADD CONSTRAINT fk_{$mm}_v_item FOREIGN KEY (item_id) REFERENCES {$tt->items}(item_id) ON DELETE CASCADE"); } catch (\Throwable $e) {}
            try { $pdo->exec("ALTER TABLE {$tt->values} ADD CONSTRAINT fk_{$mm}_v_field FOREIGN KEY (field_id) REFERENCES {$tt->fields}(field_id) ON DELETE CASCADE"); } catch (\Throwable $e) {}
        }

        // 配置表（所有模式共享同一份配置）
        $pdo->exec("CREATE TABLE IF NOT EXISTS ipam_config (
            key_name    VARCHAR(64) PRIMARY KEY,
            value       TEXT DEFAULT ''
        )");
        // 默认插入 fields_locked=false（仅首次）
        try {
            $pdo->exec("INSERT INTO ipam_config (key_name, value) VALUES ('fields_locked', '0')");
        } catch (\Throwable $e) {}

        // 审计日志表
        \Modules\ZabbixIpam\Lib\AuditLog::install();
    }

    // ══════════════════════════════════════
    //  自定义字段 CRUD
    // ══════════════════════════════════════

    /** 获取指定子页面的所有自定义字段，按 sort_order 排序 */
    public static function getFields(string $mode = 'planning'): array {
        $t = self::tables($mode);
        $stmt = self::getPdo()->query("SELECT * FROM {$t->fields} ORDER BY sort_order, field_id");
        return $stmt->fetchAll();
    }

    /** 新增或更新字段 */
    public static function saveField(array $field, string $mode = 'planning'): array {
        $pdo = self::getPdo();
        $t = self::tables($mode);

        if (!empty($field['field_id'])) {
            $params = [
                'field_id'   => (int)$field['field_id'],
                'name'       => $field['name'],
                'field_type' => $field['field_type'] ?? 'text',
                'options'    => $field['options'] ?? null,
                'required'   => (int)($field['required'] ?? 0),
            ];
            return self::updateAndFetch($pdo, $t->fields,
                ['name', 'field_type', 'options', 'required', 'field_id'],
                $params, 'field_id');
        }

        // 重名校验
        $exist = $pdo->prepare("SELECT COUNT(*) FROM {$t->fields} WHERE name=?");
        $exist->execute([$field['name']]);
        if ((int)$exist->fetchColumn() > 0) {
            throw new \RuntimeException("Field name '{$field['name']}' already exists");
        }

        $max = (int)$pdo->query("SELECT COALESCE(MAX(sort_order),-1) FROM {$t->fields}")->fetchColumn();
        $params = [
            'name'       => $field['name'],
            'field_type' => $field['field_type'] ?? 'text',
            'sort_order' => $max + 1,
            'options'    => $field['options'] ?? null,
            'required'   => (int)($field['required'] ?? 0),
        ];
        return self::insertAndFetch($pdo, $t->fields,
            ['name', 'field_type', 'sort_order', 'options', 'required'],
            $params, 'field_id');
    }

    /** 删除单个字段 */
    public static function deleteField(int $id, string $mode = 'planning'): bool {
        $t = self::tables($mode);
        $pdo = self::getPdo();

        // 检查是否有数据
        $check = $pdo->prepare("SELECT COUNT(*) FROM {$t->values} WHERE field_id=? AND value IS NOT NULL AND value != ''");
        $check->execute([$id]);
        if ((int)$check->fetchColumn() > 0) {
            throw new \RuntimeException("无法删除：该字段存在非空数据");
        }

        $stmt = $pdo->prepare("DELETE FROM {$t->fields} WHERE field_id=?");
        $stmt->execute([$id]);
        return $stmt->rowCount() > 0;
    }

    /** 批量删除多个字段 */
    public static function batchDeleteFields(array $ids, string $mode = 'planning'): int {
        $t = self::tables($mode);
        $pdo = self::getPdo();

        // 过滤掉有数据的字段
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $check = $pdo->prepare("SELECT DISTINCT field_id FROM {$t->values} WHERE field_id IN ({$ph}) AND value IS NOT NULL AND value != ''");
        $check->execute($ids);
        $withData = $check->fetchAll(\PDO::FETCH_COLUMN);
        $deletable = array_diff($ids, $withData);
        if (empty($deletable)) return 0;

        $p = implode(',', array_fill(0, count($deletable), '?'));
        $stmt = $pdo->prepare("DELETE FROM {$t->fields} WHERE field_id IN ({$p})");
        $stmt->execute(array_values($deletable));
        return $stmt->rowCount();
    }

    /** 重新排序字段 */
    public static function reorderFields(array $orderedIds, string $mode = 'planning'): bool {
        $t = self::tables($mode);
        $stmt = self::getPdo()->prepare("UPDATE {$t->fields} SET sort_order=? WHERE field_id=?");
        foreach ($orderedIds as $i => $id) $stmt->execute([$i, (int)$id]);
        return true;
    }

    /** 批量创建字段 */
    public static function batchCreateFields(array $defs, string $mode = 'planning'): array {
        $pdo = self::getPdo();
        $t = self::tables($mode);

        // 加载已有字段名用于重名校验
        $existing = $pdo->query("SELECT name FROM {$t->fields}")->fetchAll(\PDO::FETCH_COLUMN);
        $existingNames = array_flip(array_map('strtolower', $existing));

        $max = (int)$pdo->query("SELECT COALESCE(MAX(sort_order),-1) FROM {$t->fields}")->fetchColumn();
        $created = [];

        $stmt = $pdo->prepare("INSERT INTO {$t->fields} (name,field_type,sort_order,options,required) VALUES (:n,:t,:o,:opt,:r)");
        foreach ($defs as $i => $d) {
            $name = $d['name'];
            if (isset($existingNames[strtolower($name)])) continue; // 跳过重名字段
            $stmt->execute([
                'n'   => $d['name'],
                't'   => $d['field_type'] ?? 'text',
                'o'   => $max + 1 + $i,
                'opt' => $d['options'] ?? null,
                'r'   => (int)($d['required'] ?? 0),
            ]);
            if (self::isPostgres()) {
                // 不需要额外处理，但此处无法直接获取 RETURNING
                // 回查
                $id = (int)$pdo->lastInsertId();
            } else {
                $id = (int)$pdo->lastInsertId();
            }
            $q = $pdo->prepare("SELECT * FROM {$t->fields} WHERE field_id=?");
            $q->execute([$id]);
            $created[] = $q->fetch();
        }

        return $created;
    }

    // ══════════════════════════════════════
    //  IP记录 CRUD
    // ══════════════════════════════════════

    /** 获取记录总数，支持搜索过滤 */
    public static function getItemCount(string $mode = 'planning', string $search = ''): int {
        $pdo = self::getPdo();
        $t = self::tables($mode);
        $like = self::likeOp();

        if ($search === '') {
            return (int)$pdo->query("SELECT COUNT(*) FROM {$t->items}")->fetchColumn();
        }

        $sql = "SELECT COUNT(DISTINCT i.item_id) FROM {$t->items} i LEFT JOIN {$t->values} fv ON i.item_id=fv.item_id WHERE fv.value {$like} :s";
        $stmt = $pdo->prepare($sql);
        $stmt->execute(['s' => '%' . $search . '%']);
        return (int)$stmt->fetchColumn();
    }

    /**
     * 获取记录列表（分页 + 搜索 + 排序）
     */
    public static function getItems(array $params = []): array {
        $pdo = self::getPdo();

        $mode      = $params['mode'] ?? 'planning';
        $search    = $params['search'] ?? '';
        $sort      = $params['sort'] ?? 'item_id';
        $sortorder = strtoupper($params['sortorder'] ?? 'ASC');
        $limit     = $params['limit'] ?? 10;
        $offset    = $params['offset'] ?? 0;

        if (!in_array($sortorder, ['ASC', 'DESC'])) $sortorder = 'ASC';
        if (!in_array($sort, ['item_id', 'created_at', 'updated_at'])) $sort = 'item_id';

        $t = self::tables($mode);
        $like = self::likeOp();

        $sql = "SELECT DISTINCT i.item_id, i.created_at, i.updated_at FROM {$t->items} i";
        $bindings = [];

        if ($search !== '') {
            $sql .= " LEFT JOIN {$t->values} fv ON i.item_id=fv.item_id WHERE fv.value {$like} :s";
            $bindings['s'] = '%' . $search . '%';
        }

        $sql .= " ORDER BY i.{$sort} {$sortorder} LIMIT :l OFFSET :o";

        $stmt = $pdo->prepare($sql);
        foreach ($bindings as $k => $v) $stmt->bindValue($k, $v);
        $stmt->bindValue('l', (int)$limit, \PDO::PARAM_INT);
        $stmt->bindValue('o', (int)$offset, \PDO::PARAM_INT);
        $stmt->execute();
        $items = $stmt->fetchAll();

        if (empty($items)) return [];

        // 批量获取字段值
        $ids = array_column($items, 'item_id');
        if (!empty($ids)) {
            $ph = implode(',', array_fill(0, count($ids), '?'));
            $fv = $pdo->prepare("SELECT item_id, field_id, value FROM {$t->values} WHERE item_id IN ({$ph})");
            $fv->execute($ids);
            $map = [];
            foreach ($fv->fetchAll() as $r) $map[$r['item_id']][$r['field_id']] = $r['value'];
        }

        foreach ($items as &$d) {
            $d['field_values'] = $map[$d['item_id']] ?? [];
        }
        unset($d);

        return $items;
    }

    /** 获取单条记录 */
    public static function getItem(int $id, string $mode = 'planning'): ?array {
        $pdo = self::getPdo();
        $t = self::tables($mode);
        $stmt = $pdo->prepare("SELECT * FROM {$t->items} WHERE item_id=?");
        $stmt->execute([$id]);
        $d = $stmt->fetch();
        if (!$d) return null;

        $fv = $pdo->prepare("SELECT field_id, value FROM {$t->values} WHERE item_id=?");
        $fv->execute([$id]);
        $d['field_values'] = [];
        foreach ($fv->fetchAll() as $r) $d['field_values'][$r['field_id']] = $r['value'];
        return $d;
    }

    /** 新增或更新记录，同时保存自定义字段值（upsert） */
    public static function saveItem(array $item): array {
        $pdo = self::getPdo();
        $fieldValues = $item['field_values'] ?? [];
        $mode = $item['mode'] ?? 'planning';
        $t = self::tables($mode);

        if (!empty($item['item_id'])) {
            $saved = self::updateAndFetch($pdo, $t->items, ['item_id'], ['item_id' => (int)$item['item_id']], 'item_id');
        } else {
            if (self::isPostgres()) {
                $stmt = $pdo->prepare("INSERT INTO {$t->items} DEFAULT VALUES RETURNING *");
                $stmt->execute();
                $saved = $stmt->fetch();
            } else {
                $stmt = $pdo->prepare("INSERT INTO {$t->items} () VALUES ()");
                $stmt->execute();
                $id = (int)$pdo->lastInsertId();
                $q = $pdo->prepare("SELECT * FROM {$t->items} WHERE item_id=?");
                $q->execute([$id]);
                $saved = $q->fetch();
            }
        }

        if (!empty($fieldValues)) {
            foreach ($fieldValues as $fid => $val) {
                self::upsertValue($pdo, $t->values, (int)$saved['item_id'], (int)$fid, $val);
            }
        }

        $saved['field_values'] = $fieldValues;
        return $saved;
    }

    /** 删除单条记录 */
    public static function deleteItem(int $id, string $mode = 'planning'): bool {
        $t = self::tables($mode);
        $stmt = self::getPdo()->prepare("DELETE FROM {$t->items} WHERE item_id=?");
        $stmt->execute([$id]);
        return $stmt->rowCount() > 0;
    }

    /** 批量删除多条记录 */
    public static function batchDeleteItems(array $ids, string $mode = 'planning'): int {
        $t = self::tables($mode);
        $p = implode(',', array_fill(0, count($ids), '?'));
        $stmt = self::getPdo()->prepare("DELETE FROM {$t->items} WHERE item_id IN ({$p})");
        $stmt->execute($ids);
        return $stmt->rowCount();
    }

    /**
     * 批量导入记录（CSV / XLSX 数据）
     */
    public static function importItems(array $rows, array $fieldMap, string $mode = 'planning'): array {
        $pdo = self::getPdo();
        $t = self::tables($mode);
        $imported = 0;
        $errors   = [];



        $pdo->beginTransaction();
        try {
            foreach ($rows as $i => $row) {
                $sp = "isp_{$i}";
                $pdo->exec("SAVEPOINT {$sp}");
                try {
                    // INSERT item
                    if (self::isPostgres()) {
                        $stmt = $pdo->prepare("INSERT INTO {$t->items} DEFAULT VALUES RETURNING item_id");
                        $stmt->execute();
                    } else {
                        $stmt = $pdo->prepare("INSERT INTO {$t->items} () VALUES ()");
                        $stmt->execute();
                    }
                    $itemId = (int)$pdo->lastInsertId();
                    $hasData = false;

                    foreach ($row as $col => $value) {
                        $val = trim((string)$value);
                        $target = $fieldMap[$col] ?? null;
                        if ($target === null || $val === '' || !is_int($target)) continue;
                        self::upsertValue($pdo, $t->values, (int)$itemId, $target, $val);
                        $hasData = true;
                    }

                    if (!$hasData) {
                        $pdo->prepare("DELETE FROM {$t->items} WHERE item_id=?")->execute([$itemId]);
                        $errors[] = "Row " . ($i + 1) . ": no mapped data, skipped";
                    } else {
                        $imported++;
                    }
                } catch (\Throwable $e) {
                    $pdo->exec("ROLLBACK TO SAVEPOINT {$sp}");
                    $errors[] = "Row " . ($i + 1) . ": " . $e->getMessage();
                }
            }
            $pdo->commit();
        } catch (\Throwable $e) {
            $pdo->rollBack();
            $errors[] = $e->getMessage();
        }

        return ['imported' => $imported, 'errors' => $errors];
    }

    // ══════════════════════════════════════
    //  配置管理
    // ══════════════════════════════════════

    /**
     * 获取配置值
     */
    public static function getConfig(string $key, string $default = ''): string {
        try {
            $stmt = self::getPdo()->prepare("SELECT value FROM ipam_config WHERE key_name=?");
            $stmt->execute([$key]);
            $row = $stmt->fetch();
            return $row ? $row['value'] : $default;
        } catch (\Throwable $e) {
            return $default;
        }
    }

    /**
     * 设置配置值（UPSERT）
     */
    public static function setConfig(string $key, string $value): bool {
        try {
            $pdo = self::getPdo();
            if (self::isPostgres()) {
                $stmt = $pdo->prepare("INSERT INTO ipam_config (key_name, value) VALUES (?, ?) ON CONFLICT (key_name) DO UPDATE SET value=EXCLUDED.value");
            } else {
                $stmt = $pdo->prepare("INSERT INTO ipam_config (key_name, value) VALUES (?, ?) ON DUPLICATE KEY UPDATE value=?");
            }
            $stmt->execute(self::isMysql() ? [$key, $value, $value] : [$key, $value]);
            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }
}
