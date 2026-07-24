<?php
/**
 * ItemID 主页面控制器
 *
 * 处理 zabbix.php?action=itemid 请求。
 * 接收用户输入的 itemid（也支持 eventid / triggerid 自动解析），
 * 通过 Zabbix API 获取监控项信息和关联的历史故障事件。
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

    /**
     * 初始化：禁用 CSRF 校验
     *
     * 本页面为 GET 查询页面，无需 CSRF 令牌。
     * 兼容 Zabbix 6.0（disableSIDvalidation）和 7.0+（disableCsrfValidation）。
     */
    public function init(): void {
        if (method_exists($this, 'disableCsrfValidation')) {
            $this->disableCsrfValidation();
        } elseif (method_exists($this, 'disableSIDvalidation')) {
            $this->disableSIDvalidation();
        }
    }

    /**
     * 校验输入参数
     *
     * 定义允许的 GET 参数：itemid（字符串类型）。
     * 具体格式校验在 doAction() 中手动完成。
     */
    protected function checkInput(): bool {
        $fields = ['itemid' => 'string'];
        $this->validateInput($fields);
        return true;
    }

    /**
     * 权限检查
     *
     * 允许所有已登录的 Zabbix 用户访问（USER_TYPE_ZABBIX_USER 及以上）。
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
     * 1. 接收并校验 itemid 参数
     * 2. 通过 API::Item()->get() 查询监控项信息
     * 3. 如 itemid 未找到，尝试作为 eventid / triggerid 解析
     * 4. 通过 ItemIdDb 查询关联的故障事件
     * 5. 获取主机 IP 信息
     * 6. 返回渲染数据
     */
    protected function doAction(): void {
        // ---- 第 1 步：参数接收与校验 ----
        $raw = $this->hasInput('itemid') ? $this->getInput('itemid') : '';
        $itemid = 0;
        $displayId = $raw; // 保留原始输入，用于回显到搜索框

        // itemid 必须为正整数
        if ($raw !== '' && $raw !== null) {
            if (ctype_digit((string)$raw)) {
                $itemid = (int)$raw;
            } else {
                // 格式无效，返回错误信息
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

        // ---- 第 2 步：默认时间范围（最近 7 天） ----
        $till = time();                    // 当前时间
        $from = strtotime('-7 days', $till); // 7 天前

        $item   = null;
        $events = [];
        $hostIp = null;
        $error  = null;

        if ($itemid > 0) {
            try {
                // ---- 第 3 步：从 Zabbix API 获取监控项信息 ----
                $params = [
                    'output' => ['itemid', 'hostid', 'name', 'key_', 'delay', 'type', 'status',
                                 'value_type', 'lastvalue', 'lastclock', 'state', 'error', 'description'],
                    'itemids' => [$itemid],
                    'limit' => 1,
                ];

                // selectHosts 在部分 Zabbix 版本中不可用，异常时降级重试
                try {
                    $params['selectHosts'] = ['hostid', 'name'];
                    $items = API::Item()->get($params);
                } catch (\Throwable $e1) {
                    unset($params['selectHosts']);
                    $items = API::Item()->get($params);
                }

                $item = $items[0] ?? null;

                // ---- 第 4 步：智能 ID 解析 ----
                // 如果直接查询 itemid 未找到，尝试作为 eventid 或 triggerid 解析
                if ($item === null) {
                    $realItemId = self::resolveItemId($itemid);
                    if ($realItemId !== null && $realItemId != $itemid) {
                        $params['itemids'] = [$realItemId];
                        $items = API::Item()->get($params);
                        $item = $items[0] ?? null;
                        if ($item !== null) {
                            $itemid = $realItemId; // 更新为真实的 itemid
                        }
                    }
                }

                if ($item === null) {
                    $error = LanguageManager::t('Item not found or access denied.');
                } else {
                    // ---- 第 5 步：查询历史故障事件 ----
                    // 使用 ItemIdDb 执行数据库 SQL JOIN 查询
                    $events = ItemIdDb::getEventsByItemId($itemid, $from, $till);

                    // ---- 第 6 步：获取主机 IP ----
                    try {
                        $hosts = API::Host()->get([
                            'output' => ['hostid'],
                            'selectInterfaces' => ['ip', 'type', 'main'],
                            'hostids' => [$item['hostid']],
                            'limit' => 1,
                        ]);
                        if (!empty($hosts) && !empty($hosts[0]['interfaces'])) {
                            // 优先选择主接口（main == 1）
                            foreach ($hosts[0]['interfaces'] as $iface) {
                                if ($iface['main'] == 1) { $hostIp = $iface['ip']; break; }
                            }
                            if ($hostIp === null) $hostIp = $hosts[0]['interfaces'][0]['ip'];
                        }
                    } catch (\Throwable $e2) {
                        // 获取 IP 失败不影响主流程
                    }
                }
            } catch (\Throwable $e) {
                $error = LanguageManager::t('Failed to fetch events.');
            }
        }

        // ---- 第 7 步：构建响应数据 ----
        $response = new CControllerResponseData([
            'title'      => LanguageManager::t('ItemID'),
            'itemid'     => $itemid,
            'display_id' => $displayId, // 原始输入（显示用）
            'item'       => $item,
            'events'     => $events,
            'host_ip'    => $hostIp,
            'from'       => date('Y-m-d H:i:s', $from),
            'till'       => date('Y-m-d H:i:s', $till),
            'error'      => $error,
            'language'   => LanguageManager::getCurrentLanguage(),
        ]);

        $response->setTitle(LanguageManager::t('ItemID'));
        $this->setResponse($response);
    }

    /**
     * 智能 ID 解析
     *
     * 当用户输入的 ID 不是有效的 itemid 时，尝试以下解析链：
     *   1. eventid → trigger → itemid
     *   2. triggerid → itemid
     *
     * 这样用户可以直接粘贴故障事件 ID 或触发器 ID 进行查询。
     *
     * @param int $id 用户输入的 ID
     * @return int|null 解析到的 itemid，失败返回 null
     */
    private static function resolveItemId(int $id): ?int {
        // 尝试路径 1：event → trigger → item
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
        } catch (\Throwable $e) {
            // 静默失败，尝试下一路径
        }

        // 尝试路径 2：trigger → item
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
        } catch (\Throwable $e) {
            // 静默失败
        }

        return null;
    }
}
