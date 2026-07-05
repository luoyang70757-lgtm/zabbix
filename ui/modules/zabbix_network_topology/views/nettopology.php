<?php
/**
 * 网络拓扑 — 主视图（优化版）
 *
 * SVG 拓扑图（力导向布局）+ 连接表格 + 交互 JS
 */

require_once dirname(__DIR__) . '/lib/LanguageManager.php';
require_once dirname(__DIR__) . '/lib/ViewRenderer.php';

use Modules\ZabbixNetworkTopology\Lib\LanguageManager;
use Modules\ZabbixNetworkTopology\Lib\ViewRenderer;

$data = $data ?? [];
$nodes     = $data['nodes'] ?? [];
$edges     = $data['edges'] ?? [];
$stats     = $data['stats'] ?? ['nodes' => 0, 'edges' => 0];
$lastSeen  = $data['last_seen'] ?? null;
$snmpHosts = $data['snmp_hosts'] ?? 0;
$hostGroups = $data['host_groups'] ?? [];
$groupHosts = $data['group_hosts'] ?? [];

$pageTitle = LanguageManager::t('Network Topology');

$css = <<<'CSS'
:root {
    --nt-bg: #f0f2f5;
    --nt-card: #fff;
    --nt-border: #e2e6ed;
    --nt-text: #1a1a2e;
    --nt-muted: #6b7280;
    --nt-primary: #2563eb;
    --nt-primary-hover: #1d4ed8;
    --nt-success: #16a34a;
    --nt-danger: #dc2626;
    --nt-warning: #f59e0b;
    --nt-radius: 10px;
    --nt-shadow: 0 1px 4px rgba(0,0,0,0.07);
    --nt-shadow-lg: 0 4px 16px rgba(0,0,0,0.12);
}
body { background: var(--nt-bg); font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; }
.nt-container { max-width: 1500px; margin: 0 auto; padding: 16px 20px; }

/* ── 顶部栏 ── */
.nt-top-bar { display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px; flex-wrap: wrap; gap: 12px; }
.nt-title { font-size: 22px; font-weight: 700; margin: 0; color: var(--nt-text); display: flex; align-items: center; gap: 8px; }
.nt-actions { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
.nt-btn { padding: 7px 16px; border: none; border-radius: 6px; font-size: 13px; font-weight: 600; cursor: pointer; transition: all .15s; display: inline-flex; align-items: center; gap: 6px; font-family: inherit; height: 34px; letter-spacing: .3px; }
.nt-btn-primary { background: var(--nt-primary); color: #fff; }
.nt-btn-primary:hover { background: var(--nt-primary-hover); transform: translateY(-1px); box-shadow: 0 2px 8px rgba(37,99,235,0.3); }
.nt-btn-outline { background: #fff; color: var(--nt-text); border: 1px solid var(--nt-border); }
.nt-btn-outline:hover { background: #f8fafc; border-color: #cbd5e1; }
.nt-btn-sm { padding: 4px 10px; font-size: 11px; height: 26px; }
.nt-btn:disabled { opacity: 0.5; cursor: not-allowed; transform: none !important; box-shadow: none !important; }

/* ── 统计卡片 ── */
.nt-stats { display: flex; gap: 10px; flex-wrap: wrap; }
.nt-stat-card { background: var(--nt-card); border: 1px solid var(--nt-border); border-radius: var(--nt-radius); padding: 8px 16px; box-shadow: var(--nt-shadow); display: flex; align-items: center; gap: 10px; font-size: 13px; transition: box-shadow .2s; }
.nt-stat-card:hover { box-shadow: var(--nt-shadow-lg); }
.nt-stat-icon { width: 32px; height: 32px; border-radius: 8px; display: flex; align-items: center; justify-content: center; font-size: 16px; }
.nt-stat-icon.blue { background: #eff6ff; }
.nt-stat-icon.green { background: #f0fdf4; }
.nt-stat-icon.purple { background: #faf5ff; }
.nt-stat-body { display: flex; flex-direction: column; }
.nt-stat-value { font-size: 20px; font-weight: 700; line-height: 1.2; color: var(--nt-text); }
.nt-stat-label { font-size: 11px; color: var(--nt-muted); text-transform: uppercase; letter-spacing: .5px; }

.nt-refresh-select { padding: 4px 8px; border: 1px solid var(--nt-border); border-radius: 6px; font-size: 12px; font-family: inherit; height: 30px; background: #fff; outline: none; }
.nt-refresh-select:focus { border-color: var(--nt-primary); }

/* ── 拓扑图区域 ── */
.nt-topology-wrap { background: linear-gradient(135deg, #f8fafc 0%, #f1f5f9 100%); border: 1px solid var(--nt-border); border-radius: var(--nt-radius); box-shadow: var(--nt-shadow); margin-bottom: 16px; overflow: hidden; position: relative; }
.nt-topology-toolbar { display: flex; justify-content: space-between; align-items: center; padding: 8px 14px; border-bottom: 1px solid var(--nt-border); background: rgba(255,255,255,0.8); backdrop-filter: blur(8px); }
.nt-topology-toolbar .legend { display: flex; gap: 16px; align-items: center; flex-wrap: wrap; }
.nt-topology-toolbar .legend-item { display: flex; align-items: center; gap: 5px; font-size: 12px; color: #475569; }
.nt-legend-dot { width: 10px; height: 10px; border-radius: 50%; display: inline-block; box-shadow: 0 0 0 2px rgba(255,255,255,0.8); }
.nt-topology-toolbar .hint { font-size: 11px; color: #94a3b8; }

/* 全屏模式 */
.nt-topology-wrap:-webkit-full-screen { width: 100vw; height: 100vh; background: #f8fafc; display: flex; flex-direction: column; }
.nt-topology-wrap:-moz-full-screen { width: 100vw; height: 100vh; background: #f8fafc; display: flex; flex-direction: column; }
.nt-topology-wrap:fullscreen { width: 100vw; height: 100vh; background: #f8fafc; display: flex; flex-direction: column; }
.nt-topology-wrap:fullscreen #nt-svg-container { flex: 1; height: auto; }
.nt-topology-wrap:-webkit-full-screen #nt-svg-container { flex: 1; height: auto; }

#nt-svg-container { width: 100%; height: 520px; cursor: grab; overflow: hidden; position: relative; }
#nt-svg-container:active { cursor: grabbing; }
#nt-svg-container svg { width: 100%; height: 100%; }

/* ── 缩放控制 ── */
.nt-zoom-controls { position: absolute; right: 12px; top: 12px; display: flex; flex-direction: column; gap: 4px; z-index: 5; }
.nt-zoom-btn { width: 30px; height: 30px; border-radius: 6px; border: 1px solid #e2e6ed; background: #fff; display: flex; align-items: center; justify-content: center; cursor: pointer; font-size: 16px; font-weight: 700; color: #475569; transition: all .15s; box-shadow: 0 1px 3px rgba(0,0,0,0.08); }
.nt-zoom-btn:hover { background: #f8fafc; border-color: var(--nt-primary); color: var(--nt-primary); }

/* ── 信息栏 ── */
.nt-topology-info { padding: 8px 14px; border-top: 1px solid var(--nt-border); background: rgba(255,255,255,0.8); backdrop-filter: blur(8px); display: flex; justify-content: space-between; align-items: center; font-size: 12px; color: #64748b; }

/* ── 筛选栏 ── */
.nt-filter-bar { display: flex; gap: 8px; align-items: center; margin-bottom: 12px; flex-wrap: wrap; }
.nt-filter-bar input { flex: 1; max-width: 300px; padding: 7px 12px 7px 32px; border: 1px solid var(--nt-border); border-radius: 8px; font-size: 13px; outline: none; font-family: inherit; background: #fff url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='%239ca3af' stroke-width='2'%3E%3Ccircle cx='11' cy='11' r='8'/%3E%3Cpath d='m21 21-4.35-4.35'/%3E%3C/svg%3E") 8px center/16px no-repeat; transition: all .2s; }
.nt-filter-bar input:focus { border-color: var(--nt-primary); box-shadow: 0 0 0 3px rgba(37,99,235,0.1); }
.nt-filter-bar select { padding: 7px 10px; border: 1px solid var(--nt-border); border-radius: 8px; font-size: 13px; font-family: inherit; background: #fff; outline: none; }
.nt-filter-bar select:focus { border-color: var(--nt-primary); }
.nt-filter-count { font-size: 13px; color: var(--nt-muted); margin-left: auto; }

/* ── 表格 ── */
.nt-table-wrap { background: var(--nt-card); border: 1px solid var(--nt-border); border-radius: var(--nt-radius); overflow: hidden; box-shadow: var(--nt-shadow); }
.nt-table { width: 100%; border-collapse: collapse; font-size: 13px; }
.nt-table th { background: #f8fafc; padding: 10px 14px; text-align: left; font-weight: 600; font-size: 11px; text-transform: uppercase; letter-spacing: .5px; color: #64748b; border-bottom: 1px solid var(--nt-border); white-space: nowrap; }
.nt-table td { padding: 10px 14px; border-bottom: 1px solid #f1f5f9; color: var(--nt-text); transition: background .15s; }
.nt-table tbody tr { cursor: pointer; }
.nt-table tbody tr:hover td { background: #f1f5f9; }
.nt-table tbody tr:last-child td { border-bottom: none; }
.nt-table .proto-badge { display: inline-block; padding: 2px 8px; border-radius: 4px; font-size: 11px; font-weight: 600; letter-spacing: .3px; }
.nt-table .port-text { font-size: 12px; color: var(--nt-muted); font-family: 'SF Mono', 'Fira Code', monospace; }

/* ── 空状态 ── */
.nt-empty { text-align: center; padding: 80px 20px; }
.nt-empty-icon { font-size: 48px; margin-bottom: 16px; opacity: .4; }
.nt-empty h3 { margin: 0 0 8px; font-size: 18px; font-weight: 600; color: #475569; }
.nt-empty p { margin: 0 0 20px; font-size: 14px; color: #94a3b8; }

/* ── 进度弹窗 ── */
/* ── 发现进度条 ── */
.nt-discover-progress { display: none; align-items: center; gap: 10px; padding: 6px 12px; background: #f0f9ff; border: 1px solid #bae6fd; border-radius: 8px; font-size: 13px; color: #0369a1; margin-left: 8px; white-space: nowrap; }
.nt-discover-progress.active { display: inline-flex; }
.nt-dp-bar { width: 80px; height: 6px; background: #e0f2fe; border-radius: 3px; overflow: hidden; flex-shrink: 0; }
.nt-dp-fill { height: 100%; background: linear-gradient(90deg, #0ea5e9, #3b82f6); border-radius: 3px; transition: width .3s; width: 0%; }
.nt-dp-text { font-size: 12px; color: #0369a1; }
.nt-dp-pulse { width: 8px; height: 8px; background: #0ea5e9; border-radius: 50%; animation: nt-pulse 1.2s ease-in-out infinite; flex-shrink: 0; }
@keyframes nt-pulse { 0%,100%{opacity:.3;transform:scale(.8)} 50%{opacity:1;transform:scale(1.1)} }

/* ── Toast ── */
.nt-toast { display: none; position: fixed; bottom: 24px; right: 24px; padding: 12px 20px; border-radius: 10px; color: #fff; font-size: 14px; font-weight: 500; z-index: 10000; box-shadow: 0 8px 24px rgba(0,0,0,0.2); animation: nt-slide-up .3s ease; max-width: 400px; }
.nt-toast.show { display: block; }
.nt-toast.success { background: var(--nt-success); }
.nt-toast.error { background: var(--nt-danger); }
@keyframes nt-slide-up { from { transform: translateY(20px); opacity: 0; } to { transform: translateY(0); opacity: 1; } }

/* ── 节点详情弹窗 ── */
.nt-node-modal { display: none; position: fixed; inset: 0; background: rgba(15,23,42,0.4); z-index: 998; justify-content: center; align-items: center; backdrop-filter: blur(4px); }
.nt-node-modal.active { display: flex; }
.nt-node-modal-box { background: #fff; border-radius: 14px; padding: 0; box-shadow: 0 20px 60px rgba(0,0,0,0.2); min-width: 360px; max-width: 90vw; overflow: hidden; animation: nt-scale-in .2s ease; }
@keyframes nt-scale-in { from { transform: scale(.95); opacity: 0; } to { transform: scale(1); opacity: 1; } }
.nt-node-modal-header { padding: 16px 20px; border-bottom: 1px solid var(--nt-border); display: flex; justify-content: space-between; align-items: center; }
.nt-node-modal-header h3 { margin: 0; font-size: 16px; font-weight: 600; }
.nt-node-modal-close { background: none; border: none; font-size: 20px; cursor: pointer; color: #94a3b8; padding: 4px; border-radius: 4px; line-height: 1; }
.nt-node-modal-close:hover { background: #f1f5f9; color: var(--nt-text); }
.nt-node-modal-body { padding: 20px; }
.nt-node-modal-body table { width: 100%; font-size: 13px; }
.nt-node-modal-body td { padding: 6px 0; }
.nt-node-modal-body td:first-child { color: #94a3b8; width: 90px; }
CSS;

$styleTag = new \CTag('style', true, $css);

$container = (new \CDiv())->addClass('nt-container');

// ──── 顶部栏 ────
$topBar = (new \CDiv())->addClass('nt-top-bar');
$titleLeft = (new \CDiv())->addClass('nt-actions');
$titleLeft->addItem((new \CTag('h1', true, '🌐 ' . LanguageManager::t('Network Topology')))->addClass('nt-title'));
$topBar->addItem($titleLeft);

$rightBar = (new \CDiv())->addClass('nt-actions');

// 统计卡片
$rightBar->addItem((new \CDiv())->addClass('nt-stats')
    ->addItem((new \CDiv())
        ->addItem((new \CDiv('📡'))->addClass('nt-stat-icon blue'))
        ->addItem((new \CDiv())
            ->addItem((new \CSpan((string)($stats['nodes'] ?? 0)))->addClass('nt-stat-value'))
            ->addItem((new \CSpan(LanguageManager::t('Devices')))->addClass('nt-stat-label'))
        )->addClass('nt-stat-card')
    )
    ->addItem((new \CDiv())
        ->addItem((new \CDiv('🔗'))->addClass('nt-stat-icon green'))
        ->addItem((new \CDiv())
            ->addItem((new \CSpan((string)($stats['edges'] ?? 0)))->addClass('nt-stat-value'))
            ->addItem((new \CSpan(LanguageManager::t('Links')))->addClass('nt-stat-label'))
        )->addClass('nt-stat-card')
    )
    ->addItem((new \CDiv())
        ->addItem((new \CDiv('🖥️'))->addClass('nt-stat-icon purple'))
        ->addItem((new \CDiv())
            ->addItem((new \CSpan((string)$snmpHosts))->addClass('nt-stat-value'))
            ->addItem((new \CSpan(LanguageManager::t('SNMP Hosts')))->addClass('nt-stat-label'))
        )->addClass('nt-stat-card')
    )
);
$rightBar->addItem((new \CSelect('refresh_interval'))->setId('nt-refresh-select')->addClass('nt-refresh-select')
    ->addOption(new \CSelectOption('0', '⏸ ' . LanguageManager::t('Auto Refresh')))
    ->addOption(new \CSelectOption('15', '15s'))
    ->addOption(new \CSelectOption('30', '30s'))
    ->addOption(new \CSelectOption('60', '60s'))
    ->addOption(new \CSelectOption('120', '120s'))
    ->setValue('0')
);
$rightBar->addItem((new \CTag('button', true, '🔄 ' . LanguageManager::t('Discover All')))->setId('nt-discover-btn')->addClass('nt-btn nt-btn-primary'));
$topBar->addItem($rightBar);
$container->addItem($topBar);

// ──── 拓扑图 ────
$topoWrap = (new \CDiv())->addClass('nt-topology-wrap');
$topoToolbar = (new \CDiv())->addClass('nt-topology-toolbar');
$legend = (new \CDiv())->addClass('legend');
$legend->addItem((new \CDiv())->addClass('legend-item')->addItem((new \CSpan(''))->addClass('nt-legend-dot')->setAttribute('style', 'background:#3b82f6'))->addItem(new \CSpan(LanguageManager::isChinese() ? 'Zabbix 主机' : 'Zabbix Hosts')));
$legend->addItem((new \CDiv())->addClass('legend-item')->addItem((new \CSpan(''))->addClass('nt-legend-dot')->setAttribute('style', 'background:#16a34a'))->addItem(new \CSpan(LanguageManager::isChinese() ? '发现的设备' : 'Discovered')));
$legend->addItem((new \CDiv())->addClass('legend-item')->addItem((new \CSpan(''))->addClass('nt-legend-dot')->setAttribute('style', 'background:#dc2626'))->addItem(new \CSpan(LanguageManager::isChinese() ? '有告警' : 'Has Alerts')));
$legend->addItem((new \CDiv())->addClass('legend-item')->addItem((new \CSpan(''))->addClass('nt-legend-dot')->setAttribute('style', 'background:#9ca3af'))->addItem(new \CSpan(LanguageManager::isChinese() ? '离线' : 'Offline')));
$topoToolbar->addItem($legend);
$topoToolbar->addItem((new \CSpan(LanguageManager::t('Drag to move · Scroll to zoom · Click for details')))->addClass('hint'));
$topoWrap->addItem($topoToolbar);

$svgContainer = (new \CDiv())->setId('nt-svg-container');
$svgContainer->addItem((new \CDiv())->addClass('nt-zoom-controls')
    ->addItem((new \CTag('button', true, '+'))->setId('nt-zoom-in')->addClass('nt-zoom-btn'))
    ->addItem((new \CTag('button', true, '−'))->setId('nt-zoom-out')->addClass('nt-zoom-btn'))
    ->addItem((new \CTag('button', true, '⊡'))->setId('nt-zoom-fit')->addClass('nt-zoom-btn'))
);
$topoWrap->addItem($svgContainer);

$infoBar = (new \CDiv())->addClass('nt-topology-info');
$infoBar->addItem((new \CSpan(''))->setId('nt-topo-info'));
$infoBar->addItem((new \CDiv())->setAttribute('style', 'display:flex;gap:4px;align-items:center')
    ->addItem((new \CTag('button', true, '−'))->setId('nt-zoom-out-bottom')->addClass('nt-btn nt-btn-outline nt-btn-sm')->setAttribute('title', LanguageManager::t('Zoom out')))
    ->addItem((new \CTag('button', true, '+'))->setId('nt-zoom-in-bottom')->addClass('nt-btn nt-btn-outline nt-btn-sm')->setAttribute('title', LanguageManager::t('Zoom in')))
    ->addItem((new \CTag('button', true, '⊡'))->setId('nt-zoom-fit-bottom')->addClass('nt-btn nt-btn-outline nt-btn-sm')->setAttribute('title', LanguageManager::t('Fit to screen')))
    ->addItem((new \CTag('button', true, '⛶ ' . LanguageManager::t('Fullscreen')))->setId('nt-fullscreen-btn')->addClass('nt-btn nt-btn-outline nt-btn-sm'))
);
$topoWrap->addItem($infoBar);
$container->addItem($topoWrap);

// ──── 筛选栏 ────
$filterBar = (new \CDiv())->addClass('nt-filter-bar');
$filterBar->addItem((new \CInput('text', 'search', ''))->setId('nt-filter-search')->setAttribute('placeholder', LanguageManager::t('Search devices...')));

// 主机组下拉
$groupSelect = (new \CSelect('hostgroup'))->setId('nt-filter-group')
    ->addOption(new \CSelectOption('', '-- ' . LanguageManager::t('All Host Groups') . ' --'));
foreach ($hostGroups as $g) {
    $groupSelect->addOption(new \CSelectOption($g['groupid'], $g['name']));
}
$filterBar->addItem($groupSelect);

$filterBar->addItem((new \CSelect('protocol'))->setId('nt-filter-protocol')
    ->addOption(new \CSelectOption('', LanguageManager::t('All Protocols')))
    ->addOption(new \CSelectOption('LLDP', 'LLDP'))
    ->addOption(new \CSelectOption('CDP', 'CDP'))
    ->addOption(new \CSelectOption('EDP', 'EDP'))
);
$filterBar->addItem((new \CSpan(''))->setId('nt-table-count')->addClass('nt-filter-count'));
$container->addItem($filterBar);

// ──── 表格 ────
$tableWrap = (new \CDiv())->addClass('nt-table-wrap');
$table = new \CTable();
$table->addClass('nt-table')->setId('nt-table');
$table->setHeader([
    new \CCol(LanguageManager::t('Source Device')),
    new \CCol(LanguageManager::t('Port')),
    new \CCol(''),
    new \CCol(LanguageManager::t('Target Device')),
    new \CCol(LanguageManager::t('Port')),
    new \CCol(LanguageManager::t('Protocol')),
]);
$table->setAttribute('style', 'display:none');
$tableWrap->addItem($table);

$emptyState = (new \CDiv())->addClass('nt-empty');
$emptyState->addItem(new \CDiv('🗺️'))->addClass('nt-empty-icon');
$emptyState->addItem(new \CTag('h3', true, LanguageManager::t('No topology data yet')));
$emptyState->addItem(new \CTag('p', true, LanguageManager::t('Click "Discover All" to scan SNMP devices and build the network topology.')));
$emptyState->addItem((new \CTag('button', true, '🔄 ' . LanguageManager::t('Discover All')))->addClass('nt-btn nt-btn-primary')->setAttribute('onclick', 'Topo.startDiscover()'));
$emptyState->setId('nt-empty-state');
$tableWrap->addItem($emptyState);
$container->addItem($tableWrap);

// ──── 发现进度指示器（内联，无遮罩弹窗） ────
$progressInline = (new \CDiv())->addClass('nt-discover-progress')->setId('nt-discover-progress')
    ->addItem((new \CDiv(''))->addClass('nt-dp-pulse'))
    ->addItem((new \CDiv())->addClass('nt-dp-bar')->addItem((new \CDiv())->addClass('nt-dp-fill')->setId('nt-dp-fill')))
    ->addItem((new \CSpan(''))->setId('nt-dp-text')->addClass('nt-dp-text'))
    ->addItem((new \CTag('button', true, 'Stop'))->setId('nt-discover-stop')->addClass('nt-btn nt-btn-sm')->setAttribute('style', 'background:#fee2e2;color:#dc2626;border:1px solid #fecaca;padding:2px 8px;font-size:11px;cursor:pointer'));
$rightBar->addItem($progressInline);

// ──── 节点详情弹窗 ────
$nodeModal = (new \CDiv())->addClass('nt-node-modal')->setId('nt-node-modal');
$nodeModal->addItem((new \CDiv())->addClass('nt-node-modal-box')
    ->addItem((new \CDiv())->addClass('nt-node-modal-header')
        ->addItem((new \CTag('h3', true, ''))->setId('nt-node-modal-title'))
        ->addItem((new \CTag('button', true, '×'))->setId('nt-node-modal-close-btn')->addClass('nt-node-modal-close')))
    ->addItem((new \CDiv())->addClass('nt-node-modal-body')->setId('nt-node-modal-body'))
);
$container->addItem($nodeModal);

// ──── Toast ────
$container->addItem((new \CDiv())->setId('nt-toast')->addClass('nt-toast'));

// ──── JavaScript ────
$nodesJson = json_encode($nodes, JSON_UNESCAPED_UNICODE);
$edgesJson = json_encode($edges, JSON_UNESCAPED_UNICODE);
$groupHostsJson = json_encode($groupHosts, JSON_UNESCAPED_UNICODE);
$tDiscover = addslashes(LanguageManager::t('Discover All'));
$tDiscovering = addslashes(LanguageManager::t('Discovering...'));

$js = <<<JS
<script>
(function() {
    'use strict';
    var groupHostsMap = {};
    try { groupHostsMap = JSON.parse('{$groupHostsJson}'); } catch(e) {}

    var allNodes = {$nodesJson};
    var allEdges = {$edgesJson};
    var nodesData = allNodes.slice();
    var edgesData = allEdges.slice();

    var container = document.getElementById('nt-svg-container');
    var svg, mainGroup;
    var nodeEls = {}, edgeEls = {};
    var scale = 1, offsetX = 0, offsetY = 0;
    var selectedNode = null;

    var COLORS = {
        zabbix: '#3b82f6', discovered: '#16a34a', alert: '#dc2626', offline: '#9ca3af',
        lldp: '#22c55e', cdp: '#16a34a', edp: '#15803d',
    };

    // ── 层次布局 ──
    function runForceLayout() {
        if (!nodesData.length) return;
        var w = container.clientWidth || 960, h = container.clientHeight || 560;
        var cx = w/2;
        var nodeCount = nodesData.length;

        // 构建邻接表
        var edgeCount = {};
        nodesData.forEach(function(n) { edgeCount[n.device_key] = 0; });
        edgesData.forEach(function(e) {
            if (edgeCount[e.src_key] !== undefined) edgeCount[e.src_key]++;
            if (edgeCount[e.dst_key] !== undefined) edgeCount[e.dst_key]++;
        });

        // 从连接最多的核心设备开始 BFS 分层
        var visited = {}, layers = [];
        var queue = [];

        // 找起点：is_distribution 中连接最多的
        var starters = nodesData.filter(function(n) { return n.is_distribution == 1; });
        if (!starters.length) starters = nodesData.slice();
        starters.sort(function(a,b) { return (edgeCount[b.device_key]||0) - (edgeCount[a.device_key]||0); });

        // 把核心设备加入第 0 层
        starters.forEach(function(n) {
            if (!visited[n.device_key]) {
                queue.push({key:n.device_key, depth:0});
            }
        });

        // BFS 分层
        while (queue.length) {
            var item = queue.shift();
            if (visited[item.key]) continue;
            visited[item.key] = true;
            if (!layers[item.depth]) layers[item.depth] = [];
            layers[item.depth].push(item.key);

            edgesData.forEach(function(e) {
                var neighbor = null;
                if (e.src_key === item.key) neighbor = e.dst_key;
                else if (e.dst_key === item.key) neighbor = e.src_key;
                if (neighbor && !visited[neighbor]) {
                    queue.push({key:neighbor, depth:item.depth + 1});
                }
            });
        }

        // 剩余未访问的节点（孤岛）加入最后一层
        nodesData.forEach(function(n) {
            if (!visited[n.device_key]) {
                var last = layers.length || 1;
                if (!layers[last-1]) layers[last-1] = [];
                layers[last-1].push(n.device_key);
                visited[n.device_key] = true;
            }
        });

        // 按层分配 Y 坐标
        var layerH = h / (layers.length + 1);
        var nodeR = 16;
        var spacing = Math.max(nodeR * 3.5, 50);

        layers.forEach(function(layer, li) {
            var y = layerH * (li + 1);
            var totalW = Math.max(w - 60, (layer.length - 1) * spacing);
            var startX = (w - totalW) / 2;

            // 层内按连接数排序（连接多的放中间）
            var sorted = layer.slice().sort(function(a,b) {
                return (edgeCount[b]||0) - (edgeCount[a]||0);
            });

            // 从中间向两侧排列
            var mid = (sorted.length - 1) / 2;
            sorted.forEach(function(key, idx) {
                var node = nodesData.find(function(n) { return n.device_key === key; });
                if (!node) return;
                var x = startX + (idx / (sorted.length - 1 || 1)) * totalW;
                // 如果节点较多，进行微偏移避免完全对齐
                if (sorted.length > 3) {
                    x += (idx % 3 - 1) * 8;
                }
                node.x = x;
                node.y = y + (idx % 2 === 0 ? -5 : 5);
                node.vx = 0; node.vy = 0;
            });
        });

        // 轻量力导向微调 - 仅少量迭代消除重叠
        var repForce = 2000;
        var damping = 0.7;
        var minDist = nodeR * 3;
        var iterations = 30;

        for (var iter=0; iter<iterations; iter++) {
            // 水平排斥：同层节点左右推开
            layers.forEach(function(layer) {
                for (var i=0; i<layer.length; i++) {
                    for (var j=i+1; j<layer.length; j++) {
                        var a = nodesData.find(function(n){return n.device_key===layer[i];});
                        var b = nodesData.find(function(n){return n.device_key===layer[j];});
                        if (!a||!b) continue;
                        var dx = b.x - a.x, dy = b.y - a.y;
                        var dist = Math.sqrt(dx*dx+dy*dy) || 0.1;
                        if (dist > minDist * 2.5) continue;
                        var strength = repForce / (dist + minDist);
                        a.vx -= strength*dx/dist;
                        b.vx += strength*dx/dist;
                        // 垂直微调
                        a.vy -= strength*dy/dist * 0.3;
                        b.vy += strength*dy/dist * 0.3;
                    }
                }
            });
            // 边引力：保持连接
            edgesData.forEach(function(e) {
                var src=nodesData.find(function(n){return n.device_key===e.src_key;});
                var dst=nodesData.find(function(n){return n.device_key===e.dst_key;});
                if (!src||!dst) return;
                var dx=dst.x-src.x, dy=dst.y-src.y;
                var dist=Math.sqrt(dx*dx+dy*dy)||0.1;
                var strength = (dist - 100) * 0.01;
                src.vx += strength*dx/dist; src.vy += strength*dy/dist;
                dst.vx -= strength*dx/dist; dst.vy -= strength*dy/dist;
            });
            // 应用速度
            nodesData.forEach(function(n) {
                n.x += n.vx; n.y += n.vy;
                n.vx *= damping; n.vy *= damping;
                n.x = Math.max(40, Math.min(w-40, n.x));
                n.y = Math.max(30, Math.min(h-30, n.y));
            });
        }
    }

    // ── 渲染拓扑 ──
    function renderTopology() {
        container.innerHTML = '';
        if (!nodesData.length) {
            container.innerHTML = '<div class="nt-empty"><div class="nt-empty-icon">🗺️</div></div>';
            return;
        }

        runForceLayout();

        svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
        svg.setAttribute('viewBox', '0 0 '+(container.clientWidth||900)+' '+(container.clientHeight||520));
        mainGroup = document.createElementNS('http://www.w3.org/2000/svg', 'g');
        svg.appendChild(mainGroup);

        // 定义滤镜
        var defs = document.createElementNS('http://www.w3.org/2000/svg', 'defs');
        defs.innerHTML =
            '<filter id="shadow"><feDropShadow dx="0" dy="1" stdDeviation="2" flood-opacity=".15"/></filter>' +
            '<filter id="glow"><feGaussianBlur stdDeviation="4" result="blur"/><feMerge><feMergeNode in="blur"/><feMergeNode in="SourceGraphic"/></feMerge></filter>';
        mainGroup.appendChild(defs);

        // 画边
        edgesData.forEach(function(e) {
            var src=nodesData.find(function(n){return n.device_key===e.src_key;});
            var dst=nodesData.find(function(n){return n.device_key===e.dst_key;});
            if(!src||!dst) return;

            var line = document.createElementNS('http://www.w3.org/2000/svg', 'line');
            line.setAttribute('x1',src.x); line.setAttribute('y1',src.y);
            line.setAttribute('x2',dst.x); line.setAttribute('y2',dst.y);
            line.setAttribute('stroke', e.protocol==='LLDP'?COLORS.lldp:e.protocol==='CDP'?COLORS.cdp:COLORS.edp);
            line.setAttribute('stroke-width','1.2');
            line.setAttribute('opacity','0.5');
            line.style.strokeDasharray = 'none';
            line.setAttribute('data-src',e.src_key); line.setAttribute('data-dst',e.dst_key);
            mainGroup.appendChild(line);

            var key=e.src_key+'|'+e.dst_key;
            edgeEls[key]=line;
            if(e.src_key+'|'+e.dst_key !== e.dst_key+'|'+e.src_key)
                edgeEls[e.dst_key+'|'+e.src_key]=line;

            // 端口标签（协议 + 源端口 + 目标端口）
            var mx=(src.x+dst.x)/2, my=(src.y+dst.y)/2;
            var protoLabel=document.createElementNS('http://www.w3.org/2000/svg','text');
            protoLabel.setAttribute('x',mx); protoLabel.setAttribute('y',my-6);
            protoLabel.setAttribute('text-anchor','middle'); protoLabel.setAttribute('font-size','9');
            protoLabel.setAttribute('fill','#64748b'); protoLabel.setAttribute('font-weight','600');
            protoLabel.textContent=e.protocol;
            mainGroup.appendChild(protoLabel);

            // 源端口标签（靠近源设备）
            var srcPortLabel=document.createElementNS('http://www.w3.org/2000/svg','text');
            srcPortLabel.setAttribute('x',src.x+(dst.x-src.x)*0.25);
            srcPortLabel.setAttribute('y',src.y+(dst.y-src.y)*0.25-8);
            srcPortLabel.setAttribute('text-anchor','middle'); srcPortLabel.setAttribute('font-size','8');
            srcPortLabel.setAttribute('fill','#94a3b8');
            var sp=e.src_port||''; if(sp.length>16)sp=sp.substring(0,14)+'…';
            srcPortLabel.textContent=sp;
            mainGroup.appendChild(srcPortLabel);

            // 目标端口标签（靠近目标设备）
            var dstPortLabel=document.createElementNS('http://www.w3.org/2000/svg','text');
            dstPortLabel.setAttribute('x',src.x+(dst.x-src.x)*0.75);
            dstPortLabel.setAttribute('y',src.y+(dst.y-src.y)*0.75-8);
            dstPortLabel.setAttribute('text-anchor','middle'); dstPortLabel.setAttribute('font-size','8');
            dstPortLabel.setAttribute('fill','#94a3b8');
            var dp=e.dst_port||''; if(dp.length>16)dp=dp.substring(0,14)+'…';
            dstPortLabel.textContent=dp;
            mainGroup.appendChild(dstPortLabel);
        });

        // 画节点
        nodesData.forEach(function(n) {
            var g=document.createElementNS('http://www.w3.org/2000/svg','g');
            g.setAttribute('transform','translate('+n.x+','+n.y+')');
            g.style.cursor='pointer';

            var color = n.hostid ? COLORS.zabbix : COLORS.discovered;
            var shape;
            if (n.is_distribution==1) {
                shape=document.createElementNS('http://www.w3.org/2000/svg','rect');
                shape.setAttribute('x','-14'); shape.setAttribute('y','-14');
                shape.setAttribute('width','28'); shape.setAttribute('height','28');
                shape.setAttribute('rx','5');
            } else {
                shape=document.createElementNS('http://www.w3.org/2000/svg','circle');
                shape.setAttribute('r','13');
            }
            shape.setAttribute('fill',color);
            shape.setAttribute('stroke','#fff'); shape.setAttribute('stroke-width','3');
            shape.setAttribute('filter','url(#shadow)');
            g.appendChild(shape);

            // 标签
            var txt=document.createElementNS('http://www.w3.org/2000/svg','text');
            txt.setAttribute('y',30);
            txt.setAttribute('text-anchor','middle'); txt.setAttribute('font-size','11');
            txt.setAttribute('fill','#334155'); txt.setAttribute('font-weight','600');
            var label=(n.name||n.device_key);
            if(label.length>18)label=label.substring(0,16)+'…';
            txt.textContent=label;

            // 标签背景
            var bg=document.createElementNS('http://www.w3.org/2000/svg','rect');
            var tw=(label.length*6.5+10);
            bg.setAttribute('x',-tw/2); bg.setAttribute('y',22);
            bg.setAttribute('width',tw); bg.setAttribute('height','16');
            bg.setAttribute('rx','3'); bg.setAttribute('fill','rgba(255,255,255,0.85)');
            g.appendChild(bg);
            g.appendChild(txt);

            g.__data=n;
            g.addEventListener('mouseenter',function(){highlightNode(n);});
            g.addEventListener('mouseleave',function(){unhighlight();});
            g.addEventListener('click',function(){showNodeDetail(n);});
            mainGroup.appendChild(g);
            nodeEls[n.device_key]=g;
        });

        container.appendChild(svg);
        setupDrag();
    }

    // ── 拖拽 ──
    function setupDrag() {
        var dragging=null, ox, oy;
        container.addEventListener('mousedown',function(e) {
            if (e.target.closest('.nt-zoom-btn')) return;
            var t=e.target.closest('g'); if(!t||!t.__data) return;
            dragging=t.__data;
            var s=svg.getScreenCTM(); if(!s) return;
            ox=e.clientX-dragging.x*s.a-s.e;
            oy=e.clientY-dragging.y*s.d-s.f;
            container.style.cursor='grabbing';
        });
        document.addEventListener('mousemove',function(e) {
            if(!dragging) return;
            var s=svg.getScreenCTM(); if(!s) return;
            dragging.x=(e.clientX-ox)/s.a; dragging.y=(e.clientY-oy)/s.d;
            updatePos();
        });
        document.addEventListener('mouseup',function(){dragging=null;container.style.cursor='grab';});
    }

    function updatePos() {
        nodesData.forEach(function(n) {
            var e=nodeEls[n.device_key]; if(e) e.setAttribute('transform','translate('+n.x+','+n.y+')');
        });
        edgesData.forEach(function(e) {
            var s=nodesData.find(function(n){return n.device_key===e.src_key;});
            var d=nodesData.find(function(n){return n.device_key===e.dst_key;});
            if(!s||!d) return;
            var l=edgeEls[e.src_key+'|'+e.dst_key];
            if(l){l.setAttribute('x1',s.x);l.setAttribute('y1',s.y);l.setAttribute('x2',d.x);l.setAttribute('y2',d.y);}
        });
    }

    // ── 高亮 ──
    function highlightNode(node) {
        Object.keys(nodeEls).forEach(function(k) {
            var connected=edgesData.some(function(e){return(e.src_key===node.device_key||e.dst_key===node.device_key)&&(e.src_key===k||e.dst_key===k);});
            nodeEls[k].style.opacity=k===node.device_key||connected?'1':'0.12';
        });
        Object.keys(edgeEls).forEach(function(k) {
            edgeEls[k].style.opacity=edgeEls[k].getAttribute('data-src')===node.device_key||edgeEls[k].getAttribute('data-dst')===node.device_key?'0.9':'0.04';
        });
        document.getElementById('nt-topo-info').textContent='📍 '+ (node.name||'') +'  ·  IP: '+(node.ip||'-')+'  ·  '+(node.hostid?'Zabbix ✓':'SNMP discovered');
    }

    function unhighlight() {
        Object.keys(nodeEls).forEach(function(k){nodeEls[k].style.opacity='1';});
        Object.keys(edgeEls).forEach(function(k){edgeEls[k].style.opacity='0.5';});
        document.getElementById('nt-topo-info').textContent='';
    }

    // ── 节点详情弹窗 ──
    function showNodeDetail(node) {
        var connections=edgesData.filter(function(e){return e.src_key===node.device_key||e.dst_key===node.device_key;});
        var connCount=connections.length;
        var neighborNames=connections.map(function(e){
            var otherKey=e.src_key===node.device_key?e.dst_key:e.src_key;
            var other=nodesData.find(function(n){return n.device_key===otherKey;});
            return (other?other.name:otherKey) +' ('+(e.src_key===node.device_key?e.dst_port:e.src_port)+')';
        });

        var html='<table>';
        html+='<tr><td>'+'Name'+'</td><td><strong>'+escHtml(node.name||'-')+'</strong></td></tr>';
        html+='<tr><td>'+'IP'+'</td><td>'+escHtml(node.ip||'-')+'</td></tr>';
        html+='<tr><td>'+'Type'+'</td><td>'+(node.is_distribution?'📡 Distribution Device':'💻 Endpoint')+'</td></tr>';
        html+='<tr><td>'+'Source'+'</td><td>'+(node.hostid?'✅ Zabbix (hostid: '+node.hostid+')':'🟢 SNMP Discovered')+'</td></tr>';
        html+='<tr><td>'+'Connections'+'</td><td>'+connCount+'</td></tr>';
        if(neighborNames.length){
            html+='<tr><td>'+'Neighbors'+'</td><td><ul style="margin:4px 0;padding-left:18px;font-size:12px">';
            neighborNames.forEach(function(ne){html+='<li>'+escHtml(ne)+'</li>';});
            html+='</ul></td></tr>';
        }
        html+='</table>';

        document.getElementById('nt-node-modal-title').textContent='📡 '+node.name;
        document.getElementById('nt-node-modal-body').innerHTML=html;
        document.getElementById('nt-node-modal').classList.add('active');
    }

    function closeNodeModal(){document.getElementById('nt-node-modal').classList.remove('active');}
    document.getElementById('nt-node-modal').addEventListener('click',function(e){if(e.target===this)closeNodeModal();});
    document.getElementById('nt-node-modal-close-btn').addEventListener('click',closeNodeModal);

    // ── 缩放（以鼠标位置为中心） ──
    var viewportW = container.clientWidth || 900;
    var viewportH = container.clientHeight || 520;
    var panX = 0, panY = 0;

    function zoomAtPoint(newScale, mx, my) {
        newScale = Math.max(0.25, Math.min(4, newScale));
        if (!mx && !my) { mx = viewportW/2; my = viewportH/2; }
        panX = mx - (mx - panX) * (newScale / scale);
        panY = my - (my - panY) * (newScale / scale);
        scale = newScale;
        mainGroup.setAttribute('transform', 'translate('+panX+','+panY+') scale('+scale+')');
    }

    container.addEventListener('wheel', function(e) {
        e.preventDefault();
        var rect = container.getBoundingClientRect();
        var mx = e.clientX - rect.left;
        var my = e.clientY - rect.top;
        var dir = e.deltaY > 0 ? -1 : 1;
        var factor = 1 + dir * 0.08;
        zoomAtPoint(scale * factor, mx, my);
    }, {passive: false});

    document.getElementById('nt-zoom-in').addEventListener('click', function() {
        zoomAtPoint(scale * 1.2);
    });
    document.getElementById('nt-zoom-out').addEventListener('click', function() {
        zoomAtPoint(scale / 1.2);
    });
    // 底部工具栏的缩放按钮
    document.getElementById('nt-zoom-in-bottom').addEventListener('click', function() {
        zoomAtPoint(scale * 1.3);
    });
    document.getElementById('nt-zoom-out-bottom').addEventListener('click', function() {
        zoomAtPoint(scale / 1.3);
    });
    function fitToScreen() {
        if (nodesData.length) {
            var minX=Infinity, maxX=-Infinity, minY=Infinity, maxY=-Infinity;
            nodesData.forEach(function(n){
                if(n.x<minX) minX=n.x; if(n.x>maxX) maxX=n.x;
                if(n.y<minY) minY=n.y; if(n.y>maxY) maxY=n.y;
            });
            var cw=container.clientWidth||900, ch=container.clientHeight||520;
            var bw=(maxX-minX)+100, bh=(maxY-minY)+100;
            var s=Math.min(cw/bw, ch/bh, 1.5);
            var cx=(minX+maxX)/2, cy=(minY+maxY)/2;
            scale=Math.max(0.25, Math.min(3, s));
            panX=cw/2-cx*scale; panY=ch/2-cy*scale;
        } else {
            scale=1; panX=0; panY=0;
        }
        mainGroup.setAttribute('transform','translate('+panX+','+panY+') scale('+scale+')');
    }

    document.getElementById('nt-zoom-fit-bottom').addEventListener('click', fitToScreen);
    document.getElementById('nt-zoom-fit').addEventListener('click', fitToScreen);

    // ── 全屏 ──
    document.getElementById('nt-fullscreen-btn').addEventListener('click',function(){
        var wrap = document.querySelector('.nt-topology-wrap');
        if (!document.fullscreenElement) {
            if (wrap.requestFullscreen) wrap.requestFullscreen();
            else if (wrap.webkitRequestFullscreen) wrap.webkitRequestFullscreen();
        } else {
            if (document.exitFullscreen) document.exitFullscreen();
            else if (document.webkitExitFullscreen) document.webkitExitFullscreen();
        }
    });

    // ── 表格 ──
    function renderTable() {
        var tbody=document.querySelector('#nt-table tbody');
        if(!tbody){tbody=document.createElement('tbody');document.querySelector('#nt-table').appendChild(tbody);}
        tbody.innerHTML='';

        var search=(document.getElementById('nt-filter-search').value||'').toLowerCase();
        var proto=document.getElementById('nt-filter-protocol').value;

        var filtered=edgesData.filter(function(e){
            if(proto&&e.protocol!==proto)return false;
            if(search){
                var sn=nodesData.find(function(n){return n.device_key===e.src_key;});
                var dn=nodesData.find(function(n){return n.device_key===e.dst_key;});
                var s=(sn?sn.name:e.src_key)||'', d=(dn?dn.name:e.dst_key)||'';
                if(s.toLowerCase().indexOf(search)<0&&d.toLowerCase().indexOf(search)<0&&
                   e.src_port.toLowerCase().indexOf(search)<0&&e.dst_port.toLowerCase().indexOf(search)<0)return false;
            }
            return true;
        });

        document.getElementById('nt-table-count').textContent='🔗 '+filtered.length+' connections';

        if (!filtered.length) {document.querySelector('#nt-table').style.display='none';return;}
        document.querySelector('#nt-table').style.display='';

        filtered.forEach(function(e){
            var sn=nodesData.find(function(n){return n.device_key===e.src_key;});
            var dn=nodesData.find(function(n){return n.device_key===e.dst_key;});
            var tr=document.createElement('tr');
            var snName=sn?sn.name:e.src_key, dnName=dn?dn.name:e.dst_key;
            var protoColor=e.protocol==='LLDP'?'#f3e8ff;color:#7c3aed':e.protocol==='CDP'?'#fff7ed;color:#c2410c':'#fef2f2;color:#dc2626';
            tr.innerHTML=
                '<td><strong>'+escHtml(snName)+'</strong></td>'+
                '<td class="port-text">'+escHtml(e.src_port)+'</td>'+
                '<td style="text-align:center;color:#94a3b8;font-size:16px">→</td>'+
                '<td><strong>'+escHtml(dnName)+'</strong></td>'+
                '<td class="port-text">'+escHtml(e.dst_port)+'</td>'+
                '<td><span class="proto-badge" style="background:'+protoColor+'">'+e.protocol+'</span></td>';
            tr.addEventListener('mouseenter',function(){highlightNode(sn||dn);});
            tr.addEventListener('mouseleave',unhighlight);
            tbody.appendChild(tr);
        });
    }

    function escHtml(s){if(!s)return '';var d=document.createElement('div');d.appendChild(document.createTextNode(s));return d.innerHTML;}

    // ── 主机组/搜索/协议筛选 ──
    function applyFilters() {
        var groupId = document.getElementById('nt-filter-group').value;
        var search = (document.getElementById('nt-filter-search').value || '').toLowerCase();

        // 按主机组筛选（使用预加载的 groupHostsMap）
        var filteredByGroup;
        if (groupId && groupHostsMap[groupId]) {
            var allowedHostids = {};
            groupHostsMap[groupId].forEach(function(id) { allowedHostids[String(id)] = true; });
            filteredByGroup = allNodes.filter(function(n) {
                // 无 hostid 的非 Zabbix 设备始终显示
                if (!n.hostid) return true;
                // 有 hostid 的设备需匹配组内主机
                return allowedHostids[String(n.hostid)];
            });
        } else {
            filteredByGroup = allNodes.slice();
        }

        // 按搜索词筛选
        if (search) {
            nodesData = filteredByGroup.filter(function(n) {
                return (n.name || '').toLowerCase().indexOf(search) !== -1
                    || (n.ip || '').indexOf(search) !== -1;
            });
        } else {
            nodesData = filteredByGroup;
        }

        // 边：仅保留两端节点都在筛选结果中的
        var nodeKeys = {};
        nodesData.forEach(function(n) { nodeKeys[n.device_key] = true; });
        edgesData = allEdges.filter(function(e) {
            return nodeKeys[e.src_key] && nodeKeys[e.dst_key];
        });

        renderTopology();
        renderTable();
    }

    document.getElementById('nt-filter-search').addEventListener('input', applyFilters);
    document.getElementById('nt-filter-protocol').addEventListener('change', function() {
        renderTable(); // 协议只影响表格，不影响拓扑图
    });
    document.getElementById('nt-filter-group').addEventListener('change', applyFilters);

    // ── 发现 ──
    var discoverAbort = null;

    window.Topo = {
        startDiscover: function() {
            var btn=document.getElementById('nt-discover-btn');
            var prog=document.getElementById('nt-discover-progress');
            var fill=document.getElementById('nt-dp-fill');
            var text=document.getElementById('nt-dp-text');
            var stopBtn=document.getElementById('nt-discover-stop');

            // 取消之前的请求
            if (discoverAbort) { discoverAbort.abort(); discoverAbort = null; }
            discoverAbort = new AbortController();

            btn.disabled=true;btn.textContent='⏳ Scanning...';
            prog.classList.add('active');
            stopBtn.style.display='';
            fill.style.width='0%';
            text.textContent='Starting...';

            fetch('zabbix.php?action=nettopo.discover',{method:'POST', signal: discoverAbort.signal})
                .then(function(r){return r.json();})
                .then(function(d){
                    discoverAbort=null;
                    stopBtn.style.display='none';
                    if(d.success){
                        fill.style.width='100%';
                        text.textContent=d.discovered+'/'+d.total+' devices, '+d.stats.edges+' links';
                        btn.disabled=false;btn.textContent='🔄 {$tDiscover}';
                        showToast('✅ Discovery: '+d.discovered+'/'+d.total+' devices, '+d.stats.edges+' links ('+d.elapsed+'s)','success');
                        setTimeout(function(){prog.classList.remove('active');},2000);
                        refreshData();
                    } else {
                        btn.disabled=false;btn.textContent='🔄 {$tDiscover}';
                        text.textContent='Failed: '+(d.error||'unknown error');
                        showToast('❌ '+(d.error||'Discovery failed'),'error');
                    }
                })
                .catch(function(err){
                    if (err.name==='AbortError') {
                        text.textContent='Stopped by user';
                        showToast('⏹ Discovery cancelled','error');
                    } else {
                        text.textContent='Request failed';
                        showToast('❌ Discovery request failed','error');
                    }
                    btn.disabled=false;btn.textContent='🔄 {$tDiscover}';
                    stopBtn.style.display='none';
                    setTimeout(function(){prog.classList.remove('active');},1500);
                });
        }
    };

    // 停止按钮
    document.getElementById('nt-discover-stop').addEventListener('click', function() {
        if (discoverAbort) { discoverAbort.abort(); discoverAbort = null; }
    });

    function refreshData() {
        fetch('zabbix.php?action=nettopo.refresh')
            .then(function(r){return r.json();})
            .then(function(d){
                if(!d.success)return;
                allNodes=d.nodes||[];allEdges=d.edges||[];
                applyFilters();
                var cards=document.querySelectorAll('.nt-stat-value');
                if(cards.length>=2&&d.stats){cards[0].textContent=d.stats.nodes||0;cards[1].textContent=d.stats.edges||0;}
            });
    }

    function showToast(msg,type){
        var t=document.getElementById('nt-toast');
        t.textContent=msg;t.className='nt-toast show '+(type||'success');
        setTimeout(function(){t.className='nt-toast';},4000);
    }

    document.getElementById('nt-discover-btn').addEventListener('click',function(){Topo.startDiscover();});

    var refreshTimer=null;
    document.getElementById('nt-refresh-select').addEventListener('change',function(){
        if(refreshTimer){clearInterval(refreshTimer);refreshTimer=null;}
        var v=parseInt(this.value);
        if(v>0)refreshTimer=setInterval(refreshData,v*1000);
    });

    // ── 退出全屏监听 ──
    document.addEventListener('fullscreenchange',function(){
        if(!document.fullscreenElement){
            renderTopology();
            renderTable();
        }
    });

    // ── 初始化 ──
    try { applyFilters(); } catch(e) { console.error('Topo init:', e); }
})();
</script>
<script>
// 兜底初始化 —— 如果 IIFE 报错导致事件未绑定，在此重新绑定
(function() {
    try {
        var btn = document.getElementById('nt-discover-btn');
        if (btn && !btn._listening) {
            btn._listening = true;
            btn.addEventListener('click', function() {
                if (window.Topo && Topo.startDiscover) Topo.startDiscover();
                else fetch('zabbix.php?action=nettopo.discover',{method:'POST'}).then(function(r){return r.json();}).then(function(d){if(d.success)location.reload();});
            });
            var sel = document.getElementById('nt-refresh-select');
            if (sel && !sel._listening) {
                sel._listening = true;
                sel.addEventListener('change', function() {
                    var v=parseInt(this.value);
                    if(v>0)setInterval(function(){fetch('zabbix.php?action=nettopo.refresh').then(function(r){return r.json();}).then(function(d){if(d.success&&d.nodes)location.reload();});},v*1000);
                });
            }
        }
    } catch(e) {}
})();
</script>
JS;

$container->addItem(new \CJsScript($js));
ViewRenderer::render($pageTitle, $styleTag, $container);
