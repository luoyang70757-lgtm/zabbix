<?php
/**
 * Spreadsheet Database Layer
 */

namespace Modules\ZabbixSpreadsheet\Lib;

class SpreadsheetDb {

    private static ?\PDO $pdo = null;
    private static ?string $dbType = null;

    public static function dbType(): string {
        if (self::$dbType === null) {
            global $DB;
            self::$dbType = isset($DB['TYPE']) && $DB['TYPE'] === 'MYSQL' ? 'MYSQL' : 'POSTGRESQL';
        }
        return self::$dbType;
    }

    public static function isMysql(): bool { return self::dbType() === 'MYSQL'; }
    public static function isPostgres(): bool { return self::dbType() === 'POSTGRESQL'; }

    private static function serialType(): string {
        return self::isMysql() ? 'BIGINT AUTO_INCREMENT' : 'BIGSERIAL';
    }

    private static function likeOp(): string {
        return self::isMysql() ? 'LIKE' : 'ILIKE';
    }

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

    public static function install(): void {
        $pdo = self::getPdo();
        $serial = self::serialType();

        $pdo->exec("CREATE TABLE IF NOT EXISTS spreadsheet_fields (
            field_id    {$serial} PRIMARY KEY,
            name        VARCHAR(128) NOT NULL,
            field_type  VARCHAR(16) NOT NULL DEFAULT 'text',
            sort_order  INTEGER NOT NULL DEFAULT 0,
            created_at  TIMESTAMP NOT NULL DEFAULT NOW()
        )");

        $pdo->exec("CREATE TABLE IF NOT EXISTS spreadsheet_rows (
            row_id      {$serial} PRIMARY KEY,
            created_at  TIMESTAMP NOT NULL DEFAULT NOW(),
            updated_at  TIMESTAMP NOT NULL DEFAULT NOW()
        )");

        $pdo->exec("CREATE TABLE IF NOT EXISTS spreadsheet_values (
            value_id    {$serial} PRIMARY KEY,
            row_id      BIGINT NOT NULL,
            field_id    BIGINT NOT NULL,
            value       TEXT DEFAULT '',
            UNIQUE (row_id, field_id)
        )");

        // Foreign keys
        foreach (['IF NOT EXISTS'] as $_) {
            try {
                $pdo->exec("ALTER TABLE spreadsheet_values ADD CONSTRAINT fk_sv_row FOREIGN KEY (row_id) REFERENCES spreadsheet_rows(row_id) ON DELETE CASCADE");
            } catch (\Throwable $e) {}
            try {
                $pdo->exec("ALTER TABLE spreadsheet_values ADD CONSTRAINT fk_sv_field FOREIGN KEY (field_id) REFERENCES spreadsheet_fields(field_id) ON DELETE CASCADE");
            } catch (\Throwable $e) {}
        }
    }

    // ── Fields ──

    public static function getFields(): array {
        $stmt = self::getPdo()->query("SELECT * FROM spreadsheet_fields ORDER BY sort_order, field_id");
        return $stmt->fetchAll();
    }

    public static function saveField(array $field): array {
        $pdo = self::getPdo();

        if (!empty($field['field_id'])) {
            $pdo->prepare("UPDATE spreadsheet_fields SET name=:name, field_type=:field_type WHERE field_id=:field_id")
                ->execute(['field_id' => (int)$field['field_id'], 'name' => $field['name'], 'field_type' => $field['field_type'] ?? 'text']);
            $q = $pdo->prepare("SELECT * FROM spreadsheet_fields WHERE field_id=?");
            $q->execute([(int)$field['field_id']]);
            return $q->fetch();
        }

        $max = (int)$pdo->query("SELECT COALESCE(MAX(sort_order),-1) FROM spreadsheet_fields")->fetchColumn();
        $pdo->prepare("INSERT INTO spreadsheet_fields (name, field_type, sort_order) VALUES (:n, :t, :o)")
            ->execute(['n' => $field['name'], 't' => $field['field_type'] ?? 'text', 'o' => $max + 1]);
        $id = (int)$pdo->lastInsertId();
        $q = $pdo->prepare("SELECT * FROM spreadsheet_fields WHERE field_id=?");
        $q->execute([$id]);
        return $q->fetch();
    }

    public static function deleteField(int $id): bool {
        $stmt = self::getPdo()->prepare("DELETE FROM spreadsheet_fields WHERE field_id=?");
        $stmt->execute([$id]);
        return $stmt->rowCount() > 0;
    }

    public static function reorderFields(array $orderedIds): bool {
        $stmt = self::getPdo()->prepare("UPDATE spreadsheet_fields SET sort_order=? WHERE field_id=?");
        foreach ($orderedIds as $i => $id) $stmt->execute([$i, (int)$id]);
        return true;
    }

    // ── Rows (CRUD) ──

    public static function getRowCount(): int {
        return (int)self::getPdo()->query("SELECT COUNT(*) FROM spreadsheet_rows")->fetchColumn();
    }

    public static function getRows(int $limit = 500, int $offset = 0, string $search = ''): array {
        $pdo = self::getPdo();
        $like = self::likeOp();

        if ($search !== '') {
            $stmt = $pdo->prepare("SELECT DISTINCT r.row_id, r.created_at, r.updated_at
                FROM spreadsheet_rows r
                LEFT JOIN spreadsheet_values v ON r.row_id=v.row_id
                WHERE v.value {$like} :s
                ORDER BY r.row_id ASC LIMIT :l OFFSET :o");
            $stmt->bindValue('s', "%{$search}%");
        } else {
            $stmt = $pdo->prepare("SELECT row_id, created_at, updated_at FROM spreadsheet_rows ORDER BY row_id ASC LIMIT :l OFFSET :o");
        }
        $stmt->bindValue('l', (int)$limit, \PDO::PARAM_INT);
        $stmt->bindValue('o', (int)$offset, \PDO::PARAM_INT);
        $stmt->execute();
        $rows = $stmt->fetchAll();

        if (empty($rows)) return [];

        $ids = array_column($rows, 'row_id');
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $fv = $pdo->prepare("SELECT row_id, field_id, value FROM spreadsheet_values WHERE row_id IN ({$ph})");
        $fv->execute($ids);
        $map = [];
        foreach ($fv->fetchAll() as $r) $map[$r['row_id']][$r['field_id']] = $r['value'];

        foreach ($rows as &$d) {
            $d['values'] = $map[$d['row_id']] ?? [];
        }
        unset($d);
        return $rows;
    }

    public static function saveRow(array $row): array {
        $pdo = self::getPdo();
        $fieldValues = $row['values'] ?? [];

        if (!empty($row['row_id'])) {
            $pdo->prepare("UPDATE spreadsheet_rows SET updated_at=NOW() WHERE row_id=?")->execute([(int)$row['row_id']]);
            $saved = ['row_id' => (int)$row['row_id']];
        } else {
            if (self::isPostgres()) {
                $stmt = $pdo->prepare("INSERT INTO spreadsheet_rows DEFAULT VALUES RETURNING row_id");
                $stmt->execute();
                $saved = $stmt->fetch();
            } else {
                $stmt = $pdo->prepare("INSERT INTO spreadsheet_rows () VALUES ()");
                $stmt->execute();
                $saved = ['row_id' => (int)$pdo->lastInsertId()];
            }
        }

        if (!empty($fieldValues)) {
            foreach ($fieldValues as $fid => $val) {
                $upd = $pdo->prepare("UPDATE spreadsheet_values SET value=? WHERE row_id=? AND field_id=?");
                $upd->execute([$val, (int)$saved['row_id'], (int)$fid]);
                if ($upd->rowCount() === 0) {
                    $ins = $pdo->prepare("INSERT INTO spreadsheet_values (row_id, field_id, value) VALUES (?,?,?)");
                    $ins->execute([(int)$saved['row_id'], (int)$fid, $val]);
                }
            }
        }

        $saved['values'] = $fieldValues;
        return $saved;
    }

    public static function deleteRow(int $id): bool {
        $stmt = self::getPdo()->prepare("DELETE FROM spreadsheet_rows WHERE row_id=?");
        $stmt->execute([$id]);
        return $stmt->rowCount() > 0;
    }

    public static function batchDeleteRows(array $ids): int {
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $stmt = self::getPdo()->prepare("DELETE FROM spreadsheet_rows WHERE row_id IN ({$ph})");
        $stmt->execute($ids);
        return $stmt->rowCount();
    }

    public static function importRows(array $rows, array $fieldMap): array {
        $pdo = self::getPdo();
        $imported = 0;
        $errors = [];

        $pdo->beginTransaction();
        try {
            foreach ($rows as $i => $row) {
                try {
                    if (self::isPostgres()) {
                        $stmt = $pdo->prepare("INSERT INTO spreadsheet_rows DEFAULT VALUES RETURNING row_id");
                        $stmt->execute();
                    } else {
                        $stmt = $pdo->prepare("INSERT INTO spreadsheet_rows () VALUES ()");
                        $stmt->execute();
                    }
                    $rowId = (int)$pdo->lastInsertId();
                    $hasData = false;

                    foreach ($row as $col => $value) {
                        $val = trim((string)$value);
                        $target = $fieldMap[$col] ?? null;
                        if ($target === null || $val === '' || !is_int($target)) continue;
                        $pdo->prepare("INSERT INTO spreadsheet_values (row_id, field_id, value) VALUES (?,?,?)")
                            ->execute([$rowId, $target, $val]);
                        $hasData = true;
                    }

                    if (!$hasData) {
                        $pdo->prepare("DELETE FROM spreadsheet_rows WHERE row_id=?")->execute([$rowId]);
                        $errors[] = "Row " . ($i + 1) . ": no mapped data, skipped";
                    } else {
                        $imported++;
                    }
                } catch (\Throwable $e) {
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
}
