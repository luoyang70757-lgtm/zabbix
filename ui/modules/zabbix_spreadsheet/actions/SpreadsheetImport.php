<?php
/**
 * Spreadsheet Import Controller (AJAX)
 */

namespace Modules\ZabbixSpreadsheet\Actions;

use CController;
require_once dirname(__DIR__) . '/lib/SpreadsheetDb.php';
require_once dirname(__DIR__) . '/lib/LanguageManager.php';
use Modules\ZabbixSpreadsheet\Lib\SpreadsheetDb;
use Modules\ZabbixSpreadsheet\Lib\LanguageManager;

class SpreadsheetImport extends CController {

    public function init(): void {
        if (method_exists($this, 'disableCsrfValidation')) $this->disableCsrfValidation();
        elseif (method_exists($this, 'disableSIDvalidation')) $this->disableSIDvalidation();
    }

    protected function checkInput(): bool { return true; }
    protected function checkPermissions(): bool { return $this->getUserType() >= USER_TYPE_ZABBIX_USER; }

    protected function doAction(): void {
        set_time_limit(300);

        if (!isset($_FILES['csv_file']) || $_FILES['csv_file']['error'] !== UPLOAD_ERR_OK) {
            echo json_encode(['success' => false, 'error' => 'No file uploaded'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $filePath = $_FILES['csv_file']['tmp_name'];
        $origName = $_FILES['csv_file']['name'];
        $isXlsx = preg_match('/\.xlsx?$/i', $origName);

        try {
            if ($isXlsx) {
                if (!class_exists('PhpOffice\PhpSpreadsheet\IOFactory')) {
                    require_once dirname(__DIR__) . '/lib/XlsxReader.php';
                }
                $rows = \Modules\ZabbixSpreadsheet\Lib\XlsxReader::read($filePath);
            } else {
                $rows = self::readCsv($filePath);
            }

            if (empty($rows) || count($rows) < 1) {
                echo json_encode(['success' => false, 'error' => 'Empty file'], JSON_UNESCAPED_UNICODE);
                exit;
            }

            $headers = array_map('trim', $rows[0]);
            $dataRows = array_slice($rows, 1);

            // Map headers to field IDs
            $fields = SpreadsheetDb::getFields();
            $fieldMap = [];
            foreach ($headers as $h) {
                $found = false;
                foreach ($fields as $f) {
                    if (strtolower(trim($h)) === strtolower($f['name'])) {
                        $fieldMap[$h] = (int)$f['field_id'];
                        $found = true;
                        break;
                    }
                }
                if (!$found) {
                    // Auto-create field
                    try {
                        $field = SpreadsheetDb::saveField(['name' => $h, 'field_type' => 'text']);
                        $fieldMap[$h] = (int)$field['field_id'];
                        $fields[] = $field;
                    } catch (\Throwable $e) {}
                }
            }

            $result = SpreadsheetDb::importRows($dataRows, $fieldMap);
            echo json_encode([
                'success' => true,
                'imported' => $result['imported'],
                'total' => count($dataRows),
                'message' => str_replace(['{imported}', '{total}'], [$result['imported'], count($dataRows)], LanguageManager::t('import_success')),
            ], JSON_UNESCAPED_UNICODE);

        } catch (\Throwable $e) {
            echo json_encode(['success' => false, 'error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
        }
        exit;
    }

    private static function readCsv(string $path): array {
        $rows = [];
        if (($fh = fopen($path, 'r')) !== false) {
            while (($line = fgetcsv($fh)) !== false) {
                $rows[] = $line;
            }
            fclose($fh);
        }
        return $rows;
    }
}
