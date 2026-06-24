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
 * 对象关系映射辅助类。
 *
 * 用于存储和管理对象之间的关联关系，并将关联对象映射回基础对象。
 * 典型场景：将主机的模板、监控项的触发器、主机的接口等关联对象附加到主对象上。
 *
 * mapMany() 用于一对多关系（如一个主机有多个接口）
 * mapOne()  用于一对一关系（如一个监控项对应一个主机）
 */
class CRelationMap {

	/**
	 * 关系映射表。键为基础对象 ID，值为关联对象 ID 的哈希表。
	 *
	 * @var array
	 */
	protected $map = [];

	/**
	 * 所有关联对象 ID 的哈希表（去重）。
	 *
	 * @var array
	 */
	protected $relatedIds = [];

	/**
	 * 添加一个新的关联关系。
	 *
	 * @param string $baseObjectId    基础对象 ID
	 * @param string $relatedObjectId 关联对象 ID
	 */
	public function addRelation($baseObjectId, $relatedObjectId) {
		$this->map[$baseObjectId][$relatedObjectId] = $relatedObjectId;
		$this->relatedIds[$relatedObjectId] = $relatedObjectId;
	}

	/**
	 * 获取所有关联对象的 ID 列表（去重）。
	 *
	 * @return array
	 */
	public function getRelatedIds() {
		return array_values($this->relatedIds);
	}

	/**
	 * 将多个关联对象映射到基础对象上（一对多关系）。
	 * 每个基础对象将获得一个包含所有匹配关联对象的数组。
	 *
	 * @param array  $baseObjects     基础对象哈希表（键为 ID）
	 * @param array  $relatedObjects  关联对象哈希表（键为 ID）
	 * @param string $name            在基础对象上添加的属性名称
	 * @param int    $limit           每个基础对象最多关联的对象数量
	 *
	 * @return array
	 */
	public function mapMany(array $baseObjects, array $relatedObjects, $name, $limit = null) {
		foreach ($baseObjects as $baseObjectId => &$baseObject) {
			$baseObject[$name] = [];

			if (isset($this->map[$baseObjectId]) && $this->map[$baseObjectId]) {
				$matchingRelatedObjects = array_values(array_intersect_key($relatedObjects, $this->map[$baseObjectId]));

				if ($matchingRelatedObjects) {
					if ($limit) {
						$matchingRelatedObjects = array_slice($matchingRelatedObjects, 0, $limit);
					}

					$baseObject[$name] = $matchingRelatedObjects;
				}
			}
		}
		unset($baseObject);

		return $baseObjects;
	}

	/**
	 * 将一个关联对象映射到每个基础对象上（一对一关系）。
	 * 每个基础对象只会获得一个关联对象（取第一个匹配的）。
	 *
	 * @param array  $baseObjects     基础对象哈希表（键为 ID）
	 * @param array  $relatedObjects  关联对象哈希表（键为 ID）
	 * @param string $name            在基础对象上添加的属性名称
	 *
	 * @return array
	 */
	public function mapOne(array $baseObjects, array $relatedObjects, $name) {
		foreach ($baseObjects as $baseObjectId => &$baseObject) {
			$matchingRelatedObject = [];

			if (isset($this->map[$baseObjectId])) {
				$matchingRelatedId = reset($this->map[$baseObjectId]);

				if (isset($relatedObjects[$matchingRelatedId])) {
					$matchingRelatedObject = $relatedObjects[$matchingRelatedId];
				}
			}

			$baseObject[$name] = $matchingRelatedObject;
		}
		unset($baseObject);

		return $baseObjects;
	}
}
