<?php
/**
 * 结果渲染模板
 *
 * 负责渲染监控项信息卡片和故障事件表格。
 * 既用于服务端初始渲染，也用于 AJAX 局部刷新的输出。
 * 三种状态：空状态（初始未查询）、错误状态、正常结果状态。
 *
 * @package Modules\ZabbixItemId\Views
 */

$resItem   = $data['item'] ?? null;
$resEvents = $data['events'] ?? [];
$resHostIp = $data['host_ip'] ?? null;
$resError  = $data['error'] ?? null;
$resItemid = (int)($data['itemid'] ?? 0);

$severityLabels = [
    0 => LanguageManager::t('Not classified'), 1 => LanguageManager::t('Information'),
    2 => LanguageManager::t('Warning'), 3 => LanguageManager::t('Average'),
    4 => LanguageManager::t('High'), 5 => LanguageManager::t('Disaster'),
];
$severityClasses = ['iid-sev-na','iid-sev-info','iid-sev-warn','iid-sev-avg','iid-sev-high','iid-sev-disaster'];
$itemTypes = [
    0=>'Zabbix agent',1=>'SNMPv1',2=>'Zabbix trapper',3=>'Simple check',4=>'SNMPv2',
    5=>'Zabbix internal',6=>'SNMPv3',7=>'Zabbix agent (active)',8=>'Zabbix aggregate',
    9=>'HTTP test',10=>'External check',11=>'Database monitor',12=>'IPMI agent',
    13=>'SSH agent',14=>'TELNET agent',15=>'Calculated',16=>'JMX agent',17=>'SNMP trap',
    18=>'Dependent item',19=>'HTTP agent',20=>'SNMP agent',21=>'Script',22=>'Browser',
];
$valueTypes = [0=>'Float',1=>'Character',2=>'Log',3=>'Integer',4=>'Text'];

// ================================================================
// 状态一：空状态（初始页面，未输入 itemid）
// ================================================================
if (!$resItemid && !$resError && !$resItem) {
    echo '<div class="iid-empty">';
    echo '<div class="iid-empty-icon">&#x1F50D;</div>';
    echo '<div class="iid-empty-title">' . LanguageManager::t('Enter an Item ID to search for problem events.') . '</div>';
    echo '<div class="iid-empty-desc">' . LanguageManager::t('Find an item in Latest Data, then enter its ID here.') . '</div>';
    echo '</div>';
    return;
}

// ================================================================
// 状态二：错误状态
// ================================================================
if ($resError) {
    echo '<div class="iid-error">' . htmlspecialchars($resError) . '</div>';
}

// ================================================================
// 状态三：正常结果 — 监控项信息卡片
// ================================================================
if ($resItem) {
    $statusLabel = $resItem['status']==0 ? LanguageManager::t('Enabled') : LanguageManager::t('Disabled');
    $statusCls   = $resItem['status']==0 ? 'ok' : 'muted';
    $stateLabel  = $resItem['state']==0 ? LanguageManager::t('Normal') : LanguageManager::t('Not supported');
    $stateCls    = $resItem['state']==0 ? 'ok' : 'muted';
    $typeLabel   = $itemTypes[$resItem['type']] ?? ('Type '.$resItem['type']);
    $valueTypeL  = $valueTypes[$resItem['value_type']] ?? '';
    $delayStr    = $resItem['delay']==0 ? '-' : $resItem['delay'];
    $lastVal     = ($resItem['lastvalue']!==null && $resItem['lastvalue']!=='') ? $resItem['lastvalue'] : '-';
    $lastClock   = (int)$resItem['lastclock']>0 ? date('Y-m-d H:i:s', (int)$resItem['lastclock']) : '-';
    $hostName    = $resItem['hosts'][0]['name'] ?? '';

    // Find latest alert
    $latestAlert = null;
    if (!empty($resEvents)) {
        foreach ($resEvents as $evt) { if (!$evt['is_resolved']) { $latestAlert = $evt; break; } }
        if ($latestAlert === null) { $latestAlert = $resEvents[0]; }
    }
    $cardHasAlert = ($latestAlert !== null);

    if ($cardHasAlert) {
        $sev = $latestAlert['severity'];
        $headerCls = 'iid-card-hdr sev-'.$sev;
        $headerIcon = '&#x26A0;';
        $headerText = LanguageManager::t('Alert Level').': '.($severityLabels[$sev]??$sev).' — '.$latestAlert['trigger_description'];
    } else {
        $sev = -1;
        $headerCls = 'iid-card-hdr no-alert';
        $headerIcon = '&#x1F4CB;';
        $headerText = $resItem['name'];
    }

    echo '<div class="iid-card">';
    echo '<div class="'.$headerCls.'">';
    echo '<span class="iid-card-icon">'.$headerIcon.'</span>';
    echo '<span class="iid-card-title">'.htmlspecialchars($headerText).'</span>';
    echo '<span class="iid-card-meta">'.htmlspecialchars($resItem['key_']).'</span>';
    echo '</div><div class="iid-card-grid">';

    // Row: Alert Host | Host IP
    echo '<div class="iid-card-item"><div class="iid-card-label">'.LanguageManager::t('Alert Host').'</div><div class="iid-card-val">'.htmlspecialchars($hostName?:'-').'</div></div>';
    echo '<div class="iid-card-item"><div class="iid-card-label">'.LanguageManager::t('Host IP').'</div><div class="iid-card-val mono">'.htmlspecialchars($resHostIp?:'-').'</div></div>';

    if ($cardHasAlert) {
        echo '<div class="iid-card-item"><div class="iid-card-label">'.LanguageManager::t('Alert Time').'</div><div class="iid-card-val mono" style="font-size:13px;">'.htmlspecialchars(str_replace('-','.',$latestAlert['start_time'])).'</div></div>';
        echo '<div class="iid-card-item"><div class="iid-card-label">'.LanguageManager::t('Duration').'</div><div class="iid-card-val mono">'.htmlspecialchars($latestAlert['duration_human']).'</div></div>';
        $recov = $latestAlert['end_time'] ? htmlspecialchars(str_replace('-','.',$latestAlert['end_time'])) : '<span style="color:#ef4444;">'.LanguageManager::t('Unresolved').'</span>';
        echo '<div class="iid-card-item"><div class="iid-card-label">'.LanguageManager::t('Recovery Time').'</div><div class="iid-card-val mono" style="font-size:13px;">'.$recov.'</div></div>';
    } else {
        echo '<div class="iid-card-item"><div class="iid-card-label">'.LanguageManager::t('Last Value').'</div><div class="iid-card-val mono">'.htmlspecialchars($lastVal).'</div></div>';
        echo '<div class="iid-card-item"><div class="iid-card-label">'.LanguageManager::t('Last Check').'</div><div class="iid-card-val mono" style="font-size:12px;">'.htmlspecialchars($lastClock).'</div></div>';
    }

    echo '<div class="iid-card-item"><div class="iid-card-label">'.LanguageManager::t('Key').'</div><div class="iid-card-val mono">'.htmlspecialchars($resItem['key_']).'</div></div>';
    echo '<div class="iid-card-item"><div class="iid-card-label">'.LanguageManager::t('Type').'</div><div class="iid-card-val">'.htmlspecialchars($typeLabel).' <span style="font-weight:400;font-size:12px;color:#64748b;">'.htmlspecialchars($valueTypeL).'</span></div></div>';

    if ($cardHasAlert) {
        echo '<div class="iid-card-item"><div class="iid-card-label">'.LanguageManager::t('Current Value').'</div><div class="iid-card-val mono">'.htmlspecialchars($lastVal).'</div></div>';
        echo '<div class="iid-card-item"><div class="iid-card-label">'.LanguageManager::t('Alert Level').'</div><div class="iid-card-val"><span class="iid-sev '.($severityClasses[$sev]??'iid-sev-na').'"><span class="iid-sev-dot"></span>'.htmlspecialchars($severityLabels[$sev]??$sev).'</span></div></div>';
    } else {
        echo '<div class="iid-card-item"><div class="iid-card-label">'.LanguageManager::t('Status').'</div><div class="iid-card-val"><span class="iid-badge '.$statusCls.'">'.htmlspecialchars($statusLabel).'</span></div></div>';
        echo '<div class="iid-card-item"><div class="iid-card-label">'.LanguageManager::t('State').'</div><div class="iid-card-val"><span class="iid-badge '.$stateCls.'">'.htmlspecialchars($stateLabel).'</span></div></div>';
    }

    echo '<div class="iid-card-item"><div class="iid-card-label">'.LanguageManager::t('Interval').'</div><div class="iid-card-val">'.htmlspecialchars($delayStr).'</div></div>';
    echo '<div class="iid-card-item"><div class="iid-card-label">'.LanguageManager::t('Last Check').'</div><div class="iid-card-val mono" style="font-size:12px;">'.htmlspecialchars($lastClock).'</div></div>';

    echo '</div></div>';
}

// ================================================================
// 状态三续：故障事件表格
// ================================================================
if ($resItemid > 0 && is_array($resEvents)) {
    $resolved = 0;
    foreach ($resEvents as $e) { if ($e['is_resolved']) $resolved++; }
    $ongoing = count($resEvents) - $resolved;

    echo '<div class="iid-section-hdr"><h2>'.LanguageManager::t('Problem Events').'</h2></div>';
    echo '<div class="iid-stats">';
    echo '<div class="iid-stat"><div class="num">'.count($resEvents).'</div><div class="lbl">'.LanguageManager::t('Total Events').'</div></div>';
    if ($ongoing > 0) { echo '<div class="iid-stat red"><div class="num">'.$ongoing.'</div><div class="lbl">'.LanguageManager::t('Ongoing').'</div></div>'; }
    if ($resolved > 0) { echo '<div class="iid-stat green"><div class="num">'.$resolved.'</div><div class="lbl">'.LanguageManager::t('Resolved').'</div></div>'; }
    echo '</div>';

    if (!empty($resEvents)) {
        echo '<div class="iid-table-wrap"><table class="iid-table"><thead><tr>';
        echo '<th>'.LanguageManager::t('Event ID').'</th><th>'.LanguageManager::t('Start').'</th><th>'.LanguageManager::t('End').'</th><th>'.LanguageManager::t('Duration').'</th><th>'.LanguageManager::t('Severity').'</th><th>'.LanguageManager::t('Trigger').'</th><th>'.LanguageManager::t('Ack').'</th>';
        echo '</tr></thead><tbody>';
        foreach ($resEvents as $e) {
            $rowCls = $e['is_resolved'] ? 'resolved' : 'unresolved';
            $sCls   = $severityClasses[$e['severity']] ?? 'iid-sev-na';
            $aCls   = $e['acknowledged'] ? 'yes' : 'no';
            $aTxt   = $e['acknowledged'] ? '&#x2713; '.LanguageManager::t('Yes') : '&mdash; '.LanguageManager::t('No');
            echo '<tr class="'.$rowCls.'">';
            echo '<td style="font-family:\'SF Mono\',Monaco,monospace;font-size:12px;">'.htmlspecialchars($e['eventid']).'</td>';
            echo '<td>'.htmlspecialchars($e['start_time']).'</td>';
            echo '<td>'.($e['end_time'] ? htmlspecialchars($e['end_time']) : '<span style="color:#ef4444;font-weight:600;">'.LanguageManager::t('Unresolved').'</span>').'</td>';
            echo '<td><span class="iid-dur">'.htmlspecialchars($e['duration_human']).'</span></td>';
            echo '<td><span class="iid-sev '.$sCls.'"><span class="iid-sev-dot"></span>'.htmlspecialchars($severityLabels[$e['severity']] ?? $e['severity']).'</span></td>';
            echo '<td style="max-width:240px;overflow:hidden;text-overflow:ellipsis;">'.htmlspecialchars($e['trigger_description']).'</td>';
            echo '<td><span class="iid-ack '.$aCls.'">'.$aTxt.'</span></td>';
            echo '</tr>';
        }
        echo '</tbody></table></div>';
    }
} elseif ($resItemid > 0 && empty($resEvents) && !$resError) {
    echo '<div class="iid-section-hdr"><h2>'.LanguageManager::t('Problem Events').'</h2></div>';
    echo '<div class="iid-empty"><div class="iid-empty-icon">&#x2705;</div>';
    echo '<div class="iid-empty-title">'.LanguageManager::t('No problem events found for this item in the selected period.').'</div>';
    echo '</div>';
}
