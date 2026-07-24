<?php
/**
 * ItemID JSON 数据接口
 *
 * 提供 AJAX 异步调用的 JSON 数据端点。
 * 返回监控项信息和关联故障事件的 JSON 格式数据，
 * 供前端页面实现无刷新更新。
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

    /**
     * 初始化：禁用 CSRF 校验
     *
     * AJAX 接口无需 CSRF 令牌。
     */
    public function init(): void {
        if (method_exists($this, 'disableCsrfValidation')) {
            $this->disableCsrfValidation();
        } elseif (method_exists($this, 'disableSIDvalidation')) {
            $this->disableSIDvalidation();
        }
    }

    /**
     * 输入校验
     *
     * itemid 必须为正整数（int32 类型）。
     * 校验失败时直接返回 JSON 错误响应。
     */
    protected function checkInput(): bool {
        $fields = ['itemid' => 'int32'];
        $ret = $this->validateInput($fields);
        if ($ret) {
            $itemid = $this->getInput('itemid');
            if (!ctype_digit((string)$itemid) || (int)$itemid <= 0) {
                $this->setResponse(new CControllerResponseData([
                    'json' => ['success' => false, 'error' => LanguageManager::t('Invalid item ID format.')]
                ]));
                $ret = false;
            }
        }
        return $ret;
    }

    /**
     * 权限检查
     *
     * 同主页面，允许所有已登录用户。
     */
    protected function checkPermissions(): bool {
        if (method_exists($this, 'getUserType')) {
            return $this->getUserType() >= USER_TYPE_ZABBIX_USER;
        }
        return true;
    }

    /**
     * 核心业务逻辑
     *
     * 与 ItemId::doAction() 逻辑相同，但返回 JSON 格式数据。
     * 返回数据包含：success 状态、item 信息、events 列表、host_ip。
     */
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
                // 先尝试作为 itemid 直接查询
                $realId = $id;
                $params = [
                    'output' => ['itemid','hostid','name','key_','delay','type','status',
                                 'value_type','lastvalue','lastclock','state','error','description'],
                    'itemids' => [$id],
                    'limit' => 1,
                ];

                // selectHosts 在部分版本不可用时降级
                try {
                    $params['selectHosts'] = ['hostid','name'];
                    $items = API::Item()->get($params);
                } catch (\Throwable $e1) {
                    unset($params['selectHosts']);
                    $items = API::Item()->get($params);
                }

                // 未找到时尝试智能解析
                if (empty($items)) {
                    $realId = $this->resolveToItemId($id);
                    if ($realId !== null && $realId != $id) {
                        $params['itemids'] = [$realId];
                        $items = API::Item()->get($params);
                    }
                }

                $item = $items[0] ?? null;

                if ($item !== null) {
                    // 查询故障事件
                    $events = ItemIdDb::getEventsByItemId((int)$item['itemid'], $from, $till);
                    // 获取主机 IP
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

    /**
     * 智能 ID 解析（同 ItemId::resolveItemId）
     *
     * @param int $id 用户输入的 ID
     * @return int|null 解析到的 itemid，失败返回 null
     */
    private function resolveToItemId(int $id): ?int {
        // event → trigger → item
        try {
            $evts = API::Event()->get(['output'=>['eventid','objectid'],'eventids'=>[$id],'limit'=>1]);
            if (!empty($evts)) {
                $t = API::Trigger()->get(['output'=>['triggerid'],'selectFunctions'=>['itemid'],'triggerids'=>[(int)$evts[0]['objectid']],'limit'=>1]);
                if (!empty($t) && !empty($t[0]['functions'])) return (int)$t[0]['functions'][0]['itemid'];
            }
        } catch (\Throwable $e) {}
        // trigger → item
        try {
            $t = API::Trigger()->get(['output'=>['triggerid'],'selectFunctions'=>['itemid'],'triggerids'=>[$id],'limit'=>1]);
            if (!empty($t) && !empty($t[0]['functions'])) return (int)$t[0]['functions'][0]['itemid'];
        } catch (\Throwable $e) {}
        return null;
    }
}
