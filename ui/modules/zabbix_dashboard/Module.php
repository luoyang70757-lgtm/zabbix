<?php
/**
 * 数据中心运维大屏 — 模块入口
 *
 * 在 Monitoring 菜单下注册"大屏展示"入口。
 * 兼容 Zabbix 6.0 / 7.0。
 */

namespace Modules\ZabbixDashboard;

use CMenuItem;

// 版本兼容基类
if (class_exists('Zabbix\Core\CModule')) {
    class ModuleBase extends \Zabbix\Core\CModule {}
} elseif (class_exists('Core\CModule')) {
    class ModuleBase extends \Core\CModule {}
} else {
    class ModuleBase {
        public function init(): void {}
    }
}

class Module extends ModuleBase {

    public function init(): void {
        try {
            \APP::Component()->get('menu.main')
                ->findOrAdd(_('Monitoring'))
                ->getSubmenu()
                ->add(
                    (new CMenuItem('大屏展示'))
                        ->setAction('dashboard.view')
                );
        } catch (\Throwable $e) {
            error_log('ZabbixDashboard: init error - ' . $e->getMessage());
        }
    }
}
