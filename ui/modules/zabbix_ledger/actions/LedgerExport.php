<?php
/**
 * 设备台账 — CSV 导出控制器
 * 支持导出全部设备或指定 ID 列表，列头为自定义字段名
 */

namespace Modules\ZabbixLedger\Actions;

use CController;
require_once dirname(__DIR__) . '/lib/LedgerDb.php';
use Modules\ZabbixLedger\Lib\LedgerDb;

class LedgerExport extends CController {

    public function init(): void {
        if (method_exists($this, 'disableCsrfValidation')) $this->disableCsrfValidation();
        elseif (method_exists($this, 'disableSIDvalidation')) $this->disableSIDvalidation();
    }

    protected function checkInput(): bool { return $this->validateInput(['ids' => 'string']); }
    protected function checkPermissions(): bool { return $this->getUserType() >= USER_TYPE_ZABBIX_USER; }

    protected function doAction(): void {
        $fields = LedgerDb::getFields();                               // 获取自定义字段（作为 CSV 列头）
        $idsStr = trim((string)$this->getInput('ids', ''));
        $ids    = $idsStr !== '' ? array_filter(array_map('intval', explode(',', $idsStr))) : [];

        // 获取设备：指定 ID 或全部
        if (!empty($ids)) {
            $devices = array_filter(array_map(fn($id) => LedgerDb::getDevice($id), $ids));
        } else {
            $devices = LedgerDb::getDevices(['limit' => 10000]); // 最多 10000 条
        }

        // 构建 CSV 表头（自定义字段名）
        $headers = array_map(fn($f) => $f['name'], $fields);

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="device_ledger_export.csv"');
        $out = fopen('php://output', 'w');
        fprintf($out, "\xEF\xBB\xBF"); // UTF-8 BOM（兼容 Excel 中文）
        fputcsv($out, $headers);       // 写表头行

        // 写数据行
        foreach ($devices as $d) {
            $row = [];
            foreach ($fields as $f) $row[] = $d['field_values'][$f['field_id']] ?? '';
            fputcsv($out, $row);
        }
        fclose($out);
        exit;
    }
}
