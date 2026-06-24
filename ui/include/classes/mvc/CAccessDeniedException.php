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
 * 访问拒绝异常类。
 *
 * 当用户无权访问某个页面或执行某个操作时，控制器会抛出此异常。
 * 该异常在 CController::run() 中由以下两处触发：
 *   1. CSRF 令牌校验失败（用户未登录或令牌不匹配）。
 *   2. checkPermissions() 返回 false（用户权限不足）。
 * 上层调用者（如路由/入口脚本）应捕获此异常并返回 403 或相应错误页面。
 */
class CAccessDeniedException extends Exception {

}
