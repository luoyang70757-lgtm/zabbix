<?php
/**
 * 设备台账 — 删除单个字段控制器（AJAX 接口）
 * 级联删除关联的 field_values 数据
 */

namespace Modules\ZabbixLedger\Actions;

use CController;
require_once dirname(__DIR__) . '/lib/LedgerDb.php';
require_once dirname(__DIR__) . '/lib/LanguageManager.php';
require_once dirname(__DIR__) . '/lib/AuditLog.php';
use Modules\ZabbixLedger\Lib\LedgerDb;
use Modules\ZabbixLedger\Lib\LanguageManager;
use Modules\ZabbixLedger\Lib\AuditLog;

class LedgerFieldDelete extends CController {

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
        $ret = $this->validateInput(['field_id' => 'required|int32']);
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
        try {
            $deleted = LedgerDb::deleteField((int)$this->getInput('field_id'));
            $fid = (int)$this->getInput('field_id');
            AuditLog::log('ledger', 'field_delete', 'field', 'field_id=' . $fid);
            echo json_encode(['success' => $deleted], JSON_UNESCAPED_UNICODE);
        } catch (\Throwable $e) {
            echo json_encode(['success' => false, 'error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
        }
        exit;
    }
}
