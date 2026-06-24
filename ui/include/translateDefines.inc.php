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
 * 可翻译常量定义文件
 *
 * 本文件定义了一些需要通过 gettext 翻译的日期/时间格式常量和全局字符串。
 * 与 defines.inc.php 不同，本文件中的常量值包含 _() 翻译调用，
 * 因此必须在 gettext 初始化完成（setupLocale() 调用）之后加载。
 *
 * 定义的常量：
 *   - UNRESOLVED_MACRO_STRING         —— 宏无法解析时的占位字符串
 *   - DATE_TIME_FORMAT_SECONDS 等     —— 日期时间显示格式（可翻译）
 *   - SVG_GRAPH_DATE_TIME_FORMAT 等   —— SVG 图表专用的日期格式
 *   - ZBX_SLA_PERIOD_DATE_FORMAT_*   —— SLA 报告周期日期格式
 *
 * 加载时机：在 gettext 初始化（setupLocale()）之后，由 include/config.inc.php 加载。
 *          加载顺序：config.inc.php -> gettextwrapper.inc.php -> translateDefines.inc.php
 */


/**
 * 当宏无法解析时用于替换的字符串。
 */
 */
define('UNRESOLVED_MACRO_STRING', '*'._('UNKNOWN').'*');

/**
 * Date and time formats.
 * Date formats must be compatible with the CDate class (class.cdate.js).
 */
define('DATE_TIME_FORMAT_SECONDS', _('Y-m-d h:i:s A'));
define('DATE_TIME_FORMAT', _('Y-m-d h:i A'));
define('DATE_TIME_FORMAT_SHORT', _('m-d h:i A'));
define('DATE_FORMAT', _('Y-m-d'));
define('DATE_FORMAT_SHORT', _('m-d'));
define('TIME_FORMAT_SECONDS', _('h:i:s A'));
define('TIME_FORMAT', _('h:i A'));

define('SVG_GRAPH_DATE_TIME_FORMAT_SHORT', _('n-d h:i A'));
define('SVG_GRAPH_DATE_FORMAT', _('Y-n-d'));
define('SVG_GRAPH_DATE_FORMAT_SHORT', _('n-d'));

define('ZBX_SLA_PERIOD_DATE_FORMAT_DAILY', DATE_FORMAT);
define('ZBX_SLA_PERIOD_DATE_FORMAT_WEEKLY_FROM', DATE_FORMAT);
define('ZBX_SLA_PERIOD_DATE_FORMAT_WEEKLY_TO', DATE_FORMAT_SHORT);
define('ZBX_SLA_PERIOD_DATE_FORMAT_MONTHLY', _x('Y-m', DATE_FORMAT_CONTEXT));
define('ZBX_SLA_PERIOD_DATE_FORMAT_QUARTERLY_FROM', _x('Y-m', DATE_FORMAT_CONTEXT));
define('ZBX_SLA_PERIOD_DATE_FORMAT_QUARTERLY_TO', _x('m', DATE_FORMAT_CONTEXT));
define('ZBX_SLA_PERIOD_DATE_FORMAT_ANNUALLY', _x('Y', DATE_FORMAT_CONTEXT));
