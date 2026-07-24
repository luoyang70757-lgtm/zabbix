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

    /**
     * 注册模块菜单项
     *
     * 在 Zabbix 导航菜单中注册本模块的入口。
     * 模块默认添加到"监控 (Monitoring)"主菜单下的子菜单中。
     *
     * 如需更改菜单位置，可修改以下常量：
     * - _('Monitoring')     → 改为其他主菜单名，例如 _('Reports') / _('Alerts')
     * - 不存在的菜单名会被 findOrAdd() 自动创建
     *
     * 常用 Zabbix 主菜单标识：
     * - _('Monitoring')     — 监控
     * - _('Alerts')         — 告警
     * - _('Inventory')      — 资产
     * - _('Reports')        — 报表
     * - _('Data collection') — 数据采集
     * - _('Administration') — 管理
     */
    public function init(): void {
        try {
            if (class_exists('APP')) {
                $app = new \ReflectionClass('APP');

                if ($app->hasMethod('Component')) {
                    // 获取 Zabbix 主菜单实例
                    \APP::Component()->get('menu.main')
                        // findOrAdd(): 查找或创建指定名称的主菜单项
                        // _('Monitoring') 为菜单标识，会被 Zabbix 翻译系统处理
                        ->findOrAdd(_('Monitoring'))
                        // getSubmenu(): 获取该菜单项的子菜单列表
                        ->getSubmenu()
                        // add(): 在子菜单中添加本模块的入口
                        ->add(
                            (new CMenuItem(LanguageManager::t('ItemID')))
                                // setAction('itemid') 指向 manifest.json 中定义的 action
                                ->setAction('itemid')
                        );
                }
            }
        } catch (\Exception $e) {
            // 菜单注册失败不影响 Zabbix 主系统运行，仅记录错误日志
            error_log('Zabbix ItemID Module: Failed to register menu - ' . $e->getMessage());
        }
    }
}
