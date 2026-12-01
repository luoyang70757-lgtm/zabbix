<?php
/**
 * 报表系统 — 报表控制器
 *
 * @package Modules\ZabbixReports\Actions
 */

namespace Modules\ZabbixReports\Actions;

use CController,
    CControllerResponseData,
    API;

require_once dirname(__DIR__) . '/lib/LanguageManager.php';
require_once dirname(__DIR__) . '/lib/ProblemFinder.php';
use Modules\ZabbixReports\Lib\LanguageManager;
use Modules\ZabbixReports\Lib\ProblemFinder;

class MonthlyReport extends CController {

    public function init(): void {
        // 兼容Zabbix 6和7
        if (method_exists($this, 'disableCsrfValidation')) {
            $this->disableCsrfValidation(); // Zabbix 7
        } elseif (method_exists($this, 'disableSIDvalidation')) {
            $this->disableSIDvalidation(); // Zabbix 6
        }
    }

    protected function checkInput(): bool {
        $fields = [
            'groupid' => 'string',
            'year' => 'string',
            'month' => 'string',
            'apply' => 'string'
        ];
        $ret = $this->validateInput($fields);
        return $ret;
    }

    protected function checkPermissions(): bool {
        return $this->getUserType() >= USER_TYPE_ZABBIX_USER;
    }

    protected function doAction(): void {
        $groupId = $this->getInput('groupid', '');

        // 获取所有主机组（用于过滤下拉框）
        $allGroups = API::HostGroup()->get([
            'output' => ['groupid', 'name'],
            'sortfield' => 'name',
            'with_monitored_hosts' => true
        ]);

        $currentYear = (int)date('Y');
        $year = (int)$this->getInput('year', $currentYear);
        $month = (int)$this->getInput('month', date('m'));
        if ($year < $currentYear - 1 || $year > $currentYear) {
            $year = $currentYear;
        }
        if ($month < 1 || $month > 12) {
            $month = (int)date('m');
        }

        $monthStart = mktime(0, 0, 0, $month, 1, $year);
        $monthEnd = mktime(23, 59, 59, $month + 1, 0, $year);
        $from = $monthStart;
        $till = $monthEnd;

        // 获取主机（支持分组过滤）
        $hostOptions = [
            'output' => ['hostid', 'name'],
            'filter' => ['status' => HOST_STATUS_MONITORED]
        ];
        if ($groupId !== '') {
            $hostOptions['groupids'] = [$groupId];
        }
        $hosts = API::Host()->get($hostOptions);

        // 获取过滤后的主机ID
        $filteredHostIds = array_column($hosts, 'hostid');

        // 使用 ProblemFinder 获取与报表周期有交集的所有告警
        $problemResult = ProblemFinder::getProblemsInPeriod($from, $till, 500, $filteredHostIds);
        $problemCount = $problemResult['problemCount'];
        $resolvedCount = $problemResult['resolvedCount'];
        $problemEvents = $problemResult['problemEvents'];
        $recoveryMap = $problemResult['recoveryMap'];
        $triggerHostMap = $problemResult['triggerHostMap'];
        $triggerStatusMap = $problemResult['triggerStatusMap'] ?? [];

        // 构建告警信息
        $alertResult = ProblemFinder::buildAlertInfo(
            $problemEvents, $recoveryMap, $triggerHostMap,
            LanguageManager::t('Unknown Host'), $triggerStatusMap
        );
        $alertInfo = $alertResult['alertInfo'];
        $hostCounts = $alertResult['hostCounts'];
        $topHosts = $alertResult['topHosts'];

        // 获取主机组映射（使用已过滤的主机）
        // 一次查询带回组和成员关系，避免对每个组再执行一次 API::Host()->get()。
        $hostGroups = [];
        if (!empty($hosts)) {
            $hostids = array_column($hosts, 'hostid');
            $filteredHostIdSet = array_flip($hostids);
            $hostGroupMap = API::HostGroup()->get([
                'output' => ['groupid', 'name'],
                'hostids' => $hostids,
                'selectHosts' => ['hostid']
            ]);

            foreach ($hostGroupMap as $group) {
                foreach (($group['hosts'] ?? []) as $gh) {
                    if (!isset($filteredHostIdSet[$gh['hostid']])) {
                        continue;
                    }
                    $hostGroups[$gh['hostid']][] = [
                        'groupid' => $group['groupid'],
                        'name' => $group['name']
                    ];
                }
            }
        }

        // 页面只展示按组汇总的主机数量，不展示 CPU/内存排行。
        // 原本每个主机 4 次 ItemFinder 查询（CPU/内存使用率、CPU 数量、内存总量），
        // 211 台主机就是 800+ 次串行 API 请求，是刷新耗时的主要来源；这里不再计算。
        $hostsByGroup = [];
        foreach ($hosts as $host) {
            $groups = isset($hostGroups[$host['hostid']]) ? $hostGroups[$host['hostid']] : [];
            $hostGroupName = !empty($groups) ? $groups[0]['name'] : 'No Group';
            if (!isset($hostsByGroup[$hostGroupName])) {
                $hostsByGroup[$hostGroupName] = [];
            }

            $hostsByGroup[$hostGroupName][] = [
                'name' => $host['name'],
                'cpu_usage' => 'N/A',
                'cpu_total' => 'N/A',
                'mem_usage' => 'N/A',
                'mem_total' => 'N/A'
            ];
        }

        $response = new CControllerResponseData([
            'title' => LanguageManager::t('Monthly Operations Overview'),
            'report_period' => LanguageManager::formatPeriod('monthly', $monthStart),
            'report_period_raw' => date('Y-m', $monthStart),
            'problem_count' => $problemCount,
            'resolved_count' => $resolvedCount,
            'alert_info' => $alertInfo,
            'hosts_by_group' => $hostsByGroup,
            'top_problem_hosts' => $topHosts,
            'top_cpu_hosts' => [],
            'top_mem_hosts' => [],
            'cpu_total' => [],
            'mem_total' => [],
            'language' => LanguageManager::getCurrentLanguage(),
            'is_chinese' => LanguageManager::isChinese(),
            'all_groups' => $allGroups,
            'filter_groupid' => $groupId,
            'filter_group_name' => $this->getGroupName($groupId, $allGroups),
            'filter_year' => $year,
            'filter_month' => $month
        ]);
        
        // 显式设置响应标题（Zabbix 6.0 需要）
        $response->setTitle(LanguageManager::t('Monthly Operations Overview'));

        $this->setResponse($response);
    }

    private function getGroupName(string $groupId, array $allGroups): string {
        if ($groupId === '') return '';
        foreach ($allGroups as $group) {
            if ((string)$group['groupid'] === (string)$groupId) {
                return $group['name'];
            }
        }
        return '';
    }
}
