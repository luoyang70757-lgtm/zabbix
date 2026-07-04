<?php
/**
 * 网络专线 — 删除记录控制器（AJAX 接口）
 */

namespace Modules\ZabbixNetworkLine\Actions;

use CController;
require_once dirname(__DIR__) . '/lib/NetlinDb.php';
require_once dirname(__DIR__) . '/lib/LanguageManager.php';
require_once dirname(__DIR__) . '/lib/AuditLog.php';
use Modules\ZabbixNetworkLine\Lib\NetlinDb;
use Modules\ZabbixNetworkLine\Lib\LanguageManager;
use Modules\ZabbixNetworkLine\Lib\AuditLog;

class NetlinDelete extends CController {

    public function init(): void {
        if (method_exists($this, 'disableCsrfValidation')) $this->disableCsrfValidation();
        elseif (method_exists($this, 'disableSIDvalidation')) $this->disableSIDvalidation();
    }

    protected function checkInput(): bool {
        $ret = $this->validateInput(['item_id' => 'required|int32']);
        if (!$ret) { echo json_encode(['success' => false, 'error' => LanguageManager::t('invalid_input')], JSON_UNESCAPED_UNICODE); exit; }
        return $ret;
    }

    protected function checkPermissions(): bool { return $this->getUserType() >= USER_TYPE_ZABBIX_USER; }

    protected function doAction(): void {
        $itemId = (int)$this->getInput('item_id');
        try {
            $deleted = NetlinDb::deleteItem($itemId);
            AuditLog::log('netlin', 'delete', 'record', 'id=' . $itemId);
            echo json_encode(['success' => $deleted], JSON_UNESCAPED_UNICODE);
        } catch (\Throwable $e) {
            echo json_encode(['success' => false, 'error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
        }
        exit;
    }
}
