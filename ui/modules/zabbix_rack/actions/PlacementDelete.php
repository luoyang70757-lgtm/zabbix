<?php
/**
 * 删除设备位置
 */

namespace Modules\ZabbixRack\Actions;

use CController;

require_once dirname(__DIR__) . '/lib/LanguageManager.php';
require_once dirname(__DIR__) . '/lib/DeviceManager.php';

use Modules\ZabbixRack\Lib\LanguageManager;
use Modules\ZabbixRack\Lib\DeviceManager;

class PlacementDelete extends CController {

    protected function init(): void {
        if (method_exists($this, 'disableCsrfValidation')) {
            $this->disableCsrfValidation();
        }
        elseif (method_exists($this, 'disableSIDvalidation')) {
            $this->disableSIDvalidation();
        }
    }

    protected function checkInput(): bool {
        $fields = ['id' => 'required|string'];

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
        $success = DeviceManager::deletePlacement($this->getInput('id'));

        header('Content-Type: application/json');
        echo json_encode([
            'success' => $success,
            'message' => $success ? LanguageManager::t('delete_success') : LanguageManager::t('delete_failed')
        ]);
        exit;
    }
}
