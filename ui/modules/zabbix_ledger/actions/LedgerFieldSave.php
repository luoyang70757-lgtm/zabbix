<?php
/**
 * 设备台账 — 编辑单个字段控制器（AJAX 接口）
 * 用于管理表头中行内编辑字段名和类型
 */

namespace Modules\ZabbixLedger\Actions;

use CController;
require_once dirname(__DIR__) . '/lib/LedgerDb.php';
require_once dirname(__DIR__) . '/lib/LanguageManager.php';
require_once dirname(__DIR__) . '/lib/AuditLog.php';
use Modules\ZabbixLedger\Lib\LedgerDb;
use Modules\ZabbixLedger\Lib\LanguageManager;
use Modules\ZabbixLedger\Lib\AuditLog;

class LedgerFieldSave extends CController {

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
        $ret = $this->validateInput(['field_id' => 'required|int32', 'name' => 'required|string', 'field_type' => 'string', 'options' => 'string', 'required' => 'in 0,1', 'is_pk' => 'in 0,1']);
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
        // 构建字段数据
        $field = [
            'field_id'   => (int)$this->getInput('field_id'),
            'name'       => $this->getInput('name'),                      // 字段显示名
            'field_type' => $this->getInput('field_type', 'text'),       // 字段类型
            'options'    => $this->getInput('options', null),             // select 选项 JSON
            'required'   => (int)$this->getInput('required', 0),         // 是否必填
            'is_pk'      => (int)($this->getInput('is_pk', 0)),          // 是否主键（导入去重用）
        ];

        try {
            $saved = LedgerDb::saveField($field);
            $fieldAction = $field['field_id'] ? 'field_update' : 'field_create';
            AuditLog::log('ledger', $fieldAction, 'field', $field['name']);
            echo json_encode(['success' => true, 'field' => $saved], JSON_UNESCAPED_UNICODE);
        } catch (\Throwable $e) {
            echo json_encode(['success' => false, 'error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
        }
        exit;
    }
}
