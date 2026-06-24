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
 * 浏览器版本警告页面（Browser Warning）
 *
 * 页面用途：当用户使用不支持的浏览器访问 Zabbix 时，显示浏览器版本不兼容的警告提示。
 * URL 路径：/browserwarning.php
 * 数据处理：此页面不处理任何用户输入数据，仅渲染 "general.browserwarning" 视图模板。
 *           该视图由前端 JavaScript 自动检测浏览器版本后在需要时跳转至此。
 *           页面无需数据库连接，直接输出 HTML 警告内容。
 */

// 加载国际化翻译支持（gettext 封装）
require_once dirname(__FILE__).'/include/gettextwrapper.inc.php';
// 加载通用函数库
require_once dirname(__FILE__).'/include/func.inc.php';
// 加载 HTML 输出辅助函数
require_once dirname(__FILE__).'/include/html.inc.php';
// 加载常量定义
require_once dirname(__FILE__).'/include/defines.inc.php';
// 加载 MVC 视图类和 HTML 组件类
require_once dirname(__FILE__).'/include/classes/mvc/CView.php';
require_once dirname(__FILE__).'/include/classes/html/CObject.php';
require_once dirname(__FILE__).'/include/classes/html/CTag.php';
require_once dirname(__FILE__).'/include/classes/html/CLink.php';
require_once dirname(__FILE__).'/include/classes/html/CHtmlEntity.php';
// 加载品牌辅助类（用于渲染品牌相关的 HTML 内容）
require_once dirname(__FILE__).'/include/classes/helpers/CBrandHelper.php';

// 渲染并输出浏览器警告视图模板
echo (new CView('general.browserwarning'))->getOutput();
