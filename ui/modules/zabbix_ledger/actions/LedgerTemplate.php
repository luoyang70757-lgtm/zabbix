<?php
/**
 * 设备台账 — CSV 模板下载控制器
 * 生成包含当前所有自定义字段表头的空模板，供用户填写后导入
 */

namespace Modules\ZabbixLedger\Actions;

use CController;
require_once dirname(__DIR__) . '/lib/LedgerDb.php';
use Modules\ZabbixLedger\Lib\LedgerDb;

class LedgerTemplate extends CController {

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
        $fields = LedgerDb::getFields();                               // 获取当前自定义字段
        $headers = array_merge(['#'], array_map(fn($f) => $f['name'], $fields));

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="device_ledger_template.csv"');
        $out = fopen('php://output', 'w');
        fprintf($out, "\xEF\xBB\xBF"); // UTF-8 BOM
        fputcsv($out, $headers);       // 写表头行

        // 写示例行（数字字段填 0，日期字段填今天）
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
