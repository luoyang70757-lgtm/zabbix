<?php
/**
 * Spreadsheet Export Controller
 */

namespace Modules\ZabbixSpreadsheet\Actions;

use CController;
require_once dirname(__DIR__) . '/lib/SpreadsheetDb.php';
use Modules\ZabbixSpreadsheet\Lib\SpreadsheetDb;

class SpreadsheetExport extends CController {

    public function init(): void {
        if (method_exists($this, 'disableCsrfValidation')) $this->disableCsrfValidation();
        elseif (method_exists($this, 'disableSIDvalidation')) $this->disableSIDvalidation();
    }

    protected function checkInput(): bool { return true; }
    protected function checkPermissions(): bool { return $this->getUserType() >= USER_TYPE_ZABBIX_USER; }

    protected function doAction(): void {
        $fields = SpreadsheetDb::getFields();
        $rows = SpreadsheetDb::getRows(10000);
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="spreadsheet_export.csv"');

        $out = fopen('php://output', 'w');
        // BOM for Excel compatibility
        fprintf($out, chr(0xEF) . chr(0xBB) . chr(0xBF));

        // Header row
        fputcsv($out, array_map(function($f) { return $f['name']; }, $fields));

        // Data rows
        foreach ($rows as $r) {
            $row = [];
            foreach ($fields as $f) {
                $row[] = $r['values'][$f['field_id']] ?? '';
            }
            fputcsv($out, $row);
        }

        fclose($out);
        exit;
    }
}
