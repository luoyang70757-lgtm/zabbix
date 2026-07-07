<?php
/**
 * 网络专线 — CSV 模板下载控制器
 */

namespace Modules\ZabbixNetworkLine\Actions;

use CController;
require_once dirname(__DIR__) . '/lib/NetlinDb.php';
use Modules\ZabbixNetworkLine\Lib\NetlinDb;

class NetlinTemplate extends CController {

    /**
     * 初始化：禁用 CSRF 验证（兼容 Zabbix 6.x/7.x）
     */
    public function init(): void {
        if (method_exists($this, 'disableCsrfValidation')) $this->disableCsrfValidation();
        elseif (method_exists($this, 'disableSIDvalidation')) $this->disableSIDvalidation();
    }

    /**
     * 校验输入参数
     * @return bool 参数合法返回 true
     */
    protected function checkInput(): bool { return true; }
    /**
     * 检查用户权限
     * @return bool 有权限返回 true
     */
    protected function checkPermissions(): bool { return $this->getUserType() >= USER_TYPE_ZABBIX_USER; }

    /**
     * 下载 CSV 导入模板
     */
    protected function doAction(): void {
        $fields = NetlinDb::getFields();
        $headers = array_merge(['#'], array_map(fn($f) => $f['name'], $fields));

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="network_line_template.csv"');
        $out = fopen('php://output', 'w');
        fprintf($out, "\xEF\xBB\xBF");
        fputcsv($out, $headers);

        $sample = [''];
        foreach ($fields as $f) {
            $sample[] = match($f['field_type']) {
                'number' => '0',
                'date'   => date('Y-m-d'),
                default  => '',
            };
        }
        fputcsv($out, $sample);
        fclose($out);
        exit;
    }
}
