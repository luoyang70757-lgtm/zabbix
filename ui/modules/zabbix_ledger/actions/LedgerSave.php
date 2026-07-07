<?php
/**
 * 设备台账 — 保存设备控制器（新增/编辑，AJAX 接口）
 * 接收 POST 中的 field_N 参数作为自定义字段值
 */

namespace Modules\ZabbixLedger\Actions;

use CController;

require_once dirname(__DIR__) . '/lib/LedgerDb.php';
require_once dirname(__DIR__) . '/lib/LanguageManager.php';
require_once dirname(__DIR__) . '/lib/AuditLog.php';

use Modules\ZabbixLedger\Lib\LedgerDb;
use Modules\ZabbixLedger\Lib\LanguageManager;
use Modules\ZabbixLedger\Lib\AuditLog;

class LedgerSave extends CController {

    /**
     * 初始化：禁用 CSRF 验证（兼容 Zabbix 6.x/7.x）
     */
    public function init(): void {
        if (method_exists($this, 'disableCsrfValidation')) $this->disableCsrfValidation();
        elseif (method_exists($this, 'disableSIDvalidation')) $this->disableSIDvalidation();
    }

    /** 校验：device_id 可选（新增时不传） */
    protected function checkInput(): bool {
        return $this->validateInput(['device_id' => 'int32']);
    }

    /**
     * 检查用户权限
     * @return bool 有权限返回 true
     */
    protected function checkPermissions(): bool {
        return $this->getUserType() >= USER_TYPE_ZABBIX_USER;
    }

    /**
     * 保存单条记录（新增或更新）
     */
    protected function doAction(): void {
        LedgerDb::install();
        // 从 POST 中提取所有 field_N 参数作为自定义字段值
        $fieldValues = [];
        foreach ($_POST as $key => $value) {
            if (strpos($key, 'field_') === 0) {           // 匹配 field_123 格式
                $fid = (int)substr($key, 6);              // 提取字段 ID
                if ($fid > 0) $fieldValues[$fid] = (string)$value;
            }
        }

        // 构建设备数据
        $device = [
            'device_id'    => $this->getInput('device_id', null),  // 有则更新，无则新增
            'field_values' => $fieldValues,                        // 自定义字段值
        ];

        try {
            $saved = LedgerDb::saveDevice($device);
            $action = $device['device_id'] ? 'update' : 'create';
            AuditLog::log('ledger', $action, 'record', 'device_id=' . $saved['device_id']);
            header('Content-Type: application/json');
            echo json_encode(['success' => true, 'device_id' => $saved['device_id']], JSON_UNESCAPED_UNICODE);
        } catch (\Throwable $e) {
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
        }
        exit;
    }
}
