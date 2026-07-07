<?php
/**
 * 网络专线 — 编辑单个字段控制器（AJAX 接口）
 */

namespace Modules\ZabbixNetworkLine\Actions;

use CController;
require_once dirname(__DIR__) . '/lib/NetlinDb.php';
require_once dirname(__DIR__) . '/lib/LanguageManager.php';
require_once dirname(__DIR__) . '/lib/AuditLog.php';
use Modules\ZabbixNetworkLine\Lib\NetlinDb;
use Modules\ZabbixNetworkLine\Lib\LanguageManager;
use Modules\ZabbixNetworkLine\Lib\AuditLog;

class NetlinFieldSave extends CController {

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
        $ret = $this->validateInput(['field_id' => 'required|int32', 'name' => 'required|string', 'field_type' => 'string', 'options' => 'string', 'required' => 'in 0,1']);
        if (!$ret) { echo json_encode(['success' => false, 'error' => LanguageManager::t('invalid_input')], JSON_UNESCAPED_UNICODE); exit; }
        return $ret;
    }

    /**
     * 检查用户权限
     * @return bool 有权限返回 true
     */
    protected function checkPermissions(): bool { return $this->getUserType() >= USER_TYPE_ZABBIX_USER; }

    /**
     * 保存单条记录（新增或更新）
     */
    protected function doAction(): void {
        $field = [
            'field_id'   => (int)$this->getInput('field_id'),
            'name'       => $this->getInput('name'),
            'field_type' => $this->getInput('field_type', 'text'),
            'options'    => $this->getInput('options', null),
            'required'   => (int)$this->getInput('required', 0),
        ];

        try {
            $saved = NetlinDb::saveField($field);
            $fieldAction = $field['field_id'] ? 'field_update' : 'field_create';
            AuditLog::log('netlin', $fieldAction, 'field', $field['name']);
            echo json_encode(['success' => true, 'field' => $saved], JSON_UNESCAPED_UNICODE);
        } catch (\Throwable $e) {
            echo json_encode(['success' => false, 'error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
        }
        exit;
    }
}
