<?php
/**
 * 网络专线 — 主页面控制器
 */

namespace Modules\ZabbixNetworkLine\Actions;

use CController;
use CControllerResponseData;

require_once dirname(__DIR__) . '/lib/NetlinDb.php';
require_once dirname(__DIR__) . '/lib/LanguageManager.php';

use Modules\ZabbixNetworkLine\Lib\NetlinDb;
use Modules\ZabbixNetworkLine\Lib\LanguageManager;

class NetlinView extends CController {

    private const PAGE_SIZE_DEFAULT = 10;
    private const PAGE_SIZE_MAX = 500;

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
    protected function checkInput(): bool {
        return $this->validateInput(['search' => 'string', 'page' => 'int32', 'page_size' => 'int32']);
    }

    /**
     * 检查用户权限
     * @return bool 有权限返回 true
     */
    protected function checkPermissions(): bool {
        return $this->getUserType() >= USER_TYPE_ZABBIX_USER;
    }

    /**
     * 加载主视图页面，渲染数据表格
     */
    protected function doAction(): void {
        NetlinDb::install();

        $search   = trim((string)$this->getInput('search', ''));
        $page     = max(1, (int)$this->getInput('page', 1));
        $pageSize = (int)$this->getInput('page_size', self::PAGE_SIZE_DEFAULT);
        $pageSize = max(1, min(self::PAGE_SIZE_MAX, $pageSize));

        $fields = NetlinDb::getFields();

        $totalCount = NetlinDb::getItemCount($search);
        $totalPages = max(1, (int)ceil($totalCount / $pageSize));
        $page       = min($page, $totalPages);
        $offset     = ($page - 1) * $pageSize;

        $items = NetlinDb::getItems([
            'search' => $search,
            'limit'  => $pageSize,
            'offset' => $offset,
        ]);

        $fieldsLocked = NetlinDb::getConfig('fields_locked', '0') === '1';

        $response = new CControllerResponseData([
            'fields'        => $fields,
            'items'         => $items,
            'search'        => $search,
            'page'          => $page,
            'page_size'     => $pageSize,
            'total_count'   => $totalCount,
            'total_pages'   => $totalPages,
            'fields_locked' => $fieldsLocked,
        ]);

        $response->setTitle(LanguageManager::t('network_dedicated_line'));
        $this->setResponse($response);
    }
}
