<?php
/**
 * IP地址管理 — CSV 模板下载控制器
 */

namespace Modules\ZabbixIpam\Actions;

use CController;
require_once dirname(__DIR__) . '/lib/IpamDb.php';
use Modules\ZabbixIpam\Lib\IpamDb;

class IpamTemplate extends CController {

    public function init(): void {
        if (method_exists($this, 'disableCsrfValidation')) $this->disableCsrfValidation();
        elseif (method_exists($this, 'disableSIDvalidation')) $this->disableSIDvalidation();
    }

    protected function checkInput(): bool { return true; }
    protected function checkPermissions(): bool { return $this->getUserType() >= USER_TYPE_ZABBIX_USER; }

    protected function doAction(): void {
        $mode = $this->getInput('type', 'planning');
        $fields = IpamDb::getFields($mode);
        $headers = array_map(fn($f) => $f['name'], $fields);

        $filename = $mode === 'domain' ? 'ip_domain_template.csv' : 'ip_planning_template.csv';

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        $out = fopen('php://output', 'w');
        fprintf($out, "\xEF\xBB\xBF");
        fputcsv($out, $headers);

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
