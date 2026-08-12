<?php
/**
 * Spreadsheet Delete Controller (AJAX)
 */

namespace Modules\ZabbixSpreadsheet\Actions;

use CController;
require_once dirname(__DIR__) . '/lib/SpreadsheetDb.php';
require_once dirname(__DIR__) . '/lib/LanguageManager.php';
use Modules\ZabbixSpreadsheet\Lib\SpreadsheetDb;
use Modules\ZabbixSpreadsheet\Lib\LanguageManager;

class SpreadsheetDelete extends CController {

    public function init(): void {
        if (method_exists($this, 'disableCsrfValidation')) $this->disableCsrfValidation();
        elseif (method_exists($this, 'disableSIDvalidation')) $this->disableSIDvalidation();
    }

    protected function checkInput(): bool {
        $ret = $this->validateInput(['ids' => 'string']);
        if (!$ret) { echo json_encode(['success' => false, 'error' => LanguageManager::t('invalid_input')], JSON_UNESCAPED_UNICODE); exit; }
        return $ret;
    }
    protected function checkPermissions(): bool { return $this->getUserType() >= USER_TYPE_ZABBIX_USER; }

    protected function doAction(): void {
        $idsStr = $this->getInput('ids', '');
        if ($idsStr === '') {
            echo json_encode(['success' => false, 'error' => LanguageManager::t('invalid_input')], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $ids = array_filter(array_map('intval', explode(',', $idsStr)));
        if (empty($ids)) {
            echo json_encode(['success' => false, 'error' => LanguageManager::t('invalid_input')], JSON_UNESCAPED_UNICODE);
            exit;
        }

        try {
            $deleted = SpreadsheetDb::batchDeleteRows($ids);
            echo json_encode(['success' => true, 'deleted' => $deleted], JSON_UNESCAPED_UNICODE);
        } catch (\Throwable $e) {
            echo json_encode(['success' => false, 'error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
        }
        exit;
    }
}
