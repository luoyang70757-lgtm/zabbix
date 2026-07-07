<?php
/**
 * IP地址管理 — 删除单个字段控制器（AJAX 接口）
 */

namespace Modules\ZabbixIpam\Actions;

use CController;
require_once dirname(__DIR__) . '/lib/IpamDb.php';
require_once dirname(__DIR__) . '/lib/LanguageManager.php';
require_once dirname(__DIR__) . '/lib/AuditLog.php';
use Modules\ZabbixIpam\Lib\AuditLog;
use Modules\ZabbixIpam\Lib\IpamDb;
use Modules\ZabbixIpam\Lib\LanguageManager;

class IpamFieldDelete extends CController {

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
        $mode = $_POST['mode'] ?? 'planning';
        try {
            $fid = (int)$this->getInput('field_id');
            $deleted = IpamDb::deleteField($fid, $mode);
            AuditLog::log('ipam', 'field_delete', 'field', $mode . ' field_id=' . $fid);
            echo json_encode(['success' => $deleted], JSON_UNESCAPED_UNICODE);
        } catch (\Throwable $e) {
            echo json_encode(['success' => false, 'error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
        }
        exit;
    }
}
