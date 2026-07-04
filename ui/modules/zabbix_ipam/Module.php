<?php
/**
 * Zabbix IP Address Management (IPAM) Module Entry Point
 *
 * Registers two module menus under "Inventory":
 *   - IP Overall Planning (IP总体规划)
 *   - IP Domain Management (IP域名管理)
 *
 * @package ZabbixIpam
 * @author  Major
 * @version 1.0.0
 */

namespace Modules\ZabbixIpam;

require_once __DIR__ . '/lib/ZabbixVersion.php';
require_once __DIR__ . '/lib/LanguageManager.php';

use Modules\ZabbixIpam\Lib\ZabbixVersion;
use Modules\ZabbixIpam\Lib\LanguageManager;
use CMenu;
use CMenuItem;
use CUrl;

// Cross-version compatibility: Zabbix 7.x uses Zabbix\Core\CModule, 6.x uses Core\CModule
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
            if (class_exists('APP')) {
                $app = new \ReflectionClass('APP');

                if ($app->hasMethod('Component')) {
                    $inventoryMenu = \APP::Component()->get('menu.main')
                        ->findOrAdd(_('Inventory'))
                        ->getSubmenu();

                    // IP Address Management parent menu with three sub-pages
                    $ipamSubmenu = new CMenu();
                    $ipamSubmenu->add(
                        (new CMenuItem(LanguageManager::t('IP Overall Planning')))
                            ->setUrl((new CUrl('zabbix.php'))->setArgument('action', 'ipam.planning'), 'ipam.planning')
                    );
                    $ipamSubmenu->add(
                        (new CMenuItem(LanguageManager::t('IP Domain Management')))
                            ->setUrl((new CUrl('zabbix.php'))->setArgument('action', 'ipam.domain'), 'ipam.domain')
                    );
                    $ipamSubmenu->add(
                        (new CMenuItem(LanguageManager::t('IP F5 Mapping')))
                            ->setUrl((new CUrl('zabbix.php'))->setArgument('action', 'ipam.f5map'), 'ipam.f5map')
                    );

                    $inventoryMenu->add(
                        (new CMenuItem(LanguageManager::t('IP Address Management')))
                            ->setSubMenu($ipamSubmenu)
                    );
                }
            }
        } catch (\Exception $e) {
            error_log('Zabbix IPAM Module: Failed to register menu - ' . $e->getMessage());
        }
    }
}
