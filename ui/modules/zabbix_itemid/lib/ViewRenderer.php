<?php
/**
 * 视图渲染器
 *
 * 兼容 Zabbix 6.0/7.0+/7.4 的页面渲染封装。
 * 优先使用 Zabbix 原生的 CHtmlPage 类渲染完整页面（包含页头、页脚、菜单），
 * 如果 CHtmlPage 不存在（如 Zabbix 6.0 的某些上下文），则降级为直接输出纯 HTML。
 *
 * @package Modules\ZabbixItemId\Lib
 */

namespace Modules\ZabbixItemId\Lib;

class ViewRenderer {

    /**
     * 渲染完整页面
     *
     * @param string $title     页面标题
     * @param mixed  $styleTag  全局 CSS 样式标签（CTag 实例）
     * @param mixed  $content   页面主体内容
     * @param mixed  $headScript 可选的头部 JavaScript
     */
    public static function render($title, $styleTag, $content, $headScript = null) {
        // Zabbix 7.0+ 使用 CHtmlPage 原生渲染（含导航栏、页脚等）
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

        // 降级方案：直接输出 HTML（适用于 Zabbix 6.0 或不支持 CHtmlPage 的环境）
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
