<?php
/**
 * 保存设备位置（新建/更新）
 */

namespace Modules\ZabbixRack\Actions;

use CController;

require_once dirname(__DIR__) . '/lib/LanguageManager.php';
require_once dirname(__DIR__) . '/lib/DeviceManager.php';

use Modules\ZabbixRack\Lib\LanguageManager;
use Modules\ZabbixRack\Lib\DeviceManager;

class PlacementSave extends CController {

    protected function init(): void {
        if (method_exists($this, 'disableCsrfValidation')) {
            $this->disableCsrfValidation();
        }
        elseif (method_exists($this, 'disableSIDvalidation')) {
            $this->disableSIDvalidation();
        }
    }

    protected function checkInput(): bool {
        $fields = [
            'id' => 'string',
            'deviceid' => 'required|string',
            'rackid' => 'required|string',
            'u_start' => 'required|int32',
            'u_end' => 'required|int32',
            'description' => 'string'
        ];

        $ret = $this->validateInput($fields);

        if (!$ret) {
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'error' => LanguageManager::t('invalid_input')]);
            exit;
        }

        return $ret;
    }

    protected function checkPermissions(): bool {
        return $this->checkAccess('ui.monitoring.hosts');
    }

    protected function doAction(): void {
        $result = DeviceManager::savePlacement([
            'id' => $this->getInput('id', ''),
            'deviceid' => $this->getInput('deviceid'),
            'rackid' => $this->getInput('rackid'),
            'u_start' => $this->getInput('u_start'),
            'u_end' => $this->getInput('u_end'),
            'description' => $this->getInput('description', '')
        ]);

        header('Content-Type: application/json');

        if (!$result['success']) {
            $key = $result['error'] !== '' ? $result['error'] : 'operation_failed';
            echo json_encode(['success' => false, 'error' => LanguageManager::t($key)]);
            exit;
        }

        echo json_encode([
            'success' => true,
            'id' => $result['id'],
            'message' => LanguageManager::t('save_success')
        ]);
        exit;
    }
}
