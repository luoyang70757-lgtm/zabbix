<?php
/**
 * 机柜管理 — 模块入口文件
 *
 * 注册模块的菜单路由和自动加载逻辑
 *
 * @package Modules\ZabbixRack
 */

namespace Modules\ZabbixRack;

// 动态导入版本兼容工具
require_once __DIR__ . '/lib/ZabbixVersion.php';
require_once __DIR__ . '/lib/DbSetup.php';

use Modules\ZabbixRack\Lib\ZabbixVersion;
use Modules\ZabbixRack\Lib\LanguageManager;
use Modules\ZabbixRack\Lib\DbSetup;
use CMenu;
use CMenuItem;

// 根据实际存在的类来选择基类
// Zabbix 7.0+ 使用 Zabbix\Core\CModule
// Zabbix 6.0 使用 Core\CModule
if (class_exists('Zabbix\Core\CModule')) {
    class ModuleBase extends \Zabbix\Core\CModule {}
} elseif (class_exists('Core\CModule')) {
    class ModuleBase extends \Core\CModule {}
} else {
    // 降级处理：创建一个空的基类
    class ModuleBase {
        public function init(): void {}
    }
}

class Module extends ModuleBase {

    public function init(): void {
        // 初始化数据库表
        try {
            DbSetup::checkTables();
            DbSetup::autoMigrate();
        } catch (\Exception $e) {
            error_log('Zabbix Rack Module: DB setup failed - ' . $e->getMessage());
        }

        $lm = new LanguageManager();

        // 兼容不同版本的菜单注册方式
        try {
            // 尝试使用APP类 (Zabbix 6和7都支持)
            if (class_exists('APP')) {
                $app = class_exists('APP') ? new \ReflectionClass('APP') : null;

                if ($app && $app->hasMethod('Component')) {
                    // Zabbix 7.0+ 方式
                    \APP::Component()->get('menu.main')
                        ->findOrAdd(_('Inventory'))
                        ->getSubmenu()
                        ->add(
                            (new CMenuItem($lm->t('Rack Module')))->setSubMenu(
                                new CMenu([
                                    (new CMenuItem($lm->t('Rack View')))->setAction('rack.view'),
                                    (new CMenuItem($lm->t('Rack Config')))->setAction('rack.manage'),
                                    (new CMenuItem($lm->t('Device Library')))->setAction('device.list')
                                ])
                            )
                        );
                }
            }
        } catch (\Exception $e) {
            // 记录错误但不中断执行
            error_log('Zabbix Rack Module: Failed to register menu - ' . $e->getMessage());
        }
    }
}
