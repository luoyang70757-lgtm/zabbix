<?php
/**
 * 月度运行态势（原月报页面）
 *
 * 设计目标：
 *  - 只保留“按月”一个数据周期，不再提供自定义报表入口；
 *  - 页面本身不出现旧版报表标题，适合投屏给管理层查看；
 *  - 用深色大屏布局把告警、恢复率、主机规模、资源 TOP、等级分布集中在一屏。
 *
 * 数据仍然来自 MonthlyReport 控制器，导出功能仍然复用 MonthlyReportExport。
 * 本视图直接输出 HTML（Zabbix 模块视图允许 echo），不再套用旧的 .rpt-* 报表样式。
 *
 * @package Modules\ZabbixReports\Views
 */

require_once dirname(__DIR__) . '/lib/LanguageManager.php';

use Modules\ZabbixReports\Lib\LanguageManager;

$data = $data ?? [];

/** 语言翻译快捷函数。 */
$t = static function (string $key): string {
    return LanguageManager::t($key);
};

/** HTML 转义快捷函数，所有来自 Zabbix 的名称都必须经过它。 */
$e = static function ($value): string {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
};

// -------------------------------------------------------------------------
// 1. 读取控制器数据并做必要的类型保护
// -------------------------------------------------------------------------

$problemCount = max(0, (int) ($data['problem_count'] ?? 0));
$resolvedCount = max(0, (int) ($data['resolved_count'] ?? 0));
$activeCount = max(0, $problemCount - $resolvedCount);

$alerts = (isset($data['alert_info']) && is_array($data['alert_info'])) ? $data['alert_info'] : [];
$hostsByGroup = (isset($data['hosts_by_group']) && is_array($data['hosts_by_group'])) ? $data['hosts_by_group'] : [];
$allGroups = (isset($data['all_groups']) && is_array($data['all_groups'])) ? $data['all_groups'] : [];
$topProblemHosts = (isset($data['top_problem_hosts']) && is_array($data['top_problem_hosts'])) ? $data['top_problem_hosts'] : [];

$year = (int) ($data['filter_year'] ?? date('Y'));
$month = (int) ($data['filter_month'] ?? date('m'));
if ($year < 2000 || $year > 2100) {
    $year = (int) date('Y');
}
if ($month < 1 || $month > 12) {
    $month = (int) date('m');
}

$reportPeriod = trim((string) ($data['report_period'] ?? ''));
if ($reportPeriod === '') {
    $reportPeriod = sprintf('%d-%02d', $year, $month);
}

$groupId = (string) ($data['filter_groupid'] ?? '');
$groupFilterName = (string) ($data['filter_group_name'] ?? '');
if ($groupId !== '' && $groupFilterName === '') {
    $groupFilterName = '#' . $groupId;
}
if ($groupId === '') {
    $groupFilterName = $t('All Host Groups');
}

// 主机数 / 主机组数：只统计真正存在的主机记录。
$hostCount = 0;
$groupCount = 0;
$hostGroupMap = [];
foreach ($hostsByGroup as $groupName => $groupHosts) {
    if (!is_array($groupHosts)) {
        continue;
    }
    $groupCount++;
    foreach ($groupHosts as $host) {
        if (!is_array($host) || !isset($host['name'])) {
            continue;
        }
        $hostCount++;
        $name = (string) $host['name'];
        if ($name !== '' && !isset($hostGroupMap[$name])) {
            $hostGroupMap[$name] = (string) $groupName;
        }
    }
}

// 恢复率：周期内没有告警时显示 “—”，避免“100% 恢复”造成误解。
$recoveryRate = $problemCount > 0 ? ($resolvedCount / $problemCount * 100) : 0.0;
$recoveryRateText = $problemCount > 0 ? number_format($recoveryRate, 1) . '%' : '—';

// 顶部健康状态。
if ($problemCount === 0) {
    $healthClass = 'is-ok';
    $healthText = $t('No alerts this period');
} elseif ($activeCount > 0) {
    $healthClass = 'is-warn';
    $healthText = $t('Active Problems') . ' · ' . $activeCount;
} else {
    $healthClass = 'is-ok';
    $healthText = $t('System Healthy');
}

// 两个取值辅助函数。
$maxValue = static function (array $values): float {
    $max = 0.0;
    foreach ($values as $value) {
        $value = (float) $value;
        if ($value > $max) {
            $max = $value;
        }
    }
    return $max;
};

$counter = static function (array $values): int {
    $count = 0;
    foreach ($values as $value) {
        $count += (int) $value;
    }
    return $count;
};

// -------------------------------------------------------------------------
// 2. 告警等级分布
// -------------------------------------------------------------------------

$severityDefs = [
    0 => ['label' => $t('Not classified'), 'color' => '#64748b'],
    1 => ['label' => $t('Information'),    'color' => '#38bdf8'],
    2 => ['label' => $t('Warning'),        'color' => '#fbbf24'],
    3 => ['label' => $t('Average'),        'color' => '#fb923c'],
    4 => ['label' => $t('High'),           'color' => '#f43f5e'],
    5 => ['label' => $t('Disaster'),       'color' => '#a78bfa']
];

$severityCounts = array_fill(0, 6, 0);
foreach ($alerts as $alert) {
    if (!is_array($alert)) {
        continue;
    }
    $severity = (int) ($alert['severity'] ?? 0);
    $severity = max(0, min(5, $severity));
    $severityCounts[$severity]++;
}
$severityTotal = $counter($severityCounts);

// 高等级（High + Disaster）告警是管理层最关心的风险指标，单独汇总。
$highSeverityCount = $severityCounts[4] + $severityCounts[5];
$highSeverityRate = $severityTotal > 0 ? ($highSeverityCount / $severityTotal * 100) : 0.0;

$legendRows = '';
foreach ($severityDefs as $severity => $definition) {
    $count = $severityCounts[$severity];
    $percent = $severityTotal > 0 ? ($count / $severityTotal * 100) : 0.0;
    $legendRows .= '<div class="ops-legend-item">'
        . '<span class="ops-legend-dot" style="--c:' . $definition['color'] . '"></span>'
        . '<span class="ops-legend-name">' . $e($definition['label']) . '</span>'
        . '<span class="ops-legend-value">' . $e(number_format($count)) . ' / '
        . $e(number_format($percent, 1)) . '%</span>'
        . '</div>';
}

// 生成环形图的 conic-gradient，颜色区间按告警数量累加。
$donutStops = [];
$donutOffset = 0.0;
$donutLastColor = '#64748b';
foreach ($severityDefs as $severity => $definition) {
    $count = $severityCounts[$severity];
    if ($severityTotal <= 0 || $count <= 0) {
        continue;
    }
    $start = $donutOffset;
    $donutOffset += ($count / $severityTotal) * 100;
    $donutStops[] = $definition['color'] . ' ' . number_format($start, 3, '.', '')
        . '% ' . number_format($donutOffset, 3, '.', '') . '%';
    $donutLastColor = $definition['color'];
}
if ($donutStops === []) {
    $donutGradient = 'conic-gradient(#1e293b 0 100%)';
} else {
    if ($donutOffset < 100) {
        $donutStops[] = $donutLastColor . ' ' . number_format($donutOffset, 3, '.', '') . '% 100%';
    }
    $donutGradient = 'conic-gradient(' . implode(', ', $donutStops) . ')';
}

// -------------------------------------------------------------------------
// 3. 主机组告警分布
// -------------------------------------------------------------------------

$groupAlertCounts = [];
foreach ($alerts as $alert) {
    if (!is_array($alert)) {
        continue;
    }
    $hostName = (string) ($alert['host'] ?? '');
    $groupName = $hostGroupMap[$hostName] ?? 'No Group';
    $groupAlertCounts[$groupName] = ($groupAlertCounts[$groupName] ?? 0) + 1;
}
arsort($groupAlertCounts);

$hasGroupAlerts = $counter($groupAlertCounts) > 0;
$groupTop = array_slice($groupAlertCounts, 0, 8, true);
$groupMax = 1;
if ($groupTop !== []) {
    $groupMax = max(1, (int) max($groupTop));
}

$groupRows = '';
if ($hasGroupAlerts) {
    foreach ($groupTop as $groupName => $count) {
        $displayName = ((string) $groupName === 'No Group') ? $t('Ungrouped') : (string) $groupName;
        $width = $groupMax > 0 ? ((int) $count / $groupMax * 100) : 0;
        $share = $severityTotal > 0 ? ((int) $count / $severityTotal * 100) : 0;
        $groupRows .= '<div class="ops-group-row">'
            . '<div class="ops-group-top">'
            . '<span class="ops-group-name" title="' . $e($displayName) . '">' . $e($displayName) . '</span>'
            . '<span class="ops-group-count">' . $e(number_format((int) $count))
            . '<em>' . $e(number_format($share, 1)) . '%</em></span>'
            . '</div>'
            . '<div class="ops-group-bar"><span style="--w:' . $e(number_format($width, 2, '.', '')) . '%"></span></div>'
            . '</div>';
    }
}

// -------------------------------------------------------------------------
// 4. 问题最多的主机、最新告警
// -------------------------------------------------------------------------

$topProblemHosts = array_slice($topProblemHosts, 0, 8, true);
$problemHostMax = max(1, (int) $maxValue($topProblemHosts));
$problemHostRows = '';
$index = 0;
foreach ($topProblemHosts as $hostName => $count) {
    $index++;
    $width = ((int) $count / $problemHostMax) * 100;
    $groupName = (string) ($hostGroupMap[$hostName] ?? '');
    if ($groupName === 'No Group') {
        $groupName = $t('Ungrouped');
    }
    $groupTag = $groupName !== ''
        ? '<span class="ops-host-group" title="' . $e($groupName) . '">' . $e($groupName) . '</span>'
        : '';
    $problemHostRows .= '<div class="ops-host-row">'
        . '<span class="ops-host-rank">' . str_pad((string) $index, 2, '0', STR_PAD_LEFT) . '</span>'
        . '<div class="ops-host-main">'
        . '<div class="ops-host-top">'
        . '<span class="ops-host-name" title="' . $e($hostName) . '">' . $e($hostName) . '</span>'
        . $groupTag
        . '<span class="ops-host-count">' . $e(number_format((int) $count)) . '</span>'
        . '</div>'
        . '<div class="ops-host-bar"><span style="--w:' . $e(number_format($width, 2, '.', '')) . '%"></span></div>'
        . '</div>'
        . '</div>';
}

// 最新告警按时间倒序，表格只展示选中月份内发生的 10 条，避免历史未恢复问题混入。
$periodPrefix = sprintf('%04d-%02d', $year, $month);
$monthAlerts = array_values(array_filter($alerts, static function ($alert) use ($periodPrefix): bool {
    return is_array($alert) && substr((string) ($alert['time'] ?? ''), 0, 7) === $periodPrefix;
}));
usort($monthAlerts, static function (array $a, array $b): int {
    return strcmp((string) ($b['time'] ?? ''), (string) ($a['time'] ?? ''));
});
$recentAlerts = array_slice($monthAlerts, 0, 10, true);

$alertRows = '';
foreach ($recentAlerts as $alert) {
    if (!is_array($alert)) {
        continue;
    }
    $severity = max(0, min(5, (int) ($alert['severity'] ?? 0)));
    $timeText = (string) ($alert['time'] ?? '');
    if (strlen($timeText) >= 16) {
        $timeText = substr($timeText, 5, 11);
    }
    $hostName = (string) ($alert['host'] ?? '');
    $alertText = (string) ($alert['alert'] ?? '');
    $recoveryTime = $alert['recovery_time'] ?? null;
    $isResolved = !empty($recoveryTime);
    $recoveryText = $isResolved ? (string) $recoveryTime : '—';
    if ($isResolved && strlen($recoveryText) >= 16) {
        $recoveryText = substr($recoveryText, 5, 11);
    }
    $statusText = $isResolved ? $t('Resolved') : $t('Unresolved');
    $statusClass = $isResolved ? 'is-ok' : 'is-warn';
    $disabledTag = !empty($alert['trigger_disabled'])
        ? '<span class="ops-mini-tag">' . $e($t('Trigger disabled')) . '</span>'
        : '';

    $alertRows .= '<tr>'
        . '<td class="ops-time">' . $e($timeText) . '</td>'
        . '<td><span class="ops-sev s' . $severity . '"><i></i>' . $e($severityDefs[$severity]['label']) . '</span></td>'
        . '<td class="ops-host-cell" title="' . $e($hostName) . '">' . $e($hostName) . '</td>'
        . '<td class="ops-alert-cell" title="' . $e($alertText) . '">' . $e($alertText) . $disabledTag . '</td>'
        . '<td class="ops-time ops-recovery' . ($isResolved ? ' is-resolved' : ' is-empty') . '">' . $e($recoveryText) . '</td>'
        . '<td><span class="ops-state ' . $statusClass . '">' . $e($statusText) . '</span></td>'
        . '</tr>';
}

// -------------------------------------------------------------------------
// 6. 页面选择器、导出地址
// -------------------------------------------------------------------------

$yearOptions = '';
$currentYear = (int) date('Y');
for ($optionYear = $currentYear; $optionYear >= $currentYear - 1; $optionYear--) {
    $selected = ($optionYear === $year) ? ' selected' : '';
    $yearOptions .= '<option value="' . $optionYear . '"' . $selected . '>' . $optionYear . '</option>';
}

$monthOptions = '';
for ($optionMonth = 1; $optionMonth <= 12; $optionMonth++) {
    $selected = ($optionMonth === $month) ? ' selected' : '';
    $monthOptions .= '<option value="' . $optionMonth . '"' . $selected . '>'
        . str_pad((string) $optionMonth, 2, '0', STR_PAD_LEFT) . '</option>';
}

$groupOptions = '<option value="">' . $e($t('All Host Groups')) . '</option>';
foreach ($allGroups as $group) {
    if (!is_array($group) || !isset($group['groupid'])) {
        continue;
    }
    $optionGroupId = (string) $group['groupid'];
    $selected = ($optionGroupId === $groupId) ? ' selected' : '';
    $groupOptions .= '<option value="' . $e($optionGroupId) . '"' . $selected . '>'
        . $e((string) ($group['name'] ?? $optionGroupId)) . '</option>';
}

$exportUrl = 'zabbix.php?action=reports.monthly.export&format=pdf&year=' . $year . '&month=' . $month;
if ($groupId !== '') {
    $exportUrl .= '&groupid=' . rawurlencode($groupId);
}

$generatedAt = date('Y-m-d H:i:s');
?>
<style>
/* =========================================================================
   月度运行态势样式
   - 所有类名统一使用 .ops-* 前缀，避免污染 Zabbix 原生页面；
   - 深色底 + 青色高亮，适合会议室/指挥中心投屏；
   - 页面是内容区覆盖层：保留左侧 Zabbix 菜单，只覆盖菜单右侧的页面区域。
   ========================================================================= */

.ops-screen,
.ops-screen * {
    box-sizing: border-box;
}

body.ops-locked {
    overflow: hidden !important;
}

/* Zabbix 自带页脚在窄屏下有 min-width，会让 .wrapper 出现横向滚动条；大屏期间一并锁掉。 */
body.ops-locked .wrapper {
    overflow: hidden !important;
}

.ops-screen {
    --ops-bg: #0a466a;
    --ops-panel: rgba(39, 69, 108, .9);
    --ops-line: rgba(125, 211, 252, .18);
    --ops-text: #eaf3fb;
    --ops-muted: #b3c3d6;
    --ops-dim: #8497ad;
    --ops-cyan: #22d3ee;
    --ops-blue: #38bdf8;
    --ops-green: #34d399;
    --ops-amber: #fbbf24;
    --ops-red: #fb7185;
    --ops-purple: #a78bfa;

    /* 绝对定位在 .wrapper 内：wrapper 已扣掉左侧菜单宽度，收起菜单时自动变宽。 */
    position: absolute;
    inset: 0;
    /* 低于侧栏的 998：菜单展开/折叠、二级菜单浮层始终压在大屏之上。 */
    z-index: 997;
    display: flex;
    flex-direction: column;
    gap: 12px;
    padding: 16px 24px 10px;
    overflow: hidden;
    color: var(--ops-text);
    font-family: "Inter", "PingFang SC", "Microsoft YaHei", "Segoe UI", sans-serif;
    line-height: 1.35;
    letter-spacing: .01em;
    /* 与 Zabbix 左侧菜单栏（blue-theme .sidebar）保持同一底色。 */
    background: var(--ops-bg);
    isolation: isolate;
}

.ops-screen > * {
    position: relative;
    z-index: 1;
}

/*
 * Zabbix 主题会给 header / main / section / footer 加白底、边框和内边距。
 * 这些全局样式会透到大屏内部（例如 KPI 区域出现白边），所以这里只重置
 * 布局容器本身；.ops-panel 等具体组件仍由后面的高优先级类名接管。
 */
.ops-screen :where(header, main, footer, section, article, nav, aside) {
    min-width: 0;
    margin: 0;
    padding: 0;
    border: 0;
    background: transparent;
    box-shadow: none;
}

.ops-screen :where(header, footer) {
    text-align: left;
}

/* 清掉 Zabbix 全局 section:not(:last-child) 留下的 10px 底边距 */
.ops-screen .ops-kpis,
.ops-screen .ops-panel {
    margin: 0;
}

.ops-screen:fullscreen {
    width: 100vw;
    height: 100vh;
    padding: 14px 20px 8px;
}

/* ---------- 顶部标题 ---------- */

.ops-header {
    flex: 0 0 auto;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 20px;
    min-height: 48px;
    padding-bottom: 2px;
    border-bottom: 1px solid rgba(56, 189, 248, .1);
}

.ops-brand {
    display: flex;
    align-items: center;
    gap: 14px;
    min-width: 0;
}

.ops-logo {
    flex: 0 0 auto;
    width: 48px;
    height: 48px;
    display: grid;
    place-items: center;
    border: 1px solid rgba(34, 211, 238, .34);
    border-radius: 10px;
    color: #67e8f9;
    font-size: 22px;
    font-weight: 800;
    background: linear-gradient(145deg, rgba(34, 211, 238, .18), rgba(59, 130, 246, .06));
    box-shadow: 0 0 24px rgba(34, 211, 238, .12), inset 0 0 18px rgba(34, 211, 238, .06);
}

.ops-kicker {
    margin-bottom: 3px;
    color: #22d3ee;
    font-size: 10px;
    font-weight: 600;
    letter-spacing: .24em;
    text-transform: uppercase;
}

.ops-brand h1 {
    margin: 0;
    padding: 0;
    color: #f0f9ff;
    font-size: 29px;
    font-weight: 800;
    line-height: 1.1;
    letter-spacing: .12em;
    white-space: nowrap;
    text-shadow: 0 0 28px rgba(34, 211, 238, .18);
}

.ops-brand h1 span {
    color: #67e8f9;
}

.ops-status {
    flex: 0 0 auto;
    display: flex;
    align-items: center;
    gap: 18px;
}

.ops-health {
    display: flex;
    align-items: center;
    gap: 8px;
    padding: 8px 14px;
    border: 1px solid rgba(148, 163, 184, .18);
    border-radius: 999px;
    font-size: 12px;
    font-weight: 600;
    letter-spacing: .06em;
    white-space: nowrap;
    background: rgba(32, 61, 98, .55);
}

.ops-health.is-ok {
    color: #6ee7b7;
    border-color: rgba(52, 211, 153, .26);
    background: rgba(16, 185, 129, .08);
}

.ops-health.is-warn {
    color: #fda4af;
    border-color: rgba(251, 113, 133, .3);
    background: rgba(244, 63, 94, .09);
}

.ops-dot {
    width: 7px;
    height: 7px;
    border-radius: 50%;
    background: currentColor;
    box-shadow: 0 0 0 4px rgba(52, 211, 153, .1), 0 0 12px currentColor;
}

.ops-health.is-warn .ops-dot {
    animation: opsPulse 1.8s ease-in-out infinite;
}

@keyframes opsPulse {
    0%, 100% { opacity: 1; transform: scale(1); }
    50% { opacity: .45; transform: scale(.82); }
}

.ops-clock-wrap {
    min-width: 132px;
    text-align: right;
}

.ops-clock {
    color: #e0f2fe;
    font-family: "SF Mono", "Menlo", "Consolas", monospace;
    font-size: 28px;
    font-weight: 600;
    line-height: 1;
    letter-spacing: .04em;
    font-variant-numeric: tabular-nums;
    text-shadow: 0 0 18px rgba(34, 211, 238, .22);
}

.ops-date {
    margin-top: 4px;
    color: var(--ops-dim);
    font-size: 10px;
    letter-spacing: .16em;
}

/* ---------- 筛选工具条 ---------- */

.ops-toolbar {
    flex: 0 0 auto;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 16px;
    padding: 8px 12px;
    border: 1px solid rgba(148, 163, 184, .12);
    border-radius: 8px;
    background: linear-gradient(180deg, rgba(32, 61, 98, .82), rgba(23, 45, 77, .72));
}

.ops-period {
    display: flex;
    align-items: baseline;
    gap: 10px;
    min-width: 0;
    white-space: nowrap;
}

.ops-period-label {
    color: var(--ops-dim);
    font-size: 10px;
    letter-spacing: .16em;
    text-transform: uppercase;
}

.ops-period strong {
    color: #e0f2fe;
    font-size: 18px;
    font-weight: 700;
    letter-spacing: .04em;
}

.ops-period-group {
    padding-left: 12px;
    border-left: 1px solid rgba(148, 163, 184, .18);
    color: var(--ops-muted);
    font-size: 12px;
    overflow: hidden;
    text-overflow: ellipsis;
}

.ops-tools {
    display: flex;
    align-items: center;
    justify-content: flex-end;
    gap: 8px;
    flex-wrap: wrap;
}

.ops-filter {
    display: flex;
    align-items: center;
    gap: 6px;
    margin: 0;
}

.ops-select {
    height: 30px;
    padding: 0 8px;
    border: 1px solid rgba(148, 163, 184, .22);
    border-radius: 6px;
    color: #dbeafe;
    font-size: 12px;
    font-family: inherit;
    background: #1b3a5f;
    outline: none;
    cursor: pointer;
}

.ops-select:hover,
.ops-select:focus {
    border-color: rgba(34, 211, 238, .5);
    box-shadow: 0 0 0 3px rgba(34, 211, 238, .08);
}

.ops-select-year {
    width: 76px;
}

.ops-select-month {
    width: 66px;
}

.ops-select-group {
    width: 138px;
}

.ops-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    height: 30px;
    padding: 0 12px;
    border: 1px solid rgba(56, 189, 248, .2);
    border-radius: 6px;
    color: #bae6fd;
    font-size: 12px;
    font-family: inherit;
    font-weight: 600;
    line-height: 1;
    text-decoration: none;
    white-space: nowrap;
    background: rgba(14, 165, 233, .08);
    cursor: pointer;
    transition: background .15s, border-color .15s, color .15s;
}

.ops-btn:hover {
    color: #ecfeff;
    border-color: rgba(34, 211, 238, .5);
    background: rgba(14, 165, 233, .18);
    text-decoration: none;
}

.ops-btn-primary {
    color: #04111f;
    border-color: #22d3ee;
    background: linear-gradient(135deg, #67e8f9, #22d3ee);
}

.ops-btn-primary:hover {
    color: #04111f;
    background: linear-gradient(135deg, #a5f3fc, #67e8f9);
}

.ops-btn-ghost {
    color: var(--ops-muted);
    border-color: rgba(148, 163, 184, .18);
    background: transparent;
}

.ops-btn-ghost:hover {
    color: #e2e8f0;
    border-color: rgba(148, 163, 184, .4);
    background: rgba(148, 163, 184, .08);
}

/* ---------- KPI 指标卡 ---------- */

.ops-kpis {
    flex: 0 0 auto;
    display: grid;
    grid-template-columns: repeat(5, minmax(0, 1fr));
    gap: 12px;
    height: 104px;
}

.ops-kpi {
    position: relative;
    display: flex;
    flex-direction: column;
    justify-content: center;
    min-width: 0;
    padding: 12px 18px 10px;
    overflow: hidden;
    border: 1px solid rgba(56, 189, 248, .13);
    border-radius: 9px;
    background: linear-gradient(155deg, rgba(42, 74, 116, .94), rgba(28, 54, 89, .94));
    box-shadow: inset 0 1px 0 rgba(255, 255, 255, .05), 0 8px 26px rgba(0, 0, 0, .14);
}

.ops-kpi::before {
    content: "";
    position: absolute;
    top: 0;
    bottom: 0;
    left: 0;
    width: 3px;
    background: var(--accent, var(--ops-cyan));
    opacity: .9;
}

.ops-kpi::after {
    content: "";
    position: absolute;
    top: -46px;
    right: -36px;
    width: 128px;
    height: 128px;
    border-radius: 50%;
    background: radial-gradient(circle, var(--accent, var(--ops-cyan)) 0%, transparent 66%);
    opacity: .12;
    pointer-events: none;
}

.ops-kpi.is-cyan { --accent: #22d3ee; }
.ops-kpi.is-green { --accent: #34d399; }
.ops-kpi.is-red { --accent: #fb7185; }
.ops-kpi.is-blue { --accent: #38bdf8; }
.ops-kpi.is-amber { --accent: #fbbf24; }

.ops-kpi-label {
    color: var(--ops-muted);
    font-size: 11px;
    font-weight: 600;
    letter-spacing: .14em;
    text-transform: uppercase;
}

.ops-kpi-value {
    margin-top: 4px;
    color: #f0f9ff;
    font-family: "DIN Alternate", "Bahnschrift", "SF Mono", "Menlo", monospace;
    font-size: 39px;
    font-weight: 700;
    line-height: 1;
    letter-spacing: -.02em;
    font-variant-numeric: tabular-nums;
}

.ops-kpi-value small {
    margin-left: 4px;
    color: var(--ops-dim);
    font-size: 12px;
    font-weight: 500;
    letter-spacing: 0;
}

.ops-kpi.is-red .ops-kpi-value {
    color: #fda4af;
}

.ops-kpi.is-amber .ops-kpi-value {
    color: #fde68a;
}

.ops-kpi-foot {
    margin-top: 5px;
    overflow: hidden;
    color: var(--ops-dim);
    font-size: 10px;
    line-height: 14px;
    text-overflow: ellipsis;
    white-space: nowrap;
}

/* 恢复率行：文字 + 迷你进度条，不增加卡片高度 */
.ops-kpi-foot.is-meter {
    display: flex;
    align-items: center;
    gap: 6px;
}

.ops-kpi-meter {
    flex: 0 0 44px;
    height: 3px;
    overflow: hidden;
    border-radius: 2px;
    background: rgba(148, 163, 184, .16);
}

.ops-kpi-meter i {
    display: block;
    width: var(--v, 0%);
    height: 100%;
    border-radius: 2px;
    background: linear-gradient(90deg, #10b981, #34d399);
    box-shadow: 0 0 8px rgba(52, 211, 153, .35);
}

.ops-kpi-foot.is-meter b {
    color: #6ee7b7;
    font-family: "SF Mono", "Menlo", monospace;
    font-size: 10px;
    font-weight: 600;
    font-variant-numeric: tabular-nums;
}

/* ---------- 主网格 ---------- */

.ops-grid {
    flex: 1 1 auto;
    display: grid;
    grid-template-columns: 1.02fr 1fr 1fr;
    grid-template-rows: minmax(0, .92fr) minmax(0, 1.08fr);
    grid-template-areas:
        "severity groups hosts"
        "alerts alerts alerts";
    gap: 12px;
    min-width: 0;
    min-height: 0;
}

.ops-severity { grid-area: severity; }
.ops-groups { grid-area: groups; }
.ops-top-hosts { grid-area: hosts; }
.ops-alerts { grid-area: alerts; }

.ops-panel {
    position: relative;
    display: flex;
    flex-direction: column;
    min-width: 0;
    min-height: 0;
    padding: 12px 14px;
    overflow: hidden;
    border: 1px solid rgba(56, 189, 248, .12);
    border-radius: 9px;
    background: linear-gradient(160deg, rgba(39, 69, 108, .94), rgba(25, 48, 80, .95));
    box-shadow: inset 0 1px 0 rgba(255, 255, 255, .05), 0 8px 28px rgba(0, 0, 0, .16);
}

.ops-panel::before {
    content: "";
    position: absolute;
    top: 0;
    right: 16px;
    left: 16px;
    height: 1px;
    background: linear-gradient(90deg, transparent, rgba(34, 211, 238, .55), transparent);
}

.ops-panel-head {
    flex: 0 0 auto;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    margin-bottom: 10px;
}

.ops-panel-title {
    display: flex;
    align-items: center;
    gap: 8px;
    min-width: 0;
    overflow: hidden;
    color: #e2e8f0;
    font-size: 14px;
    font-weight: 700;
    letter-spacing: .06em;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.ops-panel-title::before {
    content: "";
    flex: 0 0 auto;
    width: 3px;
    height: 13px;
    border-radius: 2px;
    background: var(--ops-cyan);
    box-shadow: 0 0 10px rgba(34, 211, 238, .5);
}

.ops-panel-badge {
    flex: 0 0 auto;
    max-width: 48%;
    overflow: hidden;
    padding: 3px 7px;
    border: 1px solid rgba(56, 189, 248, .22);
    border-radius: 999px;
    color: #7dd3fc;
    font-size: 9px;
    letter-spacing: .12em;
    text-overflow: ellipsis;
    white-space: nowrap;
    background: rgba(14, 165, 233, .08);
}

/* ---------- 告警等级环形图 ---------- */

.ops-severity-body {
    flex: 1;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 20px;
    min-height: 0;
}

.ops-donut {
    position: relative;
    flex: 0 0 auto;
    width: 170px;
    height: 170px;
    border-radius: 50%;
    filter: drop-shadow(0 0 18px rgba(34, 211, 238, .12));
}

.ops-donut-hole {
    position: absolute;
    inset: 28px;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    border: 1px solid rgba(56, 189, 248, .16);
    border-radius: 50%;
    background: #173352;
    box-shadow: inset 0 0 22px rgba(2, 6, 23, .45);
}

.ops-donut-total {
    color: #f0f9ff;
    font-family: "DIN Alternate", "Bahnschrift", "SF Mono", monospace;
    font-size: 34px;
    font-weight: 700;
    line-height: 1;
    font-variant-numeric: tabular-nums;
}

.ops-donut-label {
    margin-top: 5px;
    color: var(--ops-dim);
    font-size: 9px;
    letter-spacing: .14em;
    text-transform: uppercase;
}

.ops-legend {
    flex: 1;
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 9px 14px;
    align-content: center;
    min-width: 0;
}

.ops-legend-item {
    display: grid;
    grid-template-columns: 7px minmax(0, 1fr) auto;
    gap: 6px;
    align-items: center;
    color: var(--ops-muted);
    font-size: 11px;
}

.ops-legend-dot {
    width: 6px;
    height: 6px;
    border-radius: 2px;
    background: var(--c, #64748b);
    box-shadow: 0 0 7px var(--c, #64748b);
}

.ops-legend-name {
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.ops-legend-value {
    color: #cbd5e1;
    font-family: "SF Mono", "Menlo", monospace;
    font-size: 9px;
    font-variant-numeric: tabular-nums;
    white-space: nowrap;
}

/* 高等级告警占比：环形图下方的一条风险概览 */
.ops-severity-foot {
    flex: 0 0 auto;
    display: flex;
    align-items: center;
    gap: 10px;
    margin-top: 8px;
    padding-top: 8px;
    border-top: 1px solid rgba(148, 163, 184, .14);
    color: var(--ops-dim);
    font-size: 10px;
    letter-spacing: .08em;
}

.ops-severity-meter {
    flex: 1;
    height: 4px;
    overflow: hidden;
    border-radius: 2px;
    background: rgba(148, 163, 184, .12);
}

.ops-severity-meter i {
    display: block;
    width: var(--w, 0%);
    height: 100%;
    border-radius: 2px;
    background: linear-gradient(90deg, #f43f5e, #a78bfa);
    box-shadow: 0 0 10px rgba(244, 63, 94, .35);
}

.ops-severity-foot strong {
    color: #fda4af;
    font-family: "SF Mono", "Menlo", monospace;
    font-size: 13px;
    font-weight: 600;
    font-variant-numeric: tabular-nums;
}

/* ---------- 主机组告警 ---------- */

.ops-group-list {
    flex: 1;
    display: flex;
    flex-direction: column;
    justify-content: space-evenly;
    min-height: 0;
}

.ops-group-row {
    padding: 4px 0;
}

.ops-group-top {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
    margin-bottom: 3px;
    color: var(--ops-muted);
    font-size: 10px;
}

.ops-group-name {
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.ops-group-count {
    flex: 0 0 auto;
    color: var(--ops-amber);
    font-family: "SF Mono", "Menlo", monospace;
    font-size: 10px;
    font-variant-numeric: tabular-nums;
}

.ops-group-count em {
    margin-left: 5px;
    color: var(--ops-dim);
    font-style: normal;
    font-size: 9px;
}

.ops-group-bar {
    height: 4px;
    overflow: hidden;
    border-radius: 2px;
    background: rgba(148, 163, 184, .1);
}

.ops-group-bar span {
    display: block;
    width: var(--w, 0%);
    height: 100%;
    border-radius: 2px;
    background: linear-gradient(90deg, #f59e0b, #fbbf24);
    box-shadow: 0 0 8px rgba(251, 191, 36, .28);
}

/* ---------- 问题最多的主机 ---------- */

.ops-host-list {
    flex: 1;
    display: flex;
    flex-direction: column;
    justify-content: space-evenly;
    min-height: 0;
}

.ops-host-row {
    display: grid;
    grid-template-columns: 18px minmax(0, 1fr);
    gap: 7px;
    padding: 6px 0;
    border-bottom: 1px solid rgba(148, 163, 184, .06);
}

.ops-host-row:last-child {
    border-bottom: none;
}

.ops-host-rank {
    padding-top: 1px;
    color: #475569;
    font-family: "SF Mono", "Menlo", monospace;
    font-size: 9px;
}

.ops-host-main {
    min-width: 0;
}

.ops-host-top {
    display: flex;
    align-items: baseline;
    gap: 6px;
    margin-bottom: 4px;
}

.ops-host-name {
    flex: 1;
    min-width: 0;
    overflow: hidden;
    color: #cbd5e1;
    font-size: 11px;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.ops-host-group {
    flex: 0 1 auto;
    max-width: 112px;
    overflow: hidden;
    padding: 1px 4px;
    border: 1px solid rgba(56, 189, 248, .16);
    border-radius: 3px;
    color: #7dd3fc;
    font-size: 8px;
    line-height: 1.15;
    letter-spacing: .02em;
    text-overflow: ellipsis;
    white-space: nowrap;
    background: rgba(14, 165, 233, .07);
}

.ops-host-count {
    flex: 0 0 auto;
    margin-left: auto;
    color: var(--ops-red);
    font-family: "SF Mono", "Menlo", monospace;
    font-size: 11px;
    font-variant-numeric: tabular-nums;
}

.ops-host-bar {
    height: 3px;
    overflow: hidden;
    border-radius: 2px;
    background: rgba(148, 163, 184, .1);
}

.ops-host-bar span {
    display: block;
    width: var(--w, 0%);
    height: 100%;
    border-radius: 2px;
    background: linear-gradient(90deg, #e11d48, #fb7185);
    box-shadow: 0 0 8px rgba(251, 113, 133, .25);
}

/* ---------- 最新告警表格 ---------- */

.ops-table-wrap {
    flex: 1;
    min-height: 0;
    overflow: hidden;
}

.ops-table {
    width: 100%;
    border-collapse: collapse;
    table-layout: fixed;
}

.ops-table th {
    padding: 0 8px 7px;
    border-bottom: 1px solid rgba(56, 189, 248, .14);
    color: var(--ops-dim);
    font-size: 9px;
    font-weight: 600;
    letter-spacing: .14em;
    text-align: left;
    text-transform: uppercase;
    white-space: nowrap;
}

.ops-table td {
    overflow: hidden;
    padding: 7px 8px;
    border-bottom: 1px solid rgba(148, 163, 184, .07);
    color: #cbd5e1;
    font-size: 11px;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.ops-table tr:last-child td {
    border-bottom: none;
}

.ops-table th:nth-child(1),
.ops-table td:nth-child(1) {
    width: 82px;
}

.ops-table th:nth-child(2),
.ops-table td:nth-child(2) {
    width: 90px;
}

.ops-table th:nth-child(3),
.ops-table td:nth-child(3) {
    width: 150px;
}

.ops-table th:nth-child(5),
.ops-table td:nth-child(5) {
    width: 88px;
}

.ops-table th:nth-child(6),
.ops-table td:nth-child(6) {
    width: 76px;
}

.ops-time {
    color: var(--ops-dim) !important;
    font-family: "SF Mono", "Menlo", monospace;
    font-size: 10px !important;
    font-variant-numeric: tabular-nums;
}

.ops-recovery.is-resolved {
    color: #6ee7b7 !important;
}

.ops-recovery.is-empty {
    color: #475569 !important;
}

.ops-host-cell {
    color: #bae6fd !important;
}

.ops-alert-cell {
    color: #cbd5e1;
}

.ops-sev {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    padding: 2px 7px;
    border-radius: 999px;
    font-size: 9px;
    line-height: 1.5;
    white-space: nowrap;
    background: rgba(100, 116, 139, .14);
}

.ops-sev i {
    width: 5px;
    height: 5px;
    border-radius: 50%;
    background: currentColor;
    box-shadow: 0 0 6px currentColor;
}

.ops-sev.s0 { color: #94a3b8; background: rgba(100, 116, 139, .16); }
.ops-sev.s1 { color: #38bdf8; background: rgba(56, 189, 248, .12); }
.ops-sev.s2 { color: #fbbf24; background: rgba(251, 191, 36, .12); }
.ops-sev.s3 { color: #fb923c; background: rgba(251, 146, 60, .12); }
.ops-sev.s4 { color: #fb7185; background: rgba(251, 113, 133, .13); }
.ops-sev.s5 { color: #c4b5fd; background: rgba(168, 85, 247, .15); }

.ops-state {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    padding: 2px 7px;
    border-radius: 999px;
    font-size: 9px;
    line-height: 1.5;
    white-space: nowrap;
}

.ops-state::before {
    content: "";
    width: 4px;
    height: 4px;
    border-radius: 50%;
    background: currentColor;
}

.ops-state.is-ok {
    color: #6ee7b7;
    background: rgba(16, 185, 129, .1);
}

.ops-state.is-warn {
    color: #fda4af;
    background: rgba(244, 63, 94, .11);
}

.ops-mini-tag {
    display: inline-block;
    margin-left: 7px;
    padding: 1px 5px;
    border: 1px solid rgba(251, 191, 36, .24);
    border-radius: 3px;
    color: #fbbf24;
    font-size: 8px;
    line-height: 1.5;
    vertical-align: 1px;
    background: rgba(251, 191, 36, .08);
}

/* ---------- 空状态 ---------- */

.ops-empty {
    flex: 1;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 8px;
    min-height: 80px;
    color: var(--ops-dim);
    font-size: 11px;
    text-align: center;
}

.ops-empty-icon {
    display: grid;
    place-items: center;
    width: 34px;
    height: 34px;
    border: 1px solid rgba(56, 189, 248, .18);
    border-radius: 50%;
    color: #67e8f9;
    font-size: 15px;
    background: rgba(14, 165, 233, .07);
}

.ops-empty-icon.is-ok {
    color: #6ee7b7;
    border-color: rgba(52, 211, 153, .24);
    background: rgba(16, 185, 129, .09);
}

/* ---------- 页脚 ---------- */

.ops-footer {
    flex: 0 0 auto;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    min-width: 0;
    min-height: 16px;
    padding-top: 2px;
    color: var(--ops-dim);
    font-size: 10px;
    letter-spacing: .04em;
}

.ops-footer-left,
.ops-footer-right {
    display: flex;
    align-items: center;
    gap: 8px;
    min-width: 0;
}

.ops-live-dot {
    width: 5px;
    height: 5px;
    border-radius: 50%;
    background: #34d399;
    box-shadow: 0 0 8px #34d399;
}

.ops-footer-sep {
    width: 1px;
    height: 9px;
    background: rgba(148, 163, 184, .18);
}

/* ---------- 窄屏兜底（正常投屏 1920x1080 不会触发） ---------- */

/* 三列面板变窄时图例改单列，避免名称与数值互相挤压 */
@media (max-width: 1700px) {
    .ops-legend { grid-template-columns: 1fr; gap: 5px; }
    .ops-donut { width: 142px; height: 142px; }
    .ops-donut-hole { inset: 24px; }
}

@media (max-width: 1500px) {
    .ops-screen { padding: 12px 16px 8px; }
    .ops-brand h1 { font-size: 25px; }
    .ops-kpi-value { font-size: 32px; }
    .ops-kpis { height: 94px; }
    .ops-grid { gap: 10px; }
    .ops-panel { padding: 10px 12px; }
    .ops-legend { grid-template-columns: 1fr; gap: 5px; }
    .ops-donut { width: 138px; height: 138px; }
    .ops-donut-hole { inset: 23px; }
}

/* 高度不足 1060px 时收紧所有纵向间距，保证 1080p 以下也不裁切 */
@media (max-height: 1060px) {
    .ops-screen { padding: 12px 16px 8px; gap: 10px; }
    .ops-header { min-height: 42px; }
    .ops-brand h1 { font-size: 25px; }
    .ops-toolbar { min-height: 42px; }
    .ops-kpis { height: 88px; gap: 10px; }
    .ops-kpi { padding: 10px 14px 8px; }
    .ops-kpi-value { font-size: 32px; margin-top: 3px; }
    .ops-kpi-foot { margin-top: 4px; }
    .ops-grid { gap: 10px; }
    .ops-panel { padding: 10px 12px; }
    .ops-panel-head { margin-bottom: 8px; }
    .ops-donut { width: 148px; height: 148px; }
    .ops-donut-hole { inset: 24px; }
    .ops-donut-total { font-size: 30px; }
    .ops-severity-foot { margin-top: 5px; padding-top: 5px; }
    .ops-group-row { padding: 3px 0; }
    .ops-host-row { padding: 3px 0; }
    .ops-table th { padding-bottom: 5px; }
    .ops-table td { padding: 3px 8px; }
}

/* 高度 900px 上下再压一点，避免 1536×864 等 16:10 缩放场景裁切主机行 */
@media (max-height: 900px) {
    .ops-group-row { padding: 2px 0; }
    .ops-host-row { padding: 2px 0; }
    .ops-host-top { margin-bottom: 1px; }
}

/* 768p 投屏再压一档：三列面板各 8 行 + 10 行告警表必须完整落在面板内 */
@media (max-height: 820px) {
    .ops-panel { padding: 8px 10px; }
    .ops-panel-head { margin-bottom: 6px; }
    .ops-donut { width: 126px; height: 126px; }
    .ops-donut-hole { inset: 20px; }
    .ops-donut-total { font-size: 26px; }
    .ops-legend { gap: 4px 12px; }
    .ops-severity-foot { margin-top: 4px; padding-top: 4px; }
    .ops-group-row { padding: 2px 0; }
    .ops-group-top { margin-bottom: 1px; }
    .ops-group-bar { height: 2px; }
    .ops-host-row { padding: 1px 0; }
    .ops-host-top { margin-bottom: 0; }
    .ops-host-bar { height: 2px; }
    .ops-table th { padding-bottom: 2px; }
    .ops-table td { padding: 1px 8px; }
    .ops-sev,
    .ops-state { padding: 1px 6px; line-height: 1.3; }
}

/* 极矮窗口（浏览器地址栏占高、1366×700 等）：改为整页纵向滚动，宁可滚动也不裁切 */
@media (max-height: 740px) {
    .ops-screen { overflow-y: auto; }
    .ops-grid { flex: 0 0 auto; grid-template-rows: auto; }
    .ops-panel { min-height: 250px; }
    .ops-alerts { min-height: 320px; }
}

@media (max-width: 1200px) {
    .ops-screen { height: 100vh; overflow: auto; }
    .ops-kpis { grid-template-columns: repeat(3, minmax(0, 1fr)); height: auto; }
    .ops-kpi { min-height: 88px; }
    .ops-legend { grid-template-columns: 1fr; gap: 6px; }
    .ops-grid {
        flex: 0 0 auto;
        grid-template-columns: 1fr 1fr;
        grid-template-rows: auto;
        grid-template-areas:
            "severity groups"
            "hosts hosts"
            "alerts alerts";
    }
    .ops-panel { min-height: 240px; }
    .ops-alerts { min-height: 300px; }
}

@media (max-width: 820px) {
    .ops-header { flex-direction: column; align-items: flex-start; }
    .ops-status { width: 100%; justify-content: space-between; }
    .ops-toolbar { flex-direction: column; align-items: flex-start; }
    .ops-tools { width: 100%; justify-content: flex-start; }
    .ops-kpis { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .ops-grid { grid-template-columns: 1fr; grid-template-areas: "severity" "groups" "hosts" "alerts"; }
    .ops-legend { grid-template-columns: 1fr 1fr; }
    .ops-brand h1 { font-size: 22px; letter-spacing: .08em; }
    .ops-period { flex-wrap: wrap; }
}
</style>

<div class="ops-screen" id="ops-screen">
    <header class="ops-header">
        <div class="ops-brand">
            <div class="ops-logo">Z</div>
            <div>
                <div class="ops-kicker">ZABBIX · INFRASTRUCTURE OPERATIONS</div>
                <h1>月度<span>运行态势</span></h1>
            </div>
        </div>
        <div class="ops-status">
            <div class="ops-health <?= $e($healthClass) ?>">
                <span class="ops-dot"></span>
                <?= $e($healthText) ?>
            </div>
            <div class="ops-clock-wrap">
                <div class="ops-clock" id="ops-clock"><?= $e(date('H:i:s')) ?></div>
                <div class="ops-date" id="ops-date"><?= $e(date('Y-m-d')) ?></div>
            </div>
        </div>
    </header>

    <div class="ops-toolbar">
        <div class="ops-period">
            <span class="ops-period-label"><?= $e($t('Data Period')) ?></span>
            <strong><?= $e($reportPeriod) ?></strong>
            <span class="ops-period-group"><?= $e($t('Host Group')) ?>：<?= $e($groupFilterName) ?></span>
        </div>
        <div class="ops-tools">
            <form class="ops-filter" method="get" action="zabbix.php">
                <input type="hidden" name="action" value="reports.monthly">
                <select class="ops-select ops-select-year" name="year" aria-label="<?= $e($t('Data Period')) ?>" onchange="this.form.submit()">
                    <?= $yearOptions ?>
                </select>
                <select class="ops-select ops-select-month" name="month" aria-label="<?= $e($t('Data Period')) ?>" onchange="this.form.submit()">
                    <?= $monthOptions ?>
                </select>
                <select class="ops-select ops-select-group" name="groupid" aria-label="<?= $e($t('Host Group')) ?>" onchange="this.form.submit()">
                    <?= $groupOptions ?>
                </select>
                <button class="ops-btn" type="submit"><?= $e($t('Switch')) ?></button>
            </form>
            <a class="ops-btn" href="<?= $e($exportUrl) ?>" target="_blank" rel="noopener"><?= $e($t('Export Report')) ?></a>
            <button class="ops-btn" type="button" id="ops-fullscreen-btn" onclick="opsToggleFullscreen()"><?= $e($t('Fullscreen')) ?></button>
            <button class="ops-btn ops-btn-ghost" type="button" onclick="location.reload()"><?= $e($t('Refresh')) ?></button>
            <a class="ops-btn ops-btn-ghost" href="zabbix.php?action=dashboard.view"><?= $e($t('Return to Dashboard')) ?></a>
        </div>
    </div>

    <section class="ops-kpis" aria-label="<?= $e($t('Alert Events')) ?>">
        <div class="ops-kpi is-cyan">
            <div class="ops-kpi-label"><?= $e($t('Alert Events')) ?></div>
            <div class="ops-kpi-value"><?= $e(number_format($problemCount)) ?><small><?= $e($t('events')) ?></small></div>
            <div class="ops-kpi-foot"><?= $e($t('This period total')) ?></div>
        </div>
        <div class="ops-kpi is-green">
            <div class="ops-kpi-label"><?= $e($t('Resolved')) ?></div>
            <div class="ops-kpi-value"><?= $e(number_format($resolvedCount)) ?><small><?= $e($t('events')) ?></small></div>
            <div class="ops-kpi-foot is-meter">
                <span><?= $e($t('Recovery Rate')) ?></span>
                <span class="ops-kpi-meter" style="--v:<?= $e(number_format($recoveryRate, 1, '.', '')) ?>%"><i></i></span>
                <b><?= $e($recoveryRateText) ?></b>
            </div>
        </div>
        <div class="ops-kpi is-red">
            <div class="ops-kpi-label"><?= $e($t('Active Problems')) ?></div>
            <div class="ops-kpi-value"><?= $e(number_format($activeCount)) ?><small><?= $e($t('events')) ?></small></div>
            <div class="ops-kpi-foot"><?= $e($activeCount > 0 ? $t('Needs attention') : $t('System Healthy')) ?></div>
        </div>
        <div class="ops-kpi is-blue">
            <div class="ops-kpi-label"><?= $e($t('Monitored Hosts')) ?></div>
            <div class="ops-kpi-value"><?= $e(number_format($hostCount)) ?><small><?= $e($t('hosts')) ?></small></div>
            <div class="ops-kpi-foot"><?= $e(sprintf($t('Covering %d host groups'), $groupCount)) ?></div>
        </div>
        <div class="ops-kpi is-amber">
            <div class="ops-kpi-label"><?= $e($t('Critical Alerts')) ?></div>
            <div class="ops-kpi-value"><?= $e(number_format($highSeverityCount)) ?><small><?= $e($t('events')) ?></small></div>
            <div class="ops-kpi-foot"><?= $e($severityTotal > 0 ? $t('Share of all alerts') . ' ' . number_format($highSeverityRate, 1) . '%' : $t('No alerts this period')) ?></div>
        </div>
    </section>

    <main class="ops-grid">
        <section class="ops-panel ops-severity">
            <div class="ops-panel-head">
                <div class="ops-panel-title"><?= $e($t('Severity Distribution')) ?></div>
                <div class="ops-panel-badge"><?= $e(number_format($severityTotal)) ?></div>
            </div>
            <div class="ops-severity-body">
                <div class="ops-donut" style="background: <?= $e($donutGradient) ?>">
                    <div class="ops-donut-hole">
                        <div class="ops-donut-total"><?= $e(number_format($severityTotal)) ?></div>
                        <div class="ops-donut-label"><?= $e($t('Total')) ?></div>
                    </div>
                </div>
                <div class="ops-legend">
                    <?= $legendRows ?>
                </div>
            </div>
            <div class="ops-severity-foot">
                <span><?= $e($t('High severity share')) ?></span>
                <span class="ops-severity-meter"><i style="--w:<?= $e(number_format($highSeverityRate, 3, '.', '')) ?>%"></i></span>
                <strong><?= $e(number_format($highSeverityRate, 1)) ?>%</strong>
            </div>
        </section>

        <section class="ops-panel ops-groups">
            <div class="ops-panel-head">
                <div class="ops-panel-title"><?= $e($t('Host Group Problem Distribution')) ?></div>
                <div class="ops-panel-badge"><?= $e($groupFilterName) ?></div>
            </div>
            <?php if (!$hasGroupAlerts): ?>
                <div class="ops-empty">
                    <div class="ops-empty-icon is-ok">✓</div>
                    <div><?= $e($t('No alerts this period')) ?></div>
                </div>
            <?php else: ?>
                <div class="ops-group-list">
                    <?= $groupRows ?>
                </div>
            <?php endif; ?>
        </section>

        <section class="ops-panel ops-top-hosts">
            <div class="ops-panel-head">
                <div class="ops-panel-title"><?= $e($t('Top Problem Hosts')) ?></div>
                <div class="ops-panel-badge">TOP 8</div>
            </div>
            <?php if ($problemHostRows === ''): ?>
                <div class="ops-empty">
                    <div class="ops-empty-icon is-ok">✓</div>
                    <div><?= $e($t('No alerts this period')) ?></div>
                </div>
            <?php else: ?>
                <div class="ops-host-list">
                    <?= $problemHostRows ?>
                </div>
            <?php endif; ?>
        </section>

        <section class="ops-panel ops-alerts">
            <div class="ops-panel-head">
                <div class="ops-panel-title"><?= $e($t('New Alerts This Month')) ?></div>
                <div class="ops-panel-badge"><?= $e($t('Latest 10 alerts')) ?></div>
            </div>
            <?php if ($alertRows === ''): ?>
                <div class="ops-empty">
                    <div class="ops-empty-icon is-ok">✓</div>
                    <div><?= $e($t('No new alerts this month')) ?></div>
                </div>
            <?php else: ?>
                <div class="ops-table-wrap">
                    <table class="ops-table">
                        <thead>
                            <tr>
                                <th><?= $e($t('Time')) ?></th>
                                <th><?= $e($t('Severity')) ?></th>
                                <th><?= $e($t('Host')) ?></th>
                                <th><?= $e($t('Alert Description')) ?></th>
                                <th><?= $e($t('Recovery Time')) ?></th>
                                <th><?= $e($t('Status')) ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?= $alertRows ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>
    </main>

    <footer class="ops-footer">
        <div class="ops-footer-left">
            <span class="ops-live-dot"></span>
            <span><?= $e($t('Data source')) ?>：Zabbix Monitoring</span>
            <span class="ops-footer-sep"></span>
            <span><?= $e($t('Generated at')) ?>：<?= $e($generatedAt) ?></span>
        </div>
        <div class="ops-footer-right">
            <span>ZABBIX · OPERATIONS CONSOLE</span>
        </div>
    </footer>
</div>

<script>
(function () {
    var clock = document.getElementById('ops-clock');
    var dateEl = document.getElementById('ops-date');
    var screen = document.getElementById('ops-screen');
    var fullscreenBtn = document.getElementById('ops-fullscreen-btn');
    var labels = {
        fullscreen: <?= json_encode($t('Fullscreen'), JSON_UNESCAPED_UNICODE) ?>,
        exitFullscreen: <?= json_encode($t('Exit Fullscreen'), JSON_UNESCAPED_UNICODE) ?>
    };

    function pad(value) {
        return value < 10 ? '0' + value : String(value);
    }

    function tick() {
        var now = new Date();
        if (clock) {
            clock.textContent = pad(now.getHours()) + ':' + pad(now.getMinutes()) + ':' + pad(now.getSeconds());
        }
        if (dateEl) {
            dateEl.textContent = now.getFullYear() + '-' + pad(now.getMonth() + 1) + '-' + pad(now.getDate());
        }
    }

    tick();
    window.setInterval(tick, 1000);

    // 覆盖层铺满菜单右侧的内容区，锁定背景滚动；左侧 Zabbix 菜单保持可见。
    document.body.classList.add('ops-locked');

    window.opsToggleFullscreen = function () {
        if (!document.fullscreenElement) {
            if (screen && screen.requestFullscreen) {
                screen.requestFullscreen().catch(function () {});
            }
        } else if (document.exitFullscreen) {
            document.exitFullscreen();
        }
    };

    document.addEventListener('fullscreenchange', function () {
        if (fullscreenBtn) {
            fullscreenBtn.textContent = document.fullscreenElement ? labels.exitFullscreen : labels.fullscreen;
        }
    });
})();
</script>
