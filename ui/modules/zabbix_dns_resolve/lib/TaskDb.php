<?php

namespace Modules\ZabbixDnsResolve\Lib;

/**
 * Persistence for DNS resolve tasks and mail settings.
 *
 * Uses the Zabbix DB via the global $DB config (same pattern as the EAV modules).
 */
class TaskDb {

    private static ?\PDO $pdo = null;
    private static ?string $dbType = null;

    public static function dbType(): string {
        if (self::$dbType === null) {
            global $DB;
            self::$dbType = (isset($DB['TYPE']) && $DB['TYPE'] === 'MYSQL') ? 'MYSQL' : 'POSTGRESQL';
        }
        return self::$dbType;
    }

    public static function isMysql(): bool {
        return self::dbType() === 'MYSQL';
    }

    public static function getPdo(): \PDO {
        if (self::$pdo !== null) {
            return self::$pdo;
        }

        global $DB;

        $host = $DB['SERVER'] ?? '127.0.0.1';
        $dbname = $DB['DATABASE'] ?? 'zabbix';
        $user = $DB['USER'] ?? 'zabbix';
        $password = $DB['PASSWORD'] ?? '';
        $schema = $DB['SCHEMA'] ?? '';

        if (self::isMysql()) {
            $port = (!empty($DB['PORT']) && $DB['PORT'] !== '0') ? $DB['PORT'] : '3306';
            $dsn = "mysql:host={$host};port={$port};dbname={$dbname};charset=utf8";
        }
        else {
            $port = (!empty($DB['PORT']) && $DB['PORT'] !== '0') ? $DB['PORT'] : '5432';
            $dsn = "pgsql:host={$host};port={$port};dbname={$dbname}";
        }

        self::$pdo = new \PDO($dsn, $user, $password, [
            \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
            \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
            \PDO::ATTR_EMULATE_PREPARES => false
        ]);

        if (!self::isMysql() && $schema !== '') {
            self::$pdo->exec("SET search_path TO {$schema}, public");
        }

        return self::$pdo;
    }

    public static function install(): void {
        $pdo = self::getPdo();
        $id_col = self::isMysql() ? 'BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY' : 'BIGSERIAL PRIMARY KEY';

        $pdo->exec("CREATE TABLE IF NOT EXISTS dns_resolve_tasks (
            task_id {$id_col},
            name VARCHAR(100) NOT NULL DEFAULT '',
            domain VARCHAR(253) NOT NULL,
            rtype VARCHAR(10) NOT NULL DEFAULT 'A',
            server_ip VARCHAR(64) NOT NULL DEFAULT '',
            expected TEXT NOT NULL DEFAULT '',
            nx SMALLINT NOT NULL DEFAULT 0,
            include_ipv6 SMALLINT NOT NULL DEFAULT 0,
            interval_sec SMALLINT NOT NULL DEFAULT 3,
            email VARCHAR(255) NOT NULL DEFAULT '',
            enabled SMALLINT NOT NULL DEFAULT 1,
            last_status SMALLINT,
            last_detail TEXT NOT NULL DEFAULT '',
            fail_streak SMALLINT NOT NULL DEFAULT 0,
            last_check BIGINT NOT NULL DEFAULT 0,
            last_alert BIGINT NOT NULL DEFAULT 0,
            created_at BIGINT NOT NULL DEFAULT 0,
            updated_at BIGINT NOT NULL DEFAULT 0
        )");

        $pdo->exec("CREATE TABLE IF NOT EXISTS dns_resolve_config (
            key_name VARCHAR(64) PRIMARY KEY,
            value TEXT NOT NULL DEFAULT ''
        )");

        $pdo->exec("CREATE TABLE IF NOT EXISTS dns_resolve_history (
            history_id {$id_col},
            task_id BIGINT NOT NULL,
            task_name VARCHAR(100) NOT NULL DEFAULT '',
            domain VARCHAR(253) NOT NULL DEFAULT '',
            rtype VARCHAR(10) NOT NULL DEFAULT '',
            clock BIGINT NOT NULL DEFAULT 0,
            status SMALLINT NOT NULL DEFAULT 0,
            detail TEXT NOT NULL DEFAULT '',
            alert_sent SMALLINT NOT NULL DEFAULT 0,
            alert_error TEXT NOT NULL DEFAULT ''
        )");

        // Existing installs: add the scheduling interval column.
        if (self::isMysql()) {
            $exists = (int) $pdo->query("SELECT COUNT(*) FROM information_schema.columns
                WHERE table_schema = DATABASE() AND table_name = 'dns_resolve_tasks'
                AND column_name = 'interval_sec'")->fetchColumn();
            if ($exists === 0) {
                $pdo->exec("ALTER TABLE dns_resolve_tasks ADD COLUMN interval_sec SMALLINT NOT NULL DEFAULT 3");
            }
            $exists = (int) $pdo->query("SELECT COUNT(*) FROM information_schema.columns
                WHERE table_schema = DATABASE() AND table_name = 'dns_resolve_tasks'
                AND column_name = 'fail_streak'")->fetchColumn();
            if ($exists === 0) {
                $pdo->exec("ALTER TABLE dns_resolve_tasks ADD COLUMN fail_streak SMALLINT NOT NULL DEFAULT 0");
            }
        }
        else {
            $pdo->exec("ALTER TABLE dns_resolve_tasks ADD COLUMN IF NOT EXISTS interval_sec SMALLINT NOT NULL DEFAULT 3");
            $pdo->exec("ALTER TABLE dns_resolve_tasks ADD COLUMN IF NOT EXISTS fail_streak SMALLINT NOT NULL DEFAULT 0");
        }

        // Seed demo task if the table is empty.
        $count = (int) $pdo->query("SELECT COUNT(*) FROM dns_resolve_tasks")->fetchColumn();
        if ($count === 0) {
            $now = time();
            $stmt = $pdo->prepare("INSERT INTO dns_resolve_tasks
                (name, domain, rtype, server_ip, expected, nx, include_ipv6, interval_sec, email, enabled,
                 last_status, last_detail, last_check, last_alert, created_at, updated_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NULL, '', 0, 0, ?, ?)");
            $stmt->execute([
                '示例任务：example.com A', 'example.com', 'A', '', '', 0, 0, 3, '', 1, $now, $now
            ]);
        }

        // Seed SMTP settings if missing (fill in the UI; password left blank intentionally).
        $config = self::getConfig();
        if (!array_key_exists('mail_host', $config)) {
            self::saveConfig([
                'mail_host' => 'smtp.163.com',
                'mail_port' => '465',
                'mail_secure' => 'ssl',
                'mail_user' => '',
                'mail_pass' => '',
                'mail_from' => '',
                'mail_to' => ''
            ]);
        }
    }

    public static function getTasks(): array {
        $pdo = self::getPdo();
        $rows = $pdo->query("SELECT * FROM dns_resolve_tasks ORDER BY task_id")->fetchAll();
        return array_map(static function (array $r): array {
            $r['task_id'] = (int) $r['task_id'];
            $r['nx'] = (int) $r['nx'];
            $r['include_ipv6'] = (int) $r['include_ipv6'];
            $r['enabled'] = (int) $r['enabled'];
            $r['interval_sec'] = (int) ($r['interval_sec'] ?? 3);
            $r['fail_streak'] = (int) ($r['fail_streak'] ?? 0);
            $r['last_status'] = $r['last_status'] === null ? null : (int) $r['last_status'];
            $r['last_check'] = (int) $r['last_check'];
            $r['last_alert'] = (int) $r['last_alert'];
            return $r;
        }, $rows);
    }

    public static function getTask(int $id): ?array {
        $pdo = self::getPdo();
        $stmt = $pdo->prepare("SELECT * FROM dns_resolve_tasks WHERE task_id = ?");
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public static function saveTask(array $data): array {
        $pdo = self::getPdo();
        $now = time();
        $id = (int) ($data['task_id'] ?? 0);

        if ($id > 0) {
            $stmt = $pdo->prepare("UPDATE dns_resolve_tasks SET
                name=?, domain=?, rtype=?, server_ip=?, expected=?, nx=?, include_ipv6=?,
                interval_sec=?, email=?, enabled=?, updated_at=? WHERE task_id=?");
            $stmt->execute([
                $data['name'], $data['domain'], $data['rtype'], $data['server_ip'],
                $data['expected'], $data['nx'], $data['include_ipv6'], $data['interval_sec'],
                $data['email'], $data['enabled'], $now, $id
            ]);
            return ['task_id' => $id];
        }

        if (self::isMysql()) {
            $stmt = $pdo->prepare("INSERT INTO dns_resolve_tasks
                (name, domain, rtype, server_ip, expected, nx, include_ipv6, interval_sec, email, enabled,
                 last_status, last_detail, last_check, last_alert, created_at, updated_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NULL, '', 0, 0, ?, ?)");
            $stmt->execute([
                $data['name'], $data['domain'], $data['rtype'], $data['server_ip'],
                $data['expected'], $data['nx'], $data['include_ipv6'], $data['interval_sec'],
                $data['email'], $data['enabled'], $now, $now
            ]);
            return ['task_id' => (int) $pdo->lastInsertId()];
        }

        $stmt = $pdo->prepare("INSERT INTO dns_resolve_tasks
            (name, domain, rtype, server_ip, expected, nx, include_ipv6, interval_sec, email, enabled,
             last_status, last_detail, last_check, last_alert, created_at, updated_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NULL, '', 0, 0, ?, ?) RETURNING task_id");
        $stmt->execute([
            $data['name'], $data['domain'], $data['rtype'], $data['server_ip'],
            $data['expected'], $data['nx'], $data['include_ipv6'], $data['interval_sec'],
            $data['email'], $data['enabled'], $now, $now
        ]);
        return ['task_id' => (int) $stmt->fetchColumn()];
    }

    public static function deleteTask(int $id): void {
        $stmt = self::getPdo()->prepare("DELETE FROM dns_resolve_tasks WHERE task_id = ?");
        $stmt->execute([$id]);
    }

    public static function findDuplicate(string $domain, string $rtype, string $server_ip,
            int $exclude_id = 0): ?array {
        $stmt = self::getPdo()->prepare(
            "SELECT task_id, name FROM dns_resolve_tasks
             WHERE LOWER(domain) = LOWER(?) AND UPPER(rtype) = UPPER(?) AND server_ip = ? AND task_id <> ?
             LIMIT 1"
        );
        $stmt->execute([$domain, $rtype, $server_ip, $exclude_id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public static function setEnabled(int $id, bool $enabled): void {
        $stmt = self::getPdo()->prepare(
            "UPDATE dns_resolve_tasks SET enabled = ?, updated_at = ? WHERE task_id = ?"
        );
        $stmt->execute([$enabled ? 1 : 0, time(), $id]);
    }

    public static function setStatus(int $id, bool $ok, string $detail, int $clock, int $fail_streak = 0,
            ?int $alertClock = null): void {
        $sql = "UPDATE dns_resolve_tasks SET last_status=?, last_detail=?, last_check=?, fail_streak=?";
        $params = [$ok ? 1 : 0, $detail, $clock, $fail_streak];
        if ($alertClock !== null) {
            $sql .= ", last_alert=?";
            $params[] = $alertClock;
        }
        $sql .= " WHERE task_id=?";
        $params[] = $id;

        $stmt = self::getPdo()->prepare($sql);
        $stmt->execute($params);
    }

    public static function getConfig(): array {
        $pdo = self::getPdo();
        $rows = $pdo->query("SELECT key_name, value FROM dns_resolve_config")->fetchAll();
        $out = [];
        foreach ($rows as $row) {
            $out[$row['key_name']] = $row['value'];
        }
        return $out;
    }

    /**
     * Atomically claim the right to send one alert for this task.
     * Returns true only for the executor that wins the cooldown window.
     */
    public static function claimAlert(int $id, int $now, int $cooldown): bool {
        $stmt = self::getPdo()->prepare(
            "UPDATE dns_resolve_tasks SET last_alert = ? WHERE task_id = ? AND last_alert <= ?"
        );
        $stmt->execute([$now, $id, $now - $cooldown]);
        return $stmt->rowCount() > 0;
    }

    /**
     * True when the background runner wrote a heartbeat within $max_age seconds.
     */
    public static function runnerActive(int $max_age = 15): bool {
        $config = self::getConfig();
        $heartbeat = (int) ($config['runner_heartbeat'] ?? 0);
        return $heartbeat > 0 && (time() - $heartbeat) <= $max_age;
    }

    /**
     * SMTP settings from Zabbix's Email media type (Administration → Media types).
     */
    public static function zabbixMailConfig(): array {        $row = self::getPdo()->query(
            "SELECT name, smtp_server, smtp_port, smtp_security, smtp_authentication,
                    username, passwd, smtp_email, smtp_helo, provider, status
             FROM media_type
             WHERE type = 0 AND status = 0
             ORDER BY
               CASE WHEN smtp_authentication = 1 AND username <> '' THEN 0 ELSE 1 END,
               mediatypeid ASC
             LIMIT 1"
        )->fetch();

        if (!$row) {
            return [];
        }

        $secure_map = [0 => 'none', 1 => 'tls', 2 => 'ssl'];
        $auth = ((int) $row['smtp_authentication']) === 1;
        $provider = (int) ($row['provider'] ?? 0);

        return [
            'name' => $row['name'],
            'status' => (int) $row['status'],
            'provider' => $provider,
            'mail_host' => $row['smtp_server'],
            'mail_port' => (string) $row['smtp_port'],
            'mail_secure' => $secure_map[(int) $row['smtp_security']] ?? 'none',
            'mail_user' => $auth ? (string) $row['username'] : '',
            'mail_pass' => $auth ? (string) $row['passwd'] : '',
            'mail_from' => (string) $row['smtp_email'],
            'mail_helo' => (string) $row['smtp_helo']
        ];
    }

    /**
     * Default alert recipient: the first active media address for an Email media type.
     */
    public static function zabbixDefaultRecipient(): string {
        $row = self::getPdo()->query(
            "SELECT m.sendto
             FROM media m
             JOIN media_type mt ON mt.mediatypeid = m.mediatypeid
             WHERE mt.type = 0 AND mt.status = 0 AND m.active = 1
             ORDER BY mt.mediatypeid, m.userid
             LIMIT 1"
        )->fetch();

        if ($row && trim((string) $row['sendto']) !== '') {
            return trim((string) $row['sendto']);
        }

        // Fallback: send to the configured From address (e.g. a self-monitoring mailbox).
        $mail = self::zabbixMailConfig();
        return trim((string) ($mail['mail_from'] ?? ''));
    }

    public static function logHistory(array $task, bool $ok, string $detail, int $clock,
            bool $alert_sent, string $alert_error): void {
        $stmt = self::getPdo()->prepare(
            "INSERT INTO dns_resolve_history
             (task_id, task_name, domain, rtype, clock, status, detail, alert_sent, alert_error)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)"
        );
        $stmt->execute([
            (int) $task['task_id'],
            (string) $task['name'],
            (string) $task['domain'],
            (string) $task['rtype'],
            $clock,
            $ok ? 1 : 0,
            $detail,
            $alert_sent ? 1 : 0,
            $alert_error
        ]);

        // Keep the history table bounded; only runs when an event is recorded.
        self::pruneHistory(500);
    }

    public static function pruneHistory(int $keep = 500): void {
        $keep = max(50, min(5000, $keep));
        $sql = "DELETE FROM dns_resolve_history WHERE history_id NOT IN (
            SELECT history_id FROM (
                SELECT history_id FROM dns_resolve_history ORDER BY history_id DESC LIMIT {$keep}
            ) AS keep_rows
        )";
        self::getPdo()->exec($sql);
    }

    public static function getHistory(int $limit = 20): array {
        $limit = max(1, min(200, $limit));
        $rows = self::getPdo()->query(
            "SELECT * FROM dns_resolve_history ORDER BY history_id DESC LIMIT {$limit}"
        )->fetchAll();

        return array_map(static function (array $r): array {
            $r['history_id'] = (int) $r['history_id'];
            $r['task_id'] = (int) $r['task_id'];
            $r['clock'] = (int) $r['clock'];
            $r['status'] = (int) $r['status'];
            $r['alert_sent'] = (int) $r['alert_sent'];
            return $r;
        }, $rows);
    }

    public static function saveConfig(array $values): void {        $pdo = self::getPdo();
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM dns_resolve_config WHERE key_name = ?");
        $upd = $pdo->prepare("UPDATE dns_resolve_config SET value = ? WHERE key_name = ?");
        $ins = $pdo->prepare("INSERT INTO dns_resolve_config (key_name, value) VALUES (?, ?)");

        foreach ($values as $key => $value) {
            $stmt->execute([$key]);
            if ((int) $stmt->fetchColumn() > 0) {
                $upd->execute([(string) $value, $key]);
            }
            else {
                $ins->execute([$key, (string) $value]);
            }
        }
    }
}
