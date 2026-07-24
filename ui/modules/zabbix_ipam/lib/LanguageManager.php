<?php
/**
 * 语言管理器
 *
 * 提供中英文双语翻译
 *
 * @package Modules\ZabbixIpam\Lib
 */

namespace Modules\ZabbixIpam\Lib;

class LanguageManager {
    private const LANG_DEFAULT = 'default';

    private static $currentLanguage = null;
    private static $translations = [
        'zh_CN' => [
            'IP Address Management' => 'IP地址管理',
            'IP Overall Planning' => 'IP总体规划',
            'ip_address_planning' => 'IP总体规划',
            'IP Domain Management' => 'IP域名管理',
            'ip_domain_management' => 'IP域名管理',
            'IP F5 Mapping' => 'IP-F5映射配置',
            'ip_f5_mapping' => 'IP-F5映射配置',
            'Search' => '搜索',
            'search_placeholder' => '搜索关键词...',
            'Actions' => '操作',
            'Edit' => '编辑',
            'Delete' => '删除',
            'Save' => '保存',
            'Cancel' => '取消',
            'Confirm' => '确认',
            'Field Name' => '字段名称',
            'Field Type' => '字段类型',
            'Required' => '必填',
            'Options' => '选项（每行一个）',
            'text' => '文本',
            'number' => '数字',
            'select' => '下拉选择',
            'date' => '日期',
            'No records found.' => '暂无数据。',
            'No records match your search.' => '没有匹配的记录。',
            'No custom fields defined.' => '未定义自定义字段，请点击"管理表头"添加。',
            'confirm_delete_item' => '确定要删除记录 "{name}" 吗？此操作不可撤销。',
            'confirm_delete_field' => '确定要删除字段 "{name}" 吗？如有数据则无法删除。',
            'save_success' => '保存成功',
            'save_failed' => '保存失败',
            'delete_success' => '删除成功',
            'delete_failed' => '删除失败',
            'invalid_input' => '无效的输入参数',
            'field_name_required' => '字段名称不能为空',
            '#' => '序号',
            'Total' => '共',
            'records' => '条记录',
            'fields' => '个自定义字段',
            'Page' => '页',
            'Show' => '每页显示',
            'Prev' => '上一页',
            'Next' => '下一页',
            'Import' => '批量导入',
            'Import Records' => '批量导入记录',
            'Download Template' => '下载模板',
            'Choose CSV File' => '选择CSV文件',
            'Preview' => '预览数据',
            'Confirm Import' => '确认导入',
            'import_no_file' => '请选择要上传的CSV文件',
            'import_read_error' => '无法读取文件',
            'import_empty_file' => 'CSV文件为空或无表头',
            'import_no_data' => 'CSV文件中没有数据行',
            'import_success' => '成功导入 {imported}/{total} 条记录',
            'import_failed' => '导入失败',
            'Batch Add Fields' => '批量添加字段',
            'batch_fields_hint' => '每行一个字段名称，将批量创建为下方所选类型',
            'Export Selected' => '导出选中',
            'Select All' => '全选',
            'no_fields_defined' => '尚未定义自定义字段。',
            'create_fields_hint' => '请先从 CSV 表头创建全部',
            'create_all_fields_btn' => '从 CSV 表头创建全部字段',
            'create_fields_btn' => '创建未匹配的字段',
            'columns_not_match' => '列未匹配',
            'all_matched_msg' => '所有列已自动匹配。',
            'Deselect All' => '取消全选',
            'Delete Selected' => '删除选中',
            'selected' => '已选',
            'confirm_batch_delete' => '确定要删除选中的 {count} 个字段吗？有数据的字段将被跳过。',
            'confirm_batch_delete_items' => '确定要删除选中的 {count} 条记录吗？此操作不可撤销。',
            'Filter' => '筛选',
            'Close' => '关闭',
            'Clear' => '清除',
            'Batch Create' => '批量创建',
            'Skip' => '跳过',
            'drag_csv_hint' => '支持 CSV 和 XLSX 文件，第一行为表头。自动匹配同名字段。',
            'Reorder fields by dragging' => '拖拽排序字段',
            'Sort by this column' => '点击列头排序',
            'Manage Fields' => '管理表头',
            'Save Order' => '保存顺序',
            'Add Record' => '添加记录',
            'Edit Record' => '编辑记录',
            'Lock Fields' => '锁定表头',
            'Unlock Fields' => '解锁表头',
        ],
        'en_US' => [
            'IP Address Management' => 'IP Address Management',
            'IP Overall Planning' => 'IP Overall Planning',
            'ip_address_planning' => 'IP Overall Planning',
            'IP Domain Management' => 'IP Domain Management',
            'ip_domain_management' => 'IP Domain Management',
            'IP F5 Mapping' => 'IP F5 Mapping',
            'ip_f5_mapping' => 'IP F5 Mapping',
            'Search' => 'Search',
            'search_placeholder' => 'Search keywords...',
            'Actions' => 'Actions',
            'Edit' => 'Edit',
            'Delete' => 'Delete',
            'Save' => 'Save',
            'Cancel' => 'Cancel',
            'Confirm' => 'Confirm',
            'Field Name' => 'Field Name',
            'Field Type' => 'Field Type',
            'Required' => 'Required',
            'Options' => 'Options (one per line)',
            'text' => 'Text',
            'number' => 'Number',
            'select' => 'Select',
            'date' => 'Date',
            'No records found.' => 'No records found.',
            'No records match your search.' => 'No records match your search.',
            'No custom fields defined.' => 'No custom fields defined. Click "Manage Fields" to add.',
            'confirm_delete_item' => 'Are you sure you want to delete record "{name}"? This cannot be undone.',
            'confirm_delete_field' => 'Are you sure you want to delete field "{name}"? Fields with data cannot be deleted.',
            'save_success' => 'Saved successfully',
            'save_failed' => 'Save failed',
            'delete_success' => 'Deleted successfully',
            'delete_failed' => 'Delete failed',
            'invalid_input' => 'Invalid input parameters',
            'field_name_required' => 'Field name is required',
            '#' => '#',
            'Total' => 'Total',
            'records' => 'records',
            'fields' => 'fields',
            'Page' => 'Page',
            'Show' => 'Show',
            'Prev' => 'Prev',
            'Next' => 'Next',
            'Import' => 'Import',
            'Import Records' => 'Import Records',
            'Download Template' => 'Download Template',
            'Choose CSV File' => 'Choose CSV File',
            'Preview' => 'Preview',
            'Confirm Import' => 'Confirm Import',
            'import_no_file' => 'Please select a CSV file to upload',
            'import_read_error' => 'Cannot read file',
            'import_empty_file' => 'CSV file is empty or has no header',
            'import_no_data' => 'No data rows found in CSV file',
            'import_success' => 'Successfully imported {imported}/{total} records',
            'import_failed' => 'Import failed',
            'Batch Add Fields' => 'Batch Add Fields',
            'batch_fields_hint' => 'One field name per line, will be created as the selected type',
            'Export Selected' => 'Export Selected',
            'Select All' => 'Select All',
            'no_fields_defined' => 'No custom fields defined.',
            'create_fields_hint' => 'Create all',
            'create_all_fields_btn' => 'Create All Fields from CSV Headers',
            'create_fields_btn' => 'Create fields from unmatched headers',
            'columns_not_match' => 'column(s) not matched',
            'all_matched_msg' => 'All columns auto-matched.',
            'Deselect All' => 'Deselect All',
            'Delete Selected' => 'Delete Selected',
            'selected' => 'selected',
            'confirm_batch_delete' => 'Are you sure you want to delete {count} selected fields? Fields with data will be skipped.',
            'confirm_batch_delete_items' => 'Are you sure you want to delete {count} selected records? This cannot be undone.',
            'Filter' => 'Filter',
            'Close' => 'Close',
            'Clear' => 'Clear',
            'Batch Create' => 'Batch Create',
            'Skip' => 'Skip',
            'drag_csv_hint' => 'Supports CSV and XLSX files with header row. Columns matching field names are auto-mapped.',
            'Reorder fields by dragging' => 'Reorder fields by dragging',
            'Sort by this column' => 'Sort by this column',
            'Manage Fields' => 'Manage Fields',
            'Save Order' => 'Save Order',
            'Add Record' => 'Add Record',
            'Edit Record' => 'Edit Record',
            'Lock Fields' => 'Lock Fields',
            'Unlock Fields' => 'Unlock Fields',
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

        if (class_exists('\\Modules\\ZabbixIpam\\Lib\\IpamDb')) {
            try {
                return \Modules\ZabbixIpam\Lib\IpamDb::getPdo();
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
