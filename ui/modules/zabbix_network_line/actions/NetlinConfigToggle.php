<?php
/**
 * 网络专线 — 切换配置开关（AJAX 接口）
 *
 * 用于锁定/解锁表头管理功能。
 */

namespace Modules\ZabbixNetworkLine\Actions;

use CController;
require_once dirname(__DIR__) . '/lib/NetlinDb.php';
require_once dirname(__DIR__) . '/lib/LanguageManager.php';
use Modules\ZabbixNetworkLine\Lib\NetlinDb;
use Modules\ZabbixNetworkLine\Lib\LanguageManager;

class NetlinConfigToggle extends CController {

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
        $ret = $this->validateInput(['key' => 'required|string', 'value' => 'string']);
        if (!$ret) { echo json_encode(['success' => false, 'error' => LanguageManager::t('invalid_input')], JSON_UNESCAPED_UNICODE); exit; }
        return $ret;
    }

    /**
     * 检查用户权限
     * @return bool 有权限返回 true
     */
    protected function checkPermissions(): bool { return $this->getUserType() >= USER_TYPE_ZABBIX_USER; }

    /**
     * 切换配置值
     */
    protected function doAction(): void {
        $key   = trim((string)$this->getInput('key', ''));
        $value = trim((string)$this->getInput('value', '0'));

        if ($key === '') {
            echo json_encode(['success' => false, 'error' => LanguageManager::t('invalid_input')], JSON_UNESCAPED_UNICODE);
            exit;
        }

        try {
            NetlinDb::setConfig($key, $value);
            echo json_encode(['success' => true, 'key' => $key, 'value' => $value], JSON_UNESCAPED_UNICODE);
        } catch (\Throwable $e) {
            echo json_encode(['success' => false, 'error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
        }
        exit;
    }
}
