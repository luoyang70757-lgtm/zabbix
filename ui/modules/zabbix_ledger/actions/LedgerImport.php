<?php
/**
 * 设备台账 — 批量导入控制器（CSV / XLSX）
 * 支持：CSV（fgetcsv）、XLSX（纯 PHP ZIP 解析）
 * 自动检测文件类型：扩展名、魔数、二进制特征
 */

namespace Modules\ZabbixLedger\Actions;

use CController;
require_once dirname(__DIR__) . '/lib/LedgerDb.php';
require_once dirname(__DIR__) . '/lib/LanguageManager.php';
require_once dirname(__DIR__) . '/lib/XlsxReader.php';
require_once dirname(__DIR__) . '/lib/AuditLog.php';
use Modules\ZabbixLedger\Lib\AuditLog;
use Modules\ZabbixLedger\Lib\LedgerDb;
use Modules\ZabbixLedger\Lib\LanguageManager;
use Modules\ZabbixLedger\Lib\XlsxReader;

class LedgerImport extends CController {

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
    protected function checkInput(): bool { return true; } // 文件上传，在 doAction 中校验

    /**
     * 检查用户权限
     * @return bool 有权限返回 true
     */
    protected function checkPermissions(): bool { return $this->getUserType() >= USER_TYPE_ZABBIX_USER; }

    /**
     * 导入 CSV/XLSX 文件
     */
    protected function doAction(): void {
        LedgerDb::install();
        header('Content-Type: application/json');

        // 校验文件上传
        if (empty($_FILES['csv_file']) || $_FILES['csv_file']['error'] !== UPLOAD_ERR_OK) {
            echo json_encode(['success' => false, 'error' => LanguageManager::t('import_no_file')], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $tmpPath  = $_FILES['csv_file']['tmp_name'];     // 临时文件路径
        $fileName = $_FILES['csv_file']['name'] ?? '';   // 原始文件名

        // 检测是否为 Excel 文件：扩展名 .xlsx/.xls、魔数 PK (ZIP)、魔数 D0CF11E0 (OLE)、含 null 字节
        $isExcel = (stripos($fileName, '.xlsx') !== false) || (stripos($fileName, '.xls') !== false);
        if (!$isExcel) {
            $magic = file_get_contents($tmpPath, false, null, 0, 4);
            if (str_starts_with($magic, 'PK') || bin2hex($magic) === 'd0cf11e0') $isExcel = true;
        }
        if (!$isExcel) {
            $sample = file_get_contents($tmpPath, false, null, 0, 100);
            if (str_contains($sample, "\x00")) $isExcel = true; // 含 null 字节 = 二进制文件
        }

        // ── XLSX 解析 ──
        if ($isExcel) {
            try {
                $allRows = XlsxReader::read($tmpPath); // 纯 PHP 解析
            } catch (\Throwable $e) {
                $msg = $e->getMessage();
                if (strlen($msg) > 200) $msg = 'XLSX parse error';
                echo json_encode(['success' => false, 'error' => $msg], JSON_UNESCAPED_UNICODE);
                exit;
            }
            if (empty($allRows)) { echo json_encode(['success' => false, 'error' => LanguageManager::t('import_empty_file')], JSON_UNESCAPED_UNICODE); exit; }

            $headers = array_map('trim', $allRows[0]); // 第一行为表头
            $rows = [];
            for ($i = 1; $i < count($allRows); $i++) {
                $line = $allRows[$i];
                while (count($line) < count($headers)) $line[] = '';        // 补齐缺少的列
                $line = array_slice($line, 0, count($headers));            // 截断多余的列
                $line = array_map(fn($v) => trim((string)$v), $line);      // trim 所有值
                if (count(array_filter($line, fn($v) => $v !== '')) === 0) continue; // 跳过全空行
                $row = [];
                foreach ($headers as $j => $col) $row[$col] = $line[$j] ?? '';
                $rows[] = $row;
            }
        }
        // ── CSV 解析 ──
        else {
            $h = fopen($tmpPath, 'r');
            if (!$h) { echo json_encode(['success' => false, 'error' => LanguageManager::t('import_read_error')], JSON_UNESCAPED_UNICODE); exit; }

            $headers = fgetcsv($h); // 读取表头行
            if (!$headers) { fclose($h); echo json_encode(['success' => false, 'error' => LanguageManager::t('import_empty_file')], JSON_UNESCAPED_UNICODE); exit; }
            // 去除 BOM 和首尾空格
            $headers = array_map(fn($v) => preg_replace('/^\xEF\xBB\xBF/', '', trim((string)$v)), $headers);

            $rows = [];
            while (($line = fgetcsv($h)) !== false) { // 逐行读取
                if (count($line) !== count($headers)) continue;            // 列数不匹配则跳过
                $line = array_map(fn($v) => trim((string)$v), $line);
                if (count(array_filter($line, fn($v) => $v !== '')) === 0) continue; // 跳过全空行
                $row = [];
                foreach ($headers as $j => $col) $row[$col] = $line[$j] ?? '';
                $rows[] = $row;
            }
            fclose($h);
        }

        // ── 预览模式（XLSX 客户端预览用）──
        if (($_POST['preview_only'] ?? '0') === '1') {
            echo json_encode(['success' => true, 'preview' => ['headers' => $headers, 'rows' => array_slice($rows, 0, 5)]], JSON_UNESCAPED_UNICODE);
            exit;
        }

        if (empty($rows)) { echo json_encode(['success' => false, 'error' => LanguageManager::t('import_no_data')], JSON_UNESCAPED_UNICODE); exit; }

        // ── 字段映射：map_<列名> => 字段 ID ──
        $fieldMap = [];
        foreach ($_POST as $k => $v) {
            if (strpos($k, 'map_') === 0 && is_numeric($v) && (int)$v > 0) {
                $fieldMap[substr($k, 4)] = (int)$v; // 去掉 map_ 前缀
            }
        }
        // 无手动映射时自动匹配（列名与字段名相同）
        if (empty($fieldMap)) $fieldMap = self::autoMap($headers);

        $result = LedgerDb::importDevices($rows, $fieldMap);
        AuditLog::log('ledger', 'import', 'record', 'imported=' . $result['imported'] . ' total=' . count($rows));
        echo json_encode(['success' => true, 'imported' => $result['imported'], 'skipped' => $result['skipped'] ?? 0, 'total' => count($rows), 'errors' => $result['errors']], JSON_UNESCAPED_UNICODE);
        exit;
    }

    /** 自动映射：CSV 列名与数据库中字段名精确匹配 */
    private static function autoMap(array $headers): array {
        $fields = LedgerDb::getFields();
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
