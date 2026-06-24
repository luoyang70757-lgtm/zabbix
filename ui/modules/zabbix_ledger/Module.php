<?php
/**
 * Zabbix Device Ledger (设备台账) Module Entry Point
 *
 * Registers the module menu under "Inventory" and handles
 * Zabbix 6.0/7.0 compatibility for the CModule base class.
 *
 * @package ZabbixLedger
 * @author  Major
 * @version 1.0.0
 */

namespace Modules\ZabbixLedger;

require_once __DIR__ . '/lib/ZabbixVersion.php';
require_once __DIR__ . '/lib/LanguageManager.php';

use Modules\ZabbixLedger\Lib\ZabbixVersion;
use Modules\ZabbixLedger\Lib\LanguageManager;
use CMenu;
use CMenuItem;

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
                    \APP::Component()->get('menu.main')
                        ->findOrAdd(_('Inventory'))
                        ->getSubmenu()
                        ->add(
                            (new CMenuItem(LanguageManager::t('Device Ledger')))
                                ->setAction('ledger.view')
                        );
                }
            }
        } catch (\Exception $e) {
            error_log('Zabbix Device Ledger Module: Failed to register menu - ' . $e->getMessage());
        }
    }
}
