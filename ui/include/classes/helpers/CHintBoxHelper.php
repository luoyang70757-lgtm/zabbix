<?php declare(strict_types = 0);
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
 * CHintBoxHelper - Zabbix 事件提示框辅助类
 *
 * 准备触发器事件列表数据，用于前端 Ajax 弹窗展示事件时间线。
 * 支持标签显示配置、标签过滤和时间线显示开关。
 */
class CHintBoxHelper {

	/**
	 * 准备触发器事件列表的提示数据。
	 * 返回的数据结构包含 type='eventlist' 及事件查询参数，
	 * 用于前端通过 Ajax 动态加载事件列表。
	 *
	 * @param string $triggerid          触发器 ID
	 * @param string $eventid_till       事件 ID 截止点（分页用）
	 * @param bool   $show_timeline      是否显示时间线
	 * @param int    $show_tags          标签显示级别（SHOW_TAGS_NONE/1/2/3）
	 * @param array  $filter_tags        标签过滤数组
	 * @param int    $tag_name_format    标签名称格式
	 * @param string $tag_priority       优先标签名列表（逗号分隔）
	 *
	 * @return array
	 */
	public static function getEventList(string $triggerid, string $eventid_till, bool $show_timeline = true,
			int $show_tags = SHOW_TAGS_3, array $filter_tags = [],
			int $tag_name_format = TAG_NAME_FULL, string $tag_priority = ''): array {
		$data = [
			'type' => 'eventlist',
			'data' => [
				'triggerid' => $triggerid,
				'eventid_till' => $eventid_till,
				'show_timeline' => (int) $show_timeline,
				'show_tags' => $show_tags,
				'tag_name_format' => $tag_name_format,
				'tag_priority' => $tag_priority
			]
		];

		if ($filter_tags) {
			$data['data']['filter_tags'] = $filter_tags;
		}

		return $data;
	}
}
