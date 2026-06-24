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
 * 图像存储服务页面（Image Store - imgstore.php）
 *
 * 页面用途：提供多种图像相关服务：
 *           1) css 模式 - 为系统地图图标生成 CSS 样式（每个图标的宽高）
 *           2) iconid 模式 - 根据图标 ID 输出图标图像，支持缩放和灰化（不可用状态）
 *           3) imageid 模式 - 从会话临时存储中读取 base64 编码的图像数据并输出
 *              （用于地图编辑器中的临时图像显示）
 *           返回类型默认为图片（PAGE_TYPE_IMAGE）。
 * URL 路径：/imgstore.php?css=1 或 /imgstore.php?iconid=<id> 或 /imgstore.php?imageid=<id>
 * 请求参数：
 *   - css:         生成图标 CSS（可选）
 *   - iconid:      图标 ID（可选）
 *   - imageid:     会话图像 ID（可选，用于临时图像）
 *   - width/height: 缩放尺寸（可选）
 *   - unavailable:  灰化处理（可选，0/1）
 * 请求流程：
 *   1. 根据参数判断模式 -> 2. 获取/生成图像 -> 3. 输出图像或 CSS
 */

require_once dirname(__FILE__).'/include/config.inc.php';
require_once dirname(__FILE__).'/include/maps.inc.php';

$page['file'] = 'imgstore.php';
$page['type'] = detect_page_type(PAGE_TYPE_IMAGE);

require_once dirname(__FILE__).'/include/page_header.php';

//	VAR		TYPE	OPTIONAL 	FLAGS	VALIDATION	EXCEPTION
$fields = [
	'css' =>			[T_ZBX_INT, O_OPT, P_SYS, null,				null],
	'imageid' =>		[T_ZBX_STR, O_OPT, P_SYS, null,				null],
	'iconid' =>			[T_ZBX_INT, O_OPT, P_SYS, DB_ID,				null],
	'width' =>			[T_ZBX_INT, O_OPT, P_SYS, BETWEEN(1, 200),	null],
	'height' =>			[T_ZBX_INT, O_OPT, P_SYS, BETWEEN(1, 200),	null],
	'unavailable' =>	[T_ZBX_INT, O_OPT, null, IN([0, 1]),		null]
];
check_fields($fields);

$resize = false;
if (isset($_REQUEST['width']) || isset($_REQUEST['height'])) {
	$resize = true;
	$width = getRequest('width', 0);
	$height = getRequest('height', 0);
}

if (isset($_REQUEST['css'])) {
	$css = '';

	$images = API::Image()->get([
		'output' => ['imageid'],
		'filter' => ['imagetype' => IMAGE_TYPE_ICON],
		'select_image' => true
	]);
	foreach ($images as $image) {
		$image['image'] = base64_decode($image['image']);
		$ico = imagecreatefromstring($image['image']);
		$w = imagesx($ico);
		$h = imagesy($ico);

		$css .= 'div.sysmap_iconid_'.$image['imageid'].'{'.
					' height: '.$h.'px;'.
					' width: '.$w.'px;}'."\n";
	}
	echo $css;
}
elseif (isset($_REQUEST['iconid'])) {
	$iconid = getRequest('iconid', 0);
	$unavailable = getRequest('unavailable', 0);

	if ($iconid > 0) {
		$image = get_image_by_imageid($iconid);

		$source = $image['image'] ? imageFromString($image['image']) : get_default_image();

		list(,, $img_type) = getimagesizefromstring($image['image']);

		$img_types = [
			IMAGETYPE_GIF => IMAGE_FORMAT_GIF,
			IMAGETYPE_JPEG => IMAGE_FORMAT_JPEG,
			IMAGETYPE_PNG => IMAGE_FORMAT_PNG
		];
	}
	else {
		$source = get_default_image();
	}

	if ($resize) {
		$source = imageThumb($source, $width, $height);
	}

	if ($unavailable == 1) {
		imagefilter($source, IMG_FILTER_GRAYSCALE);
		imagefilter($source, IMG_FILTER_BRIGHTNESS, 75);
	}

	if ($iconid > 0 && !$resize && $unavailable != 1 && array_key_exists($img_type, $img_types)) {
		set_image_header($img_types[$img_type]);

		echo $image['image'];
	}
	else {
		imageOut($source);
	}
}
elseif (isset($_REQUEST['imageid'])) {
	$imageid = getRequest('imageid', 0);

	if (CSessionHelper::has('image_id')) {
		$image_data = CSessionHelper::get('image_id');
		if (array_key_exists($imageid, $image_data)) {
			echo $image_data[$imageid];
			unset($image_data[$imageid]);
			CSessionHelper::set('image_id', $image_data);
		}
	}
}

require_once dirname(__FILE__).'/include/page_footer.php';
