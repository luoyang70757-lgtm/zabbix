<?php
/**
 * IP地址管理 — 批量删除字段控制器（AJAX 接口）
 */

namespace Modules\ZabbixIpam\Actions;

use CController;
require_once dirname(__DIR__) . '/lib/IpamDb.php';
require_once dirname(__DIR__) . '/lib/LanguageManager.php';
require_once dirname(__DIR__) . '/lib/AuditLog.php';
use Modules\ZabbixIpam\Lib\IpamDb;
use Modules\ZabbixIpam\Lib\LanguageManager;
use Modules\ZabbixIpam\Lib\AuditLog;

class IpamFieldBatchDelete extends CController {

    public function init(): void {
        if (method_exists($this, 'disableCsrfValidation')) $this->disableCsrfValidation();
        elseif (method_exists($this, 'disableSIDvalidation')) $this->disableSIDvalidation();
    }

    protected function checkInput(): bool {
        $ret = $this->validateInput(['ids' => 'required|string']);
        if (!$ret) { echo json_encode(['success' => false, 'error' => LanguageManager::t('invalid_input')], JSON_UNESCAPED_UNICODE); exit; }
        return $ret;
    }

    protected function checkPermissions(): bool { return $this->getUserType() >= USER_TYPE_ZABBIX_USER; }

    protected function doAction(): void {
        $ids = array_values(array_filter(array_map('intval', explode(',', (string)$this->getInput('ids')))));
        if (empty($ids)) { echo json_encode(['success' => false], JSON_UNESCAPED_UNICODE); exit; }

        $mode = $_POST['mode'] ?? 'planning';

        try {
            $deleted = IpamDb::batchDeleteFields($ids, $mode);
            $delFids = explode(',', $_POST['ids'] ?? '');
            AuditLog::log('ipam', 'field_delete', 'field', 'batch ' . count($delFids) . ' fields');
            echo json_encode(['success' => true, 'deleted' => $deleted], JSON_UNESCAPED_UNICODE);
        } catch (\Throwable $e) {
            echo json_encode(['success' => false, 'error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
        }
        exit;
    }
}
