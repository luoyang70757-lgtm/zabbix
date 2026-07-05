<?php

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
