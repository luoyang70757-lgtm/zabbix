<?php
/**
 * Zabbix Spreadsheet Module Entry Point
 */

namespace Modules\ZabbixSpreadsheet;

require_once __DIR__ . '/lib/ZabbixVersion.php';
require_once __DIR__ . '/lib/LanguageManager.php';

use Modules\ZabbixSpreadsheet\Lib\ZabbixVersion;
use Modules\ZabbixSpreadsheet\Lib\LanguageManager;
use CMenu;
use CMenuItem;
use CUrl;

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

                    $inventoryMenu->add(
                        (new CMenuItem(LanguageManager::t('Spreadsheet')))
                            ->setUrl((new CUrl('zabbix.php'))->setArgument('action', 'spreadsheet.view'), 'spreadsheet.view')
                    );
                }
            }
        } catch (\Exception $e) {
            error_log('Zabbix Spreadsheet Module: Failed to register menu - ' . $e->getMessage());
        }
    }
}
