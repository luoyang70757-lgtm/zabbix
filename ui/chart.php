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
 * 自定义监控项图表生成页面（Custom Item Graph - chart.php）
 *
 * 页面用途：根据用户指定的监控项 ID 列表，动态生成折线图/堆叠图图片。
 *           支持从"最新数据"、"历史数据"等页面选中任意监控项后生成即时图表。
 *           返回类型为图片（PAGE_TYPE_IMAGE），输出 PNG 图像流。
 * URL 路径：/chart.php
 * 请求参数：
 *   - type:        图表类型（0=普通折线图, 1=堆叠图）
 *   - itemids[]:   监控项 ID 数组（必填）
 *   - from/to:     时间范围（Unix 时间戳）
 *   - width/height:图表尺寸
 *   - legend:      是否显示图例（0/1）
 *   - batch:       批量模式，多个监控项时隐藏触发器线
 *   - widget_view: 仪表盘小组件模式，隐藏标题和垂直内边距
 * 请求流程：
 *   1. 验证字段权限 -> 2. 时间范围校验 -> 3. 获取监控项数据及权限 ->
 *   4. 按监控项名称排序 -> 5. 构建 CLineGraphDraw 折线图对象 -> 6. 输出图像
 */


require_once dirname(__FILE__).'/include/config.inc.php';

// 页面注册为图片类型，浏览器将收到图像响应而非 HTML
$page['file'] = 'chart.php';
$page['type'] = PAGE_TYPE_IMAGE;

require_once dirname(__FILE__).'/include/page_header.php';

// 字段定义：参数类型、是否必填、校验规则
// VAR	TYPE	OPTIONAL	FLAGS	VALIDATION	EXCEPTION
$fields = [
	'type' =>			[T_ZBX_INT,			O_OPT, null,	IN([GRAPH_TYPE_NORMAL, GRAPH_TYPE_STACKED]), null],
	'itemids' =>		[T_ZBX_INT,			O_MAND, P_SYS|P_ONLY_ARRAY,	DB_ID,	null],
	'from' =>			[T_ZBX_RANGE_TIME,	O_OPT, P_SYS,	null,		null],
	'to' =>				[T_ZBX_RANGE_TIME,	O_OPT, P_SYS,	null,		null],
	'profileIdx' =>		[T_ZBX_STR,			O_OPT, null,	null,		null],
	'profileIdx2' =>	[T_ZBX_STR,			O_OPT, null,	null,		null],
	'width' =>			[T_ZBX_INT,			O_OPT, null,	BETWEEN(CLineGraphDraw::GRAPH_WIDTH_MIN, 65535),	null],
	'height' =>			[T_ZBX_INT,			O_OPT, null,	BETWEEN(CLineGraphDraw::GRAPH_HEIGHT_MIN, 65535),	null],
	'outer' =>			[T_ZBX_INT,			O_OPT, null,	IN('0,1'),	null],
	'batch' =>			[T_ZBX_INT,			O_OPT, null,	IN('0,1'),	null],
	'onlyHeight' =>		[T_ZBX_INT,			O_OPT, null,	IN('0,1'),	null],
	'legend' =>			[T_ZBX_INT,			O_OPT, null,	IN('0,1'),	null],
	'widget_view' =>	[T_ZBX_INT,			O_OPT, null,	IN('0,1'),	null],
	'resolve_macros' =>	[T_ZBX_INT,			O_OPT, null,	IN('0,1'),	null]
];
// 如果字段校验失败，关闭会话并退出
if (!check_fields($fields)) {
	session_write_close();
	exit();
}
// 校验时间范围的有效性
validateTimeSelectorPeriod(getRequest('from'), getRequest('to'));

$itemIds = getRequest('itemids');
$resolve_macros = (bool) getRequest('resolve_macros', 0);

/*
 * 权限检查
 * 通过 API 获取监控项，验证当前用户对所有指定监控项的读取权限
 */
$items = API::Item()->get([
	'output' => ['itemid', 'type', 'master_itemid', $resolve_macros ? 'name_resolved' : 'name', 'delay', 'units',
		'hostid', 'history', 'trends', 'value_type', 'key_'
	],
	'selectPreprocessing' => ['type', 'params'],
	'selectHosts' => ['name', 'host'],
	'itemids' => $itemIds,
	'webitems' => true,
	'preservekeys' => true
]);
// 逐个检查每个请求的监控项 ID 是否确实存在且有权限
foreach ($itemIds as $itemId) {
	if (!isset($items[$itemId])) {
		access_deny();
	}
}

// 如果启用了宏解析，将已解析的名称字段重命名为标准 name 字段
if ($resolve_macros) {
	$items = CArrayHelper::renameObjectsKeys($items, ['name_resolved' => 'name']);
}

// 从监控项中提取主机名信息，同时收集所有不重复的主机名
$hostNames = [];
foreach ($items as &$item) {
	$item['hostname'] = $item['hosts'][0]['name'];
	$item['host'] = $item['hosts'][0]['host'];
	unset($item['hosts']);
	if (!in_array($item['hostname'], $hostNames)) {
		$hostNames[] = $item['hostname'];
	}
}
unset($item);
// 按名称、主机名、ID 排序监控项，确保图表中线条顺序一致
CArrayHelper::sort($items, ['name', 'hostname', 'itemid']);

/*
 * 图表生成与显示
 */
// 获取时间选择器的实际时间范围
$timeline = getTimeSelectorPeriod([
	'profileIdx' => getRequest('profileIdx'),
	'profileIdx2' => getRequest('profileIdx2'),
	'from' => getRequest('from'),
	'to' => getRequest('to')
]);

// 创建折线图绘制对象
$graph = new CLineGraphDraw(getRequest('type'));
$graph->setPeriod($timeline['to_ts'] - $timeline['from_ts']);
$graph->setSTime($timeline['from_ts']);
$graph->showLegend(getRequest('legend', 1));

// 批量模式：多个监控项同时显示时的特殊处理
if (getRequest('batch')) {
	// 根据主机数量设置图表标题
	if (count($hostNames) == 1) {
		$graph->setHeader($hostNames[0].NAME_DELIMITER._('Item values'));
	}
	else {
		$graph->setHeader(_('Item values'));
	}

	// 批量模式下隐藏触发器标记线，避免视觉混乱
	$graph->showTriggers(false);
}

// 设置图表尺寸参数
if (hasRequest('width')) {
	$graph->setWidth(getRequest('width'));
}
if (hasRequest('height')) {
	$graph->setHeight(getRequest('height'));
}
if (hasRequest('outer')) {
	$graph->setOuter(getRequest('outer'));
}

// 仪表盘小组件视图模式：去除标题和垂直内边距
if (getRequest('widget_view') === '1') {
	$graph->draw_header = false;
	$graph->with_vertical_padding = false;
}

// 将所有非二进制类型的监控项添加到图表中
foreach ($items as $item) {
	if ($item['value_type'] != ITEM_VALUE_TYPE_BINARY) {
		$graph->addItem($item + [
			'color' => rgb2hex(get_next_color(1)),
			'yaxisside' => GRAPH_YAXIS_SIDE_DEFAULT,
			'calc_fnc' => (getRequest('batch')) ? CALC_FNC_AVG : CALC_FNC_ALL
		]);
	}
}

// 根据内容自动调整图表最小尺寸，防止内容被裁剪
$min_dimensions = $graph->getMinDimensions();
if ($min_dimensions['width'] > $graph->getWidth()) {
	$graph->setWidth($min_dimensions['width']);
}
if ($min_dimensions['height'] > $graph->getHeight()) {
	$graph->setHeight($min_dimensions['height']);
}

// onlyHeight 模式：仅计算并返回图表高度（用于仪表盘小组件自适应布局）
if (getRequest('onlyHeight', '0') === '1') {
	$graph->drawDimensions();
	header('X-ZBX-SBOX-HEIGHT: '.($graph->getHeight() + 1));
}
else {
	// 正常模式：输出完整图表图像
	$graph->draw();
}

require_once dirname(__FILE__).'/include/page_footer.php';
