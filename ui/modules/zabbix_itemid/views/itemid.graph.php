<?php
/**
 * 时间轴 SVG 图表
 *
 * 使用内联 SVG 渲染故障事件的时间轴条形图。
 * 每条横轴代表一个故障事件，横条宽度表示故障持续时间，
 * 颜色代表严重级别。支持悬停显示详细信息。
 *
 * 严重级别颜色映射：
 *   0 未分类  → #888888（灰）
 *   1 信息    → #00aa00（绿）
 *   2 警告    → #d4d400（黄）
 *   3 一般严重 → #ffaa00（橙）
 *   4 严重    → #ff6600（红橙）
 *   5 灾难    → #d40000（红）
 *
 * @package Modules\ZabbixItemId\Views
 */

$data = $data ?? [];
$events = $data['events'] ?? [];
$fromStr = $data['from'] ?? date('Y-m-d H:i:s', strtotime('-7 days'));
$tillStr = $data['till'] ?? date('Y-m-d H:i:s');

$fromTs = strtotime($fromStr);
$tillTs = strtotime($tillStr);
if ($tillTs <= $fromTs) {
    $tillTs = $fromTs + 3600;
}

$chartW = 900;
$rowH = 32;
$padTop = 40;
$padLeft = 160;
$padRight = 40;
$padBottom = 60;
$svgH = $padTop + max(count($events), 1) * $rowH + $padBottom;

$severityColors = [
    0 => '#888888', 1 => '#00aa00', 2 => '#d4d400',
    3 => '#ffaa00', 4 => '#ff6600', 5 => '#d40000',
];

$timeSpan = $tillTs - $fromTs;

function iidXForTime($ts, $fromTs, $tillTs, $chartW, $padLeft, $padRight) {
    $span = $tillTs - $fromTs;
    if ($span <= 0) return $padLeft;
    $ratio = ($ts - $fromTs) / $span;
    return $padLeft + $ratio * ($chartW - $padLeft - $padRight);
}
?>

<!-- ============================================================
     时间轴 SVG 图表
     横轴为时间线，纵轴为事件条目；
     每个彩色横条代表一次故障事件，宽度表示持续时间。
     ============================================================ -->
<svg class="iid-svg" viewBox="0 0 <?php echo $chartW; ?> <?php echo $svgH; ?>" preserveAspectRatio="xMidYMid meet" id="iid-timeline-svg">
    <defs>
        <!-- 背景网格图案：辅助阅读时间轴 -->
        <pattern id="iid-grid" width="40" height="10" patternUnits="userSpaceOnUse">
            <path d="M 40 0 L 0 0 0 10" fill="none" stroke="#f1f5f9" stroke-width="1"/>
        </pattern>
    </defs>
    <!-- 背景 -->
    <rect width="100%" height="100%" fill="#fff" />
    <!-- 网格区域 -->
    <rect x="<?php echo $padLeft; ?>" y="<?php echo $padTop; ?>" width="<?php echo $chartW - $padLeft - $padRight; ?>" height="<?php echo $svgH - $padTop - $padBottom; ?>" fill="url(#iid-grid)" />

    <!-- 时间轴刻度线 -->
    <line x1="<?php echo $padLeft; ?>" y1="<?php echo $svgH - $padBottom; ?>" x2="<?php echo $chartW - $padRight; ?>" y2="<?php echo $svgH - $padBottom; ?>" stroke="#94a3b8" stroke-width="1" />
    <?php
    $ticks = 6;
    for ($i = 0; $i <= $ticks; $i++) {
        $tickTs = (int)($fromTs + ($timeSpan * $i / $ticks));
        $x = iidXForTime($tickTs, $fromTs, $tillTs, $chartW, $padLeft, $padRight);
        $label = date('m-d H:i', $tickTs);
        echo '<line x1="' . $x . '" y1="' . ($svgH - $padBottom) . '" x2="' . $x . '" y2="' . ($svgH - $padBottom + 5) . '" stroke="#94a3b8" />';
        echo '<text x="' . $x . '" y="' . ($svgH - $padBottom + 20) . '" font-size="10" fill="#64748b" text-anchor="middle">' . htmlspecialchars($label) . '</text>';
    }
    ?>

    <!-- 事件条形图 — 每个事件一条，颜色代表严重级别 -->
    <?php foreach ($events as $idx => $e):
        $y = $padTop + $idx * $rowH + 6;
        $x1 = iidXForTime($e['start_clock'], $fromTs, $tillTs, $chartW, $padLeft, $padRight);
        $endTs = $e['is_resolved'] ? $e['end_clock'] : $tillTs;
        $x2 = iidXForTime(min($endTs, $tillTs), $fromTs, $tillTs, $chartW, $padLeft, $padRight);
        $barW = max($x2 - $x1, 2);
        $color = $severityColors[$e['severity']] ?? '#888';
        $title = $e['start_time'] . ' - ' . ($e['end_time'] ?: 'now') . ' (' . $e['duration_human'] . ')';
        $label = mb_substr($e['name'], 0, 22);
    ?>
        <text x="<?php echo $padLeft - 8; ?>" y="<?php echo $y + 12; ?>" font-size="11" fill="#334155" text-anchor="end"><?php echo htmlspecialchars($label); ?></text>
        <rect class="iid-bar" data-eventid="<?php echo htmlspecialchars($e['eventid']); ?>"
              x="<?php echo $x1; ?>" y="<?php echo $y; ?>" width="<?php echo $barW; ?>" height="16" rx="3"
              fill="<?php echo $color; ?>" stroke="#fff" stroke-width="1"
              title="<?php echo htmlspecialchars($title); ?>">
        </rect>
    <?php endforeach; ?>
</svg>
