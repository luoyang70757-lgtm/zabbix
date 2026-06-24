<?php
/**
 * 设备台账模块 — 数据库操作层
 *
 * 封装所有 PostgreSQL 数据库操作：建表、字段 CRUD、设备 CRUD、
 * 批量操作、导入导出。通过 Zabbix 全局 $DB 配置获取连接。
 *
 * 数据表（首次访问自动创建）：
 *   ledger_fields       — 自定义字段定义
 *   ledger_devices      — 设备记录（仅 ID + 时间戳）
 *   ledger_field_values — EAV 模式字段值（级联删除）
 */

namespace Modules\ZabbixLedger\Lib;

class LedgerDb {

    /** @var \PDO|null 共享的 PDO 数据库连接，单例复用 */
    private static ?\PDO $pdo = null;

    /**
     * 获取或创建到 Zabbix PostgreSQL 的 PDO 连接
     * 从全局 $DB 变量读取连接参数（由 zabbix.conf.php 设置）
     */
    public static function getPdo(): \PDO {
        // 已存在则直接返回，避免重复连接
        if (self::$pdo !== null) {
            return self::$pdo;
        }

        global $DB; // Zabbix 配置文件定义的数据库连接数组

        // 读取连接参数，未设置则使用默认值
        $host     = $DB['SERVER'] ?? '127.0.0.1';
        $port     = (!empty($DB['PORT']) && $DB['PORT'] !== '0') ? $DB['PORT'] : '5432';
        $dbname   = $DB['DATABASE'] ?? 'zabbix';
        $user     = $DB['USER'] ?? 'zabbix';
        $password = $DB['PASSWORD'] ?? '';
        $schema   = $DB['SCHEMA'] ?? '';

        // 构建 PDO DSN 连接字符串
        $dsn = "pgsql:host={$host};port={$port};dbname={$dbname}";

        // PDO 配置：异常模式 + 关联数组返回 + 禁用预处理模拟
        self::$pdo = new \PDO($dsn, $user, $password, [
            \PDO::ATTR_ERRMODE            => \PDO::ERRMODE_EXCEPTION,
            \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
            \PDO::ATTR_EMULATE_PREPARES   => false,
        ]);

        // 如果指定了 PostgreSQL schema，设置搜索路径
        if ($schema !== '') {
            self::$pdo->exec("SET search_path TO {$schema}, public");
        }

        return self::$pdo;
    }

    /**
     * 自动创建数据表（幂等操作，可重复调用）
     * 使用 IF NOT EXISTS 确保已有表不会被重建
     */
    public static function install(): void {
        $pdo = self::getPdo();

        // 自定义字段定义表：字段名、类型、排序、选项、是否必填、所属模式
        $pdo->exec('CREATE TABLE IF NOT EXISTS ledger_fields (
            field_id    BIGSERIAL PRIMARY KEY,
            name        VARCHAR(128) NOT NULL,
            field_type  VARCHAR(16) NOT NULL DEFAULT \'text\',
            sort_order  INTEGER NOT NULL DEFAULT 0,
            options     TEXT DEFAULT NULL,
            required    INTEGER NOT NULL DEFAULT 0,
            mode        VARCHAR(16) NOT NULL DEFAULT \'offline\',
            created_at  TIMESTAMP NOT NULL DEFAULT NOW()
        )');

        // 设备记录表：仅 ID + 时间戳，所有业务数据存储在 field_values 中
        $pdo->exec('CREATE TABLE IF NOT EXISTS ledger_devices (
            device_id   BIGSERIAL PRIMARY KEY,
            hostid      BIGINT DEFAULT NULL,
            created_at  TIMESTAMP NOT NULL DEFAULT NOW(),
            updated_at  TIMESTAMP NOT NULL DEFAULT NOW()
        )');

        // EAV 字段值表：device_id + field_id 唯一约束，外键级联删除
        $pdo->exec('CREATE TABLE IF NOT EXISTS ledger_field_values (
            value_id    BIGSERIAL PRIMARY KEY,
            device_id   BIGINT NOT NULL REFERENCES ledger_devices(device_id) ON DELETE CASCADE,
            field_id    BIGINT NOT NULL REFERENCES ledger_fields(field_id) ON DELETE CASCADE,
            value       TEXT DEFAULT \'\',
            UNIQUE(device_id, field_id)
        )');
    }

    // ══════════════════════════════════════
    //  自定义字段 CRUD
    // ══════════════════════════════════════

    /** 获取指定模式下的所有自定义字段，按 sort_order 排序 */
    public static function getFields(string $mode = 'offline'): array {
        $stmt = self::getPdo()->prepare('SELECT * FROM ledger_fields WHERE mode=? ORDER BY sort_order, field_id');
        $stmt->execute([$mode]);
        return $stmt->fetchAll(); // 返回关联数组
    }

    /** 新增或更新字段，有 field_id 则更新，无则新增 */
    public static function saveField(array $field, string $mode = 'offline'): array {
        $pdo = self::getPdo();

        if (!empty($field['field_id'])) {
            // 更新已有字段：只改名称、类型、选项、必填
            $stmt = $pdo->prepare('UPDATE ledger_fields SET name=:name, field_type=:field_type, options=:options, required=:required WHERE field_id=:field_id AND mode=:mode RETURNING *');
            $stmt->execute(['field_id' => (int)$field['field_id'], 'name' => $field['name'], 'field_type' => $field['field_type'] ?? 'text', 'options' => $field['options'] ?? null, 'required' => (int)($field['required'] ?? 0), 'mode' => $mode]);
        } else {
            // 新增字段：sort_order = 当前最大 + 1
            $max = (int)$pdo->query("SELECT COALESCE(MAX(sort_order),-1) FROM ledger_fields WHERE mode='{$mode}'")->fetchColumn();
            $stmt = $pdo->prepare('INSERT INTO ledger_fields (name,field_type,sort_order,options,required,mode) VALUES (:name,:type,:ord,:opt,:req,:mode) RETURNING *');
            $stmt->execute(['name' => $field['name'], 'type' => $field['field_type'] ?? 'text', 'ord' => $max + 1, 'opt' => $field['options'] ?? null, 'req' => (int)($field['required'] ?? 0), 'mode' => $mode]);
        }
        return $stmt->fetch(); // RETURNING * 返回完整记录
    }

    /** 删除单个字段，外键级联自动删除关联的 field_values */
    public static function deleteField(int $id): bool {
        $stmt = self::getPdo()->prepare('DELETE FROM ledger_fields WHERE field_id=?');
        $stmt->execute([$id]);
        return $stmt->rowCount() > 0;
    }

    /** 批量删除多个字段 */
    public static function batchDeleteFields(array $ids): int {
        $p = implode(',', array_fill(0, count($ids), '?')); // 生成占位符 ?,?,?
        $stmt = self::getPdo()->prepare("DELETE FROM ledger_fields WHERE field_id IN ({$p})");
        $stmt->execute($ids);
        return $stmt->rowCount();
    }

    /** 重新排序字段，为每个 ID 分配新的 sort_order */
    public static function reorderFields(array $orderedIds): bool {
        $stmt = self::getPdo()->prepare('UPDATE ledger_fields SET sort_order=? WHERE field_id=?');
        foreach ($orderedIds as $i => $id) $stmt->execute([$i, (int)$id]);
        return true;
    }

    /** 批量创建字段，一次 SQL 调用创建多条 */
    public static function batchCreateFields(array $defs, string $mode = 'offline'): array {
        $pdo = self::getPdo();
        $max = (int)$pdo->query("SELECT COALESCE(MAX(sort_order),-1) FROM ledger_fields WHERE mode='{$mode}'")->fetchColumn();
        $stmt = $pdo->prepare('INSERT INTO ledger_fields (name,field_type,sort_order,options,required,mode) VALUES (:n,:t,:o,:opt,:r,:mode) RETURNING *');
        $created = [];
        foreach ($defs as $i => $d) {
            $stmt->execute(['n' => $d['name'], 't' => $d['field_type'] ?? 'text', 'o' => $max + 1 + $i, 'opt' => $d['options'] ?? null, 'r' => (int)($d['required'] ?? 0), 'mode' => $mode]);
            $created[] = $stmt->fetch();
        }
        return $created;
    }

    // ══════════════════════════════════════
    //  设备 CRUD
    // ══════════════════════════════════════

    /** 获取设备总数，支持搜索过滤 */
    public static function getDeviceCount(string $search = '', ?bool $online = null): int {
        $pdo = self::getPdo();
        $where = [];
        $bindings = [];

        if ($online === true) $where[] = 'd.hostid IS NOT NULL';        // 在线设备
        elseif ($online === false) $where[] = 'd.hostid IS NULL';      // 离线设备

        if ($search !== '') {
            $where[] = 'fv.value ILIKE :s';                             // 模糊搜索
            $bindings['s'] = '%' . $search . '%';
        }

        if (empty($where)) return (int)$pdo->query('SELECT COUNT(*) FROM ledger_devices')->fetchColumn();

        $sql = 'SELECT COUNT(DISTINCT d.device_id) FROM ledger_devices d';
        if ($search !== '') $sql .= ' LEFT JOIN ledger_field_values fv ON d.device_id=fv.device_id';
        $sql .= ' WHERE ' . implode(' AND ', $where);
        $stmt = $pdo->prepare($sql);
        $stmt->execute($bindings);
        return (int)$stmt->fetchColumn();
    }

    /**
     * 获取设备列表（分页 + 搜索 + 排序）
     * 分两次查询：先取设备，再批量取字段值（避免 N+1 问题）
     */
    public static function getDevices(array $params = []): array {
        $pdo = self::getPdo();

        // 解析参数，设置默认值
        $search    = $params['search'] ?? '';
        $online    = $params['online'] ?? null;
        $groupid   = $params['groupid'] ?? null;
        $sort      = $params['sort'] ?? 'device_id';
        $sortorder = strtoupper($params['sortorder'] ?? 'DESC');
        $limit     = $params['limit'] ?? 10;
        $offset    = $params['offset'] ?? 0;

        // 校验排序参数
        if (!in_array($sortorder, ['ASC', 'DESC'])) $sortorder = 'DESC';
        if (!in_array($sort, ['device_id', 'created_at', 'updated_at'])) $sort = 'device_id';

        // 构建 SQL 查询
        $sql = 'SELECT DISTINCT d.device_id, d.hostid, d.created_at, d.updated_at FROM ledger_devices d';
        $joins = [];
        $where = [];
        $bindings = [];

        if ($online === true) $where[] = 'd.hostid IS NOT NULL';
        elseif ($online === false) $where[] = 'd.hostid IS NULL';

        if ($search !== '') {
            $joins[] = 'LEFT JOIN ledger_field_values fv ON d.device_id=fv.device_id';
            $where[] = 'fv.value ILIKE :s';
            $bindings['s'] = '%' . $search . '%';
        }

        if ($groupid) {
            $joins[] = 'JOIN hosts_groups hg ON d.hostid=hg.hostid';
            $where[] = 'hg.groupid=:gid';
            $bindings['gid'] = (int)$groupid;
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

        if (empty($devices)) return []; // 无数据直接返回

        // 批量获取字段值 — 一次查询代替 N 次
        $ids = array_column($devices, 'device_id');
        if (!empty($ids)) {
            $ph = implode(',', array_fill(0, count($ids), '?'));
            $fv = $pdo->prepare("SELECT device_id, field_id, value FROM ledger_field_values WHERE device_id IN ({$ph})");
            $fv->execute($ids);
            $map = [];
            foreach ($fv->fetchAll() as $r) $map[$r['device_id']][$r['field_id']] = $r['value'];
        }

        // 批量获取关联的 Zabbix 主机信息
        $hostIds = array_filter(array_column($devices, 'hostid'));
        $hostMap = [];
        if (!empty($hostIds)) {
            $ph2 = implode(',', array_fill(0, count($hostIds), '?'));
            $hs = $pdo->prepare("SELECT h.hostid, h.host, h.name, h.status, string_agg(g.name, ', ' ORDER BY g.name) AS groups FROM hosts h LEFT JOIN hosts_groups hg ON h.hostid=hg.hostid LEFT JOIN hstgrp g ON hg.groupid=g.groupid WHERE h.hostid IN ({$ph2}) GROUP BY h.hostid, h.host, h.name, h.status");
            $hs->execute(array_values($hostIds));
            foreach ($hs->fetchAll() as $hr) $hostMap[$hr['hostid']] = $hr;
        }

        // 合并字段值和主机信息到设备数据
        foreach ($devices as &$d) {
            $d['field_values'] = $map[$d['device_id']] ?? [];
            $d['host_info']    = $hostMap[$d['hostid']] ?? null;
        }
        unset($d); // 解除引用

        return $devices;
    }

    /** 获取单条设备记录 */
    public static function getDevice(int $id): ?array {
        $pdo = self::getPdo();
        $stmt = $pdo->prepare('SELECT * FROM ledger_devices WHERE device_id=?');
        $stmt->execute([$id]);
        $d = $stmt->fetch();
        if (!$d) return null;

        // 获取该设备的字段值
        $fv = $pdo->prepare('SELECT field_id, value FROM ledger_field_values WHERE device_id=?');
        $fv->execute([$id]);
        $d['field_values'] = [];
        foreach ($fv->fetchAll() as $r) $d['field_values'][$r['field_id']] = $r['value'];
        return $d;
    }

    /** 新增或更新设备，同时保存自定义字段值（upsert） */
    public static function saveDevice(array $device): array {
        $pdo = self::getPdo();
        $fieldValues = $device['field_values'] ?? [];   // 自定义字段值 {field_id => value}
        $hostid = !empty($device['hostid']) ? (int)$device['hostid'] : null;

        if (!empty($device['device_id'])) {
            // 更新已有设备
            $stmt = $pdo->prepare('UPDATE ledger_devices SET hostid=:h, updated_at=NOW() WHERE device_id=:d RETURNING *');
            $stmt->execute(['h' => $hostid, 'd' => (int)$device['device_id']]);
        } else {
            // 新增设备
            $stmt = $pdo->prepare('INSERT INTO ledger_devices (hostid) VALUES (:h) RETURNING *');
            $stmt->execute(['h' => $hostid]);
        }
        $saved = $stmt->fetch();

        // Upsert 字段值：存在则更新，不存在则插入
        if (!empty($fieldValues)) {
            $upsert = $pdo->prepare('INSERT INTO ledger_field_values (device_id,field_id,value) VALUES (:d,:f,:v) ON CONFLICT (device_id,field_id) DO UPDATE SET value=EXCLUDED.value');
            foreach ($fieldValues as $fid => $val) {
                $upsert->execute(['d' => (int)$saved['device_id'], 'f' => (int)$fid, 'v' => $val]);
            }
        }

        $saved['field_values'] = $fieldValues;
        return $saved;
    }

    /** 删除单条设备，外键级联自动删除关联的 field_values */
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

    /**
     * 批量导入设备（CSV / XLSX 数据）
     * 使用事务确保原子性：全部成功或全部回滚
     */
    public static function importDevices(array $rows, array $fieldMap): array {
        $pdo = self::getPdo();
        $imported = 0;
        $errors   = [];

        // 预编译 SQL 以提高批量性能
        $devStmt = $pdo->query('INSERT INTO ledger_devices DEFAULT VALUES RETURNING device_id');
        $valStmt = $pdo->prepare('INSERT INTO ledger_field_values (device_id,field_id,value) VALUES (:d,:f,:v)');

        $pdo->beginTransaction(); // 开启事务
        try {
            foreach ($rows as $i => $row) {
                $devStmt->execute();
                $deviceId = $devStmt->fetchColumn(); // 获取新建设备 ID
                $hasData = false;

                // 遍历映射关系，写入字段值
                foreach ($row as $col => $value) {
                    $val = trim((string)$value);
                    $target = $fieldMap[$col] ?? null;
                    if ($target === null || $val === '' || !is_int($target)) continue;
                    $valStmt->execute(['d' => (int)$deviceId, 'f' => $target, 'v' => $val]);
                    $hasData = true;
                }

                if (!$hasData) {
                    // 无数据则回滚该设备
                    $pdo->prepare('DELETE FROM ledger_devices WHERE device_id=?')->execute([$deviceId]);
                    $errors[] = "Row " . ($i + 1) . ": no mapped data, skipped";
                } else {
                    $imported++;
                }
            }
            $pdo->commit(); // 全部成功，提交事务
        } catch (\Throwable $e) {
            $pdo->rollBack(); // 出错回滚
            $errors[] = $e->getMessage();
        }

        return ['imported' => $imported, 'errors' => $errors];
    }
}
