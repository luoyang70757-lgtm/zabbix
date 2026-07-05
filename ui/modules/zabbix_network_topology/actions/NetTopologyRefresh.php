<?php
/**
 * 网络拓扑 — 数据刷新控制器（AJAX）
 *
 * 从缓存数据库读取最新节点和边数据，返回 JSON。
 */

namespace Modules\ZabbixNetworkTopology\Actions;

use CController;

require_once dirname(__DIR__) . '/lib/TopologyDb.php';

use Modules\ZabbixNetworkTopology\Lib\TopologyDb;

class NetTopologyRefresh extends CController {

    public function init(): void {
        if (method_exists($this, 'disableCsrfValidation')) {
            $this->disableCsrfValidation();
        } elseif (method_exists($this, 'disableSIDvalidation')) {
            $this->disableSIDvalidation();
        }
    }

    protected function checkInput(): bool {
        return true;
    }

    protected function checkPermissions(): bool {
        return $this->getUserType() >= USER_TYPE_ZABBIX_USER;
    }

    protected function doAction(): void {
        header('Content-Type: application/json; charset=utf-8');

        $nodes = TopologyDb::getAllNodes();
        $edges = TopologyDb::getAllEdges();
        $stats = TopologyDb::getStats();
        $lastSeen = TopologyDb::getLastSeen();

        echo json_encode([
            'success' => true,
            'nodes' => $nodes,
            'edges' => $edges,
            'stats' => $stats,
            'last_seen' => $lastSeen,
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }
}
