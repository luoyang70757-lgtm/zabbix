<?php
/**
 * Language Manager
 */

namespace Modules\ZabbixSpreadsheet\Lib;

class LanguageManager {
    private const LANG_DEFAULT = 'default';

    private static $currentLanguage = null;
    private static $translations = [
        'zh_CN' => [
            'Spreadsheet' => '电子表格',
            'Add Row' => '添加行',
            'Delete Row' => '删除行',
            'Delete Selected' => '删除选中',
            'Import' => '导入',
            'Export' => '导出',
            'Download Template' => '下载模板',
            'Search' => '搜索',
            'Edit' => '编辑',
            'Save' => '保存',
            'Cancel' => '取消',
            'Confirm' => '确认',
            'Delete' => '删除',
            'Close' => '关闭',
            'Records' => '条记录',
            'No data' => '暂无数据',
            'Import Records' => '导入记录',
            'Choose File' => '选择文件',
            'Confirm Import' => '确认导入',
            'Preview' => '预览',
            'Skip' => '跳过',
            'All columns matched.' => '所有列已自动匹配。',
            'import_success' => '成功导入 {imported}/{total} 条记录',
            'import_failed' => '导入失败',
            'save_success' => '保存成功',
            'save_failed' => '保存失败',
            'delete_success' => '删除成功',
            'delete_failed' => '删除失败',
            'invalid_input' => '无效的输入参数',
            'Name' => '名称',
            'Value' => '值',
            'Type' => '类型',
            'Select File' => '选择文件',
            'Supported formats: CSV, XLSX. The first row must be column headers.' => '支持格式：CSV、XLSX。首行必须为列标题。',
        ],
        'en_US' => [
            'Spreadsheet' => 'Spreadsheet',
            'Add Row' => 'Add Row',
            'Delete Row' => 'Delete Row',
            'Delete Selected' => 'Delete Selected',
            'Import' => 'Import',
            'Export' => 'Export',
            'Download Template' => 'Download Template',
            'Search' => 'Search',
            'Edit' => 'Edit',
            'Save' => 'Save',
            'Cancel' => 'Cancel',
            'Confirm' => 'Confirm',
            'Delete' => 'Delete',
            'Close' => 'Close',
            'Records' => 'records',
            'No data' => 'No data',
            'Import Records' => 'Import Records',
            'Choose File' => 'Choose File',
            'Confirm Import' => 'Confirm Import',
            'Preview' => 'Preview',
            'Skip' => 'Skip',
            'All columns matched.' => 'All columns matched.',
            'import_success' => 'Successfully imported {imported}/{total} records',
            'import_failed' => 'Import failed',
            'save_success' => 'Saved successfully',
            'save_failed' => 'Save failed',
            'delete_success' => 'Deleted successfully',
            'delete_failed' => 'Delete failed',
            'invalid_input' => 'Invalid input parameters',
            'Name' => 'Name',
            'Value' => 'Value',
            'Type' => 'Type',
            'Select File' => 'Select File',
            'Supported formats: CSV, XLSX. The first row must be column headers.' => 'Supported formats: CSV, XLSX. The first row must be column headers.',
        ],
    ];

    public static function isChinese(): bool {
        $lang = self::getCurrentLanguage();
        return in_array($lang, ['zh_CN', 'zh_cn', 'zh-CN', 'zh-cn', 'zh_TW', 'zh_tw', 'zh-TW', 'zh-tw'], true);
    }

    public static function getCurrentLanguage(): string {
        if (self::$currentLanguage !== null) return self::$currentLanguage;

        if (!empty($_SESSION['zbx_lang']) && $_SESSION['zbx_lang'] !== self::LANG_DEFAULT) {
            self::$currentLanguage = self::mapLang($_SESSION['zbx_lang']);
            return self::$currentLanguage;
        }

        if (class_exists('CWebUser') && method_exists('CWebUser', 'get')) {
            $lang = \CWebUser::get('lang');
            if ($lang && $lang !== self::LANG_DEFAULT) {
                self::$currentLanguage = self::mapLang($lang);
                return self::$currentLanguage;
            }
        }

        self::$currentLanguage = 'zh_CN';
        return self::$currentLanguage;
    }

    private static function mapLang(string $lang): string {
        $l = strtolower(trim($lang));
        if (in_array($l, ['zh_cn', 'zh-cn', 'zh', 'chinese', 'zh_hans', 'zh-hans'], true)) return 'zh_CN';
        return 'en_US';
    }

    public static function t(string $key): string {
        $lang = self::getCurrentLanguage();
        $translations = self::$translations[$lang] ?? [];
        if (isset($translations[$key])) return $translations[$key];
        if (isset(self::$translations['en_US'][$key])) return self::$translations['en_US'][$key];
        return $key;
    }
}
