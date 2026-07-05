<?php
/**
 * 网络拓扑 — 发现控制器（AJAX）
 *
 * 遍历所有有 SNMP 接口的 Zabbix 主机，执行 LLDP/CDP/EDP 发现，
 * 将结果 upsert 到缓存数据库表。
 */

namespace Modules\ZabbixNetworkTopology\Actions;

use CController;
use API;

require_once dirname(__DIR__) . '/lib/TopologyDb.php';
require_once dirname(__DIR__) . '/lib/SnmpDiscoveryService.php';
require_once dirname(__DIR__) . '/lib/ZabbixApiResolver.php';
require_once dirname(__DIR__) . '/lib/MacroResolverService.php';
require_once dirname(__DIR__) . '/lib/LanguageManager.php';

use Modules\ZabbixNetworkTopology\Lib\TopologyDb;
use Modules\ZabbixNetworkTopology\Lib\SnmpDiscoveryService;
use Modules\ZabbixNetworkTopology\Lib\ZabbixApiResolver;
use Modules\ZabbixNetworkTopology\Lib\MacroResolverService;
use Modules\ZabbixNetworkTopology\Lib\LanguageManager;

class NetTopologyDiscover extends CController {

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

        $logCallback = function (string $msg): void {
            error_log('[NetworkTopology:Discover] ' . $msg);
        };

        $snmpDiscovery = new SnmpDiscoveryService();
        $startTime = microtime(true);

        // 确保表已创建
        TopologyDb::install();

        // 获取所有有 SNMP 接口的主机
        $hosts = $this->getSnmpHosts();
        $discovered = 0;
        $errors = [];
        $allNodes = [];
        $allEdges = [];

        if (empty($hosts)) {
            echo json_encode([
                'success' => false,
                'error' => LanguageManager::t('No SNMP hosts found.'),
                'discovered' => 0,
                'total' => 0,
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $totalHosts = count($hosts);
        $processedHosts = [];

        foreach ($hosts as $host) {
            $hostid = $host['hostid'];
            $hostName = $host['name'] ?? $host['host'];

            // 提取 SNMP 接口参数
            $snmpInterface = $this->getSnmpInterface($host);
            if ($snmpInterface === null) continue;

            $ip = $snmpInterface['ip'];
            $version = (int)($snmpInterface['version'] ?? 2);

            // 解析 community 宏
            $macroResolver = new MacroResolverService($hostid, $logCallback);
            $community = $macroResolver->resolve($snmpInterface['community'] ?? 'public', 'public');

            // 执行发现
            $if_map = $snmpDiscovery->getInterfaceMap($ip, $community, $version);
            $neighbors = $snmpDiscovery->discoverNeighbors($ip, $community, $version, $if_map);

            // 将邻居匹配到 Zabbix 主机
            if (!empty($neighbors)) {
                $zabbixApi = new ZabbixApiResolver($logCallback);
                $neighbors = $zabbixApi->mapNeighborsToZabbixHosts($neighbors);
            }

            // 生成 device_key
            $deviceKey = "hostid:{$hostid}";
            if ($ip !== '') $deviceKey = "ip:{$ip}";

            // UPSERT 本机节点
            TopologyDb::upsertNode([
                'device_key' => $deviceKey,
                'hostid' => $hostid,
                'name' => $hostName,
                'ip' => $ip,
                'is_distribution' => 1,
                'platform' => 'SNMP',
            ]);
            $allNodes[$deviceKey] = [
                'device_key' => $deviceKey,
                'hostid' => $hostid,
                'name' => $hostName,
                'ip' => $ip,
                'is_distribution' => 1,
            ];

            // 处理邻居
            foreach ($neighbors as $n) {
                $neighborKey = $n['neighbor_ip'] !== '-' && $n['neighbor_ip'] !== ''
                    ? "ip:{$n['neighbor_ip']}"
                    : "name:{$n['neighbor_name']}";

                // UPSERT 邻居节点
                TopologyDb::upsertNode([
                    'device_key' => $neighborKey,
                    'hostid' => $n['hostid'] ?? null,
                    'name' => $n['neighbor_name'],
                    'ip' => $n['neighbor_ip'] !== '-' ? $n['neighbor_ip'] : '',
                    'is_distribution' => $n['is_distribution'] ? 1 : 0,
                    'platform' => '',
                ]);
                $allNodes[$neighborKey] = [
                    'device_key' => $neighborKey,
                    'hostid' => $n['hostid'] ?? null,
                    'name' => $n['neighbor_name'],
                    'ip' => $n['neighbor_ip'],
                ];

                // UPSERT 边
                $edgeKey1 = [$deviceKey, $neighborKey];
                sort($edgeKey1);
                TopologyDb::upsertEdge([
                    'src_key' => $edgeKey1[0],
                    'dst_key' => $edgeKey1[1],
                    'src_port' => $n['local_port'] ?? '',
                    'dst_port' => $n['neighbor_port'] ?? '',
                    'protocol' => $n['protocol'] ?? '',
                ]);
            }

            $processedHosts[] = [
                'hostid' => $hostid,
                'name' => $hostName,
                'ip' => $ip,
                'neighbor_count' => count($neighbors),
            ];
            $discovered++;
        }

        // 清理过期数据（超过 24 小时未更新的）
        $cleanup = TopologyDb::cleanupStale(1440);

        // 返回最终统计数据
        $finalStats = TopologyDb::getStats();
        $elapsed = round(microtime(true) - $startTime, 2);

        echo json_encode([
            'success' => true,
            'discovered' => $discovered,
            'total' => $totalHosts,
            'processed' => $processedHosts,
            'stats' => $finalStats,
            'cleanup' => $cleanup,
            'elapsed' => $elapsed,
            'errors' => $errors,
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    /**
     * 获取所有有 SNMP 接口的主机
     */
    private function getSnmpHosts(): array {
        try {
            $hosts = API::Host()->get([
                'output' => ['hostid', 'name', 'host'],
                'selectInterfaces' => ['interfaceid', 'main', 'type', 'useip', 'ip', 'dns', 'details'],
                'monitored_hosts' => true,
                'sortfield' => 'name',
                'sortorder' => 'ASC',
            ]);

            $result = [];
            foreach ($hosts as $host) {
                if (empty($host['interfaces'])) continue;
                foreach ($host['interfaces'] as $iface) {
                    if ((int)($iface['type'] ?? -1) === 2) {
                        $result[] = $host;
                        break;
                    }
                }
            }
            return $result;
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * 从主机中提取主 SNMP 接口参数
     */
    private function getSnmpInterface(array $host): ?array {
        $interfaces = $host['interfaces'] ?? [];
        if (empty($interfaces)) return null;

        // 优先取 main=1 的 SNMP 接口
        $snmpIfaces = [];
        foreach ($interfaces as $iface) {
            if ((int)($iface['type'] ?? -1) === 2) {
                $snmpIfaces[] = $iface;
            }
        }
        if (empty($snmpIfaces)) return null;

        $selected = null;
        foreach ($snmpIfaces as $iface) {
            if ((int)($iface['main'] ?? 0) === 1) {
                $selected = $iface;
                break;
            }
        }
        if ($selected === null) $selected = $snmpIfaces[0];

        $details = is_array($selected['details'] ?? null) ? $selected['details'] : [];
        $ip = ($selected['useip'] ?? 1) == 1 ? ($selected['ip'] ?? '') : ($selected['dns'] ?? '');

        return [
            'ip' => $ip,
            'community' => $details['community'] ?? 'public',
            'version' => $details['version'] ?? 2,
        ];
    }
}
