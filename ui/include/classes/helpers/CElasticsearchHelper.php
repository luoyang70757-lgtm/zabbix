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
 * CElasticsearchHelper - Zabbix Elasticsearch 查询辅助类
 *
 * 封装对 Elasticsearch 的 HTTP 请求操作，支持：
 * - 基本查询请求（GET/POST 等）
 * - Scroll API 支持大数据量分页检索（超过 MAX_RESULT_WINDOW = 10000 条时自动启用）
 * - 结果解析：纯文本结果、仅文档、仅聚合
 * - 查询过滤器（addFilter）、搜索条件（addSearch）、排序（addSort）构建
 */
class CElasticsearchHelper {

	/** @var int Elasticsearch 单次查询最大返回窗口 */
	const MAX_RESULT_WINDOW = 10000;
	/** @var string Scroll API 上下文保持时长 */
	const KEEP_CONTEXT_PERIOD = '10s';

	/** @var string 当前 Scroll API 的 scroll_id */
	private static $scroll_id;
	/** @var array 已使用的 scroll_id 列表 */
	private static $scrolls;

	/**
	 * 向 Elasticsearch 发送 HTTP 请求。
	 *
	 * @param string $method    HTTP 方法（GET、POST 等）
	 * @param string $endpoint  请求 URL
	 * @param mixed  $request   请求体数据
	 *
	 * @return string  响应结果
	 */
	private static function request($method, $endpoint, $request = null) {
		$time_start = microtime(true);
		$options = [
			'http' => [
				'header'  => "Content-Type: application/json; charset=UTF-8",
				'method'  => $method,
				'ignore_errors' => true // 允许获取 Elasticsearch 错误消息
			]
		];

		if ($request) {
			$request = json_encode($request);
			$options['http']['content'] = $request;
		}

		try {
			$result = file_get_contents($endpoint, false, stream_context_create($options));
		}
		catch (Exception $e) {
			error($e->getMessage());
		}

		// 记录 Elasticsearch 查询的性能数据
		CProfiler::getInstance()->profileElasticsearch(microtime(true) - $time_start, $method, $endpoint, $request);

		return $result;
	}

	/**
	 * 从初始搜索端点构建 Scroll API 端点 URL。
	 * 从原 URL 中移除最后两段（如 /_search 之前的部分），替换为 /_search/scroll。
	 *
	 * @param string $endpoint
	 *
	 * @return array
	 */
	private static function getScrollApiEndpoint($endpoint) {
		$url = $endpoint;

		for ($i = 0; $i < 2; $i++) {
			if (($pos = strrpos($url, '/')) !== false) {
				$url = substr($url, 0, $pos);
			}
			else {
				error(_s('Elasticsearch error: %1$s.',
						_('cannot perform Scroll API request, data could be truncated'))
				);

				return null;
			}
		}

		return $url.'/_search/scroll';
	}

	/**
	 * 执行 Elasticsearch 查询并解析结果。
	 * 当请求数量超过 MAX_RESULT_WINDOW 时，自动使用 Scroll API 分页获取全部数据。
	 *
	 * @param string $method    HTTP 方法
	 * @param string $endpoint  请求 URL
	 * @param mixed  $request   请求体
	 *
	 * @return array  解析后的结果
	 */
	public static function query($method, $endpoint, $request = null) {
		$parse_as = ELASTICSEARCH_RESPONSE_PLAIN;

		// 搜索类请求根据参数决定返回格式
		if (substr($endpoint, -strlen('/_search')) === '/_search') {
			$parse_as = ELASTICSEARCH_RESPONSE_DOCUMENTS;

			if (is_array($request) && array_key_exists('aggs', $request)) {
				$parse_as = (array_key_exists('size', $request) && $request['size'] == 0)
						? ELASTICSEARCH_RESPONSE_AGGREGATION : ELASTICSEARCH_RESPONSE_PLAIN;
			}
		}

		// 超过最大窗口时使用 Scroll API
		if (is_array($request) && (!array_key_exists('size', $request) || $request['size'] > self::MAX_RESULT_WINDOW)) {
			$results = [];
			$limit = array_key_exists('size', $request) ? $request['size'] : null;
			$request['size'] = self::MAX_RESULT_WINDOW;
			self::$scroll_id = null;
			self::$scrolls = [];

			$scroll_endpoint = self::getScrollApiEndpoint($endpoint);
			if ($scroll_endpoint !== null) {
				$endpoint .= '?scroll='.self::KEEP_CONTEXT_PERIOD;
			}

			$slice = self::parseResult(self::request($method, $endpoint, $request), $parse_as);
			$results = array_merge($results, $slice);

			if (self::$scroll_id === null) {
				$slice = null;
			}

			$endpoint = $scroll_endpoint;

			// 循环获取所有 scroll 分页数据
			while ($slice) {
				if (count($slice) < self::MAX_RESULT_WINDOW) {
					break;
				}

				$scroll = [
					'scroll' => self::KEEP_CONTEXT_PERIOD,
					'scroll_id' => self::$scroll_id
				];

				$slice = self::parseResult(self::request($method, $endpoint, $scroll), $parse_as);
				$results = array_merge($results, $slice);

				if ($limit !== null && count($results) >= $limit) {
					$results = array_slice($results, 0, $limit);

					break;
				}
			}

			// 清理所有 scroll
			if (count(self::$scrolls) > 0) {
				self::request('DELETE', $endpoint, ['scroll_id' => array_keys(self::$scrolls)]);
			}

			return $results;
		}

		return self::parseResult(self::request($method, $endpoint, $request), $parse_as);
	}

	/**
	 * 解析 Elasticsearch 响应结果。
	 *
	 * @param string $data       JSON 字符串响应
	 * @param int    $parse_as   解析类型（纯文本、仅文档、仅聚合）
	 *
	 * @return array
	 */
	private static function parseResult($data, $parse_as) {
		$result = json_decode($data, TRUE);
		if (!is_array($result)) {
			error(_s('Elasticsearch error: %1$s.', _('failed to parse JSON')));

			return [];
		}

		if (array_key_exists('error', $result)) {
			$error = (is_array($result['error']) && array_key_exists('reason', $result['error']))
					? $result['error']['reason']
					: _('Unknown error');

			error(_s('Elasticsearch error: %1$s.', $error));

			return [];
		}

		// 记录 scroll_id 供后续 scroll 请求使用
		if (array_key_exists('_scroll_id', $result)) {
			self::$scroll_id = $result['_scroll_id'];
			self::$scrolls[self::$scroll_id] = true;
		}

		switch ($parse_as) {
			case ELASTICSEARCH_RESPONSE_AGGREGATION:
				if (array_key_exists('aggregations', $result) && is_array($result['aggregations'])) {
					return $result['aggregations'];
				}
				break;

			case ELASTICSEARCH_RESPONSE_DOCUMENTS:
				if (array_key_exists('hits', $result) && array_key_exists('hits', $result['hits'])) {
					$values = [];

					foreach ($result['hits']['hits'] as $row) {
						if (!array_key_exists('_source', $row)) {
							continue;
						}

						$values[] = $row['_source'];
					}

					return $values;
				}
				break;

			case ELASTICSEARCH_RESPONSE_PLAIN:
				return $result;
		}

		return [];
	}

	/**
	 * 向 Elasticsearch 查询添加过滤条件。
	 * 跳过文本类型字段和空值。
	 *
	 * @param array $schema   DB 模式
	 * @param array $query    Elasticsearch 查询
	 * @param array $options  过滤选项
	 *
	 * @return array
	 */
	public static function addFilter($schema, $query, $options) {
		foreach ($options['filter'] as $field => $value) {
			if ($value === null || !array_key_exists($field, $schema['fields'])
					|| $schema['fields'][$field]['type']
						& (DB::FIELD_TYPE_CHAR | DB::FIELD_TYPE_TEXT | DB::FIELD_TYPE_NCLOB)) {
				continue;
			}

			if ($options['searchByAny']) {
				$type = 'should';
				$query['minimum_should_match'] = 1;
			}
			else {
				$type = 'must';
			}

			$query['query']['bool'][$type][] = [
				'terms' => [
					$field => $value
				]
			];
		}

		return $query;
	}

	/**
	 * 向 Elasticsearch 查询添加搜索条件。
	 * 支持通配符匹配和排除搜索。
	 *
	 * @param array $schema
	 * @param array $query
	 * @param array $options
	 *
	 * @return array
	 */
	public static function addSearch($schema, $query, $options) {
		$start = $options['startSearch'] ? '' : '*';
		$exclude = $options['excludeSearch'] ? 'must_not' : 'must';

		if ($options['searchByAny']) {
			if (!$options['excludeSearch']) {
				$exclude = 'should';
			}

			$query['minimum_should_match'] = 1;
		}

		foreach ($options['search'] as $field => $value) {
			if ($value === null || !array_key_exists($field, $schema['fields'])
					|| ($schema['fields'][$field]['type']
						& (DB::FIELD_TYPE_TEXT | DB::FIELD_TYPE_NCLOB | DB::FIELD_TYPE_CHAR)) == 0) {
				continue;
			}

			foreach ($value as $phrase) {
				$phrase = str_replace('?', '\\?', $phrase);

				if (!$options['searchWildcardsEnabled']) {
					$phrase = str_replace('*', '\\*', $phrase);
					$criteria = [
						'wildcard' => [
							$field => $start.$phrase.'*'
						]
					];
				}
				else {
					$criteria = [
						'wildcard' => [
							$field => $phrase
						]
					];
				}

				if ($options['excludeSearch'] && $options['searchByAny']) {
					$query['query']['bool']['must_not']['bool']['should'][] = $criteria;
				}
				else {
					$query['query']['bool'][$exclude][] = $criteria;
				}
			}
		}

		return $query;
	}

	/**
	 * 向 Elasticsearch 查询添加排序条件。
	 *
	 * @param array $query
	 * @param array $options
	 *
	 * @return array
	 */
	public static function addSort($query, $options) {
		foreach ($options['sortfield'] as $i => $sortfield) {
			if (is_array($options['sortorder'])) {
				$sortorder = array_key_exists($i, $options['sortorder']) ? $options['sortorder'][$i] : ZBX_SORT_UP;
			}
			else {
				$sortorder = ($options['sortorder'] !== '') ? $options['sortorder'] : ZBX_SORT_UP;
			}

			if ($sortorder === ZBX_SORT_DOWN) {
				$query['sort'][$sortfield] = $sortorder;
			}
			else {
				$query['sort'][] = $sortfield;
			}
		}

		return $query;
	}
}
