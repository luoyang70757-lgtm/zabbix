<?php
/**
 * Spreadsheet Main Page Controller
 */

namespace Modules\ZabbixSpreadsheet\Actions;

use CController;
use CControllerResponseData;

require_once dirname(__DIR__) . '/lib/SpreadsheetDb.php';
require_once dirname(__DIR__) . '/lib/LanguageManager.php';

use Modules\ZabbixSpreadsheet\Lib\SpreadsheetDb;
use Modules\ZabbixSpreadsheet\Lib\LanguageManager;

class SpreadsheetView extends CController {

    public function init(): void {
        if (method_exists($this, 'disableCsrfValidation')) $this->disableCsrfValidation();
        elseif (method_exists($this, 'disableSIDvalidation')) $this->disableSIDvalidation();
    }

    protected function checkInput(): bool {
        return true;
    }

    protected function checkPermissions(): bool {
        return $this->getUserType() >= USER_TYPE_ZABBIX_USER;
    }

    protected function doAction(): void {
        SpreadsheetDb::install();

        $fields = SpreadsheetDb::getFields();
        $rows   = SpreadsheetDb::getRows(500);
        $total  = SpreadsheetDb::getRowCount();

        $response = new CControllerResponseData([
            'fields' => $fields,
            'rows'   => $rows,
            'total'  => $total,
        ]);

        $response->setTitle(LanguageManager::t('Spreadsheet'));
        $this->setResponse($response);
    }
}
