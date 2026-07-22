<?php
/**
 * ItemID inline SVG timeline graph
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

<svg class="iid-svg" viewBox="0 0 <?php echo $chartW; ?> <?php echo $svgH; ?>" preserveAspectRatio="xMidYMid meet" id="iid-timeline-svg">
    <defs>
        <pattern id="iid-grid" width="40" height="10" patternUnits="userSpaceOnUse">
            <path d="M 40 0 L 0 0 0 10" fill="none" stroke="#f1f5f9" stroke-width="1"/>
        </pattern>
    </defs>
    <rect width="100%" height="100%" fill="#fff" />
    <rect x="<?php echo $padLeft; ?>" y="<?php echo $padTop; ?>" width="<?php echo $chartW - $padLeft - $padRight; ?>" height="<?php echo $svgH - $padTop - $padBottom; ?>" fill="url(#iid-grid)" />

    <!-- time axis -->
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

    <!-- event bars -->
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
