<?php
/**
 * 设备台账 — 批量删除设备控制器（AJAX 接口）
 * 接收逗号分隔的 ids 参数
 */

namespace Modules\ZabbixLedger\Actions;

use CController;
require_once dirname(__DIR__) . '/lib/LedgerDb.php';
require_once dirname(__DIR__) . '/lib/LanguageManager.php';
require_once dirname(__DIR__) . '/lib/AuditLog.php';
use Modules\ZabbixLedger\Lib\LedgerDb;
use Modules\ZabbixLedger\Lib\LanguageManager;
use Modules\ZabbixLedger\Lib\AuditLog;

class LedgerBatchDelete extends CController {

    /**
     * 初始化：禁用 CSRF 验证（兼容 Zabbix 6.x/7.x）
     */
    public function init(): void {
        if (method_exists($this, 'disableCsrfValidation')) $this->disableCsrfValidation();
        elseif (method_exists($this, 'disableSIDvalidation')) $this->disableSIDvalidation();
    }

    protected function checkInput(): bool {
        $ret = $this->validateInput(['ids' => 'required|string']);
        if (!$ret) { echo json_encode(['success' => false, 'error' => LanguageManager::t('invalid_input')], JSON_UNESCAPED_UNICODE); exit; }
        return $ret;
    }

    /**
     * 检查用户权限
     * @return bool 有权限返回 true
     */
    protected function checkPermissions(): bool { return $this->getUserType() >= USER_TYPE_ZABBIX_USER; }

    /**
     * 删除单条记录
     */
    protected function doAction(): void {
        // 解析逗号分隔的 ID 列表
        $ids = array_values(array_filter(array_map('intval', explode(',', (string)$this->getInput('ids')))));
        if (empty($ids)) { echo json_encode(['success' => false], JSON_UNESCAPED_UNICODE); exit; }

        try {
            $deleted = LedgerDb::batchDeleteDevices($ids);
            $delIds = explode(',', $_POST['ids'] ?? '');
            AuditLog::log('ledger', 'delete', 'record', 'batch ' . count($delIds) . ' records');
            echo json_encode(['success' => true, 'deleted' => $deleted], JSON_UNESCAPED_UNICODE);
        } catch (\Throwable $e) {
            echo json_encode(['success' => false, 'error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
        }
        exit;
    }
}
