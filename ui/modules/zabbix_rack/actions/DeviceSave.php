<?php
/**
 * 保存设备（新建/更新）
 */

namespace Modules\ZabbixRack\Actions;

use CController;

require_once dirname(__DIR__) . '/lib/LanguageManager.php';
require_once dirname(__DIR__) . '/lib/DeviceManager.php';

use Modules\ZabbixRack\Lib\LanguageManager;
use Modules\ZabbixRack\Lib\DeviceManager;

class DeviceSave extends CController {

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
            'name' => 'required|string',
            'type' => 'string',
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
        $result = DeviceManager::saveDevice([
            'id' => $this->getInput('id', ''),
            'name' => $this->getInput('name', ''),
            'type' => $this->getInput('type', 'patch_panel'),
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
