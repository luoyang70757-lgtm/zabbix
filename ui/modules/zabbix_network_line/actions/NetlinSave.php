<?php
/**
 * 网络专线 — 保存记录控制器（AJAX 接口）
 */

namespace Modules\ZabbixNetworkLine\Actions;

use CController;

require_once dirname(__DIR__) . '/lib/NetlinDb.php';
require_once dirname(__DIR__) . '/lib/LanguageManager.php';

require_once dirname(__DIR__) . '/lib/AuditLog.php';
use Modules\ZabbixNetworkLine\Lib\NetlinDb;
use Modules\ZabbixNetworkLine\Lib\LanguageManager;
use Modules\ZabbixNetworkLine\Lib\AuditLog;

class NetlinSave extends CController {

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
        return $this->validateInput(['item_id' => 'int32']);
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
        NetlinDb::install();
        $fieldValues = [];
        foreach ($_POST as $key => $value) {
            if (strpos($key, 'field_') === 0) {
                $fid = (int)substr($key, 6);
                if ($fid > 0) $fieldValues[$fid] = (string)$value;
            }
        }

        $item = [
            'item_id'      => $this->getInput('item_id', null),
            'field_values' => $fieldValues,
        ];

        try {
            $saved = NetlinDb::saveItem($item);
            header('Content-Type: application/json');
            $action = $item['item_id'] ? 'update' : 'create';
            $itemId = $saved['item_id'] ?? 0;
            AuditLog::log('netlin', $action, 'record', 'item_id=' . $itemId);
            echo json_encode(['success' => true, 'item_id' => $saved['item_id']], JSON_UNESCAPED_UNICODE);
        } catch (\Throwable $e) {
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
        }
        exit;
    }
}
