<?php
/**
 * 网络专线模块 — 数据库操作层
 *
 * 同时支持 PostgreSQL 和 MySQL。
 * 自动从 Zabbix 全局 $DB 配置检测数据库类型，生成对应 SQL 语法。
 *
 * 数据表（首次访问自动创建，独立于其他模块）：
 *   netline_fields  — 自定义字段定义
 *   netline_items   — 专线记录（仅 ID + 时间戳）
 *   netline_values  — EAV 模式字段值（级联删除）
 */

namespace Modules\ZabbixNetworkLine\Lib;

require_once __DIR__ . '/AuditLog.php';

class NetlinDb {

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

    private static function insertAndFetch(\PDO $pdo, string $table, array $columns, array $params): array {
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
        $q = $pdo->prepare("SELECT * FROM {$table} WHERE item_id=?");
        $q->execute([$id]);
        return $q->fetch();
    }

    private static function upsertSql(string $table): string {
        if (self::isPostgres()) {
            return "INSERT INTO {$table} (item_id,field_id,value) VALUES (:d,:f,:v) ON CONFLICT (item_id,field_id) DO UPDATE SET value=EXCLUDED.value";
        }
        return "INSERT INTO {$table} (item_id,field_id,value) VALUES (:d,:f,:v) ON DUPLICATE KEY UPDATE value=VALUES(value)";
    }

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

        $pdo->exec("CREATE TABLE IF NOT EXISTS netline_fields (
            field_id    {$serial} PRIMARY KEY,
            name        VARCHAR(128) NOT NULL,
            field_type  VARCHAR(16) NOT NULL DEFAULT 'text',
            sort_order  INTEGER NOT NULL DEFAULT 0,
            options     TEXT DEFAULT NULL,
            required    INTEGER NOT NULL DEFAULT 0,
            created_at  TIMESTAMP NOT NULL DEFAULT NOW()
        )");

        $pdo->exec("CREATE TABLE IF NOT EXISTS netline_items (
            item_id     {$serial} PRIMARY KEY,
            created_at  TIMESTAMP NOT NULL DEFAULT NOW(),
            updated_at  TIMESTAMP NOT NULL DEFAULT NOW()
        )");

        $pdo->exec("CREATE TABLE IF NOT EXISTS netline_values (
            value_id    {$serial} PRIMARY KEY,
            item_id     BIGINT NOT NULL,
            field_id    BIGINT NOT NULL,
            value       TEXT DEFAULT '',
            UNIQUE (item_id, field_id)
        )");

        // 外键约束
        if (self::isMysql()) {
            try {
                $pdo->exec("ALTER TABLE netline_values ADD CONSTRAINT fk_nv_item FOREIGN KEY (item_id) REFERENCES netline_items(item_id) ON DELETE CASCADE");
            } catch (\Throwable $e) {}
            try {
                $pdo->exec("ALTER TABLE netline_values ADD CONSTRAINT fk_nv_field FOREIGN KEY (field_id) REFERENCES netline_fields(field_id) ON DELETE CASCADE");
            } catch (\Throwable $e) {}
        } else {
            try {
                $pdo->exec("ALTER TABLE netline_values ADD CONSTRAINT fk_nv_item FOREIGN KEY (item_id) REFERENCES netline_items(item_id) ON DELETE CASCADE");
            } catch (\Throwable $e) {}
            try {
                $pdo->exec("ALTER TABLE netline_values ADD CONSTRAINT fk_nv_field FOREIGN KEY (field_id) REFERENCES netline_fields(field_id) ON DELETE CASCADE");
            } catch (\Throwable $e) {}
        }

        // UNIQUE(item_id, field_id) — ON CONFLICT 依赖此约束
        try {
            $pdo->exec("CREATE UNIQUE INDEX IF NOT EXISTS uk_nv_item_field ON netline_values (item_id, field_id)");
        } catch (\Throwable $e) {
            try {
                $pdo->exec("ALTER TABLE netline_values ADD CONSTRAINT uk_nv_item_field UNIQUE (item_id, field_id)");
            } catch (\Throwable $e2) {}
        }
        // 兼容已有旧表：直接添加 UNIQUE 约束
        try {
            $pdo->exec("ALTER TABLE netline_values ADD CONSTRAINT uk_nv_item_field_mig UNIQUE (item_id, field_id)");
        } catch (\Throwable $e) {}

        // 清理孤儿值 + 外键约束
        try { $pdo->exec("DELETE FROM netline_values WHERE item_id NOT IN (SELECT item_id FROM netline_items)"); } catch (\Throwable $e) {}
        try { $pdo->exec("ALTER TABLE netline_values ADD CONSTRAINT fk_nv_item_cascade FOREIGN KEY (item_id) REFERENCES netline_items(item_id) ON DELETE CASCADE"); } catch (\Throwable $e) {}

        // 配置表
        $pdo->exec("CREATE TABLE IF NOT EXISTS netline_config (
            key_name    VARCHAR(64) PRIMARY KEY,
            value       TEXT DEFAULT ''
        )");
        // 默认插入 fields_locked=false
        try {
            $pdo->exec("INSERT INTO netline_config (key_name, value) VALUES ('fields_locked', '0')");
        } catch (\Throwable $e) {}

        // 审计日志表
        \Modules\ZabbixNetworkLine\Lib\AuditLog::install();
    }

    // ══════════════════════════════════════
    //  自定义字段 CRUD
    // ══════════════════════════════════════

    public static function getFields(): array {
        $stmt = self::getPdo()->query("SELECT * FROM netline_fields ORDER BY sort_order, field_id");
        return $stmt->fetchAll();
    }

    public static function saveField(array $field): array {
        $pdo = self::getPdo();

        if (!empty($field['field_id'])) {
            $params = [
                'field_id'   => (int)$field['field_id'],
                'name'       => $field['name'],
                'field_type' => $field['field_type'] ?? 'text',
                'options'    => $field['options'] ?? null,
                'required'   => (int)($field['required'] ?? 0),
            ];
            if (self::isPostgres()) {
                $stmt = $pdo->prepare("UPDATE netline_fields SET name=:name, field_type=:field_type, options=:options, required=:required WHERE field_id=:field_id RETURNING *");
                $stmt->execute($params);
                return $stmt->fetch();
            }
            $stmt = $pdo->prepare("UPDATE netline_fields SET name=:name, field_type=:field_type, options=:options, required=:required WHERE field_id=:field_id");
            $stmt->execute($params);
            $q = $pdo->prepare("SELECT * FROM netline_fields WHERE field_id=?");
            $q->execute([(int)$field['field_id']]);
            return $q->fetch();
        }

        // 重名校验
        $exist = $pdo->prepare("SELECT COUNT(*) FROM netline_fields WHERE name=?");
        $exist->execute([$field['name']]);
        if ((int)$exist->fetchColumn() > 0) {
            throw new \RuntimeException("Field name '{$field['name']}' already exists");
        }

        $max = (int)$pdo->query("SELECT COALESCE(MAX(sort_order),-1) FROM netline_fields")->fetchColumn();
        return self::insertAndFetch($pdo, 'netline_fields',
            ['name', 'field_type', 'sort_order', 'options', 'required'],
            ['name' => $field['name'], 'field_type' => $field['field_type'] ?? 'text', 'sort_order' => $max + 1, 'options' => $field['options'] ?? null, 'required' => (int)($field['required'] ?? 0)]);
    }

    public static function deleteField(int $id): bool {
        $pdo = self::getPdo();
        $check = $pdo->prepare("SELECT COUNT(*) FROM netline_values WHERE field_id=? AND value IS NOT NULL AND value != ''");
        $check->execute([$id]);
        if ((int)$check->fetchColumn() > 0) {
            throw new \RuntimeException("无法删除：该字段存在非空数据");
        }
        $stmt = $pdo->prepare("DELETE FROM netline_fields WHERE field_id=?");
        $stmt->execute([$id]);
        return $stmt->rowCount() > 0;
    }

    public static function batchDeleteFields(array $ids): int {
        $pdo = self::getPdo();
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $check = $pdo->prepare("SELECT DISTINCT field_id FROM netline_values WHERE field_id IN ({$ph}) AND value IS NOT NULL AND value != ''");
        $check->execute($ids);
        $withData = $check->fetchAll(\PDO::FETCH_COLUMN);
        $deletable = array_diff($ids, $withData);
        if (empty($deletable)) return 0;
        $p = implode(',', array_fill(0, count($deletable), '?'));
        $stmt = self::getPdo()->prepare("DELETE FROM netline_fields WHERE field_id IN ({$p})");
        $stmt->execute($ids);
        return $stmt->rowCount();
    }

    public static function reorderFields(array $orderedIds): bool {
        $stmt = self::getPdo()->prepare("UPDATE netline_fields SET sort_order=? WHERE field_id=?");
        foreach ($orderedIds as $i => $id) $stmt->execute([$i, (int)$id]);
        return true;
    }

    public static function batchCreateFields(array $defs): array {
        $pdo = self::getPdo();

        // 加载已有字段名用于重名校验
        $existing = $pdo->query("SELECT name FROM netline_fields")->fetchAll(\PDO::FETCH_COLUMN);
        $existingNames = array_flip(array_map('strtolower', $existing));

        $max = (int)$pdo->query("SELECT COALESCE(MAX(sort_order),-1) FROM netline_fields")->fetchColumn();
        $created = [];

        $stmt = $pdo->prepare("INSERT INTO netline_fields (name,field_type,sort_order,options,required) VALUES (:n,:t,:o,:opt,:r)");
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
            $id = (int)$pdo->lastInsertId();
            $q = $pdo->prepare("SELECT * FROM netline_fields WHERE field_id=?");
            $q->execute([$id]);
            $created[] = $q->fetch();
        }

        return $created;
    }

    // ══════════════════════════════════════
    //  记录 CRUD
    // ══════════════════════════════════════

    public static function getItemCount(string $search = ''): int {
        $pdo = self::getPdo();
        $like = self::likeOp();

        if ($search === '') {
            return (int)$pdo->query("SELECT COUNT(*) FROM netline_items")->fetchColumn();
        }

        $stmt = $pdo->prepare("SELECT COUNT(DISTINCT i.item_id) FROM netline_items i LEFT JOIN netline_values fv ON i.item_id=fv.item_id WHERE fv.value {$like} :s");
        $stmt->execute(['s' => '%' . $search . '%']);
        return (int)$stmt->fetchColumn();
    }

    public static function getItems(array $params = []): array {
        $pdo = self::getPdo();

        $search    = $params['search'] ?? '';
        $sort      = $params['sort'] ?? 'item_id';
        $sortorder = strtoupper($params['sortorder'] ?? 'ASC');
        $limit     = $params['limit'] ?? 10;
        $offset    = $params['offset'] ?? 0;

        if (!in_array($sortorder, ['ASC', 'DESC'])) $sortorder = 'ASC';
        if (!in_array($sort, ['item_id', 'created_at', 'updated_at'])) $sort = 'item_id';

        $like = self::likeOp();

        $sql = "SELECT DISTINCT i.item_id, i.created_at, i.updated_at FROM netline_items i";
        $bindings = [];

        if ($search !== '') {
            $sql .= " LEFT JOIN netline_values fv ON i.item_id=fv.item_id WHERE fv.value {$like} :s";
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

        $ids = array_column($items, 'item_id');
        if (!empty($ids)) {
            $ph = implode(',', array_fill(0, count($ids), '?'));
            $fv = $pdo->prepare("SELECT item_id, field_id, value FROM netline_values WHERE item_id IN ({$ph})");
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

    public static function getItem(int $id): ?array {
        $pdo = self::getPdo();
        $stmt = $pdo->prepare("SELECT * FROM netline_items WHERE item_id=?");
        $stmt->execute([$id]);
        $d = $stmt->fetch();
        if (!$d) return null;

        $fv = $pdo->prepare("SELECT field_id, value FROM netline_values WHERE item_id=?");
        $fv->execute([$id]);
        $d['field_values'] = [];
        foreach ($fv->fetchAll() as $r) $d['field_values'][$r['field_id']] = $r['value'];
        return $d;
    }

    public static function saveItem(array $item): array {
        $pdo = self::getPdo();
        $fieldValues = $item['field_values'] ?? [];

        if (!empty($item['item_id'])) {
            if (self::isPostgres()) {
                $stmt = $pdo->prepare("UPDATE netline_items SET updated_at=NOW() WHERE item_id=:d RETURNING *");
                $stmt->execute(['d' => (int)$item['item_id']]);
                $saved = $stmt->fetch();
            } else {
                $stmt = $pdo->prepare("UPDATE netline_items SET updated_at=NOW() WHERE item_id=?");
                $stmt->execute([(int)$item['item_id']]);
                $q = $pdo->prepare("SELECT * FROM netline_items WHERE item_id=?");
                $q->execute([(int)$item['item_id']]);
                $saved = $q->fetch();
            }
        } else {
            if (self::isPostgres()) {
                $stmt = $pdo->prepare("INSERT INTO netline_items DEFAULT VALUES RETURNING *");
                $stmt->execute();
                $saved = $stmt->fetch();
            } else {
                $stmt = $pdo->prepare("INSERT INTO netline_items () VALUES ()");
                $stmt->execute();
                $id = (int)$pdo->lastInsertId();
                $q = $pdo->prepare("SELECT * FROM netline_items WHERE item_id=?");
                $q->execute([$id]);
                $saved = $q->fetch();
            }
        }

        if (!empty($fieldValues)) {
            foreach ($fieldValues as $fid => $val) {
                self::upsertValue($pdo, 'netline_values', (int)$saved['item_id'], (int)$fid, $val);
            }
        }

        $saved['field_values'] = $fieldValues;
        return $saved;
    }

    public static function deleteItem(int $id): bool {
        $stmt = self::getPdo()->prepare("DELETE FROM netline_items WHERE item_id=?");
        $stmt->execute([$id]);
        return $stmt->rowCount() > 0;
    }

    public static function batchDeleteItems(array $ids): int {
        $p = implode(',', array_fill(0, count($ids), '?'));
        $stmt = self::getPdo()->prepare("DELETE FROM netline_items WHERE item_id IN ({$p})");
        $stmt->execute($ids);
        return $stmt->rowCount();
    }

    public static function importItems(array $rows, array $fieldMap): array {
        $pdo = self::getPdo();
        $imported = 0;
        $errors   = [];

        $pdo->beginTransaction();
        try {
            foreach ($rows as $i => $row) {
                $sp = "nsp_{$i}";
                $pdo->exec("SAVEPOINT {$sp}");
                try {
                    if (self::isPostgres()) {
                        $stmt = $pdo->prepare("INSERT INTO netline_items DEFAULT VALUES RETURNING item_id");
                        $stmt->execute();
                    } else {
                        $stmt = $pdo->prepare("INSERT INTO netline_items () VALUES ()");
                        $stmt->execute();
                    }
                    $itemId = (int)$pdo->lastInsertId();
                    $hasData = false;

                    foreach ($row as $col => $value) {
                        $val = trim((string)$value);
                        $target = $fieldMap[$col] ?? null;
                        if ($target === null || $val === '' || !is_int($target)) continue;
                        self::upsertValue($pdo, 'netline_values', (int)$itemId, $target, $val);
                        $hasData = true;
                    }

                    if (!$hasData) {
                        $pdo->prepare("DELETE FROM netline_items WHERE item_id=?")->execute([$itemId]);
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

    public static function getConfig(string $key, string $default = ''): string {
        try {
            $stmt = self::getPdo()->prepare("SELECT value FROM netline_config WHERE key_name=?");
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
                $stmt = $pdo->prepare("INSERT INTO netline_config (key_name, value) VALUES (?, ?) ON CONFLICT (key_name) DO UPDATE SET value=EXCLUDED.value");
            } else {
                $stmt = $pdo->prepare("INSERT INTO netline_config (key_name, value) VALUES (?, ?) ON DUPLICATE KEY UPDATE value=?");
            }
            $stmt->execute(self::isMysql() ? [$key, $value, $value] : [$key, $value]);
            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }
}
