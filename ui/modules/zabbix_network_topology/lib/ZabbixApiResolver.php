<?php
/**
 * Zabbix 主机匹配服务
 *
 * 将 SNMP 发现的邻居设备按名称/IP 匹配到 Zabbix 已有主机。
 */

namespace Modules\ZabbixNetworkTopology\Lib;

use API;

class ZabbixApiResolver {

    private \Closure $log_callback;

    public function __construct(\Closure $log_callback) {
        $this->log_callback = $log_callback;
    }

    private function log(string $message): void {
        ($this->log_callback)($message);
    }

    /**
     * 将邻居列表匹配到 Zabbix 主机
     *
     * @param array $neighbors 邻居列表
     * @return array 增加了 hostid/host_name 的邻居列表
     */
    public function mapNeighborsToZabbixHosts(array $neighbors): array {
        if (empty($neighbors)) return [];

        // 收集唯一的邻居名和 IP
        $names = [];
        $ips = [];
        foreach ($neighbors as $n) {
            $name = $n['neighbor_name'] ?? '';
            $ip   = $n['neighbor_ip'] ?? '';
            if ($name !== '' && $name !== '(Desconhecido)') {
                $clean = explode('(', $name)[0];
                $names[trim($clean)] = true;
            }
            if ($ip !== '' && $ip !== '-' && filter_var($ip, FILTER_VALIDATE_IP)) {
                $ips[] = $ip;
            }
        }

        // 按名称匹配
        $hosts_map = [];
        if (!empty($names)) {
            $nameList = array_keys($names);
            try {
                $hosts = API::Host()->get([
                    'output' => ['hostid', 'name', 'host'],
                    'search' => ['name' => $nameList],
                    'searchByAny' => true,
                    'selectInterfaces' => ['ip', 'main', 'type', 'useip'],
                ]);
                foreach ($hosts as $h) {
                    $key = strtolower($h['name']);
                    $hosts_map[$key] = $h;
                    $hosts_map[strtolower($h['host'])] = $h;
                }
            } catch (\Throwable $e) {
                $this->log("ZabbixApiResolver: Host name search failed: " . $e->getMessage());
            }
        }

        // 按 IP 匹配
        $hosts_by_ip = [];
        if (!empty($ips)) {
            try {
                $interfaces = API::HostInterface()->get([
                    'output' => ['hostid', 'ip'],
                    'filter' => ['ip' => array_values(array_unique($ips))],
                ]);
                $matched_ids = [];
                foreach ($interfaces as $iface) {
                    $hosts_by_ip[$iface['ip']] = $iface['hostid'];
                    $matched_ids[$iface['hostid']] = true;
                }
                if (!empty($matched_ids)) {
                    $hostDetails = API::Host()->get([
                        'output' => ['hostid', 'name', 'host'],
                        'hostids' => array_keys($matched_ids),
                        'selectInterfaces' => ['ip', 'main', 'type', 'useip'],
                    ]);
                    $hostDetailsMap = [];
                    foreach ($hostDetails as $h) {
                        $hostDetailsMap[$h['hostid']] = $h;
                    }
                    // 用 IP 匹配结果更新 hosts_by_ip
                    foreach ($hosts_by_ip as $ip => $hid) {
                        if (isset($hostDetailsMap[$hid])) {
                            $hosts_by_ip[$ip] = $hostDetailsMap[$hid];
                        }
                    }
                }
            } catch (\Throwable $e) {
                $this->log("ZabbixApiResolver: IP search failed: " . $e->getMessage());
            }
        }

        // 应用到邻居列表
        foreach ($neighbors as &$n) {
            $name = trim(explode('(', $n['neighbor_name'])[0]);
            $ip   = $n['neighbor_ip'] ?? '';

            $matched = $hosts_map[strtolower($name)] ?? null;
            if (!$matched && $ip !== '-' && isset($hosts_by_ip[$ip])) {
                $matched = $hosts_by_ip[$ip];
            }

            if ($matched) {
                $n['hostid'] = $matched['hostid'];
                $n['neighbor_name'] = $matched['name'];
                if (($n['neighbor_ip'] ?? '-') === '-' && !empty($matched['interfaces'])) {
                    foreach ($matched['interfaces'] as $iface) {
                        if ($iface['type'] == 2) {
                            $n['neighbor_ip'] = $iface['useip'] == 1 ? $iface['ip'] : ($iface['dns'] ?? $iface['ip']);
                            break;
                        }
                    }
                }
            } else {
                $n['hostid'] = null;
            }
        }
        unset($n);

        return $neighbors;
    }
}
