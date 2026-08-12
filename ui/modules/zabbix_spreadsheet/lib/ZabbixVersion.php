<?php
/**
 * Zabbix Version Compatibility
 */

namespace Modules\ZabbixSpreadsheet\Lib;

class ZabbixVersion {
    public static function getVersion(): string {
        return ZABBIX_VERSION;
    }

    public static function is70Plus(): bool {
        return version_compare(self::getVersion(), '7.0', '>=');
    }

    public static function is60Plus(): bool {
        return version_compare(self::getVersion(), '6.0', '>=');
    }
}
