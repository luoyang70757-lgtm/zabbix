<?php
/**
 * zabbix_itemid — module entry point
 *
 * Registers the "ItemID" item under the Monitoring menu.
 *
 * @package Modules\ZabbixItemId
 */

namespace Modules\ZabbixItemId;

require_once __DIR__ . '/lib/ZabbixVersion.php';
require_once __DIR__ . '/lib/LanguageManager.php';

use Modules\ZabbixItemId\Lib\LanguageManager;
use CMenuItem;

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
                        ->findOrAdd(_('Monitoring'))
                        ->getSubmenu()
                        ->add(
                            (new CMenuItem(LanguageManager::t('ItemID')))->setAction('itemid')
                        );
                }
            }
        } catch (\Exception $e) {
            error_log('Zabbix ItemID Module: Failed to register menu - ' . $e->getMessage());
        }
    }
}
