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
 * 主机编辑页面
 *
 * 页面结构：委托给 CPartial 'configuration.host.edit.html' 渲染复杂表单（含标签页：主机/模板/宏/清单/加密/值映射）
 * 控制器：CControllerHostEdit - 新建或编辑主机，提供完整的主机配置数据、接口、宏、加密等
 */
$this->addJsFile('items.js');
$this->addJsFile('multilineinput.js');
$this->includeJsFile('configuration.host.edit.js.php');

$cancel_button = (new CRedirectButton(_('Cancel'), (new CUrl('zabbix.php'))->setArgument('action', 'host.list')))
	->addClass('js-cancel');

// 页脚按钮：新建模式（添加/取消），编辑模式（更新/克隆/删除/取消）
$data += [
	'form_name' => 'host-form',
	'buttons' => ($data['hostid'] == 0)
		? [
			(new CSubmit('add', _('Add')))
				->removeAttribute('id'),
			$cancel_button
		]
		: [
			(new CSubmit('update', _('Update')))
				->removeAttribute('id'),
			(new CSimpleButton(_('Clone')))
				->onClick('view.clone();')
				->removeAttribute('id'),
			(new CSimpleButton(_('Delete')))
				->setAttribute('confirm', _('Delete selected host?'))
				->setAttribute('data-hostid', $data['hostid'])
				->onClick('view.delete(this.dataset.hostid, this);')
				->removeAttribute('id'),
			$cancel_button
		]
];

// 显示警告消息（如克隆主机参数已修改）
if ($data['warnings']) {
	foreach ($data['warnings'] as $msg) {
		CMessageHelper::addWarning($msg);
	}

	if (count($data['warnings']) > 1) {
		show_messages(null, _('Cloned host parameter values have been modified.'));
	}
	else {
		show_messages();
	}

	$data['warnings'] = null;
}

// 委托渲染到 HTML partial
(new CHtmlPage())
	->setTitle(($data['hostid'] == 0) ? _('New host') : _('Host'))
	->setDocUrl(CDocHelper::getUrl(CDocHelper::DATA_COLLECTION_HOST_EDIT))
	->addItem(new CPartial('configuration.host.edit.html', $data))
	->show();

// JS 初始化：传递表单名称和主机接口/主机ID等配置数据
	(new CScriptTag('view.init('.json_encode([
			'form_name' => $data['form_name'],
			'host_interfaces' => $data['host']['interfaces'],
			'hostid' => $data['hostid']
		]).');'))
		->setOnDocumentReady()
		->show();
