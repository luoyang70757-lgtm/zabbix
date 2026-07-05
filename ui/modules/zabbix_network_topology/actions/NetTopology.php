<?php
/**
 * 网络拓扑 — 主页面控制器
 *
 * 从缓存数据库读取节点和边数据，获取 SNMP 主机信息，传递给视图。
 */

namespace Modules\ZabbixNetworkTopology\Actions;

use CController;
use CControllerResponseData;
use API;

require_once dirname(__DIR__) . '/lib/TopologyDb.php';
require_once dirname(__DIR__) . '/lib/LanguageManager.php';

use Modules\ZabbixNetworkTopology\Lib\TopologyDb;
use Modules\ZabbixNetworkTopology\Lib\LanguageManager;

class NetTopology extends CController {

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
        // 确保数据库表已创建
        TopologyDb::install();

        // 读取缓存数据（异常时返回空数组，不阻塞页面）
        $nodes = TopologyDb::getAllNodes();
        $edges = TopologyDb::getAllEdges();

        // 首次访问无数据时，基于真实 Zabbix 主机自动生成演示拓扑
        if (empty($nodes) || empty($edges)) {
            try {
                $this->generateMockData();
                $nodes = TopologyDb::getAllNodes();
                $edges = TopologyDb::getAllEdges();
            } catch (\Throwable $e) {
                error_log('NetTopology::generateMockData error: ' . $e->getMessage());
            }
        }

        $stats = TopologyDb::getStats();
        $lastSeen = TopologyDb::getLastSeen();

        // 获取主机组列表和主机-组映射（API 异常时返回空）
        $hostGroups = [];
        $groupHostMap = [];
        try { $hostGroups = $this->getHostGroups(); } catch (\Throwable $e) {}
        try { $groupHostMap = $this->getGroupHostMap(); } catch (\Throwable $e) {}
        // 获取所有有 SNMP 接口的主机（用于显示"可用设备数"）
        $snmpHosts = [];
        $snmpHostCount = 0;
        try { $snmpHosts = $this->getSnmpHosts(); $snmpHostCount = count($snmpHosts); } catch (\Throwable $e) {}

        $response = new CControllerResponseData([
            'title'       => LanguageManager::t('Network Topology'),
            'nodes'       => $nodes,
            'edges'       => $edges,
            'stats'       => $stats,
            'last_seen'   => $lastSeen,
            'snmp_hosts'  => $snmpHostCount,
            'host_groups' => $hostGroups,
            'group_hosts' => $groupHostMap,
            'language'    => LanguageManager::getCurrentLanguage(),
            'is_chinese'  => LanguageManager::isChinese(),
        ]);

        $response->setTitle(LanguageManager::t('Network Topology'));
        $this->setResponse($response);
    }

    /**
     * 生成模拟拓扑数据（首次访问自动调用—包含真实 Zabbix 主机）
     */
    private function generateMockData(): void {
        $pdo = TopologyDb::getPdo();
        $now = date('Y-m-d H:i:s');

        // 尝试获取真实 Zabbix 主机
        $realHosts = [];
        try {
            $hosts = API::Host()->get([
                'output' => ['hostid', 'name', 'host'],
                'selectInterfaces' => ['ip', 'type', 'main', 'useip', 'dns'],
                'monitored_hosts' => true,
                'sortfield' => 'name',
                'sortorder' => 'ASC',
            ]);
            if (is_array($hosts)) $realHosts = $hosts;
        } catch (\Throwable $e) {}

        // 如果有真实主机，基于真实主机生成节点
        $nodeData = [];
        if (!empty($realHosts)) {
            $s = $pdo->prepare("INSERT INTO net_topo_nodes (device_key,hostid,name,ip,is_distribution,platform,last_seen,first_seen) VALUES (?,?,?,?,?,?,?,?) ON CONFLICT (device_key) DO NOTHING");
            foreach ($realHosts as $h) {
                $ip = '';
                $ifaces = $h['interfaces'] ?? [];
                foreach ($ifaces as $iface) {
                    if ((int)($iface['type'] ?? -1) === 2) {
                        $ip = ($iface['useip'] ?? 1) == 1 ? ($iface['ip'] ?? '') : ($iface['dns'] ?? '');
                        break;
                    }
                    if ($ip === '' && ($iface['ip'] ?? '') !== '') {
                        $ip = $iface['ip'];
                    }
                }
                $deviceKey = $ip ? "ip:{$ip}" : "hostid:{$h['hostid']}";
                $s->execute([$deviceKey, $h['hostid'], $h['name'], $ip, 0, 'Zabbix', $now, $now]);
                $nodeData[] = ['key' => $deviceKey, 'name' => $h['name']];
            }

            // 真实主机之间创建模拟连接（基于名称相似度分组）
            $s2 = $pdo->prepare("INSERT INTO net_topo_edges (src_key,dst_key,src_port,dst_port,protocol,last_seen) VALUES (?,?,?,?,?,?) ON CONFLICT (src_key,dst_key,src_port,dst_port) DO NOTHING");
            for ($i = 0; $i < count($nodeData) && $i < 50; $i++) {
                for ($j = $i + 1; $j < count($nodeData) && $j < $i + 3; $j++) {
                    $s2->execute([$nodeData[$i]['key'], $nodeData[$j]['key'], 'eth0', 'eth0', 'LLDP', $now]);
                }
            }
        }

        // 补充模拟设备（使拓扑更丰富）
        $mockNodes = [
            ['ip:10.0.0.1',null,'核心路由器-R01（演示）','10.0.0.1',1,'SNMP'],
            ['ip:10.0.0.2',null,'核心交换机-CSW01（演示）','10.0.0.2',1,'SNMP'],
            ['ip:10.0.1.1',null,'汇聚交换机-DSW01（演示）','10.0.1.1',1,'SNMP'],
            ['ip:10.0.10.1',null,'接入交换机-ACC01（演示）','10.0.10.1',1,'SNMP'],
            ['ip:10.0.100.1',null,'Web服务器-Web01（演示）','10.0.100.1',0,'SNMP'],
            ['ip:10.0.101.1',null,'数据库-DB01（演示）','10.0.101.1',0,'SNMP'],
        ];
        $s = $pdo->prepare("INSERT INTO net_topo_nodes (device_key,hostid,name,ip,is_distribution,platform,last_seen,first_seen) VALUES (?,?,?,?,?,?,?,?) ON CONFLICT (device_key) DO NOTHING");
        foreach ($mockNodes as $n) $s->execute([$n[0],$n[1],$n[2],$n[3],$n[4],$n[5],$now,$now]);

        // 模拟连接
        $mockEdges = [
            ['ip:10.0.0.1','ip:10.0.0.2','10GE1/0/1','10GE1/0/1','LLDP'],
            ['ip:10.0.0.2','ip:10.0.1.1','GE1/0/1','GE1/0/47','LLDP'],
            ['ip:10.0.1.1','ip:10.0.10.1','GE1/0/1','GE1/0/48','LLDP'],
            ['ip:10.0.10.1','ip:10.0.100.1','GE1/0/1','eth0','LLDP'],
            ['ip:10.0.1.1','ip:10.0.101.1','GE2/0/1','eth0','LLDP'],
        ];
        $s2 = $pdo->prepare("INSERT INTO net_topo_edges (src_key,dst_key,src_port,dst_port,protocol,last_seen) VALUES (?,?,?,?,?,?) ON CONFLICT (src_key,dst_key,src_port,dst_port) DO NOTHING");
        foreach ($mockEdges as $e) $s2->execute([$e[0],$e[1],$e[2],$e[3],$e[4],$now]);
        $s = $pdo->prepare("INSERT INTO net_topo_nodes (device_key,hostid,name,ip,is_distribution,platform,last_seen,first_seen) VALUES (?,?,?,?,?,?,?,?)");
        foreach ($nodes as $n) $s->execute([$n[0],$n[1],$n[2],$n[3],$n[4],$n[1]?'Zabbix':'SNMP',$now,$now]);

        $edges = [
            ['ip:10.0.0.1','ip:10.0.0.2','10GE1/0/1','10GE1/0/1','LLDP'],
            ['ip:10.0.0.1','ip:10.0.0.3','10GE1/0/2','10GE1/0/1','LLDP'],
            ['ip:10.0.0.1','ip:10.0.0.4','10GE1/0/3','10GE1/0/1','LLDP'],
            ['ip:10.0.0.2','ip:10.0.0.3','10GE1/0/2','10GE1/0/2','LLDP'],
            ['ip:10.0.0.2','ip:10.0.0.4','10GE1/0/3','10GE1/0/2','LLDP'],
            ['ip:10.0.0.3','ip:10.0.1.1','GE1/0/1','GE1/0/47','LLDP'],
            ['ip:10.0.0.3','ip:10.0.1.2','GE1/0/2','GE1/0/47','LLDP'],
            ['ip:10.0.0.3','ip:10.0.2.1','GE2/0/1','GE1/0/48','LLDP'],
            ['ip:10.0.0.3','ip:10.0.2.2','GE2/0/2','GE1/0/48','LLDP'],
            ['ip:10.0.0.4','ip:10.0.1.1','GE1/0/1','GE1/0/48','CDP'],
            ['ip:10.0.0.4','ip:10.0.1.2','GE1/0/2','GE1/0/48','CDP'],
            ['ip:10.0.0.4','ip:10.0.2.1','GE2/0/1','GE1/0/47','LLDP'],
            ['ip:10.0.0.4','ip:10.0.2.2','GE2/0/2','GE1/0/47','LLDP'],
            ['ip:10.0.1.1','ip:10.0.10.1','GE1/0/1','GE1/0/48','LLDP'],
            ['ip:10.0.1.1','ip:10.0.10.2','GE1/0/2','GE1/0/48','LLDP'],
            ['ip:10.0.1.2','ip:10.0.10.1','GE2/0/1','GE1/0/47','CDP'],
            ['ip:10.0.1.2','ip:10.0.10.2','GE2/0/2','GE1/0/47','CDP'],
            ['ip:10.0.2.1','ip:10.0.20.1','GE1/0/1','GE1/0/48','LLDP'],
            ['ip:10.0.10.1','ip:10.0.100.1','GE1/0/1','eth0','LLDP'],
            ['ip:10.0.10.1','ip:10.0.100.2','GE1/0/2','eth0','LLDP'],
            ['ip:10.0.10.1','ip:10.0.100.3','GE1/0/3','eth0','LLDP'],
            ['ip:10.0.10.2','ip:10.0.101.1','GE1/0/1','eth0','LLDP'],
            ['ip:10.0.10.2','ip:10.0.101.2','GE1/0/2','eth0','LLDP'],
            ['ip:10.0.10.2','ip:10.0.101.3','GE1/0/3','eth0','CDP'],
            ['ip:10.0.20.1','ip:10.0.102.1','GE1/0/1','bond0','LLDP'],
            ['ip:10.0.20.2','ip:10.0.200.1','GE1/0/1','eth0','LLDP'],
            ['ip:10.0.20.2','ip:10.0.200.2','GE1/0/2','eth0','LLDP'],
            ['ip:10.0.0.1','ip:10.0.250.1','GE1/0/1','GE2/0/1','LLDP'],
            ['ip:10.0.250.1','ip:10.0.250.2','GE1/0/1','GE1/0/48','LLDP'],
            ['ip:10.0.250.2','ip:10.0.250.10','GE1/0/1','eth0','LLDP'],
            ['ip:10.0.250.2','ip:10.0.250.11','GE1/0/1','eth0','LLDP'],
        ];

        $s2 = $pdo->prepare("INSERT INTO net_topo_edges (src_key,dst_key,src_port,dst_port,protocol,last_seen) VALUES (?,?,?,?,?,?)");
        foreach ($edges as $e) $s2->execute([$e[0],$e[1],$e[2],$e[3],$e[4],$now]);
    }

    /**
     * 获取主机-组映射关系（用于前端按组筛选设备）
     * 返回 [ groupid => [hostid1, hostid2, ...] ]
     */
    private function getGroupHostMap(): array {
        $map = [];
        try {
            $hosts = API::Host()->get([
                'output' => ['hostid'],
                'selectHostGroups' => ['groupid'],
                'monitored_hosts' => true,
            ]);
            if (!is_array($hosts)) return [];

            foreach ($hosts as $host) {
                $hid = $host['hostid'];
                $groups = $host['hostgroups'] ?? [];
                foreach ($groups as $g) {
                    $gid = $g['groupid'];
                    if (!isset($map[$gid])) $map[$gid] = [];
                    $map[$gid][] = $hid;
                }
            }
        } catch (\Throwable $e) {}
        return $map;
    }

    /**
     * 获取所有主机组（用于筛选下拉）
     */
    private function getHostGroups(): array {
        try {
            $groups = API::HostGroup()->get([
                'output' => ['groupid', 'name'],
                'sortfield' => 'name',
                'sortorder' => 'ASC',
            ]);
            return is_array($groups) ? $groups : [];
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * 获取所有有 SNMP 接口的主机
     */
    private function getSnmpHosts(): array {
        try {
            $hosts = API::Host()->get([
                'output' => ['hostid', 'name', 'host'],
                'selectInterfaces' => ['type'],
                'monitored_hosts' => true,
                'sortfield' => 'name',
                'sortorder' => 'ASC',
            ]);

            return array_filter($hosts, function ($h) {
                if (empty($h['interfaces'])) return false;
                foreach ($h['interfaces'] as $iface) {
                    if ((int)($iface['type'] ?? -1) === 2) return true;
                }
                return false;
            });
        } catch (\Throwable $e) {
            return [];
        }
    }
}
