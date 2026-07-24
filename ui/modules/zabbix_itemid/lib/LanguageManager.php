<?php
/**
 * 语言管理器
 *
 * 提供中英文（zh_CN / en_US）双语翻译支持。
 * 自动检测 Zabbix 当前用户的语言设置，选择对应的翻译。
 * 未匹配的 key 回退显示原始英文文本。
 *
 * 检测优先级：
 *   CWebUser（Zabbix 会话）→ $_SESSION → 数据库 users.lang → 系统默认语言 → en_US
 *
 * @package Modules\ZabbixItemId\Lib
 */

namespace Modules\ZabbixItemId\Lib;

class LanguageManager {

    /** @var string 让上层系统自动选择的标记 */
    private const LANG_DEFAULT = 'default';
    /** @var string Zabbix 默认语言 */
    private const ZBX_DEFAULT_LANG = 'en_US';

    /** @var string|null 缓存当前已检测的语言 */
    private static $currentLanguage = null;

    /**
     * 翻译表
     *
     * 支持 zh_CN（中文）和 en_US（英文）两种语言。
     * 键为英文原词，值为对应语言翻译。
     */
    private static $translations = [
        'zh_CN' => [
            'ItemID' => '原始故障ID',
            'Item ID' => '告警ID',
            'Query' => '查询',
            'Table' => '表格',
            'Graph' => '图表',
            'From' => '开始时间',
            'Till' => '结束时间',
            'Event ID' => '事件 ID',
            'Start' => '开始',
            'End' => '结束',
            'Duration' => '持续时间',
            'Severity' => '严重级别',
            'Host' => '主机',
            'Item' => '监控项',
            'Trigger' => '触发器',
            'Ack' => '确认',
            'Unresolved' => '未恢复',
            'Yes' => '是',
            'No' => '否',
            'Not classified' => '未分类',
            'Information' => '信息',
            'Warning' => '警告',
            'Average' => '一般严重',
            'High' => '严重',
            'Disaster' => '灾难',
            'No problem events found for this item in the selected period.' => '所选时间段内未找到该监控项的问题事件。',
            'Item not found or access denied.' => '监控项不存在或无权限访问。',
            'Invalid item ID format.' => '监控项 ID 格式无效。',
            'Failed to fetch events.' => '获取事件失败。',
            'Invalid parameters.' => '无效参数。',
            'Search...' => '搜索...',
            'Loading...' => '加载中...',
            'Failed to load data' => '加载数据失败',
            'Close' => '关闭',
            'Total events: %d' => '共 %d 个事件',
            '%d resolved, %d ongoing' => '%d 个已恢复，%d 个未恢复',
            'Refreshing...' => '刷新中...',
            'Enter an Item ID to search for problem events.' => '输入监控项 ID 以查询问题事件。',
            'Supports table and timeline graph views. Default time range: last 7 days.' => '支持表格和时间轴图表视图。默认时间范围：最近 7 天。',
            'Total Events' => '事件总数',
            'Ongoing' => '未恢复',
            'Resolved' => '已恢复',
            'Timeline' => '时间轴',
            'Enabled' => '已启用',
            'Disabled' => '已禁用',
            'Normal' => '正常',
            'Not supported' => '不支持',
            'Key' => '键值',
            'Type' => '类型',
            'Interval' => '更新间隔',
            'State' => '状态',
            'Last Value' => '最新值',
            'Last Check' => '最后采集',
            'Problem Events' => '问题事件',
            '%d seconds' => '%d 秒',
            'Find an item in Latest Data, then enter its ID here.' => '在"最新数据"中找到监控项，然后在此输入其 ID。',
            'Enter alert ID' => '输入原始故障ID',
            'Alert Host' => '告警主机',
            'Host IP' => '主机 IP',
            'Alert Time' => '告警时间',
            'Alert Level' => '告警等级',
            'Alert Info' => '告警信息',
            'Current Value' => '当前数值',
            'Recovery Time' => '恢复时间',
        ],
        'en_US' => [
            'ItemID' => 'ItemID',
            'Item ID' => 'Item ID',
            'Query' => 'Query',
            'Table' => 'Table',
            'Graph' => 'Graph',
            'From' => 'From',
            'Till' => 'Till',
            'Event ID' => 'Event ID',
            'Start' => 'Start',
            'End' => 'End',
            'Duration' => 'Duration',
            'Severity' => 'Severity',
            'Host' => 'Host',
            'Item' => 'Item',
            'Trigger' => 'Trigger',
            'Ack' => 'Ack',
            'Unresolved' => 'Unresolved',
            'Yes' => 'Yes',
            'No' => 'No',
            'Not classified' => 'Not classified',
            'Information' => 'Information',
            'Warning' => 'Warning',
            'Average' => 'Average',
            'High' => 'High',
            'Disaster' => 'Disaster',
            'No problem events found for this item in the selected period.' => 'No problem events found for this item in the selected period.',
            'Item not found or access denied.' => 'Item not found or access denied.',
            'Invalid item ID format.' => 'Invalid item ID format.',
            'Failed to fetch events.' => 'Failed to fetch events.',
            'Invalid parameters.' => 'Invalid parameters.',
            'Search...' => 'Search...',
            'Loading...' => 'Loading...',
            'Failed to load data' => 'Failed to load data',
            'Close' => 'Close',
            'Total events: %d' => 'Total events: %d',
            '%d resolved, %d ongoing' => '%d resolved, %d ongoing',
            'Refreshing...' => 'Refreshing...',
            'Enter an Item ID to search for problem events.' => 'Enter an Item ID to search for problem events.',
            'Supports table and timeline graph views. Default time range: last 7 days.' => 'Supports table and timeline graph views. Default time range: last 7 days.',
            'Total Events' => 'Total Events',
            'Ongoing' => 'Ongoing',
            'Resolved' => 'Resolved',
            'Timeline' => 'Timeline',
            'Enabled' => 'Enabled',
            'Disabled' => 'Disabled',
            'Normal' => 'Normal',
            'Not supported' => 'Not supported',
            'Key' => 'Key',
            'Type' => 'Type',
            'Interval' => 'Interval',
            'State' => 'State',
            'Last Value' => 'Last Value',
            'Last Check' => 'Last Check',
            'Problem Events' => 'Problem Events',
            '%d seconds' => '%d seconds',
            'Find an item in Latest Data, then enter its ID here.' => 'Find an item in Latest Data, then enter its ID here.',
            'Enter alert ID' => 'Enter alert ID',
            'Alert Host' => 'Alert Host',
            'Host IP' => 'Host IP',
            'Alert Time' => 'Alert Time',
            'Alert Level' => 'Alert Level',
            'Alert Info' => 'Alert Info',
            'Current Value' => 'Current Value',
            'Recovery Time' => 'Recovery Time',
        ]
    ];

    /**
     * 检测当前用户的首选语言
     *
     * 检测链（逐个尝试，命中即返回）：
     *   1. CWebUser::get('lang') —— Zabbix 用户会话
     *   2. GLOBALS['USER_DETAILS']['lang']
     *   3. $_SESSION 中的语言设置
     *   4. 数据库 users 表
     *   5. 系统默认语言 CSettingsHelper::get('default_lang')
     *   6. 回退到 en_US
     *
     * @return string 检测到的语言代码（zh_CN / en_US）
     */
    public static function detectLanguage() {
        if (self::$currentLanguage !== null) {
            return self::$currentLanguage;
        }

        $userLang = self::getUserLanguageFromZabbix();
        if (!empty($userLang)) {
            $mapped = self::mapZabbixLangToOurs($userLang);
            if ($mapped === self::LANG_DEFAULT) {
                $sys = self::getSystemDefaultLanguage();
                self::$currentLanguage = self::ensureSupportedOrFallback($sys);
                return self::$currentLanguage;
            }
            self::$currentLanguage = self::ensureSupportedOrFallback($mapped);
            return self::$currentLanguage;
        }

        $sys = self::getSystemDefaultLanguage();
        if (!empty($sys)) {
            self::$currentLanguage = self::ensureSupportedOrFallback($sys);
            return self::$currentLanguage;
        }

        self::$currentLanguage = self::ensureSupportedOrFallback(self::ZBX_DEFAULT_LANG);
        return self::$currentLanguage;
    }

    /**
     * 从 Zabbix 会话获取用户语言
     *
     * 尝试多个来源获取当前用户的 Zabbix 语言设置。
     */
    private static function getUserLanguageFromZabbix() {
        try {
            if (class_exists('CWebUser') || class_exists('\CWebUser')) {
                if (method_exists('CWebUser', 'get')) {
                    $lang = \CWebUser::get('lang');
                    if (!empty($lang)) {
                        return $lang;
                    }
                }
                if (isset(\CWebUser::$data) && is_array(\CWebUser::$data) && isset(\CWebUser::$data['lang']) && !empty(\CWebUser::$data['lang'])) {
                    return \CWebUser::$data['lang'];
                }
            }
        } catch (\Throwable $e) {
        }

        try {
            if (isset($GLOBALS['USER_DETAILS']) && isset($GLOBALS['USER_DETAILS']['lang'])) {
                return $GLOBALS['USER_DETAILS']['lang'];
            }
        } catch (\Throwable $e) {
        }

        try {
            if (isset($GLOBALS['ZBX_LOCALES']) && isset($GLOBALS['ZBX_LOCALES']['selected'])) {
                return $GLOBALS['ZBX_LOCALES']['selected'];
            }
        } catch (\Throwable $e) {
        }

        if (isset($_SESSION['zbx_lang']) && !empty($_SESSION['zbx_lang'])) {
            return $_SESSION['zbx_lang'];
        }
        if (isset($_SESSION['lang']) && !empty($_SESSION['lang'])) {
            return $_SESSION['lang'];
        }

        return self::getUserLanguageFromDatabase();
    }

    /**
     * 通过 Zabbix API 获取指定用户的语言
     */
    private static function getUserLanguageByAPI($userid) {
        try {
            $apiClass = null;
            if (class_exists('API')) {
                $apiClass = 'API';
            } elseif (class_exists('\API')) {
                $apiClass = '\API';
            }

            if ($apiClass && method_exists($apiClass, 'User')) {
                $users = $apiClass::User()->get([
                    'output' => ['lang'],
                    'userids' => [$userid],
                    'limit' => 1
                ]);

                if (!empty($users) && isset($users[0]['lang'])) {
                    return $users[0]['lang'];
                }
            }
        } catch (\Throwable $e) {
        }

        return null;
    }

    /**
     * 从数据库 users 表获取用户语言
     */
    private static function getUserLanguageFromDatabase() {
        if (!function_exists('DBselect')) {
            return null;
        }

        try {
            $userid = null;

            if (isset($_SESSION['userid'])) {
                $userid = $_SESSION['userid'];
            } elseif (isset($_SESSION['user']) && is_array($_SESSION['user']) && isset($_SESSION['user']['userid'])) {
                $userid = $_SESSION['user']['userid'];
            }

            if (!$userid) {
                return null;
            }

            $result = DBselect(
                'SELECT lang FROM users WHERE userid=' . zbx_dbstr($userid),
                1
            );

            if ($result) {
                $row = DBfetch($result);
                if ($row && !empty($row['lang'])) {
                    return $row['lang'];
                }
            }
        } catch (\Throwable $e) {
        }

        return null;
    }

    /**
     * 获取 Zabbix 系统默认语言
     */
    private static function getSystemDefaultLanguage() {
        try {
            if (class_exists('CSettingsHelper') || class_exists('\CSettingsHelper')) {
                if (method_exists('CSettingsHelper', 'get')) {
                    $val = \CSettingsHelper::get('default_lang');
                    if (!empty($val)) {
                        return $val;
                    }
                }
            }

            // 降级：直接查数据库 settings 表
            if (function_exists('DBselect')) {
                $result = DBselect(
                    "SELECT value_str FROM settings WHERE name='default_lang'",
                    1
                );
                if ($result) {
                    $row = DBfetch($result);
                    if ($row && !empty($row['value_str'])) {
                        return $row['value_str'];
                    }
                }
            }
        } catch (\Throwable $e) {
        }

        return self::ZBX_DEFAULT_LANG;
    }

    /**
     * 将 Zabbix 语言代码映射为模块支持的语言代码
     *
     * Zabbix 可能使用 zh_CN / zh-cn / chinese 等多种格式，
     * 统一映射为 zh_CN 或 en_US。
     */
    private static function mapZabbixLangToOurs($zabbixLang) {
        $lowerLang = strtolower(trim($zabbixLang));

        $langMap = [
            'zh_cn' => 'zh_CN',
            'zh-cn' => 'zh_CN',
            'zh_tw' => 'zh_CN',
            'zh-tw' => 'zh_CN',
            'zh' => 'zh_CN',
            'chinese' => 'zh_CN',
            'china' => 'zh_CN',
            'cn' => 'zh_CN',

            'en_us' => 'en_US',
            'en-us' => 'en_US',
            'en_gb' => 'en_US',
            'en-gb' => 'en_US',
            'en' => 'en_US',
            'english' => 'en_US',
            'us' => 'en_US',
            'gb' => 'en_US',

            'default' => self::LANG_DEFAULT
        ];

        if (isset($langMap[$lowerLang])) {
            return $langMap[$lowerLang];
        }

        // 模糊匹配
        if (strpos($lowerLang, 'zh') === 0 || strpos($lowerLang, 'cn') !== false || strpos($lowerLang, 'chinese') !== false) {
            return 'zh_CN';
        }

        if (strpos($lowerLang, 'en') === 0 || strpos($lowerLang, 'english') !== false) {
            return 'en_US';
        }

        return self::ZBX_DEFAULT_LANG;
    }

    /**
     * 确保语言受支持，否则回退到 en_US
     */
    private static function ensureSupportedOrFallback($lang) {
        $mapped = self::mapZabbixLangToOurs($lang);
        if (self::isSupportedLocale($mapped)) {
            return $mapped;
        }
        return self::ZBX_DEFAULT_LANG;
    }

    /**
     * 判断语言是否在翻译表中存在
     */
    private static function isSupportedLocale($lang) {
        return in_array($lang, array_keys(self::$translations), true);
    }

    /**
     * 翻译：根据当前语言获取 key 对应的文本
     *
     * @param string $key 英文原词
     * @return string 翻译后的文本（未找到时返回原 key）
     */
    public static function t($key) {
        $lang = self::detectLanguage();

        if (isset(self::$translations[$lang][$key])) {
            return self::$translations[$lang][$key];
        }

        // 当前语言未找到时，回退到英文
        if ($lang !== 'en_US' && isset(self::$translations['en_US'][$key])) {
            return self::$translations['en_US'][$key];
        }

        return $key;
    }

    /**
     * 带格式化参数的翻译
     *
     * 支持 sprintf 风格参数替换，例如：
     *   LanguageManager::tf('Total events: %d', 42)
     *   → '共 42 个事件'
     *
     * @param string $key 英文原词
     * @param mixed ...$args 格式化参数
     * @return string 格式化后的翻译文本
     */
    public static function tf($key, ...$args) {
        $translation = self::t($key);
        return sprintf($translation, ...$args);
    }

    /**
     * 获取当前检测到的语言代码
     *
     * @return string zh_CN / en_US
     */
    public static function getCurrentLanguage() {
        return self::detectLanguage();
    }

    /**
     * 重置语言检测缓存
     *
     * 在用户切换语言后调用，强制下一次检测重新读取。
     */
    public static function resetLanguage() {
        self::$currentLanguage = null;
    }

    /**
     * 快速判断当前是否为中文环境
     *
     * @return bool
     */
    public static function isChinese() {
        return self::detectLanguage() === 'zh_CN';
    }
}
