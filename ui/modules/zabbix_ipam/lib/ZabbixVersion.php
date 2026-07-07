<?php
/**
 * Zabbix 版本兼容层
 *
 * 自动检测当前 Zabbix 是 6.0 还是 7.0 版本，提供统一的 API 接口。
 * 不同版本的 Zabbix 在类命名空间、CSRF 验证方法上有差异，
 * 本类封装这些差异，让模块代码无需关心底层版本。
 *
 * 检测策略（优先级从高到低）：
 * 1. 检查是否存在 Zabbix 7.0 的命名空间类 \Zabbix\Core\CModule
 * 2. 检查是否存在 Zabbix 6.0 的命名空间类 \Core\CModule
 * 3. 检查 ZABBIX_VERSION 常量值
 * 4. 默认视为 6.0
 *
 * 使用示例：
 *   $baseClass = ZabbixVersion::getModuleBaseClass();     // 模块基类名
 *   $method = ZabbixVersion::getDisableCsrfMethod();      // CSRF 禁用方法名
 *   if (ZabbixVersion::isVersion7()) { ... }               // 版本判断
 *
 * @author Major
 * @version 1.0
 * @package Modules\ZabbixIpam\Lib
 */

namespace Modules\ZabbixIpam\Lib;

class ZabbixVersion {

    /** @var string|null 缓存检测到的版本号，如 "7.0" */
    private static $version = null;

    /** @var bool|null 缓存是否为 6.0 版本 */
    private static $isVersion6 = null;

    /** @var bool|null 缓存是否为 7.0 版本 */
    private static $isVersion7 = null;

    /**
     * 检测 Zabbix 版本
     * 通过检查类是否存在来判断版本，结果缓存到静态变量中。
     *
     * @return string 版本号 "6.0" 或 "7.0"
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

        // 通过版本号常量检测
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

        // 默认回退为 6.0
        self::$version = '6.0';
        self::$isVersion6 = true;
        self::$isVersion7 = false;
        return self::$version;
    }

    /**
     * 获取已缓存的版本号（未检测则自动检测）
     *
     * @return string 版本号 "6.0" 或 "7.0"
     */
    public static function getVersion(): string {
        if (self::$version === null) {
            self::detect();
        }
        return self::$version;
    }

    /**
     * 获取主版本号的整数形式
     *
     * @return int 主版本号（6 或 7）
     */
    public static function getMajorVersion(): int {
        $version = self::getVersion();
        $parts = explode('.', $version);
        return (int)($parts[0] ?? 6);
    }

    /**
     * 判断是否为 Zabbix 6.0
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
     * 判断是否为 Zabbix 7.0+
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
     * 获取模块基类的完整类名（含命名空间）
     * Zabbix 7.0 使用 \Zabbix\Core\CModule
     * Zabbix 6.0 使用 \Core\CModule
     *
     * @return string 完整的类名
     */
    public static function getModuleBaseClass(): string {
        if (self::isVersion7()) {
            return '\Zabbix\Core\CModule';
        }
        return '\Core\CModule';
    }

    /**
     * 获取禁用 CSRF 验证的方法名
     * Zabbix 7.0 使用 disableCsrfValidation
     * Zabbix 6.0 使用 disableSIDvalidation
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
