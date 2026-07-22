<?php
/**
 * ItemID JSON data endpoint — returns item info + events for AJAX refresh
 *
 * @package Modules\ZabbixItemId\Actions
 */

namespace Modules\ZabbixItemId\Actions;

use CController;
use API;

require_once dirname(__DIR__) . '/lib/ItemIdDb.php';
require_once dirname(__DIR__) . '/lib/LanguageManager.php';

use Modules\ZabbixItemId\Lib\ItemIdDb;
use Modules\ZabbixItemId\Lib\LanguageManager;

class ItemIdData extends CController {

    public function init(): void {
        if (method_exists($this, 'disableCsrfValidation')) {
            $this->disableCsrfValidation();
        } elseif (method_exists($this, 'disableSIDvalidation')) {
            $this->disableSIDvalidation();
        }
    }

    protected function checkInput(): bool {
        $fields = ['itemid' => 'int32'];
        $ret = $this->validateInput($fields);
        if ($ret) {
            $itemid = $this->getInput('itemid');
            if (!ctype_digit((string)$itemid) || (int)$itemid <= 0) {
                $this->setResponse(new CControllerResponseData(['json' => ['success' => false, 'error' => LanguageManager::t('Invalid item ID format.')]]));
                $ret = false;
            }
        }
        return $ret;
    }

    protected function checkPermissions(): bool {
        if (method_exists($this, 'getUserType')) {
            return $this->getUserType() >= USER_TYPE_ZABBIX_USER;
        }
        return true;
    }

    protected function doAction(): void {
        $id = (int)$this->getInput('itemid');
        $till = time();
        $from = strtotime('-7 days', $till);

        $item   = null;
        $events = [];
        $hostIp = null;
        $error  = null;

        if ($id > 0) {
            try {
                // Try as item ID, fallback to event/trigger ID resolution
                $realId = $id;
                $params = [
                    'output' => ['itemid','hostid','name','key_','delay','type','status',
                                 'value_type','lastvalue','lastclock','state','error','description'],
                    'itemids' => [$id],
                    'limit' => 1,
                ];

                try {
                    $params['selectHosts'] = ['hostid','name'];
                    $items = API::Item()->get($params);
                } catch (\Throwable $e1) {
                    unset($params['selectHosts']);
                    $items = API::Item()->get($params);
                }

                if (empty($items)) {
                    $realId = $this->resolveToItemId($id);
                    if ($realId !== null && $realId != $id) {
                        $params['itemids'] = [$realId];
                        $items = API::Item()->get($params);
                    }
                }

                $item = $items[0] ?? null;

                if ($item !== null) {
                    $events = ItemIdDb::getEventsByItemId((int)$item['itemid'], $from, $till);

                    // Host IP
                    try {
                        $hosts = API::Host()->get([
                            'output' => ['hostid'],
                            'selectInterfaces' => ['ip','type','main'],
                            'hostids' => [$item['hostid']],
                            'limit' => 1,
                        ]);
                        if (!empty($hosts) && !empty($hosts[0]['interfaces'])) {
                            foreach ($hosts[0]['interfaces'] as $if) {
                                if ($if['main'] == 1) { $hostIp = $if['ip']; break; }
                            }
                            if ($hostIp === null) $hostIp = $hosts[0]['interfaces'][0]['ip'];
                        }
                    } catch (\Throwable $e) {}
                } else {
                    $error = LanguageManager::t('Item not found or access denied.');
                }
            } catch (\Throwable $e) {
                $error = LanguageManager::t('Failed to fetch events.');
            }
        }

        $this->setResponse(new CControllerResponseData([
            'json' => [
                'success' => $error === null,
                'error'   => $error,
                'item'    => $item,
                'events'  => $events,
                'host_ip' => $hostIp,
            ]
        ]));
    }

    private function resolveToItemId(int $id): ?int {
        try {
            $evts = API::Event()->get(['output'=>['eventid','objectid'],'eventids'=>[$id],'limit'=>1]);
            if (!empty($evts)) {
                $t = API::Trigger()->get(['output'=>['triggerid'],'selectFunctions'=>['itemid'],'triggerids'=>[(int)$evts[0]['objectid']],'limit'=>1]);
                if (!empty($t) && !empty($t[0]['functions'])) return (int)$t[0]['functions'][0]['itemid'];
            }
        } catch (\Throwable $e) {}
        try {
            $t = API::Trigger()->get(['output'=>['triggerid'],'selectFunctions'=>['itemid'],'triggerids'=>[$id],'limit'=>1]);
            if (!empty($t) && !empty($t[0]['functions'])) return (int)$t[0]['functions'][0]['itemid'];
        } catch (\Throwable $e) {}
        return null;
    }
}
