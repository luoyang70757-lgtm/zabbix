<?php
/*
** Copyright (C) 2001-2026 Zabbix SIA
**
** This program is free software: you can redistribute it and/or modify it under the terms of
** the GNU Affero General Public License as published by the Free Software Foundation, version 3.
**
** This program is distributed in the hope that it will be useful, but WITHOUT ANY WARRANTY;
** without even the implied warranty of MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
** See the GNU Affero General Public License for more details.
**
** You should have received a copy of the GNU Affero General Public License along with this program.
** If not, see <https://www.gnu.org/licenses/>.
**/

/**
 * 已保存配置的饼图生成页面（Saved Pie Graph Image - chart6.php）
 *
 * 页面用途：根据数据库中已保存的图表配置（graphid），渲染饼图或扇形爆炸图图像。
 *           与 chart2.php 类似，但 chart6 专门用于饼图类型（graphtype=2 或 3）。
 *           图表的所有属性（颜色、3D 效果等）均来自数据库配置。
 *           返回类型为图片（PAGE_TYPE_IMAGE）。
 * URL 路径：/chart6.php?graphid=<id>
 * 请求参数：
 *   - graphid:      图表配置 ID（必填）
 *   - from/to:      时间范围
 *   - width/height: 覆盖数据库尺寸
 *   - graph3d:      是否启用 3D 效果
 *   - legend:       是否显示图例
 * 请求流程：
 *   1. 获取图表配置 -> 2. 权限检查 -> 3. 获取监控项值类型 ->
 *   4. 按 sortorder 排序 -> 5. 构建 CPieGraphDraw 饼图对象 -> 6. 输出图像
 */


require_once dirname(__FILE__).'/include/config.inc.php';
require_once dirname(__FILE__).'/include/graphs.inc.php';

$page['file'] = 'chart6.php';
$page['type'] = PAGE_TYPE_IMAGE;

require_once dirname(__FILE__).'/include/page_header.php';

// 字段定义
// VAR	TYPE	OPTIONAL	FLAGS	VALIDATION	EXCEPTION
$fields = [
	'graphid' =>		[T_ZBX_INT,			O_MAND, P_SYS,		DB_ID,		null],
	'from' =>			[T_ZBX_RANGE_TIME,	O_OPT, P_SYS,		null,		null],
	'to' =>				[T_ZBX_RANGE_TIME,	O_OPT, P_SYS,		null,		null],
	'profileIdx' =>		[T_ZBX_STR,			O_OPT, null,		null,		null],
	'profileIdx2' =>	[T_ZBX_STR,			O_OPT, null,		null,		null],
	'width' =>			[T_ZBX_INT,			O_OPT, P_NZERO,	BETWEEN(20, 65535),	null],
	'height' =>			[T_ZBX_INT,			O_OPT, P_NZERO,	'{} > 0',	null],
	'graph3d' =>		[T_ZBX_INT,			O_OPT, P_NZERO,	IN('0,1'),	null],
	'legend' =>			[T_ZBX_INT,			O_OPT, null,	IN('0,1'),	null],
	'widget_view' =>	[T_ZBX_INT,			O_OPT, null,	IN('0,1'),	null],
	'resolve_macros' =>	[T_ZBX_INT,			O_OPT, null,	IN('0,1'),	null]
];
if (!check_fields($fields)) {
	session_write_close();
	exit();
}
validateTimeSelectorPeriod(getRequest('from'), getRequest('to'));

/*
 * 权限检查
 */
$dbGraph = API::Graph()->get([
	'output' => API_OUTPUT_EXTEND,
	'selectGraphItems' => ['itemid', 'sortorder', 'color', 'calc_fnc', 'type'],
	'selectHosts' => ['name'],
	'graphids' => $_REQUEST['graphid']
]);

if (!$dbGraph) {
	access_deny();
}
else {
	$dbGraph = reset($dbGraph);
}

/*
 * 图表显示
 */
$timeline = getTimeSelectorPeriod([
	'profileIdx' => getRequest('profileIdx'),
	'profileIdx2' => getRequest('profileIdx2'),
	'from' => getRequest('from'),
	'to' => getRequest('to')
]);

// 创建饼图绘制对象
$graph = new CPieGraphDraw($dbGraph['graphtype']);
$graph->setPeriod($timeline['to_ts'] - $timeline['from_ts']);
$graph->setSTime($timeline['from_ts']);

// 图表尺寸优先使用请求参数
$width = getRequest('width', 0);
if ($width <= 0) {
	$width = $dbGraph['width'];
}

$height = getRequest('height', 0);
if ($height <= 0) {
	$height = $dbGraph['height'];
}

if (getRequest('widget_view') === '1') {
	$graph->draw_header = false;
	$graph->with_vertical_padding = false;
}

$graph->setWidth($width);
$graph->setHeight($height);

// 按 sortorder 排序图形项
CArrayHelper::sort($dbGraph['gitems'], [
	['field' => 'sortorder', 'order' => ZBX_SORT_UP]
]);

// 获取监控项的值类型（用于过滤二进制类型）
$db_items = API::Item()->get([
	'output' => ['value_type'],
	'itemids' => array_column($dbGraph['gitems'], 'itemid'),
	'webitems' => true,
	'preservekeys' => true
]);

$resolve_macros = (bool) getRequest('resolve_macros', 0);

// 将非二进制类型的图形项添加到饼图中
foreach ($dbGraph['gitems'] as $gItem) {
	if ($db_items[$gItem['itemid']]['value_type'] != ITEM_VALUE_TYPE_BINARY) {
		$graph->addItem($gItem['itemid'], $resolve_macros, $gItem['calc_fnc'], $gItem['color'], $gItem['type']);
	}
}

// 确定图表标题
$hostName = '';

foreach ($dbGraph['hosts'] as $gItemHost) {
	if ($hostName === '') {
		$hostName = $gItemHost['name'];
	}
	elseif ($hostName !== $gItemHost['name']) {
		$hostName = '';
		break;
	}
}

$graph->setHeader(($hostName === '') ? $dbGraph['name'] : $hostName.NAME_DELIMITER.$dbGraph['name']);

// 应用 3D 效果
if ($dbGraph['show_3d']) {
	$graph->switchPie3D();
}
$graph->showLegend(getRequest('legend', $dbGraph['show_legend']));
$graph->draw();

require_once dirname(__FILE__).'/include/page_footer.php';
