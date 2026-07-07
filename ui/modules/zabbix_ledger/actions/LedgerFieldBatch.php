<?php
/**
 * 设备台账 — 批量创建字段控制器（AJAX 接口）
 * 接收 names（换行分隔的字段名）+ field_type + mode
 */

namespace Modules\ZabbixLedger\Actions;

use CController;
require_once dirname(__DIR__) . '/lib/LedgerDb.php';
require_once dirname(__DIR__) . '/lib/LanguageManager.php';
require_once dirname(__DIR__) . '/lib/AuditLog.php';
use Modules\ZabbixLedger\Lib\LedgerDb;
use Modules\ZabbixLedger\Lib\LanguageManager;
use Modules\ZabbixLedger\Lib\AuditLog;

class LedgerFieldBatch extends CController {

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
    protected function checkInput(): bool {
        $ret = $this->validateInput(['names' => 'required|string']);
        if (!$ret) { echo json_encode(['success' => false, 'error' => LanguageManager::t('invalid_input')], JSON_UNESCAPED_UNICODE); exit; }
        return $ret;
    }

    /**
     * 检查用户权限
     * @return bool 有权限返回 true
     */
    protected function checkPermissions(): bool { return $this->getUserType() >= USER_TYPE_ZABBIX_USER; }

    /**
     * 批量创建表头字段
     */
    protected function doAction(): void {
        $namesStr  = trim((string)$this->getInput('names'));
        $mode      = trim((string)($_POST['mode'] ?? 'offline'));
        $fieldType = trim((string)($_POST['field_type'] ?? 'text'));          // 统一字段类型
        if (!in_array($fieldType, ['text', 'number', 'select', 'date'])) $fieldType = 'text';

        // 按换行拆分，过滤空行
        $names = array_values(array_filter(array_map('trim', explode("\n", $namesStr)), fn($n) => $n !== ''));
        if (empty($names)) { echo json_encode(['success' => false, 'error' => LanguageManager::t('field_name_required')], JSON_UNESCAPED_UNICODE); exit; }

        // 限制单次最多 50 个字段
        if (count($names) > 50) $names = array_slice($names, 0, 50);

        // 构建字段定义数组
        $defs = [];
        foreach ($names as $name) $defs[] = ['name' => $name, 'field_type' => $fieldType, 'required' => 0];

        try {
            $created = LedgerDb::batchCreateFields($defs, $mode);
            AuditLog::log('ledger', 'field_create', 'field', $fieldType . ' batch ' . count($names) . ' fields');
            echo json_encode(['success' => true, 'created' => count($created), 'fields' => $created], JSON_UNESCAPED_UNICODE);
        } catch (\Throwable $e) {
            echo json_encode(['success' => false, 'error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
        }
        exit;
    }
}
