<?php
/**
 * 设备台账 — CSV 模板下载控制器
 * 生成包含当前所有自定义字段表头的空模板，供用户填写后导入
 */

namespace Modules\ZabbixLedger\Actions;

use CController;
require_once dirname(__DIR__) . '/lib/LedgerDb.php';
use Modules\ZabbixLedger\Lib\LedgerDb;

class LedgerTemplate extends CController {

    public function init(): void {
        if (method_exists($this, 'disableCsrfValidation')) $this->disableCsrfValidation();
        elseif (method_exists($this, 'disableSIDvalidation')) $this->disableSIDvalidation();
    }

    protected function checkInput(): bool { return true; }
    protected function checkPermissions(): bool { return $this->getUserType() >= USER_TYPE_ZABBIX_USER; }

    protected function doAction(): void {
        $fields = LedgerDb::getFields();                               // 获取当前自定义字段
        $headers = array_map(fn($f) => $f['name'], $fields);          // 字段名作为 CSV 表头

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="device_ledger_template.csv"');
        $out = fopen('php://output', 'w');
        fprintf($out, "\xEF\xBB\xBF"); // UTF-8 BOM
        fputcsv($out, $headers);       // 写表头行

        // 写示例行（数字字段填 0，日期字段填今天）
        $sample = [];
        foreach ($fields as $f) {
            $sample[] = match($f['field_type']) {
                'number' => '0',
                'date'   => date('Y-m-d'),
                default  => '',
            };
        }
        fputcsv($out, $sample);
        fclose($out);
        exit;
    }
}
