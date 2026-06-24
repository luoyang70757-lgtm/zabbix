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
 * CHtmlUrlValidator - Zabbix URL 验证辅助类
 *
 * 用于验证 Zabbix 中各类 URL 字段的合法性。主要功能包括：
 * - validate(): 根据全局的 URI 方案白名单验证 URL，支持用户宏、事件标签宏、资产宏的豁免
 * - validateSameSite(): 验证 URL 是否指向 Zabbix 自身的 PHP 文件（同源检查），防止恶意重定向
 *
 * URL 验证策略：
 * 1. 如果全局开关 VALIDATE_URI_SCHEMES 为关闭，直接通过验证
 * 2. 如果 URL 包含允许的宏（用户宏、事件标签宏、资产宏），直接通过
 * 3. 使用 parse_url 解析 URL，检查 scheme 是否在白名单中
 * 4. 相对 URL 必须以 .php 文件路径开头
 */
class CHtmlUrlValidator {

	/**
	 * 验证 URL 的合法性。
	 * 如果全局设置 CSettingsHelper::VALIDATE_URI_SCHEMES 启用，则验证 URI 方案。
	 *
	 * URL 中包含以下宏时视为合法：
	 * - 用户宏（如 {$MACRO}）
	 * - 资产宏（{INVENTORY.URL.A} 等）
	 * - 事件标签宏（{EVENT.TAGS}）
	 * - 手动输入宏（{MANUALINPUT}）
	 *
	 * @param string $url                              待验证的 URL 字符串
	 * @param array  $options
	 * @param bool   $options[allow_user_macro]        是否允许包含用户宏，默认 true
	 * @param int    $options[allow_inventory_macro]   启用资产宏：
	 *                                                  - INVENTORY_URL_MACRO_TRIGGER: 允许触发器资产宏
	 *                                                  - INVENTORY_URL_MACRO_HOST: 允许主机资产宏
	 * @param bool   $options[allow_event_tags_macro]  是否允许事件标签宏，默认 false
	 * @param bool   $options[validate_uri_schemes]    可覆盖全局 URI 验证开关
	 *
	 * @return bool
	 */
	public static function validate(string $url, array $options = []): bool {
		$options += [
			'allow_user_macro' => true,
			'allow_event_tags_macro' => false,
			'allow_inventory_macro' => INVENTORY_URL_MACRO_NONE,
			'allow_manualinput_macro' => false,
			'validate_uri_schemes' => (bool) CSettingsHelper::get(CSettingsHelper::VALIDATE_URI_SCHEMES)
		];

		// 如果全局 URI 验证开关关闭，直接通过
		if ($options['validate_uri_schemes'] === false) {
			return true;
		}

		// 检查资产宏（仅允许出现在 URL 开头）
		if ($options['allow_inventory_macro'] != INVENTORY_URL_MACRO_NONE) {
			$parser_options = [
				'macros' => ['{INVENTORY.URL.A}', '{INVENTORY.URL.B}', '{INVENTORY.URL.C}'],
				'ref_type' => ($options['allow_inventory_macro'] == INVENTORY_URL_MACRO_TRIGGER)
					? CMacroParser::REFERENCE_NUMERIC
					: CMacroParser::REFERENCE_NONE
			];
			$macro_parsers = [new CMacroParser($parser_options), new CMacroFunctionParser($parser_options)];

			// 资产宏仅允许出现在 URL 开头
			foreach ($macro_parsers as $macro_parser) {
				if ($macro_parser->parse($url, 0) != CParser::PARSE_FAIL) {
					return true;
				}
			}
		}

		$macro_parsers = [];

		// 事件标签宏解析器
		if ($options['allow_event_tags_macro'] === true) {
			$parser_options = [
				'macros' => ['{EVENT.TAGS}'],
				'ref_type' => CMacroParser::REFERENCE_ALPHANUMERIC
			];
			array_push($macro_parsers, new CMacroParser($parser_options), new CMacroFunctionParser($parser_options));
		}

		// 用户宏解析器
		if ($options['allow_user_macro'] === true) {
			array_push($macro_parsers, new CUserMacroParser, new CUserMacroFunctionParser);
		}

		// 手动输入宏解析器
		if ($options['allow_manualinput_macro'] === true) {
			$macro_parsers[] = new CMacroParser(['macros' => ['{MANUALINPUT}']]);
		}

		// 遍历 URL 中所有的 '{' 位置，尝试匹配各类型宏
		if ($macro_parsers) {
			for ($pos = strpos($url, '{'); $pos !== false; $pos = strpos($url, '{', $pos + 1)) {
				foreach ($macro_parsers as $macro_parser) {
					if ($macro_parser->parse($url, $pos) != CParser::PARSE_FAIL) {
						return true;
					}
				}
			}
		}

		// 清理 URL 中的控制字符和空白字符，然后解析 URL 各部分
		$url_parts = parse_url(preg_replace('/[\r\n\t]/', '', trim($url, "\x00..\x1F\x20")));
		if (!$url_parts) {
			return false;
		}

		// 绝对 URL：检查 scheme 是否在允许列表中
		if (array_key_exists('scheme', $url_parts)) {
			if (!in_array(strtolower($url_parts['scheme']), explode(',', strtolower(CSettingsHelper::get(
					CSettingsHelper::URI_VALID_SCHEMES
			))))) {
				return false;
			}

			if (array_key_exists('host', $url_parts)) {
				return true;
			}

			return array_key_exists('path', $url_parts) && $url_parts['path'] !== '/';
		}

		// 相对 URL：必须有非空的 path
		return array_key_exists('path', $url_parts) && $url_parts['path'] !== '';
	}

	/**
	 * 验证 URL 是否为同源 URL（指向 Zabbix 自身的 .php 文件）。
	 * 用于防止恶意重定向到第三方站点，确保 URL 只能跳转到 Zabbix UI 自身的文件。
	 *
	 * @param string $url
	 *
	 * @return bool
	 */
	public static function validateSameSite(string $url): bool {
		$root_path = __DIR__.'/../../../';
		preg_match('/^\/?(?<filename>[a-z0-9_.]+\.php)(\?.*)?$/i', $url, $url_parts);

		return array_key_exists('filename', $url_parts) && file_exists($root_path.$url_parts['filename']);
	}
}
