<?php
/**
 * JSON 输出模板
 *
 * 输出 AJAX 数据接口返回的 JSON 内容。
 * 跳过 Zabbix 的页面包装器（页头/菜单/页脚），
 * 仅输出纯 JSON 供前端异步处理。
 *
 * @package Modules\ZabbixItemId\Views
 */
$json = $data['json'] ?? ['success' => false, 'error' => 'No data'];
header('Content-Type: application/json; charset=UTF-8');
echo json_encode($json);
