<?php
/**
 * ItemID 主页面视图
 *
 * 渲染查询页面：搜索输入框 + 监控项信息卡片 + 故障事件统计和表格。
 * CSS 样式内嵌，不依赖外部样式表，确保模块独立运行。
 *
 * @package Modules\ZabbixItemId\Views
 */

require_once dirname(__DIR__) . '/lib/LanguageManager.php';

use Modules\ZabbixItemId\Lib\LanguageManager;

$data    = $data ?? [];
$itemid  = (int)($data['itemid'] ?? 0);
$item    = $data['item'] ?? null;
$events  = $data['events'] ?? [];
$hostIp  = $data['host_ip'] ?? null;
$error   = $data['error'] ?? null;

$severityLabels = [
    0 => LanguageManager::t('Not classified'), 1 => LanguageManager::t('Information'),
    2 => LanguageManager::t('Warning'), 3 => LanguageManager::t('Average'),
    4 => LanguageManager::t('High'), 5 => LanguageManager::t('Disaster'),
];
$severityClasses = ['iid-sev-na','iid-sev-info','iid-sev-warn','iid-sev-avg','iid-sev-high','iid-sev-disaster'];
$itemTypes = [0=>'Zabbix agent',1=>'SNMPv1',2=>'Zabbix trapper',3=>'Simple check',4=>'SNMPv2',5=>'Zabbix internal',6=>'SNMPv3',7=>'Zabbix agent (active)',8=>'Zabbix aggregate',9=>'HTTP test',10=>'External check',11=>'Database monitor',12=>'IPMI agent',13=>'SSH agent',14=>'TELNET agent',15=>'Calculated',16=>'JMX agent',17=>'SNMP trap',18=>'Dependent item',19=>'HTTP agent',20=>'SNMP agent',21=>'Script',22=>'Browser'];
$valueTypes = [0=>'Float',1=>'Character',2=>'Log',3=>'Integer',4=>'Text'];
$title = LanguageManager::t('ItemID');
?>
<style>
/* ============================================================
   ItemID 模块全局样式
   采用 Zabbix 前端兼容配色，不依赖外部 CSS 框架。
   命名空间前缀 .iid-* 避免与 Zabbix 原生样式冲突。
   ============================================================ */
.iid-wrap { padding:20px 20px; font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,sans-serif; border-left:1px solid #e2e8f0; border-right:1px solid #e2e8f0; }
.iid-hdr { margin-bottom:20px; }
.iid-hdr h1 { margin:0; font-size:20px; font-weight:700; color:#0f172a; }
.iid-input-row { display:flex; gap:10px; align-items:flex-end; justify-content:center; margin-bottom:24px; }
.iid-input-row label { display:block; font-size:14px; color:#475569; font-weight:600; margin-bottom:6px; }
.iid-input-row input { padding:0 14px; border:1px solid #cbd5e1; border-radius:7px; font-size:14px; outline:none; transition:border .15s; width:200px; height:42px; box-sizing:border-box; }
.iid-input-row input:focus { border-color:#3b82f6; box-shadow:0 0 0 3px rgba(59,130,246,.12); }
.iid-btn { padding:0 22px; border:none; border-radius:7px; font-size:14px; font-weight:600; cursor:pointer; transition:all .15s; background:#2563eb; color:#fff; height:42px; box-sizing:border-box; white-space:nowrap; }
.iid-btn:hover { background:#1d4ed8; }
.iid-error { display:flex; align-items:center; gap:8px; padding:12px 16px; background:#fef2f2; color:#991b1b; border:1px solid #fecaca; border-radius:8px; margin-bottom:20px; font-size:13px; }
.iid-error::before { content:'!'; display:inline-flex; align-items:center; justify-content:center; width:18px; height:18px; border-radius:50%; background:#ef4444; color:#fff; font-weight:700; font-size:12px; flex-shrink:0; }
.iid-card { background:#fff; border:1px solid #e2e8f0; border-radius:10px; margin-bottom:24px; box-shadow:0 1px 3px rgba(0,0,0,.04); overflow:hidden; }
.iid-card-hdr { padding:12px 18px; font-size:14px; font-weight:700; color:#fff; display:flex; align-items:center; gap:10px; }
.iid-card-hdr .iid-card-icon { font-size:16px; flex-shrink:0; }
.iid-card-hdr .iid-card-title { flex:1; min-width:0; }
.iid-card-hdr .iid-card-meta { font-size:11px; font-weight:500; opacity:.8; white-space:nowrap; }
.iid-card-hdr.no-alert { background:#475569; }
.iid-card-grid { display:grid; grid-template-columns:1fr 1fr; }
.iid-card-item { padding:12px 18px; border-bottom:1px solid #f1f5f9; }
.iid-card-item:nth-child(odd) { border-right:1px solid #f1f5f9; }
.iid-card-item:nth-last-child(-n+2) { border-bottom:none; }
.iid-card-label { font-size:10px; color:#94a3b8; text-transform:uppercase; letter-spacing:.5px; font-weight:600; margin-bottom:3px; }
.iid-card-val { font-size:14px; color:#0f172a; font-weight:600; word-break:break-all; }
.iid-card-val.mono { font-family:'SF Mono',Monaco,monospace; font-size:13px; color:#475569; }
.sev-0{background:#94a3b8}.sev-1{background:#16a34a}.sev-2{background:#ca8a04}.sev-3{background:#ea580c}.sev-4{background:#dc2626}.sev-5{background:#991b1b}
.iid-badge { display:inline-block; padding:3px 10px; border-radius:12px; font-size:12px; font-weight:600; }
.iid-badge.ok { background:#f0fdf4; color:#166534; }
.iid-badge.muted { background:#f1f5f9; color:#64748b; }
.iid-sev { display:inline-flex; align-items:center; gap:5px; padding:3px 10px; border-radius:12px; font-size:12px; font-weight:600; white-space:nowrap; }
.iid-sev .iid-sev-dot { width:7px; height:7px; border-radius:50%; }
.iid-sev-na{background:#f1f5f9;color:#64748b}.iid-sev-na .iid-sev-dot{background:#94a3b8}
.iid-sev-info{background:#f0fdf4;color:#166534}.iid-sev-info .iid-sev-dot{background:#22c55e}
.iid-sev-warn{background:#fefce8;color:#854d0e}.iid-sev-warn .iid-sev-dot{background:#eab308}
.iid-sev-avg{background:#fff7ed;color:#9a3412}.iid-sev-avg .iid-sev-dot{background:#f97316}
.iid-sev-high{background:#fef2f2;color:#991b1b}.iid-sev-high .iid-sev-dot{background:#ef4444}
.iid-sev-disaster{background:#fef2f2;color:#7f1d1d;font-weight:700}.iid-sev-disaster .iid-sev-dot{background:#dc2626}
.iid-section-hdr { display:flex; align-items:center; gap:10px; margin-bottom:14px; }
.iid-section-hdr h2 { margin:0; font-size:16px; font-weight:700; color:#0f172a; }
.iid-stats { display:flex; gap:10px; margin-bottom:16px; }
.iid-stat { flex:1; min-width:70px; padding:12px 14px; background:#fff; border:1px solid #e2e8f0; border-radius:8px; text-align:center; box-shadow:0 1px 2px rgba(0,0,0,.03); }
.iid-stat .num { font-size:22px; font-weight:800; color:#0f172a; }
.iid-stat.red .num { color:#dc2626; }
.iid-stat.green .num { color:#16a34a; }
.iid-stat .lbl { font-size:10px; color:#94a3b8; text-transform:uppercase; letter-spacing:.5px; margin-top:2px; }
.iid-table-wrap { overflow-x:auto; border:1px solid #e2e8f0; border-radius:10px; box-shadow:0 1px 3px rgba(0,0,0,.04); background:#fff; }
.iid-table { width:100%; border-collapse:collapse; font-size:13px; table-layout:auto; }
.iid-table th { background:#f8fafc; padding:10px 14px; text-align:left; border-bottom:2px solid #e2e8f0; font-size:11px; font-weight:700; color:#64748b; text-transform:uppercase; letter-spacing:.5px; white-space:nowrap; }
.iid-table td { padding:10px 14px; border-bottom:1px solid #f1f5f9; color:#334155; }
.iid-table th:last-child, .iid-table td:last-child { padding-right:18px; }
.iid-table tbody tr { transition:background .1s; }
.iid-table tbody tr:hover { background:#f8fafc; }
.iid-table tbody tr:last-child td { border-bottom:none; }
.iid-table tbody tr.unresolved { border-left:3px solid #ef4444; }
.iid-table tbody tr.resolved { border-left:3px solid #22c55e; }
.iid-ack { display:inline-flex; align-items:center; gap:4px; padding:3px 10px; border-radius:12px; font-size:12px; font-weight:600; }
.iid-ack.yes { background:#f0fdf4; color:#166534; }
.iid-ack.no { background:#fafafa; color:#94a3b8; }
.iid-dur { font-family:'SF Mono',Monaco,monospace; font-size:12px; color:#475569; }
.iid-empty { text-align:center; padding:60px 20px; }
.iid-empty .iid-empty-icon { font-size:52px; margin-bottom:16px; opacity:.2; }
.iid-empty .iid-empty-title { font-size:16px; font-weight:700; color:#64748b; margin-bottom:4px; }
.iid-empty .iid-empty-desc { font-size:13px; color:#94a3b8; }
</style>
<div class="iid-wrap">
<!-- ============================================================
     搜索表单
     通过 GET 提交 itemid 参数到 zabbix.php?action=itemid
     ============================================================ -->
<form method="get" action="zabbix.php">
<input type="hidden" name="action" value="itemid">
<div class="iid-input-row">
<div><input type="text" name="itemid" value="<?php echo htmlspecialchars($data['display_id'] ?? ($itemid>0?(string)$itemid:'')); ?>" placeholder="<?php echo LanguageManager::t('Enter alert ID'); ?>"></div>
<button type="submit" class="iid-btn"><?php echo LanguageManager::t('Query'); ?></button>
</div>
</form>
<div id="iid-result">
<!-- ============================================================
     结果区域 — 由 itemid.result.php 渲染
     包括：空状态提示 / 错误信息 / 监控项卡片 / 事件统计 / 事件表格
     ============================================================ -->
<?php
$ri=$itemid;$rit=$item;$rev=$events;$rip=$hostIp;$rer=$error;
if(!$ri&&!$rer&&!$rit){echo '<div class="iid-empty"><div class="iid-empty-icon">&#x1F50D;</div></div>';}
if($rer)echo'<div class="iid-error">'.htmlspecialchars($rer).'</div>';
if($rit){
$sl=$rit['status']==0?LanguageManager::t('Enabled'):LanguageManager::t('Disabled');$sc=$rit['status']==0?'ok':'muted';
$yl=$rit['state']==0?LanguageManager::t('Normal'):LanguageManager::t('Not supported');$yc=$rit['state']==0?'ok':'muted';
$tl=$itemTypes[$rit['type']]??'Type '.$rit['type'];$vl=$valueTypes[$rit['value_type']]??'';
$dy=$rit['delay']==0?'-':$rit['delay'];$lv=($rit['lastvalue']!==null&&$rit['lastvalue']!=='')?$rit['lastvalue']:'-';
$lc=(int)$rit['lastclock']>0?date('Y-m-d H:i:s',(int)$rit['lastclock']):'-';$hn=$rit['hosts'][0]['name']??'';
$la=null;if(!empty($rev)){foreach($rev as$ev){if(!$ev['is_resolved']){$la=$ev;break;}}if(!$la)$la=$rev[0];}
$ha=($la!==null);
if($ha){$sv=$la['severity'];$hd='iid-card-hdr sev-'.$sv;$ic='&#x26A0;';$hx=LanguageManager::t('Alert Level').': '.($severityLabels[$sv]??$sv).' — '.$la['trigger_description'];}
else{$sv=-1;$hd='iid-card-hdr no-alert';$ic='&#x1F4CB;';$hx=$rit['name'];}
echo'<div class="iid-card"><div class="'.$hd.'"><span class="iid-card-icon">'.$ic.'</span><span class="iid-card-title">'.htmlspecialchars($hx).'</span><span class="iid-card-meta">'.htmlspecialchars($rit['key_']).'</span></div><div class="iid-card-grid">';
echo'<div class="iid-card-item"><div class="iid-card-label">'.LanguageManager::t('Alert Host').'</div><div class="iid-card-val">'.htmlspecialchars($hn?:'-').'</div></div>';
echo'<div class="iid-card-item"><div class="iid-card-label">'.LanguageManager::t('Host IP').'</div><div class="iid-card-val mono">'.htmlspecialchars($rip?:'-').'</div></div>';
if($ha){
echo'<div class="iid-card-item"><div class="iid-card-label">'.LanguageManager::t('Alert Time').'</div><div class="iid-card-val mono" style="font-size:13px;">'.htmlspecialchars(str_replace('-','.',$la['start_time'])).'</div></div>';
echo'<div class="iid-card-item"><div class="iid-card-label">'.LanguageManager::t('Duration').'</div><div class="iid-card-val mono">'.htmlspecialchars($la['duration_human']).'</div></div>';
$rc=$la['end_time']?htmlspecialchars(str_replace('-','.',$la['end_time'])):'<span style="color:#ef4444;">'.LanguageManager::t('Unresolved').'</span>';
echo'<div class="iid-card-item"><div class="iid-card-label">'.LanguageManager::t('Recovery Time').'</div><div class="iid-card-val mono" style="font-size:13px;">'.$rc.'</div></div>';
}else{
echo'<div class="iid-card-item"><div class="iid-card-label">'.LanguageManager::t('Last Value').'</div><div class="iid-card-val mono">'.htmlspecialchars($lv).'</div></div>';
echo'<div class="iid-card-item"><div class="iid-card-label">'.LanguageManager::t('Last Check').'</div><div class="iid-card-val mono" style="font-size:12px;">'.htmlspecialchars($lc).'</div></div>';
}
echo'<div class="iid-card-item"><div class="iid-card-label">'.LanguageManager::t('Key').'</div><div class="iid-card-val mono">'.htmlspecialchars($rit['key_']).'</div></div>';
echo'<div class="iid-card-item"><div class="iid-card-label">'.LanguageManager::t('Type').'</div><div class="iid-card-val">'.htmlspecialchars($tl).' <span style="font-weight:400;font-size:12px;color:#64748b;">'.htmlspecialchars($vl).'</span></div></div>';
if($ha){
echo'<div class="iid-card-item"><div class="iid-card-label">'.LanguageManager::t('Current Value').'</div><div class="iid-card-val mono">'.htmlspecialchars($lv).'</div></div>';
echo'<div class="iid-card-item"><div class="iid-card-label">'.LanguageManager::t('Alert Level').'</div><div class="iid-card-val"><span class="iid-sev '.($severityClasses[$sv]??'iid-sev-na').'"><span class="iid-sev-dot"></span>'.htmlspecialchars($severityLabels[$sv]??$sv).'</span></div></div>';
}else{
echo'<div class="iid-card-item"><div class="iid-card-label">'.LanguageManager::t('Status').'</div><div class="iid-card-val"><span class="iid-badge '.$sc.'">'.htmlspecialchars($sl).'</span></div></div>';
echo'<div class="iid-card-item"><div class="iid-card-label">'.LanguageManager::t('State').'</div><div class="iid-card-val"><span class="iid-badge '.$yc.'">'.htmlspecialchars($yl).'</span></div></div>';
}
echo'<div class="iid-card-item"><div class="iid-card-label">'.LanguageManager::t('Interval').'</div><div class="iid-card-val">'.htmlspecialchars($dy).'</div></div>';
echo'<div class="iid-card-item"><div class="iid-card-label">'.LanguageManager::t('Last Check').'</div><div class="iid-card-val mono" style="font-size:12px;">'.htmlspecialchars($lc).'</div></div>';
echo'</div></div>';
}
if($ri>0&&is_array($rev)){$rs=0;foreach($rev as$e){if($e['is_resolved'])$rs++;}$og=count($rev)-$rs;
echo'<div class="iid-section-hdr"><h2>'.LanguageManager::t('Problem Events').'</h2></div><div class="iid-stats">';
echo'<div class="iid-stat"><div class="num">'.count($rev).'</div><div class="lbl">'.LanguageManager::t('Total Events').'</div></div>';
if($og>0)echo'<div class="iid-stat red"><div class="num">'.$og.'</div><div class="lbl">'.LanguageManager::t('Ongoing').'</div></div>';
if($rs>0)echo'<div class="iid-stat green"><div class="num">'.$rs.'</div><div class="lbl">'.LanguageManager::t('Resolved').'</div></div>';
echo'</div>';
if(!empty($rev)){echo'<div class="iid-table-wrap"><table class="iid-table"><thead><tr><th>'.LanguageManager::t('Event ID').'</th><th>'.LanguageManager::t('Start').'</th><th>'.LanguageManager::t('End').'</th><th>'.LanguageManager::t('Duration').'</th><th>'.LanguageManager::t('Severity').'</th><th>'.LanguageManager::t('Trigger').'</th><th>'.LanguageManager::t('Ack').'</th></tr></thead><tbody>';
foreach($rev as$e){$rc=$e['is_resolved']?'resolved':'unresolved';$sc=$severityClasses[$e['severity']]??'iid-sev-na';$ac=$e['acknowledged']?'yes':'no';$ax=$e['acknowledged']?'&#x2713; '.LanguageManager::t('Yes'):'&mdash; '.LanguageManager::t('No');
echo'<tr class="'.$rc.'"><td style="font-family:\'SF Mono\',Monaco,monospace;font-size:12px;">'.htmlspecialchars($e['eventid']).'</td><td>'.htmlspecialchars($e['start_time']).'</td><td>'.($e['end_time']?htmlspecialchars($e['end_time']):'<span style="color:#ef4444;font-weight:600;">'.LanguageManager::t('Unresolved').'</span>').'</td><td><span class="iid-dur">'.htmlspecialchars($e['duration_human']).'</span></td><td><span class="iid-sev '.$sc.'"><span class="iid-sev-dot"></span>'.htmlspecialchars($severityLabels[$e['severity']]??$e['severity']).'</span></td><td style="max-width:240px;overflow:hidden;text-overflow:ellipsis;">'.htmlspecialchars($e['trigger_description']).'</td><td><span class="iid-ack '.$ac.'">'.$ax.'</span></td></tr>';}
echo'</tbody></table></div>';}
}elseif($ri>0&&empty($rev)&&!$rer){echo'<div class="iid-section-hdr"><h2>'.LanguageManager::t('Problem Events').'</h2></div><div class="iid-empty"><div class="iid-empty-icon">&#x2705;</div><div class="iid-empty-title">'.LanguageManager::t('No problem events found for this item in the selected period.').'</div></div>';}
?>
</div>
</div>
