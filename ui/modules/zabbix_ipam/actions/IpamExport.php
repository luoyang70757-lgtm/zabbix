<?php
/**
 * IP地址管理 — CSV 导出控制器
 * 支持导出全部记录或指定 ID 列表
 */

namespace Modules\ZabbixIpam\Actions;

use CController;
require_once dirname(__DIR__) . '/lib/IpamDb.php';
use Modules\ZabbixIpam\Lib\IpamDb;

class IpamExport extends CController {

    public function init(): void {
        if (method_exists($this, 'disableCsrfValidation')) $this->disableCsrfValidation();
        elseif (method_exists($this, 'disableSIDvalidation')) $this->disableSIDvalidation();
    }

    protected function checkInput(): bool { return $this->validateInput(['ids' => 'string', 'type' => 'string']); }
    protected function checkPermissions(): bool { return $this->getUserType() >= USER_TYPE_ZABBIX_USER; }

    protected function doAction(): void {
        $mode  = $this->getInput('type', 'planning');
        $fields = IpamDb::getFields($mode);
        $idsStr = trim((string)$this->getInput('ids', ''));
        $ids    = $idsStr !== '' ? array_filter(array_map('intval', explode(',', $idsStr))) : [];

        if (!empty($ids)) {
            $items = array_filter(array_map(fn($id) => IpamDb::getItem($id, $mode), $ids));
        } else {
            $items = IpamDb::getItems(['mode' => $mode, 'limit' => 10000]);
        }

        $headers = array_map(fn($f) => $f['name'], $fields);

        $filename = $mode === 'domain' ? 'ip_domain_export.csv' : 'ip_planning_export.csv';

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        $out = fopen('php://output', 'w');
        fprintf($out, "\xEF\xBB\xBF");
        fputcsv($out, $headers);

        foreach ($items as $d) {
            $row = [];
            foreach ($fields as $f) $row[] = $d['field_values'][$f['field_id']] ?? '';
            fputcsv($out, $row);
        }
        fclose($out);
        exit;
    }
}
