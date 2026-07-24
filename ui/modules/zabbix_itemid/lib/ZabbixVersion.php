<?php
/**
 * Zabbix 版本兼容层
 *
 * 自动检测当前 Zabbix 是 6.0 还是 7.0+ 版本，提供统一的 API 接口。
 * 模块在不同 Zabbix 版本中的差异化逻辑均通过此类进行抽象。
 *
 * 版本差异要点：
 * - 模块基类：6.0 → Core\CModule，7.0+ → Zabbix\Core\CModule
 * - CSRF 方法：6.0 → disableSIDvalidation，7.0+ → disableCsrfValidation
 *
 * @package Modules\ZabbixItemId\Lib
 */

namespace Modules\ZabbixItemId\Lib;

class ZabbixVersion {

    /** @var string|null 缓存检测到的版本号 */
    private static $version = null;
    /** @var bool|null 缓存是否 Zabbix 6.0 */
    private static $isVersion6 = null;
    /** @var bool|null 缓存是否 Zabbix 7.0+ */
    private static $isVersion7 = null;

    /**
     * 检测 Zabbix 版本
     *
     * 检测顺序：
     *   1. 检查类是否存在（Zabbix\Core\CModule → 7.0+ / Core\CModule → 6.0）
     *   2. 检查 ZABBIX_VERSION 常量
     *   3. 默认假设为 6.0
     *
     * 结果会被缓存，后续调用直接返回。
     *
     * @return string '7.0' 或 '6.0'
     */
    public static function detect(): string {
        if (self::$version !== null) {
            return self::$version;
        }

        // Zabbix 7.0+ 使用 Zabbix\Core\CModule 命名空间
        if (class_exists('Zabbix\Core\CModule')) {
            self::$version = '7.0';
            self::$isVersion7 = true;
            self::$isVersion6 = false;
            return self::$version;
        }

        // Zabbix 6.0 使用 Core\CModule 命名空间
        if (class_exists('Core\CModule')) {
            self::$version = '6.0';
            self::$isVersion6 = true;
            self::$isVersion7 = false;
            return self::$version;
        }

        // 通过 ZABBIX_VERSION 常量判断
        if (defined('ZABBIX_VERSION')) {
            $version = ZABBIX_VERSION;
            if (version_compare($version, '7.0', '>=')) {
                self::$version = '7.0';
                self::$isVersion7 = true;
                self::$isVersion6 = false;
            } else {
                self::$version = '6.0';
                self::$isVersion6 = true;
                self::$isVersion7 = false;
            }
            return self::$version;
        }

        // 默认回退到 6.0
        self::$version = '6.0';
        self::$isVersion6 = true;
        self::$isVersion7 = false;
        return self::$version;
    }

    /**
     * 获取检测到的版本号
     *
     * @return string '7.0' 或 '6.0'
     */
    public static function getVersion(): string {
        if (self::$version === null) {
            self::detect();
        }
        return self::$version;
    }

    /**
     * 是否为 Zabbix 6.0
     *
     * @return bool
     */
    public static function isVersion6(): bool {
        if (self::$isVersion6 === null) {
            self::detect();
        }
        return self::$isVersion6;
    }

    /**
     * 是否为 Zabbix 7.0+
     *
     * @return bool
     */
    public static function isVersion7(): bool {
        if (self::$isVersion7 === null) {
            self::detect();
        }
        return self::$isVersion7;
    }

    /**
     * 获取当前版本对应的模块基类名
     *
     * 用于动态 new 或 extends 正确的基类。
     *
     * @return string 完整的类名（含命名空间前缀）
     */
    public static function getModuleBaseClass(): string {
        if (self::isVersion7()) {
            return '\Zabbix\Core\CModule';
        }
        return '\Core\CModule';
    }

    /**
     * 获取当前版本对应的 CSRF 禁用方法名
     *
     * Zabbix 6.0 → disableSIDvalidation
     * Zabbix 7.0+ → disableCsrfValidation
     *
     * @return string 方法名
     */
    public static function getDisableCsrfMethod(): string {
        if (self::isVersion7()) {
            return 'disableCsrfValidation';
        }
        return 'disableSIDvalidation';
    }
}
