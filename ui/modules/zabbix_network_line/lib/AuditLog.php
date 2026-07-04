<?php
/**
 * 审计日志记录器
 *
 * 记录用户增删改查操作，统一写入 audit_log 表。
 * 三个模块（IPAM / 设备台帐 / 网络专线）共用此表。
 */

namespace Modules\ZabbixNetworkLine\Lib;

class AuditLog {

    /**
     * 记录一条操作日志
     *
     * @param string $module     模块标识：'ipam' | 'ledger' | 'netlin'
     * @param string $action     操作类型：'create' | 'update' | 'delete' | 'import' | 'field_create' | 'field_update' | 'field_delete'
     * @param string $entityType 对象类型：'record' | 'field'
     * @param string $details    描述信息（自由文本）
     */
    public static function log(string $module, string $action, string $entityType, string $details = ''): void {
        global $DB;

        try {
            $pdo = new \PDO(
                $DB['TYPE'] === 'MYSQL'
                    ? "mysql:host={$DB['SERVER']};port={$DB['PORT']};dbname={$DB['DATABASE']};charset=utf8"
                    : "pgsql:host={$DB['SERVER']};port={$DB['PORT']};dbname={$DB['DATABASE']}",
                $DB['USER'],
                $DB['PASSWORD'],
                [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION]
            );

            // 获取当前用户
            $userId = 0;
            $username = '';
            if (isset($_SESSION['userid'])) {
                $userId = (int)$_SESSION['userid'];
            }
            if (class_exists('CWebUser') && method_exists('CWebUser', 'get')) {
                $un = \CWebUser::get('username');
                if ($un) $username = $un;
            }

            $ip = $_SERVER['REMOTE_ADDR'] ?? '';

            $stmt = $pdo->prepare(
                'INSERT INTO audit_log (module, userid, username, action, entity_type, details, ip_address, created_at)' .
                ' VALUES (:m, :uid, :un, :a, :et, :d, :ip, NOW())'
            );
            $stmt->execute([
                'm'  => $module,
                'uid' => $userId,
                'un'  => $username,
                'a'   => $action,
                'et'  => $entityType,
                'd'   => $details,
                'ip'  => $ip,
            ]);
        } catch (\Throwable $e) {
            // 日志失败不影响主流程
            error_log('AuditLog error: ' . $e->getMessage());
        }
    }

    /**
     * 创建 audit_log 表（幂等）
     */
    public static function install(): void {
        global $DB;

        try {
            $pdo = new \PDO(
                $DB['TYPE'] === 'MYSQL'
                    ? "mysql:host={$DB['SERVER']};port={$DB['PORT']};dbname={$DB['DATABASE']};charset=utf8"
                    : "pgsql:host={$DB['SERVER']};port={$DB['PORT']};dbname={$DB['DATABASE']}",
                $DB['USER'],
                $DB['PASSWORD'],
                [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION]
            );

            if ($DB['TYPE'] === 'MYSQL') {
                $pdo->exec("CREATE TABLE IF NOT EXISTS audit_log (
                    log_id      BIGINT AUTO_INCREMENT PRIMARY KEY,
                    module      VARCHAR(32) NOT NULL,
                    userid      BIGINT NOT NULL DEFAULT 0,
                    username    VARCHAR(100) NOT NULL DEFAULT '',
                    action      VARCHAR(32) NOT NULL,
                    entity_type VARCHAR(32) NOT NULL DEFAULT '',
                    details     TEXT DEFAULT NULL,
                    ip_address  VARCHAR(45) NOT NULL DEFAULT '',
                    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    INDEX idx_audit_module (module),
                    INDEX idx_audit_action (action),
                    INDEX idx_audit_created (created_at)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
            } else {
                $pdo->exec("CREATE TABLE IF NOT EXISTS audit_log (
                    log_id      BIGSERIAL PRIMARY KEY,
                    module      VARCHAR(32) NOT NULL,
                    userid      BIGINT NOT NULL DEFAULT 0,
                    username    VARCHAR(100) NOT NULL DEFAULT '',
                    action      VARCHAR(32) NOT NULL,
                    entity_type VARCHAR(32) NOT NULL DEFAULT '',
                    details     TEXT DEFAULT NULL,
                    ip_address  VARCHAR(45) NOT NULL DEFAULT '',
                    created_at  TIMESTAMP NOT NULL DEFAULT NOW()
                )");
                // 索引
                try { $pdo->exec("CREATE INDEX IF NOT EXISTS idx_audit_module ON audit_log (module)"); } catch (\Throwable $e) {}
                try { $pdo->exec("CREATE INDEX IF NOT EXISTS idx_audit_action ON audit_log (action)"); } catch (\Throwable $e) {}
                try { $pdo->exec("CREATE INDEX IF NOT EXISTS idx_audit_created ON audit_log (created_at)"); } catch (\Throwable $e) {}
            }
        } catch (\Throwable $e) {
            error_log('AuditLog::install error: ' . $e->getMessage());
        }
    }
}
