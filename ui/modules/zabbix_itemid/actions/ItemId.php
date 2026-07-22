<?php
/**
 * ItemID main page action
 *
 * @package Modules\ZabbixItemId\Actions
 */

namespace Modules\ZabbixItemId\Actions;

use CController;
use CControllerResponseData;
use API;

require_once dirname(__DIR__) . '/lib/ItemIdDb.php';
require_once dirname(__DIR__) . '/lib/LanguageManager.php';

use Modules\ZabbixItemId\Lib\ItemIdDb;
use Modules\ZabbixItemId\Lib\LanguageManager;

class ItemId extends CController {

    public function init(): void {
        // Disable CSRF for GET requests (Zabbix 6.0 uses disableSIDvalidation, 7.0+ uses disableCsrfValidation)
        if (method_exists($this, 'disableCsrfValidation')) {
            $this->disableCsrfValidation();
        } elseif (method_exists($this, 'disableSIDvalidation')) {
            $this->disableSIDvalidation();
        }
    }

    protected function checkInput(): bool {
        $fields = ['itemid' => 'string'];
        $this->validateInput($fields);
        return true;
    }

    protected function checkPermissions(): bool {
        // Allow any logged-in user
        if (method_exists($this, 'getUserType')) {
            return $this->getUserType() >= USER_TYPE_ZABBIX_USER;
        }
        return true;
    }

    protected function doAction(): void {
        $raw = $this->hasInput('itemid') ? $this->getInput('itemid') : '';
        $itemid = 0;
        $displayId = $raw; // Keep original input for the form field

        // Validate manually: must be a positive integer
        if ($raw !== '' && $raw !== null) {
            if (ctype_digit((string)$raw)) {
                $itemid = (int)$raw;
            } else {
                // Invalid — show error and stop
                $response = new CControllerResponseData([
                    'title'    => LanguageManager::t('ItemID'),
                    'itemid'   => 0,
                    'item'     => null,
                    'events'   => [],
                    'host_ip'  => null,
                    'from'     => '',
                    'till'     => '',
                    'error'    => LanguageManager::t('Invalid item ID format.'),
                    'language' => LanguageManager::getCurrentLanguage(),
                ]);
                $response->setTitle(LanguageManager::t('ItemID'));
                $this->setResponse($response);
                return;
            }
        }

        // Default time range: last 7 days
        $till = time();
        $from = strtotime('-7 days', $till);

        $item    = null;
        $events  = [];
        $hostIp  = null;
        $error   = null;

        if ($itemid > 0) {
            try {
                $params = [
                    'output' => ['itemid', 'hostid', 'name', 'key_', 'delay', 'type', 'status',
                                 'value_type', 'lastvalue', 'lastclock', 'state', 'error', 'description'],
                    'itemids' => [$itemid],
                    'limit' => 1,
                ];

                try {
                    $params['selectHosts'] = ['hostid', 'name'];
                    $items = API::Item()->get($params);
                } catch (\Throwable $e1) {
                    unset($params['selectHosts']);
                    $items = API::Item()->get($params);
                }

                $item = $items[0] ?? null;

                // If item not found, try resolving from event ID or trigger ID
                if ($item === null) {
                    $realItemId = self::resolveItemId($itemid);
                    if ($realItemId !== null && $realItemId != $itemid) {
                        $params['itemids'] = [$realItemId];
                        $items = API::Item()->get($params);
                        $item = $items[0] ?? null;
                        if ($item !== null) {
                            $itemid = $realItemId;
                        }
                    }
                }

                if ($item === null) {
                    $error = LanguageManager::t('Item not found or access denied.');
                } else {
                    $events = ItemIdDb::getEventsByItemId($itemid, $from, $till);

                    try {
                        $hosts = API::Host()->get([
                            'output' => ['hostid'],
                            'selectInterfaces' => ['ip', 'type', 'main'],
                            'hostids' => [$item['hostid']],
                            'limit' => 1,
                        ]);
                        if (!empty($hosts) && !empty($hosts[0]['interfaces'])) {
                            foreach ($hosts[0]['interfaces'] as $iface) {
                                if ($iface['main'] == 1) { $hostIp = $iface['ip']; break; }
                            }
                            if ($hostIp === null) $hostIp = $hosts[0]['interfaces'][0]['ip'];
                        }
                    } catch (\Throwable $e2) {}
                }
            } catch (\Throwable $e) {
                $error = LanguageManager::t('Failed to fetch events.');
            }
        }

        $response = new CControllerResponseData([
            'title'    => LanguageManager::t('ItemID'),
            'itemid'   => $itemid,
            'display_id' => $displayId,
            'item'     => $item,
            'events'   => $events,
            'host_ip'  => $hostIp,
            'from'     => date('Y-m-d H:i:s', $from),
            'till'     => date('Y-m-d H:i:s', $till),
            'error'    => $error,
            'language' => LanguageManager::getCurrentLanguage(),
        ]);

        $response->setTitle(LanguageManager::t('ItemID'));
        $this->setResponse($response);
    }

    private static function resolveItemId(int $id): ?int {
        // Try as event → get trigger → get item
        try {
            $events = API::Event()->get([
                'output' => ['eventid', 'objectid'],
                'eventids' => [$id],
                'limit' => 1,
            ]);
            if (!empty($events)) {
                $triggerId = (int)$events[0]['objectid'];
                $triggers = API::Trigger()->get([
                    'output' => ['triggerid'],
                    'selectFunctions' => ['itemid'],
                    'triggerids' => [$triggerId],
                    'limit' => 1,
                ]);
                if (!empty($triggers) && !empty($triggers[0]['functions'])) {
                    return (int)$triggers[0]['functions'][0]['itemid'];
                }
            }
        } catch (\Throwable $e) {}

        // Try as trigger → get item directly
        try {
            $triggers = API::Trigger()->get([
                'output' => ['triggerid'],
                'selectFunctions' => ['itemid'],
                'triggerids' => [$id],
                'limit' => 1,
            ]);
            if (!empty($triggers) && !empty($triggers[0]['functions'])) {
                return (int)$triggers[0]['functions'][0]['itemid'];
            }
        } catch (\Throwable $e) {}

        return null;
    }
}
