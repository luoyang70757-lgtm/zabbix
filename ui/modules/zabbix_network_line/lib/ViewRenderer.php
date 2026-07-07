<?php
/**
 * 视图渲染器
 *
 * 兼容 Zabbix 各版本的页面渲染封装
 *
 * @package Modules\ZabbixNetworkLine\Lib
 */

namespace Modules\ZabbixNetworkLine\Lib;

class ViewRenderer {

    public static function render($title, $styleTag, $content, $headScript = null) {
        if (class_exists('CHtmlPage')) {
            $page = new \CHtmlPage();
            if ($title) {
                $page->setTitle($title);
            }
            if ($styleTag) {
                $page->addItem($styleTag);
            }
            if ($headScript) {
                $page->addItem($headScript);
            }
            $page->addItem($content);
            $page->show();
            return;
        }

        echo '<html><head><title>' . htmlspecialchars($title) . '</title></head><body>';
        if ($styleTag) {
            echo $styleTag->toString();
        }
        if ($headScript) {
            echo $headScript->toString();
        }
        echo $content->toString();
        echo '</body></html>';
    }
}
