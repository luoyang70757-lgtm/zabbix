<?php
/**
 * 数据中心运维驾驶舱 — V4 旗舰版
 *
 * 参考 itc 企业级大屏风格：深蓝科技底色 + 氖光边框动画 + 3D景深 + 数字跳动
 */

$data = $data ?? [];

$totalCount     = (int)($data['total_count'] ?? 0);
$onlineCount    = (int)($data['online_count'] ?? 0);
$offlineCount   = (int)($data['offline_count'] ?? 0);
$onlineRate     = round((float)($data['online_rate'] ?? 0), 1);
$groups         = $data['groups'] ?? [];
$severityCounts = $data['severity_counts'] ?? [0,0,0,0,0,0];
$severityConfig = $data['severity_config'] ?? [];
$latestProblems = $data['latest_problems'] ?? [];
$itemTotal      = (int)($data['item_total'] ?? 0);
$itemUnsupported = (int)($data['item_unsupported'] ?? 0);
$triggerTotal   = (int)($data['trigger_total'] ?? 0);
$triggerEnabled = (int)($data['trigger_enabled'] ?? 0);
$triggerProblem = (int)($data['trigger_problem'] ?? 0);
$hostAgent      = (int)($data['host_agent'] ?? 0);
$hostSNMP       = (int)($data['host_snmp'] ?? 0);
$hostIPMI       = (int)($data['host_ipmi'] ?? 0);
?>
<style>
/* ═══════════════════════════════════════════════════════════════════
   COMMAND CENTER V4 · 企业级数据驾驶舱
   颜色继承自 Zabbix 当前主题（暗色/蓝色自动适配）
   ═══════════════════════════════════════════════════════════════════ */

@import url('https://fonts.googleapis.com/css2?family=Orbitron:wght@400;500;600;700;900&family=Rajdhani:wght@400;500;600;700&display=swap');

:root {
    --cyan:       #00d4ff;
    --blue:       #3b82f6;
    --purple:     #8b5cf6;
    --green:      #22d99a;
    --red:        #f34848;
    --amber:      #f59e0b;
    --font-disp:  'Orbitron', monospace;
    --font-body:  'Rajdhani', 'PingFang SC', 'Microsoft YaHei', sans-serif;
    /* 主题色 — 自动适配 Zabbix 当前主题 */
    --zbx-text:       var(--text-color, #f2f2f2);
    --zbx-panel:      color-mix(in srgb, var(--zbx-text) 8%, transparent);
    --zbx-panel-hov:  color-mix(in srgb, var(--zbx-text) 12%, transparent);
    --zbx-border:     color-mix(in srgb, var(--zbx-text) 14%, transparent);
    --zbx-border-hov: color-mix(in srgb, var(--zbx-text) 22%, transparent);
    --zbx-text-dim:   color-mix(in srgb, var(--zbx-text) 50%, transparent);
    --zbx-text-mute:  color-mix(in srgb, var(--zbx-text) 22%, transparent);
}

* { margin:0; padding:0; box-sizing:border-box; }

.cc4 {
    font-family: var(--font-body);
    background: #454545;
    color: var(--zbx-text);
    min-height: 100vh;
    padding: 8px 16px 6px;
    position: relative;
    overflow: hidden;
    perspective: 1200px;
    margin: 0;
    box-sizing: border-box;
    display: flex;
    flex-direction: column;
}
.cc4 .cc4-mid {
    flex: 1;
    display: flex;
    flex-direction: column;
}
.cc4 .cc4-mid .cc4-grow {
    flex-shrink: 0;
}
.cc4 .cc4-mid .cc4-sec {
    flex-shrink: 0;
}
.cc4 .cc4-mid .cc4-grid {
    flex: 1;
    align-content: stretch;
    align-items: stretch;
}

/* ═══ 背景网格 — 使用主题色半透明 ═══ */
.cc4-bg { position:absolute; inset:0; z-index:0; pointer-events:none; }
.cc4-bg::before {
    content:''; position:absolute; inset:0;
    background-image:
        linear-gradient(color-mix(in srgb, var(--cyan) 3%, transparent) 1px, transparent 1px),
        linear-gradient(90deg, color-mix(in srgb, var(--cyan) 3%, transparent) 1px, transparent 1px);
    background-size: 50px 50px;
}
/* 主题自适应光晕 */
.cc4-glow1 {
    position:absolute; top:-15%; left:-5%; width:50%; height:50%;
    background: radial-gradient(ellipse, color-mix(in srgb, var(--cyan) 5%, transparent) 0%, transparent 65%);
    pointer-events:none; z-index:0;
}
.cc4-glow2 {
    position:absolute; bottom:-10%; right:-5%; width:45%; height:45%;
    background: radial-gradient(ellipse, color-mix(in srgb, var(--purple) 4%, transparent) 0%, transparent 65%);
    pointer-events:none; z-index:0;
}

/* 角标 SVG — 边框色跟随主题 */
.cc4-cnr { position:absolute; z-index:2; pointer-events:none; }
.cc4-cnr svg { display:block; }
.cc4-cnr.tl { top:5px; left:5px; }
.cc4-cnr.tr { top:5px; right:5px; }
.cc4-cnr.bl { bottom:5px; left:5px; }
.cc4-cnr.br { bottom:5px; right:5px; }
.cc4-cnr svg path:first-child { stroke: var(--zbx-border); }
.cc4-cnr svg path:last-child  { stroke: color-mix(in srgb, var(--zbx-text) 8%, transparent); }

/* 扫描线 */
.cc4-scan {
    position:absolute; left:0; right:0; height:1px; z-index:1; pointer-events:none;
    background: linear-gradient(90deg, transparent 0%, color-mix(in srgb, var(--cyan) 25%, transparent) 50%, transparent 100%);
    animation: scan4 4s ease-in-out infinite;
}
@keyframes scan4 {
    0%   { top:0; opacity:0; }
    8%   { opacity:1; }
    92%  { opacity:1; }
    100% { top:100%; opacity:0; }
}

/* 粒子 Canvas */
#cc4-canvas {
    position:absolute; inset:0; width:100%; height:100%; z-index:0; pointer-events:none;
}

/* ── 内容层 ── */
.cc4 > *:not(.cc4-bg):not(.cc4-glow1):not(.cc4-glow2):not(#cc4-canvas):not(.cc4-cnr):not(.cc4-scan) {
    position:relative; z-index:3;
}

/* ═══ 顶栏 ═══ */
.cc4-hdr {
    display:flex; justify-content:space-between; align-items:center;
    padding:2px 6px 6px; margin-bottom:10px;
    border-bottom:1px solid var(--zbx-border);
    position:relative;
}
.cc4-hdr::after {
    content:''; position:absolute; bottom:-1px; left:5%; right:5%; height:1px;
    background: linear-gradient(90deg, transparent 0%, var(--zbx-border) 50%, transparent 100%);
}

.cc4-hl { display:flex; align-items:center; gap:14px; }
.cc4-hlogo {
    width:38px; height:38px;
    border:1.5px solid rgba(0,212,255,0.4); border-radius:8px;
    display:flex; align-items:center; justify-content:center; font-size:18px;
    box-shadow:0 0 18px rgba(0,212,255,0.08);
    background: rgba(0,212,255,0.03);
    position:relative;
}
.cc4-hlogo::after {
    content:''; position:absolute; inset:-3px; border-radius:11px;
    border:1px solid rgba(0,212,255,0.06);
    animation: logoPulse 4s ease-in-out infinite;
}
@keyframes logoPulse {
    0%,100% { opacity:0.3; transform:scale(1); }
    50% { opacity:0.8; transform:scale(1.06); }
}
.cc4-htit h1 {
    font-family:var(--font-disp); font-size:20px; font-weight:700; margin:0;
    letter-spacing:5px;
    background: linear-gradient(135deg, #00d4ff 0%, #3b82f6 40%, #8b5cf6 100%);
    -webkit-background-clip:text; -webkit-text-fill-color:transparent; background-clip:text;
    filter:drop-shadow(0 0 24px rgba(0,212,255,0.08));
}
.cc4-htit .sub {
    font-size:9px; color:var(--zbx-text-mute); letter-spacing:5px; text-transform:uppercase; margin:0;
}
.cc4-hr { display:flex; align-items:center; gap:16px; }
.cc4-hlive {
    display:flex; align-items:center; gap:6px;
    font-size:9px; color:var(--zbx-text-dim); letter-spacing:1px;
}
.cc4-dot {
    width:6px; height:6px; border-radius:50%; background:var(--green);
    box-shadow:0 0 8px rgba(34,217,154,0.4);
    animation: dotPulse 1.5s ease-in-out infinite;
}
@keyframes dotPulse {
    0%,100% { transform:scale(1); opacity:0.7; }
    50% { transform:scale(1.6); opacity:1; }
}
.cc4-clk {
    font-family:var(--font-disp); font-size:22px; font-weight:600;
    color:var(--cyan); letter-spacing:2px;
    text-shadow:0 0 16px rgba(0,212,255,0.12);
}

/* ═══ 状态摘要条 ═══ */
.cc4-bar {
    display:flex; gap:20px; margin-bottom:12px; padding:4px 14px;
    background:rgba(0,212,255,0.02); border:1px solid rgba(0,212,255,0.06); border-radius:6px;
    align-items:center; flex-wrap:wrap;
}
.cc4-bi {
    font-size:10px; color:var(--zbx-text-dim); display:flex; align-items:center; gap:5px;
}
.cc4-bi svg { width:6px; height:6px; }
.cc4-bi strong { font-family:var(--font-disp); font-weight:600; font-size:11px; }
.cc4-bi .v-cyan   { color:var(--cyan); }
.cc4-bi .v-green  { color:var(--green); text-shadow:0 0 6px rgba(34,217,154,0.15); }
.cc4-bi .v-red    { color:var(--red);   text-shadow:0 0 6px rgba(243,72,72,0.15); }
.cc4-bi .v-amber  { color:var(--amber); text-shadow:0 0 6px rgba(245,158,11,0.15); }
.cc4-bi .mla { margin-left:auto; color:var(--zbx-text-mute); font-size:9px; }

/* ═══ 仪表行 — 电容式弧形表 ═══ */
.cc4-grow {
    display:grid; grid-template-columns:repeat(4,1fr); gap:12px; margin-bottom:14px;
}

.cc4-gc {
    background: var(--zbx-panel); border:1px solid var(--zbx-border);
    border-radius:10px; padding:14px 12px 12px; text-align:center;
    position:relative; overflow:hidden;
    backdrop-filter:blur(12px);
    transform: translateZ(0);
    transition: border-color .3s, box-shadow .3s;
}
.cc4-gc:hover {
    border-color:var(--zbx-border-hov);
    box-shadow: 0 4px 30px color-mix(in srgb, var(--cyan) 4%, transparent);
}

/* 旋转霓虹边框动画 */
.cc4-gc .nframe {
    position:absolute; inset:-1px; border-radius:10px;
    z-index:-1; overflow:hidden;
}
.cc4-gc .nframe::before {
    content:''; position:absolute; top:-50%; left:-50%; width:200%; height:200%;
    background: conic-gradient(
        transparent, transparent, transparent,
        rgba(0,212,255,0.15), rgba(59,130,246,0.1),
        transparent, transparent, transparent
    );
    animation: nspin 6s linear infinite;
}
@keyframes nspin {
    0% { transform:rotate(0deg); }
    100% { transform:rotate(360deg); }
}
.cc4-gc.g-online .nframe::before {
    background: conic-gradient(
        transparent, transparent, transparent,
        rgba(34,217,154,0.15), transparent, transparent, transparent
    );
}
.cc4-gc.g-offline .nframe::before {
    background: conic-gradient(
        transparent, transparent, transparent,
        rgba(243,72,72,0.12), transparent, transparent, transparent
    );
}
.cc4-gc.g-rate .nframe::before {
    background: conic-gradient(
        transparent, transparent, transparent,
        rgba(245,158,11,0.15), rgba(0,212,255,0.1),
        transparent, transparent, transparent
    );
}

/* SVG 弧形表盘 (240° 下半圆) */
.cc4-gc .garc { width:96px; height:96px; margin:0 auto 2px; display:block; }
.cc4-gc .garc-track { fill:none; stroke:rgba(255,255,255,0.025); stroke-width:4; }
.cc4-gc .garc-fill {
    fill:none; stroke-width:4; stroke-linecap:round;
    transition: stroke-dashoffset 2s cubic-bezier(0.4,0,0.2,1);
}
.cc4-gc .garc-fill.cyan    { stroke:var(--cyan);   filter:drop-shadow(0 0 5px rgba(0,212,255,0.3)); }
.cc4-gc .garc-fill.green   { stroke:var(--green);  filter:drop-shadow(0 0 5px rgba(34,217,154,0.3)); }
.cc4-gc .garc-fill.red     { stroke:var(--red);    filter:drop-shadow(0 0 5px rgba(243,72,72,0.3)); }
.cc4-gc .garc-fill.amber   { stroke:url(#gradAmber); filter:drop-shadow(0 0 5px rgba(245,158,11,0.3)); }

.cc4-gc .gv {
    font-family:var(--font-disp); font-size:34px; font-weight:900; line-height:1;
    letter-spacing:1px; margin-top:-8px;
}
.cc4-gc .gv.cyan    { color:var(--cyan);   text-shadow:0 0 16px rgba(0,212,255,0.1); }
.cc4-gc .gv.green   { color:var(--green);  text-shadow:0 0 16px rgba(34,217,154,0.1); }
.cc4-gc .gv.red     { color:var(--red);    text-shadow:0 0 16px rgba(243,72,72,0.1); }
.cc4-gc .gv.amber   { color:var(--amber);  text-shadow:0 0 16px rgba(245,158,11,0.1); }
.cc4-gc .gv .gunit { font-size:13px; font-weight:600; font-family:var(--font-body); }

.cc4-gc .gl { font-size:10px; color:var(--zbx-text-dim); letter-spacing:1.5px; text-transform:uppercase; margin-top:2px; }

/* ═══ 中部分割标题 ═══ */
.cc4-sec {
    display:flex; align-items:center; gap:10px; margin-bottom:10px;
}
.cc4-sec h2 {
    font-family:var(--font-disp); font-size:12px; font-weight:600; margin:0;
    color:var(--zbx-text-dim); letter-spacing:3px;
}
.cc4-sec-ln { flex:1; height:1px; background:linear-gradient(90deg,rgba(0,212,255,0.1),transparent); }
.cc4-sec-bg {
    font-size:9px; color:var(--cyan); background:color-mix(in srgb, var(--cyan) 8%, transparent);
    border:1px solid color-mix(in srgb, var(--cyan) 12%, transparent); border-radius:3px;
    padding:2px 8px; letter-spacing:1px;
}

/* ═══ 告警严重级别卡片 ═══ */
.cc4-sev {
    display: grid;
    grid-template-columns: repeat(6, 1fr);
    gap: 8px;
    margin-bottom: 10px;
}
.cc4-sev .sc {
    background: var(--zbx-panel);
    border: 1px solid var(--zbx-border);
    border-radius: 8px;
    padding: 8px 6px 6px;
    text-align: center;
    backdrop-filter: blur(8px);
}
.cc4-sev .sc .sc-num {
    font-family: var(--font-disp);
    font-size: 22px;
    font-weight: 700;
    line-height: 1.2;
}
.cc4-sev .sc .sc-lbl {
    font-size: 9px;
    letter-spacing: 0.5px;
    text-transform: uppercase;
    opacity: 0.6;
}

/* ═══ 最新告警条 ═══ */
.cc4-probs {
    display: flex;
    gap: 8px;
    margin-bottom: 10px;
    flex-wrap: wrap;
    background: var(--zbx-panel);
    border: 1px solid var(--zbx-border);
    border-radius: 8px;
    padding: 8px 12px;
    backdrop-filter: blur(8px);
    align-items: center;
    min-height: 34px;
}
.cc4-probs .pb-hdr {
    font-size: 9px;
    color: var(--zbx-text-dim);
    letter-spacing: 1px;
    text-transform: uppercase;
    white-space: nowrap;
    flex-shrink: 0;
}
.cc4-probs .pb-list {
    display: flex;
    gap: 6px;
    flex-wrap: wrap;
    flex: 1;
}
.cc4-probs .pb-item {
    font-size: 11px;
    display: flex;
    align-items: center;
    gap: 4px;
    padding: 2px 8px;
    border-radius: 4px;
    background: color-mix(in srgb, var(--zbx-text) 6%, transparent);
    max-width: 280px;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
    cursor: default;
}
.cc4-probs .pb-item .pb-sev-dot {
    width: 6px; height: 6px;
    border-radius: 50%;
    flex-shrink: 0;
}
.cc4-probs .pb-item .pb-name {
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}
.cc4-probs .pb-more {
    font-size: 9px;
    color: var(--zbx-text-dim);
    white-space: nowrap;
    flex-shrink: 0;
}

/* ═══ 3D 主机组方框 ═══ */
.cc4-grid {
    display:grid;
    grid-template-columns: repeat(auto-fill, minmax(220px, 1fr));
    gap:10px;
    perspective: 1200px;
    align-content: stretch;
    align-items: stretch;
}
@media (min-width:1600px) {
    .cc4-grid { grid-template-columns: repeat(5, 1fr); }
}
@media (min-width:1200px) and (max-width:1599px) {
    .cc4-grid { grid-template-columns: repeat(4, 1fr); }
}
@media (max-width:800px) {
    .cc4-grid { grid-template-columns: repeat(auto-fill, minmax(150px, 1fr)); gap:6px; }
}

.cc4-box {
    background: var(--zbx-panel);
    border: 1px solid var(--zbx-border);
    border-radius: 10px;
    padding: 14px 12px 12px;
    position: relative;
    backdrop-filter: blur(12px);
    transform-style: preserve-3d;
    transform: rotateX(2deg) rotateY(-1deg) scale(0.97);
    transition: transform .4s cubic-bezier(0.34,1.56,0.64,1), border-color .3s, box-shadow .3s;
    cursor: default;
    overflow: hidden;
    height: 100%;
    display: flex;
    flex-direction: column;
    justify-content: space-between;
}
.cc4-box:hover {
    transform: rotateX(0deg) rotateY(0deg) scale(1);
    border-color: var(--zbx-border-hov);
    box-shadow: 0 8px 40px color-mix(in srgb, var(--cyan) 6%, transparent), 0 0 60px color-mix(in srgb, var(--cyan) 2%, transparent);
}

/* 框顶光条 */
.cc4-box .bxbar {
    position:absolute; top:0; left:0; right:0; height:2px;
    border-radius:10px 10px 0 0;
    transform: translateZ(5px);
}
.cc4-box.ok   .bxbar { background:linear-gradient(90deg,#059669,rgba(34,217,154,0.6)); }
.cc4-box.warn .bxbar { background:linear-gradient(90deg,#d97706,rgba(245,158,11,0.6)); }
.cc4-box.err  .bxbar { background:linear-gradient(90deg,#dc2626,rgba(243,72,72,0.6)); }

/* 框头部 — 组名 + 状态点 */
.cc4-box .bxhd {
    display:flex; align-items:center; justify-content:space-between;
    margin-bottom:10px; transform:translateZ(8px);
}
.cc4-box .bxhd .bxnm {
    font-weight:600; font-size:13px; color:var(--text);
    display:flex; align-items:center; gap:6px;
}
.cc4-box .bxhd .bxnm .bxdot {
    width:5px; height:5px; border-radius:50%; flex-shrink:0;
}
.cc4-box .bxhd .bxnm .bxdot.on  { background:var(--green); box-shadow:0 0 6px rgba(34,217,154,0.3); }
.cc4-box .bxhd .bxnm .bxdot.off { background:var(--zbx-text-mute); }
.cc4-box .bxhd .bxmis { color:var(--zbx-text-mute); font-size:9px; font-style:italic; }

/* 框标签 */
.cc4-box .bxtg {
    font-size:9px; padding:1px 7px; border-radius:3px;
    font-weight:600; letter-spacing:0.3px; white-space:nowrap;
    transform:translateZ(5px);
}
.cc4-box .bxtg.ok   { background:rgba(34,217,154,0.08); color:var(--green); border:1px solid rgba(34,217,154,0.12); }
.cc4-box .bxtg.warn { background:rgba(245,158,11,0.08); color:var(--amber); border:1px solid rgba(245,158,11,0.12); }
.cc4-box .bxtg.err  { background:rgba(243,72,72,0.08); color:var(--red);   border:1px solid rgba(243,72,72,0.12); }

/* 框中 — 三列统计数字 */
.cc4-box .bxstats {
    display:flex; justify-content:space-around;
    margin-bottom:10px; transform:translateZ(10px);
}
.cc4-box .bxstats .bsi { text-align:center; }
.cc4-box .bxstats .bsi .bsv {
    font-family:var(--font-disp); font-size:18px; font-weight:700; line-height:1.2;
}
.cc4-box .bxstats .bsi .bsl {
    font-size:9px; color:var(--text-dim); letter-spacing:0.5px; text-transform:uppercase;
}
.cc4-box .bxstats .bsi .bsv.c  { color:var(--cyan);   text-shadow:0 0 8px rgba(0,212,255,0.08); }
.cc4-box .bxstats .bsi .bsv.g  { color:var(--green);  text-shadow:0 0 8px rgba(34,217,154,0.08); }
.cc4-box .bxstats .bsi .bsv.r  { color:var(--red);    text-shadow:0 0 8px rgba(243,72,72,0.08); }

/* 框底 — 在线率条 */
.cc4-box .bxbarw {
    display:flex; align-items:center; gap:6px; transform:translateZ(6px);
}
.cc4-box .bxbarw .bxbb {
    flex:1; height:3px; background:rgba(255,255,255,0.02); border-radius:2px; overflow:hidden;
}
.cc4-box .bxbarw .bxbb .bxbf {
    height:100%; border-radius:2px;
    transition: width 1s cubic-bezier(0.4,0,0.2,1);
    position:relative;
}
.cc4-box .bxbarw .bxbb .bxbf::after {
    content:''; position:absolute; right:0; top:-2px; width:3px; height:7px;
    border-radius:2px; background:inherit; filter:brightness(1.5);
}
.cc4-box .bxbarw .bxbb .bxbf.high { background:linear-gradient(90deg,#059669,var(--green)); box-shadow:0 0 5px rgba(34,217,154,0.12); }
.cc4-box .bxbarw .bxbb .bxbf.mid  { background:linear-gradient(90deg,#d97706,var(--amber)); box-shadow:0 0 5px rgba(245,158,11,0.12); }
.cc4-box .bxbarw .bxbb .bxbf.low  { background:linear-gradient(90deg,#dc2626,var(--red));   box-shadow:0 0 5px rgba(243,72,72,0.12); }
.cc4-box .bxbarw .bxbt {
    font-family:var(--font-disp); font-weight:700; min-width:36px;
    text-align:right; font-size:11px;
}
.cc4-box .bxbarw .bxbt.high { color:var(--green); }
.cc4-box .bxbarw .bxbt.mid  { color:var(--amber); }
.cc4-box .bxbarw .bxbt.low  { color:var(--red); }

/* 空状态 */
.cc4-empty {
    grid-column:1/-1; text-align:center; color:var(--zbx-text-mute); padding:48px 16px; font-size:13px;
}

/* ── 底栏 ── */
.cc4-ft {
    text-align:center; font-size:9px; color:var(--zbx-text-mute);
    letter-spacing:2px; display:flex; justify-content:center; gap:14px;
    margin-top:auto; padding-top:12px;
}
.cc4-ft span { color:var(--zbx-text-mute); }

/* ═══ 响应式 ═══ */
@media (max-width:1000px) {
    .cc4-grow { grid-template-columns:repeat(2,1fr); }
    .cc4 { padding:8px 12px; }
    .cc4-htit h1 { font-size:16px; }
    .cc4-clk { font-size:18px; }
}
@media (max-width:500px) {
    .cc4-grow { grid-template-columns:1fr; }
    .cc4-hdr { flex-direction:column; gap:6px; }
}
</style>

<div class="cc4">

<!-- 背景层 -->
<div class="cc4-bg"></div>
<div class="cc4-glow1"></div>
<div class="cc4-glow2"></div>
<canvas id="cc4-canvas"></canvas>
<div class="cc4-scan"></div>

<!-- 角标 -->
<svg class="cc4-cnr tl" width="24" height="24"><path d="M0 24V0h24" fill="none" stroke="rgba(0,212,255,0.2)" stroke-width="1.5"/><path d="M0 19V0h19" fill="none" stroke="rgba(0,212,255,0.06)" stroke-width="0.5"/></svg>
<svg class="cc4-cnr tr" width="24" height="24"><path d="M24 24V0H0" fill="none" stroke="rgba(0,212,255,0.2)" stroke-width="1.5"/><path d="M24 19V0H5" fill="none" stroke="rgba(0,212,255,0.06)" stroke-width="0.5"/></svg>
<svg class="cc4-cnr bl" width="24" height="24"><path d="M0 0v24h24" fill="none" stroke="rgba(0,212,255,0.2)" stroke-width="1.5"/><path d="M0 5v19h19" fill="none" stroke="rgba(0,212,255,0.06)" stroke-width="0.5"/></svg>
<svg class="cc4-cnr br" width="24" height="24"><path d="M24 0v24H0" fill="none" stroke="rgba(0,212,255,0.2)" stroke-width="1.5"/><path d="M24 5v19H5" fill="none" stroke="rgba(0,212,255,0.06)" stroke-width="0.5"/></svg>

<!-- SVG 渐变 -->
<svg width="0" height="0"><defs>
    <linearGradient id="gradAmber" x1="0%" y1="0%" x2="100%" y2="0%">
        <stop offset="0%" stop-color="#f59e0b"/><stop offset="100%" stop-color="#00d4ff"/>
    </linearGradient>
</defs></svg>

<div class="cc4-mid">

<!-- ═══ 顶栏 ═══ -->
<div class="cc4-hdr">
    <div class="cc4-hl">
        <div class="cc4-hlogo">&#x1f6e1;</div>
        <div class="cc4-htit">
            <h1>COMMAND CENTER</h1>
            <p class="sub">&#x25c6; 数据中心运维驾驶舱 &#x25c6;</p>
        </div>
    </div>
    <div class="cc4-hr">
        <div class="cc4-hlive"><span class="cc4-dot"></span> ONLINE</div>
        <span class="cc4-clk" id="clock4">--:--:--</span>
    </div>
</div>

<!-- ═══ 状态条 ═══ -->
<div class="cc4-bar">
    <span class="cc4-bi">
        <svg viewBox="0 0 6 6"><circle cx="3" cy="3" r="2.5" fill="var(--cyan)"/></svg>
        设备 <strong class="v-cyan count-up" data-target="<?= $totalCount ?>">0</strong>
    </span>
    <span class="cc4-bi">
        <svg viewBox="0 0 6 6"><circle cx="3" cy="3" r="2.5" fill="var(--green)"/></svg>
        在线 <strong class="v-green count-up" data-target="<?= $onlineCount ?>">0</strong>
    </span>
    <span class="cc4-bi">
        <svg viewBox="0 0 6 6"><circle cx="3" cy="3" r="2.5" fill="var(--red)"/></svg>
        离线 <strong class="v-red count-up" data-target="<?= $offlineCount ?>">0</strong>
    </span>
    <span class="cc4-bi">
        <svg viewBox="0 0 6 6"><circle cx="3" cy="3" r="2.5" fill="var(--amber)"/></svg>
        在线率 <strong class="v-amber count-up" data-target="<?= $onlineRate ?>" data-suffix="%">0</strong>
    </span>
    <span class="cc4-bi">监控项 <strong class="v-cyan"><?= number_format($itemTotal) ?></strong></span>
    <?php if ($itemUnsupported > 0): ?>
    <span class="cc4-bi">异常项 <strong class="v-red"><?= $itemUnsupported ?></strong></span>
    <?php endif; ?>
    <span class="cc4-bi">触发器 <strong class="v-cyan"><?= number_format($triggerEnabled) ?></strong>
        <?php if ($triggerProblem > 0): ?><span style="color:var(--red);font-family:var(--font-disp);font-weight:600;font-size:11px;">(<?= $triggerProblem ?> 告警)</span><?php endif; ?>
    </span>
    <span class="cc4-bi"><span class="cc3-ticker-dot green"></span> Agent <strong class="v-green"><?= $hostAgent ?></strong></span>
    <span class="cc4-bi"><span class="cc3-ticker-dot cyan"></span> SNMP <strong class="v-cyan"><?= $hostSNMP ?></strong></span>
    <?php if ($hostIPMI > 0): ?>
    <span class="cc4-bi"><span class="cc3-ticker-dot amber"></span> IPMI <strong class="v-amber"><?= $hostIPMI ?></strong></span>
    <?php endif; ?>
    <span class="cc4-bi mla">LIVE · REAL-TIME</span>
</div>

<!-- ═══ 弧形仪表 ═══ -->
<?php
$maxG = max($totalCount, $onlineCount, $offlineCount, 100);
// 240° 弧形：周长 ≈ 2*π*42*(240/360) ≈ 176
function arcOff($val, $max) {
    $pct = $max > 0 ? min($val / $max, 1) : 0;
    return round(176 * (1 - $pct), 1);
}
?>
<div class="cc4-grow">
    <div class="cc4-gc g-total">
        <div class="nframe"></div>
        <svg class="garc" viewBox="0 0 100 100">
            <path class="garc-track" d="M8 76 A42 42 0 0 1 92 76"/>
            <path class="garc-fill cyan" d="M8 76 A42 42 0 0 1 92 76"
                stroke-dasharray="176" stroke-dashoffset="<?= arcOff($totalCount, $maxG) ?>"/>
        </svg>
        <div class="gv cyan count-up" data-target="<?= $totalCount ?>">0</div>
        <div class="gl">设备总数</div>
    </div>
    <div class="cc4-gc g-online">
        <div class="nframe"></div>
        <svg class="garc" viewBox="0 0 100 100">
            <path class="garc-track" d="M8 76 A42 42 0 0 1 92 76"/>
            <path class="garc-fill green" d="M8 76 A42 42 0 0 1 92 76"
                stroke-dasharray="176" stroke-dashoffset="<?= arcOff($onlineCount, $maxG) ?>"/>
        </svg>
        <div class="gv green count-up" data-target="<?= $onlineCount ?>">0</div>
        <div class="gl">在线设备</div>
    </div>
    <div class="cc4-gc g-offline">
        <div class="nframe"></div>
        <svg class="garc" viewBox="0 0 100 100">
            <path class="garc-track" d="M8 76 A42 42 0 0 1 92 76"/>
            <path class="garc-fill red" d="M8 76 A42 42 0 0 1 92 76"
                stroke-dasharray="176" stroke-dashoffset="<?= arcOff($offlineCount, $maxG) ?>"/>
        </svg>
        <div class="gv red count-up" data-target="<?= $offlineCount ?>">0</div>
        <div class="gl">离线设备</div>
    </div>
    <div class="cc4-gc g-rate">
        <div class="nframe"></div>
        <svg class="garc" viewBox="0 0 100 100">
            <path class="garc-track" d="M8 76 A42 42 0 0 1 92 76"/>
            <path class="garc-fill amber" d="M8 76 A42 42 0 0 1 92 76"
                stroke-dasharray="176" stroke-dashoffset="<?= round(176 - 176 * $onlineRate / 100, 1) ?>"/>
        </svg>
        <div class="gv amber count-up" data-target="<?= $onlineRate ?>" data-suffix="%">0</div>
        <div class="gl">在线率</div>
    </div>
</div>

<!-- ═══ 告警严重级别 ═══ -->
<?php
$sevColors = ['#888888','#00aa00','#ffff00','#ffaa00','#ff6600','#d40000'];
$sevLabels = ['未分类','信息','警告','一般','严重','灾难'];
?>
<div class="cc4-sev">
    <?php for ($i = 5; $i >= 0; $i--):
        $cnt = $severityCounts[$i] ?? 0;
    ?>
    <div class="sc">
        <div class="sc-num" style="color:<?= $sevColors[$i] ?>"><?= $cnt ?></div>
        <div class="sc-lbl"><?= $sevLabels[$i] ?></div>
    </div>
    <?php endfor; ?>
</div>

<!-- ═══ 最新告警 + 分析 ═══ -->
<?php if (!empty($latestProblems)): ?>
<div class="cc4-probs">
    <span class="pb-hdr">&#x26a0; 最新告警</span>
    <div class="pb-list">
        <?php foreach ($latestProblems as $p):
            $ps = (int)($p['severity'] ?? 0);
            $pc = $sevColors[$ps] ?? '#888';
            $host = htmlspecialchars($p['host_name'] ?? '', ENT_QUOTES, 'UTF-8');
            $name = htmlspecialchars(mb_substr($p['name'] ?? '', 0, 40), ENT_QUOTES, 'UTF-8');
            $label = $host ? "[{$host}] {$name}" : $name;
        ?>
        <span class="pb-item" title="<?= htmlspecialchars($p['name'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
            <span class="pb-sev-dot" style="background:<?= $pc ?>;box-shadow:0 0 4px <?= $pc ?>"></span>
            <span class="pb-name"><?= $label ?></span>
        </span>
        <?php endforeach; ?>
    </div>
    <span class="pb-more">共 <?= array_sum($severityCounts) ?> 条告警</span>
</div>
<?php elseif ($triggerProblem > 0): ?>
<div class="cc4-probs">
    <span class="pb-hdr">&#x2714; 当前无活跃告警</span>
    <span class="pb-more">SYSTEM HEALTHY</span>
</div>
<?php endif; ?>

<!-- ═══ 主机组 3D 方框 ═══ -->
<div class="cc4-sec">
    <h2>HOST GROUP STATUS</h2>
    <div class="cc4-sec-ln"></div>
    <span class="cc4-sec-bg">&#x25c9; <?= count($groups) ?> GROUPS · 3D VIEW</span>
</div>

<div class="cc4-grid">
    <?php if (empty($groups)): ?>
    <div class="cc4-empty">&#x25b3; 暂无数据</div>
    <?php else: ?>
        <?php foreach ($groups as $g):
            $rc = $g['rate']>=80?'high':($g['rate']>=50?'mid':'low');
            $tc = $g['rate']>=80?'ok':($g['rate']>=50?'warn':'err');

            // 标签文字
            if ($g['groupid'] === null) {
                $tag = '未创建';
                $tcl = 'err';
            } elseif ($g['rate'] >= 90) {
                $tag = '&#x25cf; 正常';
                $tcl = 'ok';
            } elseif ($g['rate'] >= 50) {
                $tag = '&#x25b3; 告警';
                $tcl = 'warn';
            } else {
                $tag = '&#x25b2; 危险';
                $tcl = 'err';
            }
            $ms = $g['groupid']===null?'<span class="bxmis">（未创建）</span>':'';
        ?>
        <div class="cc4-box <?= $tcl ?>">
            <div class="bxbar"></div>

            <div class="bxhd">
                <span class="bxnm">
                    <span class="bxdot <?= $g['total']>0?'on':'off' ?>"></span>
                    <?= htmlspecialchars($g['group_name'],ENT_QUOTES,'UTF-8') ?>
                </span>
                <span class="bxtg <?= $tcl ?>"><?= $tag ?></span>
            </div>
            <?= $ms ? '<div style="font-size:10px;color:var(--zbx-text-mute);margin:-6px 0 8px;transform:translateZ(4px);padding-left:2px;font-style:italic;">'.$ms.'</div>' : '' ?>

            <div class="bxstats">
                <div class="bsi">
                    <div class="bsv c"><?= $g['total'] ?></div>
                    <div class="bsl">设备</div>
                </div>
                <div class="bsi">
                    <div class="bsv g"><?= $g['online'] ?></div>
                    <div class="bsl">在线</div>
                </div>
                <div class="bsi">
                    <div class="bsv r"><?= $g['offline'] ?></div>
                    <div class="bsl">离线</div>
                </div>
            </div>

            <div class="bxbarw">
                <div class="bxbb"><div class="bxbf <?= $rc ?>" style="width:<?= $g['rate'] ?>%"></div></div>
                <span class="bxbt <?= $rc ?>"><?= $g['rate'] ?>%</span>
            </div>
        </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>

</div><!-- /cc4-mid -->

<div class="cc4-ft">
    <span>POWERED BY ZABBIX API</span>
    <span>|</span>
    <span id="cc4-dt"></span>
    <span>|</span>
    <span>COMMAND CENTER V4</span>
</div>

</div>

<script>
(function(){
    'use strict';

    // ── 时钟 ──
    var ck = document.getElementById('clock4');
    var dt = document.getElementById('cc4-dt');
    function pad(n){return String(n).padStart(2,'0')}
    function tick(){
        var n=new Date();
        if(ck) ck.textContent=pad(n.getHours())+':'+pad(n.getMinutes())+':'+pad(n.getSeconds());
        if(dt) dt.textContent=n.getFullYear()+'-'+pad(n.getMonth()+1)+'-'+pad(n.getDate());
    }
    tick(); setInterval(tick,1000);

    // ── 数字跳动动画 ──
    document.querySelectorAll('.count-up').forEach(function(el){
        var target = parseFloat(el.getAttribute('data-target'));
        var suffix = el.getAttribute('data-suffix') || '';
        var duration = 1800;
        var start = performance.now();
        function step(now){
            var p = Math.min((now - start) / duration, 1);
            // ease-out quart
            var e = 1 - Math.pow(1 - p, 3);
            var v = Math.round(target * e);
            el.textContent = v + suffix;
            if(p < 1) requestAnimationFrame(step);
            else el.textContent = target + suffix;
        }
        requestAnimationFrame(step);
    });

    // ── 粒子动画 ──
    var cv = document.getElementById('cc4-canvas');
    if(!cv) return;
    var ctx = cv.getContext('2d');
    var W, H, pts = [], MAX = 60;
    var cols = ['0,212,255','59,130,246','139,92,246','34,217,154'];
    function rs(){var p=cv.parentElement; W=cv.width=p.offsetWidth; H=cv.height=p.offsetHeight;}
    function Pt(){
        this.x=Math.random()*W; this.y=Math.random()*H;
        this.vx=(Math.random()-0.5)*0.2; this.vy=(Math.random()-0.5)*0.2;
        this.r=Math.random()*1+0.3; this.c=cols[Math.floor(Math.random()*cols.length)];
        this.a=Math.random()*0.25+0.1;
    }
    Pt.prototype.up=function(){
        this.x+=this.vx;this.y+=this.vy;
        if(this.x<0)this.x=W;if(this.x>W)this.x=0;
        if(this.y<0)this.y=H;if(this.y>H)this.y=0;
    };
    Pt.prototype.dr=function(){
        ctx.beginPath();ctx.arc(this.x,this.y,this.r,0,Math.PI*2);
        ctx.fillStyle='rgba('+this.c+','+this.a+')';ctx.fill();
    };
    function init(){pts=[];for(var i=0;i<MAX;i++)pts.push(new Pt());}
    function ln(){
        for(var i=0;i<pts.length;i++)for(var j=i+1;j<pts.length;j++){
            var dx=pts[i].x-pts[j].x,dy=pts[i].y-pts[j].y,d=Math.sqrt(dx*dx+dy*dy);
            if(d<200){
                var al=(1-d/200)*0.06;
                ctx.beginPath();ctx.moveTo(pts[i].x,pts[i].y);ctx.lineTo(pts[j].x,pts[j].y);
                ctx.strokeStyle='rgba(0,212,255,'+al+')';ctx.lineWidth=0.3;ctx.stroke();
            }
        }
    }
    function anim(){
        ctx.clearRect(0,0,W,H);
        pts.forEach(function(p){p.up();p.dr();});
        ln(); requestAnimationFrame(anim);
    }
    rs(); init(); anim();
    window.addEventListener('resize',function(){rs();init();});
})();
</script>
