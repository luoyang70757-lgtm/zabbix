<?php

namespace Modules\ZabbixDnsResolve;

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
                \APP::Component()->get('menu.main')
                    ->findOrAdd(_('Monitoring'))
                    ->getSubmenu()
                    ->add(
                        (new CMenuItem(_('DNS Resolve Test')))->setAction('dnsresolve.view')
                    );
            }
        } catch (\Exception $e) {
            error_log('Zabbix DNS Resolve module: failed to register menu - '.$e->getMessage());
        }
    }
}
