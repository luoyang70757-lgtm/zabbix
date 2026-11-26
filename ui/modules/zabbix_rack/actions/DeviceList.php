<?php
/**
 * 设备库控制器
 * 管理不纳入 Zabbix 主机统计的机柜设备（配线架、空面板、预留位等）
 */

namespace Modules\ZabbixRack\Actions;

use CController;
use CControllerResponseData;

require_once dirname(__DIR__) . '/lib/LanguageManager.php';
require_once dirname(__DIR__) . '/lib/RackConfig.php';
require_once dirname(__DIR__) . '/lib/DeviceManager.php';

use Modules\ZabbixRack\Lib\LanguageManager;
use Modules\ZabbixRack\Lib\RackConfig;
use Modules\ZabbixRack\Lib\DeviceManager;

class DeviceList extends CController {

    protected function init(): void {
        if (method_exists($this, 'disableCsrfValidation')) {
            $this->disableCsrfValidation();
        }
        elseif (method_exists($this, 'disableSIDvalidation')) {
            $this->disableSIDvalidation();
        }
    }

    protected function checkInput(): bool {
        return true;
    }

    protected function checkPermissions(): bool {
        return $this->checkAccess('ui.monitoring.hosts');
    }

    protected function doAction(): void {
        $devices = DeviceManager::listDevices();
        $placements = DeviceManager::getPlacements();

        $rooms = RackConfig::getRooms();
        $racks = RackConfig::getRacks();

        $roomNames = [];
        foreach ($rooms as $room) {
            $roomNames[$room['id']] = $room['name'];
        }
        foreach ($racks as &$rack) {
            $rack['room_name'] = $roomNames[$rack['room_id']] ?? '';
        }
        unset($rack);

        $data = [
            'devices' => $devices,
            'placements' => $placements,
            'rooms' => $rooms,
            'racks' => $racks,
            'lang' => LanguageManager::class
        ];

        $response = new CControllerResponseData($data);
        $response->setTitle(LanguageManager::t('device_library'));

        $this->setResponse($response);
    }
}
