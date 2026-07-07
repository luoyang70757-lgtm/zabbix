<?php
/**
 * IP地址管理 — 批量导入控制器（CSV / XLSX）
 * 支持：CSV（fgetcsv）、XLSX（纯 PHP ZIP 解析）
 */

namespace Modules\ZabbixIpam\Actions;

use CController;
require_once dirname(__DIR__) . '/lib/IpamDb.php';
require_once dirname(__DIR__) . '/lib/LanguageManager.php';
require_once dirname(__DIR__) . '/lib/XlsxReader.php';
require_once dirname(__DIR__) . '/lib/AuditLog.php';
use Modules\ZabbixIpam\Lib\AuditLog;
use Modules\ZabbixIpam\Lib\IpamDb;
use Modules\ZabbixIpam\Lib\LanguageManager;
use Modules\ZabbixIpam\Lib\XlsxReader;

class IpamImport extends CController {

    /**
     * 初始化：禁用 CSRF 验证（兼容 Zabbix 6.x/7.x）
     */
    public function init(): void {
        if (method_exists($this, 'disableCsrfValidation')) $this->disableCsrfValidation();
        elseif (method_exists($this, 'disableSIDvalidation')) $this->disableSIDvalidation();
    }

    /**
     * 校验输入参数
     * @return bool 参数合法返回 true
     */
    protected function checkInput(): bool { return true; }

    /**
     * 检查用户权限
     * @return bool 有权限返回 true
     */
    protected function checkPermissions(): bool { return $this->getUserType() >= USER_TYPE_ZABBIX_USER; }

    /**
     * 导入 CSV/XLSX 文件
     */
    protected function doAction(): void {
        IpamDb::install();
        header('Content-Type: application/json');

        $mode = $_POST['mode'] ?? 'planning';

        if (empty($_FILES['csv_file']) || $_FILES['csv_file']['error'] !== UPLOAD_ERR_OK) {
            echo json_encode(['success' => false, 'error' => LanguageManager::t('import_no_file')], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $tmpPath  = $_FILES['csv_file']['tmp_name'];
        $fileName = $_FILES['csv_file']['name'] ?? '';

        $isExcel = (stripos($fileName, '.xlsx') !== false) || (stripos($fileName, '.xls') !== false);
        if (!$isExcel) {
            $magic = file_get_contents($tmpPath, false, null, 0, 4);
            if (str_starts_with($magic, 'PK') || bin2hex($magic) === 'd0cf11e0') $isExcel = true;
        }
        if (!$isExcel) {
            $sample = file_get_contents($tmpPath, false, null, 0, 100);
            if (str_contains($sample, "\x00")) $isExcel = true;
        }

        if ($isExcel) {
            try {
                $allRows = XlsxReader::read($tmpPath);
            } catch (\Throwable $e) {
                $msg = $e->getMessage();
                if (strlen($msg) > 200) $msg = 'XLSX parse error';
                echo json_encode(['success' => false, 'error' => $msg], JSON_UNESCAPED_UNICODE);
                exit;
            }
            if (empty($allRows)) { echo json_encode(['success' => false, 'error' => LanguageManager::t('import_empty_file')], JSON_UNESCAPED_UNICODE); exit; }

            $headers = array_map('trim', $allRows[0]);
            $rows = [];
            for ($i = 1; $i < count($allRows); $i++) {
                $line = $allRows[$i];
                while (count($line) < count($headers)) $line[] = '';
                $line = array_slice($line, 0, count($headers));
                $line = array_map(fn($v) => trim((string)$v), $line);
                if (count(array_filter($line, fn($v) => $v !== '')) === 0) continue;
                $row = [];
                foreach ($headers as $j => $col) $row[$col] = $line[$j] ?? '';
                $rows[] = $row;
            }
        } else {
            $h = fopen($tmpPath, 'r');
            if (!$h) { echo json_encode(['success' => false, 'error' => LanguageManager::t('import_read_error')], JSON_UNESCAPED_UNICODE); exit; }

            $headers = fgetcsv($h);
            if (!$headers) { fclose($h); echo json_encode(['success' => false, 'error' => LanguageManager::t('import_empty_file')], JSON_UNESCAPED_UNICODE); exit; }
            $headers = array_map(fn($v) => preg_replace('/^\xEF\xBB\xBF/', '', trim((string)$v)), $headers);

            $rows = [];
            while (($line = fgetcsv($h)) !== false) {
                if (count($line) !== count($headers)) continue;
                $line = array_map(fn($v) => trim((string)$v), $line);
                if (count(array_filter($line, fn($v) => $v !== '')) === 0) continue;
                $row = [];
                foreach ($headers as $j => $col) $row[$col] = $line[$j] ?? '';
                $rows[] = $row;
            }
            fclose($h);
        }

        if (($_POST['preview_only'] ?? '0') === '1') {
            echo json_encode(['success' => true, 'preview' => ['headers' => $headers, 'rows' => array_slice($rows, 0, 5)]], JSON_UNESCAPED_UNICODE);
            exit;
        }

        if (empty($rows)) { echo json_encode(['success' => false, 'error' => LanguageManager::t('import_no_data')], JSON_UNESCAPED_UNICODE); exit; }

        $fieldMap = [];
        foreach ($_POST as $k => $v) {
            if (strpos($k, 'map_') === 0 && is_numeric($v) && (int)$v > 0) {
                $fieldMap[substr($k, 4)] = (int)$v;
            }
        }
        if (empty($fieldMap)) $fieldMap = self::autoMap($headers, $mode);

        $result = IpamDb::importItems($rows, $fieldMap, $mode);
        AuditLog::log('ipam', 'import', 'record', $mode . ' imported=' . $result['imported'] . ' total=' . count($rows));
        echo json_encode(['success' => true, 'imported' => $result['imported'], 'total' => count($rows), 'errors' => $result['errors']], JSON_UNESCAPED_UNICODE);
        exit;
    }

    private static function autoMap(array $headers, string $mode): array {
        $fields = IpamDb::getFields($mode);
        $byName = [];
        foreach ($fields as $f) $byName[mb_strtolower($f['name'])] = (int)$f['field_id'];

        $map = [];
        foreach ($headers as $col) {
            $lower = mb_strtolower(trim($col));
            if (isset($byName[$lower])) $map[$col] = $byName[$lower];
        }
        return $map;
    }
}
