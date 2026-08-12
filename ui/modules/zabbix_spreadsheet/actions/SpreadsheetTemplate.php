<?php
/**
 * Spreadsheet Template Download
 */

namespace Modules\ZabbixSpreadsheet\Actions;

use CController;
require_once dirname(__DIR__) . '/lib/SpreadsheetDb.php';
use Modules\ZabbixSpreadsheet\Lib\SpreadsheetDb;

class SpreadsheetTemplate extends CController {

    public function init(): void {
        if (method_exists($this, 'disableCsrfValidation')) $this->disableCsrfValidation();
        elseif (method_exists($this, 'disableSIDvalidation')) $this->disableSIDvalidation();
    }

    protected function checkInput(): bool { return true; }
    protected function checkPermissions(): bool { return $this->getUserType() >= USER_TYPE_ZABBIX_USER; }

    protected function doAction(): void {
        $fields = SpreadsheetDb::getFields();
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="spreadsheet_template.csv"');

        $out = fopen('php://output', 'w');
        fprintf($out, chr(0xEF) . chr(0xBB) . chr(0xBF));
        fputcsv($out, array_map(function($f) { return $f['name']; }, $fields));
        fclose($out);
        exit;
    }
}
