<?php
/**
 * 网络专线 — CSV 导出控制器
 */

namespace Modules\ZabbixNetworkLine\Actions;

use CController;
require_once dirname(__DIR__) . '/lib/NetlinDb.php';
use Modules\ZabbixNetworkLine\Lib\NetlinDb;

class NetlinExport extends CController {

    public function init(): void {
        if (method_exists($this, 'disableCsrfValidation')) $this->disableCsrfValidation();
        elseif (method_exists($this, 'disableSIDvalidation')) $this->disableSIDvalidation();
    }

    protected function checkInput(): bool { return $this->validateInput(['ids' => 'string']); }
    protected function checkPermissions(): bool { return $this->getUserType() >= USER_TYPE_ZABBIX_USER; }

    protected function doAction(): void {
        $fields = NetlinDb::getFields();
        $idsStr = trim((string)$this->getInput('ids', ''));
        $ids    = $idsStr !== '' ? array_filter(array_map('intval', explode(',', $idsStr))) : [];

        if (!empty($ids)) {
            $items = array_filter(array_map(fn($id) => NetlinDb::getItem($id), $ids));
        } else {
            $items = NetlinDb::getItems(['limit' => 10000]);
        }

        $headers = array_map(fn($f) => $f['name'], $fields);

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="network_line_export.csv"');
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
