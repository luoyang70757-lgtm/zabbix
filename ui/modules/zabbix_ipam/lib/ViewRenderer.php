<?php
/**
 * 视图渲染器
 *
 * 兼容 Zabbix 6.0/7.0/7.4 的页面渲染封装。
 * 优先使用 Zabbix 原生的 CHtmlPage 类渲染完整页面，
 * 如果 CHtmlPage 不存在（如 Zabbix 6.0），则降级为直接输出 HTML。
 *
 * 职责：
 * - 向页面添加标题（title）
 * - 嵌入 CSS 样式标签
 * - 嵌入页面主体内容
 * - 可选嵌入头部 JavaScript
 *
 * 使用示例：
 *   ViewRenderer::render($title, $styleTag, $container);
 *   ViewRenderer::render($title, $styleTag, $container, $headScript);
 *
 * @author Major
 * @package Modules\ZabbixIpam\Lib
 */

namespace Modules\ZabbixIpam\Lib;

class ViewRenderer {

    /**
     * 渲染完整页面
     *
     * @param string $title  页面标题（显示在浏览器标签栏和页面顶部）
     * @param mixed  $styleTag CSS 样式标签对象（CTag 实例）
     * @param mixed  $content  页面主体内容（可以是 CDiv、CTable 等任意可渲染对象）
     * @param mixed  $headScript 可选的头部 JavaScript（放在 </head> 之前）
     */
    public static function render($title, $styleTag, $content, $headScript = null) {
        // 优先使用 Zabbix 7.0 的 CHtmlPage 渲染引擎
        if (class_exists('CHtmlPage')) {
            $page = new \CHtmlPage();
            if ($title) {
                $page->setTitle($title);
            }
            if ($styleTag) {
                // 将 CSS 加入页面 head
                $page->addItem($styleTag);
            }
            if ($headScript) {
                $page->addItem($headScript);
            }
            $page->addItem($content);
            $page->show();
            return;
        }

        // Zabbix 6.0 降级方案：手动输出 HTML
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
