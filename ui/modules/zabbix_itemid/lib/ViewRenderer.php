<?php
/**
 * 视图渲染器
 *
 * 兼容 Zabbix 6.0/7.0/7.4 的页面渲染封装。
 * 优先使用 Zabbix 原生的 CHtmlPage 类渲染完整页面，
 * 如果 CHtmlPage 不存在（如 Zabbix 6.0），则降级为直接输出 HTML。
 *
 * @package Modules\ZabbixItemId\Lib
 */

namespace Modules\ZabbixItemId\Lib;

class ViewRenderer {

    /**
     * 渲染完整页面
     *
     * @param string $title     页面标题
     * @param mixed  $styleTag  CSS 样式标签对象（CTag 实例）
     * @param mixed  $content   页面主体内容
     * @param mixed  $headScript 可选的头部 JavaScript
     */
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
