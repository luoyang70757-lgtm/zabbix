<?php
/**
 * 网络拓扑 — 模块入口文件
 *
 * 注册模块的菜单路由和自动加载逻辑
 *
 * @package Modules\ZabbixNetworkTopology
 */

namespace Modules\ZabbixNetworkTopology;

require_once __DIR__ . '/lib/ZabbixVersion.php';
require_once __DIR__ . '/lib/LanguageManager.php';

use Modules\ZabbixNetworkTopology\Lib\ZabbixVersion;
use Modules\ZabbixNetworkTopology\Lib\LanguageManager;
use CMenuItem;

// Cross-version compatibility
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
                ->findOrAdd(_('Inventory'))
                ->getSubmenu()
                ->add(
                    (new CMenuItem(LanguageManager::t('Network Topology')))
                        ->setAction('nettopo.view')
                );
        } catch (\Throwable $e) {
            error_log('ZabbixNetworkTopology: init error - ' . $e->getMessage());
        }
    }
}
