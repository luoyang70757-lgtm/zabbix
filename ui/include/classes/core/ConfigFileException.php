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
 * 配置文件异常类
 *
 * 专门用于 Zabbix 配置文件（zabbix.conf.php）相关操作的异常类型。
 * 继承自 PHP 标准 Exception 类，通过错误码区分不同的异常场景：
 *
 * 错误码定义（见 CConfigFile）：
 * - CONFIG_NOT_FOUND (1): 配置文件不存在
 * - CONFIG_ERROR (2): 配置文件内容或格式错误
 * - CONFIG_VAULT_ERROR (3): Vault 密钥管理器连接失败
 *
 * 在请求生命周期中的角色：
 * - CConfigFile::load() 和 CConfigFile::save() 在遇到问题时抛出此异常
 * - ZBase::run() 在安装模式（EXEC_MODE_SETUP）下捕获此类异常，
 *   根据错误码决定是进入安装向导还是显示错误页面
 */
class ConfigFileException extends Exception {

}
