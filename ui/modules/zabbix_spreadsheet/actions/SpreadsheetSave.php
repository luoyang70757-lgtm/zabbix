<?php
/**
 * Spreadsheet Save Controller (AJAX)
 */

namespace Modules\ZabbixSpreadsheet\Actions;

use CController;
require_once dirname(__DIR__) . '/lib/SpreadsheetDb.php';
require_once dirname(__DIR__) . '/lib/LanguageManager.php';
use Modules\ZabbixSpreadsheet\Lib\SpreadsheetDb;
use Modules\ZabbixSpreadsheet\Lib\LanguageManager;

class SpreadsheetSave extends CController {

    public function init(): void {
        if (method_exists($this, 'disableCsrfValidation')) $this->disableCsrfValidation();
        elseif (method_exists($this, 'disableSIDvalidation')) $this->disableSIDvalidation();
    }

    protected function checkInput(): bool {
        $ret = $this->validateInput(['row_id' => 'string', 'name' => 'string', 'field_id' => 'string', 'field_type' => 'string', 'delete_field' => 'string']);
        if (!$ret) { echo json_encode(['success' => false, 'error' => LanguageManager::t('invalid_input')], JSON_UNESCAPED_UNICODE); exit; }
        return $ret;
    }
    protected function checkPermissions(): bool { return $this->getUserType() >= USER_TYPE_ZABBIX_USER; }

    protected function doAction(): void {
        // Handle field delete
        $delField = $this->getInput('delete_field', '');
        if ($delField !== '') {
            try {
                SpreadsheetDb::deleteField((int)$delField);
                echo json_encode(['success' => true]);
            } catch (\Throwable $e) {
                echo json_encode(['success' => false, 'error' => $e->getMessage()]);
            }
            exit;
        }

        // Handle field save (add)
        $name = $this->getInput('name', '');
        if ($name !== '') {
            try {
                $field = SpreadsheetDb::saveField([
                    'name' => $name,
                    'field_id' => $this->getInput('field_id', '') !== '' ? (int)$this->getInput('field_id') : 0,
                    'field_type' => $this->getInput('field_type', 'text'),
                ]);
                echo json_encode(['success' => true, 'field' => $field]);
            } catch (\Throwable $e) {
                echo json_encode(['success' => false, 'error' => $e->getMessage()]);
            }
            exit;
        }

        // Handle row save
        $rowId = $this->getInput('row_id', '');
        if ($rowId === '') {
            echo json_encode(['success' => false, 'error' => LanguageManager::t('invalid_input')]);
            exit;
        }

        // Collect field values from request
        $fieldValues = [];
        $fields = SpreadsheetDb::getFields();
        foreach ($fields as $f) {
            $val = $this->getInput('field_' . $f['field_id'], null);
            if ($val !== null) {
                $fieldValues[$f['field_id']] = $val;
            }
        }

        try {
            $saved = SpreadsheetDb::saveRow([
                'row_id' => (int)$rowId,
                'values' => $fieldValues,
            ]);
            echo json_encode(['success' => true, 'row_id' => $saved['row_id']]);
        } catch (\Throwable $e) {
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }
}
