<?php
/**
 * 网络拓扑模块 — 数据库操作层
 *
 * 同时支持 PostgreSQL 和 MySQL。
 * 自动从 Zabbix 全局 $DB 配置检测数据库类型，生成对应 SQL 语法。
 * 生产环境特性：连接超时、自动建表、异常捕获。
 */

namespace Modules\ZabbixNetworkTopology\Lib;

class TopologyDb {

    /** @var \PDO|null */
    private static ?\PDO $pdo = null;

    /** @var string|null */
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

    private static function serialType(): string {
        return self::isMysql() ? 'BIGINT AUTO_INCREMENT' : 'BIGSERIAL';
    }

    private static function nowSql(): string {
        return self::isMysql() ? 'NOW()' : 'NOW()';
    }

    // ─────────────────────────────────────────────
    //  PDO 连接（含超时、异常捕获）
    // ─────────────────────────────────────────────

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

        $options = [
            \PDO::ATTR_ERRMODE            => \PDO::ERRMODE_EXCEPTION,
            \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
            \PDO::ATTR_EMULATE_PREPARES   => false,
        ];

        if (self::isMysql()) {
            $port = (!empty($DB['PORT']) && $DB['PORT'] !== '0') ? $DB['PORT'] : '3306';
            $dsn = "mysql:host={$host};port={$port};dbname={$dbname};charset=utf8";
            self::$pdo = new \PDO($dsn, $user, $password, $options);
        } else {
            $port = (!empty($DB['PORT']) && $DB['PORT'] !== '0') ? $DB['PORT'] : '5432';
            $dsn = "pgsql:host={$host};port={$port};dbname={$dbname}";
            self::$pdo = new \PDO($dsn, $user, $password, $options);
            if ($schema !== '') {
                self::$pdo->exec("SET search_path TO {$schema}, public");
            }
        }

        return self::$pdo;
    }

    public static function isConnected(): bool {
        try {
            if (self::$pdo === null) return false;
            self::$pdo->query('SELECT 1');
            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }

    // ─────────────────────────────────────────────
    //  自动建表（幂等，PG + MySQL）
    // ─────────────────────────────────────────────

    public static function install(): void {
        try {
            $pdo = self::getPdo();
        } catch (\Throwable $e) {
            error_log('TopologyDb::install - PDO connection failed: ' . $e->getMessage());
            return;
        }

        try {
            $serial = self::serialType();

            $pdo->exec("CREATE TABLE IF NOT EXISTS net_topo_nodes (
                node_id         {$serial} PRIMARY KEY,
                device_key      VARCHAR(255) NOT NULL,
                hostid          BIGINT DEFAULT NULL,
                name            VARCHAR(255) NOT NULL,
                ip              VARCHAR(45) DEFAULT '',
                is_distribution INTEGER NOT NULL DEFAULT 0,
                platform        VARCHAR(100) DEFAULT '',
                last_seen       TIMESTAMP NOT NULL DEFAULT NOW(),
                first_seen      TIMESTAMP NOT NULL DEFAULT NOW()
            )");

            // 唯一索引 — PG 用 IF NOT EXISTS，MySQL 用 ALTER TABLE 回退
            try {
                $pdo->exec("CREATE UNIQUE INDEX IF NOT EXISTS uk_topo_device_key ON net_topo_nodes (device_key)");
            } catch (\Throwable $e) {
                try {
                    $pdo->exec("ALTER TABLE net_topo_nodes ADD CONSTRAINT uk_topo_device_key UNIQUE (device_key)");
                } catch (\Throwable $e2) {
                    // MySQL 已存在时忽略
                }
            }

            $pdo->exec("CREATE TABLE IF NOT EXISTS net_topo_edges (
                edge_id     {$serial} PRIMARY KEY,
                src_key     VARCHAR(255) NOT NULL,
                dst_key     VARCHAR(255) NOT NULL,
                src_port    VARCHAR(255) DEFAULT '',
                dst_port    VARCHAR(255) DEFAULT '',
                protocol    VARCHAR(16) NOT NULL DEFAULT '',
                last_seen   TIMESTAMP NOT NULL DEFAULT NOW()
            )");

            try {
                $pdo->exec("CREATE UNIQUE INDEX IF NOT EXISTS uk_topo_edge ON net_topo_edges (src_key, dst_key, src_port, dst_port)");
            } catch (\Throwable $e) {
                try {
                    $pdo->exec("ALTER TABLE net_topo_edges ADD CONSTRAINT uk_topo_edge UNIQUE (src_key, dst_key, src_port, dst_port)");
                } catch (\Throwable $e2) {}
            }

            // 辅助索引
            foreach ([
                'idx_topo_nodes_hostid' => "CREATE INDEX IF NOT EXISTS idx_topo_nodes_hostid ON net_topo_nodes (hostid)",
                'idx_topo_edges_src'    => "CREATE INDEX IF NOT EXISTS idx_topo_edges_src ON net_topo_edges (src_key)",
                'idx_topo_edges_dst'    => "CREATE INDEX IF NOT EXISTS idx_topo_edges_dst ON net_topo_edges (dst_key)",
            ] as $name => $sql) {
                try { $pdo->exec($sql); } catch (\Throwable $e) {}
            }
        } catch (\Throwable $e) {
            error_log('TopologyDb::install - table creation failed: ' . $e->getMessage());
        }
    }

    // ─────────────────────────────────────────────
    //  节点 CRUD
    // ─────────────────────────────────────────────

    public static function upsertNode(array $node): void {
        $pdo = self::getPdo();
        $now = date('Y-m-d H:i:s');

        if (self::isPostgres()) {
            $sql = "INSERT INTO net_topo_nodes (device_key, hostid, name, ip, is_distribution, platform, last_seen, first_seen)
                    VALUES (:k, :h, :n, :i, :d, :p, :now, :now)
                    ON CONFLICT (device_key) DO UPDATE SET
                        hostid = COALESCE(EXCLUDED.hostid, net_topo_nodes.hostid),
                        name = EXCLUDED.name,
                        ip = EXCLUDED.ip,
                        is_distribution = EXCLUDED.is_distribution,
                        platform = EXCLUDED.platform,
                        last_seen = EXCLUDED.last_seen";
        } else {
            $sql = "INSERT INTO net_topo_nodes (device_key, hostid, name, ip, is_distribution, platform, last_seen, first_seen)
                    VALUES (:k, :h, :n, :i, :d, :p, :now, :now)
                    ON DUPLICATE KEY UPDATE
                        hostid = COALESCE(VALUES(hostid), hostid),
                        name = VALUES(name),
                        ip = VALUES(ip),
                        is_distribution = VALUES(is_distribution),
                        platform = VALUES(platform),
                        last_seen = VALUES(last_seen)";
        }

        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            'k' => $node['device_key'],
            'h' => $node['hostid'] ?? null,
            'n' => $node['name'],
            'i' => $node['ip'] ?? '',
            'd' => (int)($node['is_distribution'] ?? 0),
            'p' => $node['platform'] ?? '',
            'now' => $now,
        ]);
    }

    public static function getAllNodes(): array {
        try {
            $stmt = self::getPdo()->query("SELECT * FROM net_topo_nodes ORDER BY name");
            return $stmt->fetchAll();
        } catch (\Throwable $e) {
            return [];
        }
    }

    public static function deleteNode(string $deviceKey): void {
        try {
            $stmt = self::getPdo()->prepare("DELETE FROM net_topo_nodes WHERE device_key=?");
            $stmt->execute([$deviceKey]);
        } catch (\Throwable $e) {}
    }

    // ─────────────────────────────────────────────
    //  边 CRUD
    // ─────────────────────────────────────────────

    public static function upsertEdge(array $edge): void {
        $pdo = self::getPdo();
        $now = date('Y-m-d H:i:s');

        if (self::isPostgres()) {
            $sql = "INSERT INTO net_topo_edges (src_key, dst_key, src_port, dst_port, protocol, last_seen)
                    VALUES (:s, :d, :sp, :dp, :pr, :now)
                    ON CONFLICT (src_key, dst_key, src_port, dst_port) DO UPDATE SET
                        dst_port = EXCLUDED.dst_port,
                        protocol = EXCLUDED.protocol,
                        last_seen = EXCLUDED.last_seen";
        } else {
            $sql = "INSERT INTO net_topo_edges (src_key, dst_key, src_port, dst_port, protocol, last_seen)
                    VALUES (:s, :d, :sp, :dp, :pr, :now)
                    ON DUPLICATE KEY UPDATE
                        dst_port = VALUES(dst_port),
                        protocol = VALUES(protocol),
                        last_seen = VALUES(last_seen)";
        }

        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            's'   => $edge['src_key'],
            'd'   => $edge['dst_key'],
            'sp'  => $edge['src_port'] ?? '',
            'dp'  => $edge['dst_port'] ?? '',
            'pr'  => $edge['protocol'] ?? '',
            'now' => $now,
        ]);
    }

    public static function getAllEdges(): array {
        try {
            $stmt = self::getPdo()->query("SELECT * FROM net_topo_edges ORDER BY src_key, dst_key");
            return $stmt->fetchAll();
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * 清理超过指定分钟未更新的节点和边
     */
    public static function cleanupStale(int $minutes = 60): array {
        try {
            $pdo = self::getPdo();
            $interval = self::isMysql()
                ? "DATE_SUB(NOW(), INTERVAL {$minutes} MINUTE)"
                : "NOW() - INTERVAL '{$minutes} minutes'";

            $old = $pdo->query("SELECT device_key FROM net_topo_nodes WHERE last_seen < {$interval}");
            $staleKeys = $old->fetchAll(\PDO::FETCH_COLUMN);

            if (empty($staleKeys)) {
                return ['deleted_nodes' => 0, 'deleted_edges' => 0];
            }

            $ph = implode(',', array_fill(0, count($staleKeys), '?'));
            $delEdges = $pdo->prepare("DELETE FROM net_topo_edges WHERE src_key IN ({$ph}) OR dst_key IN ({$ph})");
            $delEdges->execute(array_merge($staleKeys, $staleKeys));

            $delNodes = $pdo->prepare("DELETE FROM net_topo_nodes WHERE device_key IN ({$ph})");
            $delNodes->execute($staleKeys);

            return [
                'deleted_nodes' => $delNodes->rowCount(),
                'deleted_edges' => $delEdges->rowCount(),
            ];
        } catch (\Throwable $e) {
            error_log('TopologyDb::cleanupStale error: ' . $e->getMessage());
            return ['deleted_nodes' => 0, 'deleted_edges' => 0, 'error' => $e->getMessage()];
        }
    }

    public static function getStats(): array {
        try {
            $pdo = self::getPdo();
            $nodes = (int)$pdo->query("SELECT COUNT(*) FROM net_topo_nodes")->fetchColumn();
            $edges = (int)$pdo->query("SELECT COUNT(*) FROM net_topo_edges")->fetchColumn();
            return ['nodes' => $nodes, 'edges' => $edges];
        } catch (\Throwable $e) {
            return ['nodes' => 0, 'edges' => 0];
        }
    }

    public static function getLastSeen(): ?string {
        try {
            $stmt = self::getPdo()->query("SELECT MAX(last_seen) FROM net_topo_nodes");
            $val = $stmt->fetchColumn();
            return $val ?: null;
        } catch (\Throwable $e) {
            return null;
        }
    }
}
