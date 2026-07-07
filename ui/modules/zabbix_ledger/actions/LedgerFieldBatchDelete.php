<?php
/**
 * 设备台账 — 批量删除字段控制器（AJAX 接口）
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

class LedgerFieldBatchDelete extends CController {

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
        $ids = array_values(array_filter(array_map('intval', explode(',', (string)$this->getInput('ids')))));
        if (empty($ids)) { echo json_encode(['success' => false], JSON_UNESCAPED_UNICODE); exit; }

        try {
            $total = count($ids);
            $deleted = LedgerDb::batchDeleteFields($ids);
            $delFids = explode(',', $_POST['ids'] ?? '');
            AuditLog::log('ledger', 'field_delete', 'field', 'batch ' . count($delFids) . ' fields');
            $skipped = $total - $deleted;
            $msg = '';
            if ($deleted > 0 && $skipped > 0) {
                $msg = "已删除 {$deleted} 个字段，{$skipped} 个因有数据跳过";
            } elseif ($deleted === 0 && $skipped > 0) {
                $msg = "无法删除：所选字段均存在数据";
            }
            echo json_encode(['success' => true, 'deleted' => $deleted, 'message' => $msg], JSON_UNESCAPED_UNICODE);
        } catch (\Throwable $e) {
            echo json_encode(['success' => false, 'error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
        }
        exit;
    }
}
