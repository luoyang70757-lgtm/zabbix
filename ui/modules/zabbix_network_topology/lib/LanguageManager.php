<?php
/**
 * 语言管理器
 *
 * 提供中英文双语翻译
 *
 * @package Modules\ZabbixNetworkTopology\Lib
 */

namespace Modules\ZabbixNetworkTopology\Lib;

class LanguageManager {
    private const LANG_DEFAULT = 'default';

    private static $currentLanguage = null;
    private static $translations = [
        'zh_CN' => [
            'Network Topology' => '网络拓扑',
            'Devices' => '设备',
            'Links' => '连接',
            'SNMP Hosts' => 'SNMP 主机',
            'Discover All' => '全部发现',
            'Clear Data' => '清除数据',
            'Auto Refresh' => '自动刷新',
            'Off' => '关闭',
            'No topology data yet' => '暂无拓扑数据',
            'Click "Discover All" to scan SNMP devices and build the network topology.' => '点击"全部发现"扫描 SNMP 设备并构建网络拓扑。',
            'Drag nodes to rearrange · Scroll to zoom' => '拖拽节点调整布局 · 滚轮缩放',
            'Search devices...' => '搜索设备...',
            'All Protocols' => '所有协议',
            'Source Device' => '源设备',
            'Target Device' => '目标设备',
            'Port' => '端口',
            'Protocol' => '协议',
            'Zabbix' => 'Zabbix 主机',
            'Discovered' => '发现的设备',
            'Alert' => '告警',
            'Offline' => '离线',
            'Are you sure you want to clear all topology data?' => '确定要清除所有拓扑数据吗？',
            'No SNMP hosts found.' => '未找到有 SNMP 接口的主机。',
            'Please wait...' => '请稍候...',
        ],
        'en_US' => [
            'Network Topology' => 'Network Topology',
            'Devices' => 'Devices',
            'Links' => 'Links',
            'SNMP Hosts' => 'SNMP Hosts',
            'Discover All' => 'Discover All',
            'Clear Data' => 'Clear Data',
            'Auto Refresh' => 'Auto Refresh',
            'Off' => 'Off',
            'No topology data yet' => 'No topology data yet',
            'Click "Discover All" to scan SNMP devices and build the network topology.' => 'Click "Discover All" to scan SNMP devices and build the network topology.',
            'Drag nodes to rearrange · Scroll to zoom' => 'Drag nodes to rearrange · Scroll to zoom',
            'Search devices...' => 'Search devices...',
            'All Protocols' => 'All Protocols',
            'Source Device' => 'Source Device',
            'Target Device' => 'Target Device',
            'Port' => 'Port',
            'Protocol' => 'Protocol',
            'Zabbix' => 'Zabbix',
            'Discovered' => 'Discovered',
            'Alert' => 'Alert',
            'Offline' => 'Offline',
            'Are you sure you want to clear all topology data?' => 'Are you sure you want to clear all topology data?',
            'No SNMP hosts found.' => 'No SNMP hosts found.',
            'Please wait...' => 'Please wait...',
        ],
    ];

    public static function isChinese(): bool {
        $lang = self::getCurrentLanguage();
        return in_array($lang, ['zh_CN', 'zh_cn', 'zh-CN', 'zh-cn', 'zh_TW', 'zh_tw', 'zh-TW', 'zh-tw'], true);
    }

    public static function getCurrentLanguage(): string {
        if (self::$currentLanguage !== null) {
            return self::$currentLanguage;
        }

        if (!empty($_SESSION['zbx_lang']) && $_SESSION['zbx_lang'] !== self::LANG_DEFAULT) {
            self::$currentLanguage = self::mapZabbixLangToOurs($_SESSION['zbx_lang']);
            return self::$currentLanguage;
        }

        if (class_exists('CWebUser') && method_exists('CWebUser', 'get')) {
            $lang = \CWebUser::get('lang');
            if ($lang && $lang !== self::LANG_DEFAULT) {
                self::$currentLanguage = self::mapZabbixLangToOurs($lang);
                return self::$currentLanguage;
            }
        }

        $dbLang = self::getUserLanguageFromDatabase();
        if ($dbLang && $dbLang !== self::LANG_DEFAULT) {
            self::$currentLanguage = self::mapZabbixLangToOurs($dbLang);
            return self::$currentLanguage;
        }

        self::$currentLanguage = 'zh_CN';
        return self::$currentLanguage;
    }

    private static function getUserLanguageFromDatabase(): ?string {
        try {
            $pdo = self::getPdo();
            if (!$pdo) return null;

            $userId = $_SESSION['userid'] ?? null;
            if ($userId) {
                $stmt = $pdo->prepare('SELECT lang FROM users WHERE userid = ? LIMIT 1');
                $stmt->execute([$userId]);
                $lang = $stmt->fetchColumn();
                if ($lang && $lang !== self::LANG_DEFAULT) {
                    return $lang;
                }
            }
        } catch (\Throwable $e) {}
        return null;
    }

    private static function getPdo(): ?\PDO {
        try {
            global $DB;
            if (isset($DB['SERVER'], $DB['USER'], $DB['PASSWORD'], $DB['DATABASE'])) {
                $dbType = $DB['TYPE'] ?? 'POSTGRESQL';
                if ($dbType === 'MYSQL') {
                    $port = !empty($DB['PORT']) && $DB['PORT'] !== '0' ? $DB['PORT'] : '3306';
                    $dsn = 'mysql:host=' . $DB['SERVER'] . ';port=' . $port . ';dbname=' . $DB['DATABASE'] . ';charset=utf8';
                } else {
                    $port = !empty($DB['PORT']) && $DB['PORT'] !== '0' ? $DB['PORT'] : '5432';
                    $dsn = 'pgsql:host=' . $DB['SERVER'] . ';port=' . $port . ';dbname=' . $DB['DATABASE'];
                }
                return new \PDO($dsn, $DB['USER'], $DB['PASSWORD'], [
                    \PDO::ATTR_TIMEOUT => 5,
                    \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
                ]);
            }
        } catch (\Throwable $e) {}

        if (class_exists('\\Modules\\ZabbixNetworkTopology\\Lib\\IpamDb')) {
            try {
                return \Modules\ZabbixNetworkTopology\Lib\IpamDb::getPdo();
            } catch (\Throwable $e) {}
        }

        return null;
    }

    private static function mapZabbixLangToOurs(string $lang): string {
        $lang = strtolower(trim($lang));
        if (in_array($lang, ['zh_cn', 'zh-cn', 'zh', 'chinese', 'zh_hans', 'zh-hans'], true)) {
            return 'zh_CN';
        }
        return 'en_US';
    }

    public static function t(string $key): string {
        $lang = self::getCurrentLanguage();
        $translations = self::$translations[$lang] ?? [];
        if (isset($translations[$key])) {
            return $translations[$key];
        }
        if (isset(self::$translations['en_US'][$key])) {
            return self::$translations['en_US'][$key];
        }
        return $key;
    }
}
