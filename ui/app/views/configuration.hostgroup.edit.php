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
 * @var CView $this
 * @var array $data
 */

/**
 * 主机组编辑页面
 *
 * 页面结构：委托给 CPartial 'configuration.hostgroup.edit.html' 渲染表单内容（名称/主机/模板/权限等）
 * 控制器：CControllerHostGroupEdit - 新建或编辑主机组
 */
$this->includeJsFile('configuration.hostgroup.edit.js.php');

$cancel_button = (new CRedirectButton(_('Cancel'), (new CUrl('zabbix.php'))
	->setArgument('action', 'hostgroup.list')))
	->addClass('js-cancel');

// 按钮：新建模式（添加/取消），编辑模式（更新/克隆/删除/取消）
$data += [
	'buttons' => ($data['groupid'] == 0)
		? [
			new CSubmit('add', _('Add')),
			$cancel_button
		]
		: [
			(new CSubmit('update', _('Update')))->addClass('js-update-hostgroup'),
			(new CSimpleButton(_('Clone')))
				->addClass('js-clone-hostgroup')
				->setEnabled(CWebUser::getType() == USER_TYPE_SUPER_ADMIN),
			(new CSimpleButton(_('Delete')))
				->setAttribute('confirm', _('Delete selected host group?'))
				->addClass('js-delete-hostgroup'),
			$cancel_button
		]
];

// 委托渲染
(new CHtmlPage())
	->setTitle(($data['groupid'] == 0) ? _('New host group') : _('Host group'))
	->setDocUrl(CDocHelper::getUrl(CDocHelper::DATA_COLLECTION_HOSTGROUPS_EDIT))
	->addItem(new CPartial('configuration.hostgroup.edit.html', $data))
	->show();

// JS 初始化
(new CScriptTag('view.init('.json_encode([
	'groupid' => $data['groupid'],
	'name' => $data['name']
]). ');'))
	->setOnDocumentReady()
	->show();
