<?php
/**
 * Zabbix Network Dedicated Line (网络专线) Module Entry Point
 *
 * Registers module menu under "Inventory".
 *
 * @package ZabbixNetworkLine
 * @author  Major
 * @version 1.0.0
 */

namespace Modules\ZabbixNetworkLine;

require_once __DIR__ . '/lib/ZabbixVersion.php';
require_once __DIR__ . '/lib/LanguageManager.php';

use Modules\ZabbixNetworkLine\Lib\ZabbixVersion;
use Modules\ZabbixNetworkLine\Lib\LanguageManager;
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

                    // Network Dedicated Line single page
                    $inventoryMenu->add(
                        (new CMenuItem(LanguageManager::t('Network Dedicated Line')))
                            ->setUrl((new CUrl('zabbix.php'))->setArgument('action', 'netlin.view'), 'netlin.view')
                    );
                }
            }
        } catch (\Exception $e) {
            error_log('Zabbix NetworkLine Module: Failed to register menu - ' . $e->getMessage());
        }
    }
}
