<?php
/**
 * 删除机房控制器
 */

namespace Modules\ZabbixRack\Actions;

use CController;

require_once dirname(__DIR__) . '/lib/LanguageManager.php';
require_once dirname(__DIR__) . '/lib/RackConfig.php';

use Modules\ZabbixRack\Lib\LanguageManager;
use Modules\ZabbixRack\Lib\RackConfig;

class RoomDelete extends CController {
    
    protected function init(): void {
        // 兼容Zabbix 6和7
        if (method_exists($this, 'disableCsrfValidation')) {
            $this->disableCsrfValidation(); // Zabbix 7
        } elseif (method_exists($this, 'disableSIDvalidation')) {
            $this->disableSIDvalidation(); // Zabbix 6
        }
    }
    
    protected function checkInput(): bool {
        $fields = [
            'id' => 'required|string'
        ];
        
        $ret = $this->validateInput($fields);
        
        if (!$ret) {
            header('Content-Type: application/json');
            echo json_encode([
                'success' => false,
                'error' => LanguageManager::t('invalid_input')
            ]);
            exit;
        }
        
        return $ret;
    }
    
    protected function checkPermissions(): bool {
        return $this->checkAccess('ui.monitoring.hosts');
    }
    
    protected function doAction(): void {
        $roomId = $this->getInput('id');

        // 安全保护：机房下仍有主机时不允许删除（避免机柜被级联删除、主机标签变孤儿）
        $hostCount = RackConfig::countHostsInRoom($roomId);

        if ($hostCount > 0) {
            header('Content-Type: application/json');
            echo json_encode([
                'success' => false,
                'error' => sprintf(LanguageManager::t('cannot_delete_room_has_hosts'), $hostCount)
            ]);
            exit;
        }

        $success = RackConfig::deleteRoom($roomId);
        
        header('Content-Type: application/json');
        echo json_encode([
            'success' => $success,
            'message' => $success ? LanguageManager::t('delete_success') : LanguageManager::t('delete_failed')
        ]);
        exit;
    }
}
