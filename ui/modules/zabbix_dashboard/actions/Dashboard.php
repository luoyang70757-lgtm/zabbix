<?php
/**
 * 数据中心运维大屏 — 控制器
 *
 * 查询 Zabbix API 获取全量主机及主机组信息，
 * 按目标主机组列表统计各组的设备总数/在线/离线/在线率。
 * 不创建数据库表，纯 API 查询。
 */

namespace Modules\ZabbixDashboard\Actions;

use CController;
use CControllerResponseData;
use API;

class Dashboard extends CController {

    /** 目标主机组列表 */
    private const TARGET_GROUPS = [
        '互联网区',
        '外联区',
        'SDN区',
        '核心区',
        '广域网区',
        '备份区',
        'IT-BMS_DB_Storage',
        'IT-BMS_DB_Server',
        'IT-BMS_Server',
        '运维管理区',
    ];

    /** @var bool Zabbix 7.0+ 标志 */
    private static ?bool $isZabbix7 = null;

    /**
     * 检测 Zabbix 版本
     */
    private static function isZabbix7(): bool {
        if (self::$isZabbix7 === null) {
            self::$isZabbix7 = class_exists('Zabbix\Core\CModule');
        }
        return self::$isZabbix7;
    }

    /**
     * 获取主机组关联参数名（Zabbix 7.0: selectHostGroups, 6.x: selectGroups）
     */
    private static function getSelectGroupsParam(): string {
        return self::isZabbix7() ? 'selectHostGroups' : 'selectGroups';
    }

    /**
     * 从主机记录中获取主机组列表（兼容 7.0 hostgroups / 6.x groups）
     */
    private static function getHostGroupsFromHost(array $host): array {
        return $host['hostgroups'] ?? $host['groups'] ?? [];
    }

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
        // 1. 获取所有主机组 → name ⇒ groupid 映射
        $groupMap = [];
        try {
            $groups = API::HostGroup()->get([
                'output' => ['groupid', 'name'],
            ]);
            if (is_array($groups)) {
                foreach ($groups as $g) {
                    $groupMap[$g['name']] = $g['groupid'];
                }
            }
        } catch (\Throwable $e) {
            error_log('Dashboard: HostGroup API error - ' . $e->getMessage());
        }

        // 2. 获取所有非模板主机（含组关系、状态）
        $hosts = [];
        try {
            $selectGroupsParam = self::getSelectGroupsParam();
            $hosts = API::Host()->get([
                'output' => ['hostid', 'status'],
                $selectGroupsParam => ['groupid'],
                'preservekeys' => true,
            ]);
        } catch (\Throwable $e) {
            error_log('Dashboard: Host API error - ' . $e->getMessage());
        }

        if (!is_array($hosts)) {
            $hosts = [];
        }

        // 3. 排除模板（冗余但明确），再从中筛选 monitored 主机
        $allHosts = array_filter($hosts, function ($h) {
            return isset($h['status']) && (int)$h['status'] !== HOST_STATUS_TEMPLATE;
        });

        $monitoredHosts = array_filter($allHosts, function ($h) {
            return isset($h['status']) && (int)$h['status'] === HOST_STATUS_MONITORED;
        });

        // 4. 计算全局统计
        $totalCount = count($allHosts);
        $onlineCount = count($monitoredHosts);
        $offlineCount = $totalCount - $onlineCount;
        $onlineRate = $totalCount > 0 ? round($onlineCount / $totalCount * 100, 1) : 0;

        // 5. 按目标主机组统计
        $groupStats = [];
        foreach (self::TARGET_GROUPS as $groupName) {
            $gid = $groupMap[$groupName] ?? null;

            $gTotal = 0;
            $gOnline = 0;

            if ($gid !== null) {
                foreach ($allHosts as $hid => $h) {
                    $hGroups = self::getHostGroupsFromHost($h);
                    $matched = false;
                    foreach ($hGroups as $hg) {
                        if ((string)$hg['groupid'] === (string)$gid) {
                            $matched = true;
                            break;
                        }
                    }
                    if ($matched) {
                        $gTotal++;
                        if ((int)$h['status'] === HOST_STATUS_MONITORED) {
                            $gOnline++;
                        }
                    }
                }
            }

            $gOffline = $gTotal - $gOnline;
            $gRate = $gTotal > 0 ? round($gOnline / $gTotal * 100, 1) : 0;

            $groupStats[] = [
                'group_name' => $groupName,
                'groupid'    => $gid,
                'total'      => $gTotal,
                'online'     => $gOnline,
                'offline'    => $gOffline,
                'rate'       => $gRate,
            ];
        }

        // 6. 获取活跃告警按严重级别统计
        $severityLabels = ['未分类', '信息', '警告', '一般严重', '严重', '灾难'];
        $severityCounts = [0, 0, 0, 0, 0, 0];
        $latestProblems = [];
        try {
            $problems = API::Problem()->get([
                'output' => ['eventid', 'objectid', 'name', 'severity', 'clock', 'acknowledged'],
                'sortfield' => 'eventid',
                'sortorder' => 'DESC',
                'limit' => 100,
            ]);
            if (is_array($problems)) {
                foreach ($problems as $p) {
                    $sev = (int)($p['severity'] ?? 0);
                    if (isset($severityCounts[$sev])) {
                        $severityCounts[$sev]++;
                    }
                }
                // 取最新的5条高严重告警
                usort($problems, function($a, $b) {
                    $sa = (int)($a['severity'] ?? 0);
                    $sb = (int)($b['severity'] ?? 0);
                    if ($sa !== $sb) return $sb - $sa;
                    return ($b['clock'] ?? 0) - ($a['clock'] ?? 0);
                });
                $latestProblems = array_slice($problems, 0, 5);
            }
        } catch (\Throwable $e) {
            error_log('Dashboard: Problem API error - ' . $e->getMessage());
        }

        // 7. 获取监控项统计
        $itemTotal = 0;
        $itemUnsupported = 0;
        try {
            $items = API::Item()->get([
                'output' => ['status'],
                'countOutput' => true,
                'groupCount' => true,
                'filter' => ['status' => [ITEM_STATUS_ACTIVE, ITEM_STATUS_DISABLED]],
            ]);
            if (is_array($items)) {
                foreach ($items as $row) {
                    $itemTotal += (int)($row['rowscount'] ?? 0);
                }
            }
            // 不支持的监控项
            $unsupportedCount = API::Item()->get([
                'output' => ['itemid'],
                'filter' => ['state' => 1], // ITEM_STATE_NOTSUPPORTED
                'countOutput' => true,
            ]);
            $itemUnsupported = (int)$unsupportedCount;
        } catch (\Throwable $e) {
            error_log('Dashboard: Item API error - ' . $e->getMessage());
        }

        // 8. 获取触发器统计
        $triggerTotal = 0;
        $triggerEnabled = 0;
        $triggerProblem = 0;
        try {
            $triggers = API::Trigger()->get([
                'output' => ['triggerid', 'status', 'value'],
                'countOutput' => true,
                'groupCount' => true,
                'filter' => ['status' => [TRIGGER_STATUS_ENABLED]],
            ]);
            if (is_array($triggers)) {
                foreach ($triggers as $row) {
                    $triggerEnabled += (int)($row['rowscount'] ?? 0);
                }
            }
            // 所有触发器（含禁用的）
            $allTriggers = API::Trigger()->get([
                'output' => ['triggerid'],
                'countOutput' => true,
            ]);
            $triggerTotal = (int)$allTriggers;
            // 问题触发器
            $problemTriggers = API::Trigger()->get([
                'output' => ['triggerid'],
                'filter' => ['value' => 1], // TRIGGER_VALUE_TRUE = 问题
                'countOutput' => true,
                'monitored' => true,
            ]);
            $triggerProblem = (int)$problemTriggers;
        } catch (\Throwable $e) {
            error_log('Dashboard: Trigger API error - ' . $e->getMessage());
        }

        // 9. 获取主机接口类型分布
        $hostAgent = 0;
        $hostSNMP = 0;
        $hostIPMI = 0;
        $hostJMX = 0;
        try {
            $allHostIds = array_keys($allHosts);
            if (!empty($allHostIds)) {
                $interfaces = API::HostInterface()->get([
                    'output' => ['type', 'hostid'],
                    'hostids' => $allHostIds,
                ]);
                if (is_array($interfaces)) {
                    $seen = [];
                    foreach ($interfaces as $iface) {
                        $hid = $iface['hostid'];
                        $type = (int)($iface['type'] ?? 0);
                        $key = $hid . '_' . $type;
                        if (isset($seen[$key])) continue;
                        $seen[$key] = true;
                        switch ($type) {
                            case 1: $hostAgent++; break;  // INTERFACE_TYPE_AGENT
                            case 2: $hostSNMP++; break;   // INTERFACE_TYPE_SNMP
                            case 3: $hostIPMI++; break;   // INTERFACE_TYPE_IPMI
                            case 4: $hostJMX++; break;    // INTERFACE_TYPE_JMX
                        }
                    }
                }
            }
        } catch (\Throwable $e) {
            error_log('Dashboard: Interface API error - ' . $e->getMessage());
        }

        // 10. 为最新告警补充主机名
        $problemHostIds = [];
        foreach ($latestProblems as $p) {
            $oid = $p['objectid'] ?? 0;
            if ($oid) $problemHostIds[] = $oid;
        }
        $triggerHostMap = [];
        if (!empty($problemHostIds)) {
            try {
                $triggersWithHosts = API::Trigger()->get([
                    'output' => ['triggerid', 'description'],
                    'selectHosts' => ['hostid', 'name'],
                    'triggerids' => $problemHostIds,
                ]);
                if (is_array($triggersWithHosts)) {
                    foreach ($triggersWithHosts as $t) {
                        $tid = $t['triggerid'];
                        $hosts = $t['hosts'] ?? [];
                        if (!empty($hosts)) {
                            $triggerHostMap[$tid] = $hosts[0]['name'] ?? '';
                        }
                    }
                }
            } catch (\Throwable $e) {}
        }
        $latestProblemsWithHost = [];
        foreach ($latestProblems as $p) {
            $p['host_name'] = $triggerHostMap[$p['objectid'] ?? ''] ?? '';
            $latestProblemsWithHost[] = $p;
        }
        $latestProblems = $latestProblemsWithHost;

        // 11. 严重级别对应配置
        $severityConfig = [
            ['key' => 'disaster',  'label' => '灾难',  'color' => '#d40000', 'level' => 5],
            ['key' => 'high',      'label' => '严重',  'color' => '#ff6600', 'level' => 4],
            ['key' => 'average',   'label' => '一般',  'color' => '#ffaa00', 'level' => 3],
            ['key' => 'warning',   'label' => '警告',  'color' => '#ffff00', 'level' => 2],
            ['key' => 'info',      'label' => '信息',  'color' => '#00aa00', 'level' => 1],
            ['key' => 'unclassified', 'label' => '未分类', 'color' => '#888888', 'level' => 0],
        ];

        // 12. 返回响应
        $response = new CControllerResponseData([
            'title'            => '数据中心运维大屏',
            'total_count'      => $totalCount,
            'online_count'     => $onlineCount,
            'offline_count'    => $offlineCount,
            'online_rate'      => $onlineRate,
            'groups'           => $groupStats,
            'severity_counts'  => $severityCounts,
            'severity_config'  => $severityConfig,
            'latest_problems'  => $latestProblems,
            'item_total'       => $itemTotal,
            'item_unsupported' => $itemUnsupported,
            'trigger_total'    => $triggerTotal,
            'trigger_enabled'  => $triggerEnabled,
            'trigger_problem'  => $triggerProblem,
            'host_agent'       => $hostAgent,
            'host_snmp'        => $hostSNMP,
            'host_ipmi'        => $hostIPMI,
        ]);

        $response->setTitle('数据中心运维大屏');
        $this->setResponse($response);
    }
}
