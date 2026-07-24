<?php
/**
 * 设备台账 — 主页面控制器
 * 渲染设备表格，支持动态表头、搜索、分页（10-500行/页可选）
 */

namespace Modules\ZabbixLedger\Actions;

use CController;
use CControllerResponseData;

require_once dirname(__DIR__) . '/lib/LedgerDb.php';
require_once dirname(__DIR__) . '/lib/LanguageManager.php';

use Modules\ZabbixLedger\Lib\LedgerDb;
use Modules\ZabbixLedger\Lib\LanguageManager;

class LedgerView extends CController {

    /** @var int 默认每页行数 */
    private const PAGE_SIZE_DEFAULT = 50;
    /** @var int 最大每页行数 */
    private const PAGE_SIZE_MAX = 500;

    /** 初始化：兼容 Zabbix 6/7 的 CSRF 处理 */
    public function init(): void {
        if (method_exists($this, 'disableCsrfValidation')) $this->disableCsrfValidation();       // Zabbix 7
        elseif (method_exists($this, 'disableSIDvalidation')) $this->disableSIDvalidation();      // Zabbix 6
    }

    /** 校验输入参数 */
    protected function checkInput(): bool {
        return $this->validateInput(['search' => 'string', 'page' => 'int32', 'page_size' => 'int32']);
    }

    /** 权限检查：任何登录用户可访问 */
    protected function checkPermissions(): bool {
        return $this->getUserType() >= USER_TYPE_ZABBIX_USER;
    }

    /** 主业务逻辑：查询字段、设备、分页，渲染视图 */
    /**
     * 加载主视图页面，渲染数据表格
     */
    protected function doAction(): void {
        LedgerDb::install(); // 确保数据表存在（幂等操作）

        // 获取请求参数
        $search   = trim((string)$this->getInput('search', ''));
        $page     = max(1, (int)$this->getInput('page', 1));
        $pageSize = (int)$this->getInput('page_size', self::PAGE_SIZE_DEFAULT);
        $pageSize = max(1, min(self::PAGE_SIZE_MAX, $pageSize));

        // 查询自定义字段
        $fields = LedgerDb::getFields();

        // 计算分页
        $totalCount = LedgerDb::getDeviceCount($search);
        $totalPages = max(1, (int)ceil($totalCount / $pageSize));
        $page       = min($page, $totalPages);   // 页码不能超过总页数
        $offset     = ($page - 1) * $pageSize;

        // 查询设备列表
        $devices = LedgerDb::getDevices([
            'search' => $search,
            'limit'  => $pageSize,
            'offset' => $offset,
        ]);

        // 读取配置
        $fieldsLocked = LedgerDb::getConfig('fields_locked', '0') === '1';

        // 构建响应数据，传递给视图
        $response = new CControllerResponseData([
            'fields'        => $fields,
            'devices'       => $devices,
            'search'        => $search,
            'page'          => $page,
            'page_size'     => $pageSize,
            'total_count'   => $totalCount,
            'total_pages'   => $totalPages,
            'fields_locked' => $fieldsLocked,
        ]);
        $response->setTitle(LanguageManager::t('device_ledger'));
        $this->setResponse($response);
    }
}
