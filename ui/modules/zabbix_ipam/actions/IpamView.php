<?php
/**
 * IP地址管理 — 主页面控制器
 * 支持两种模式：planning（IP总体规划）和 domain（IP域名管理）
 * 渲染数据表格，支持动态表头、搜索、分页
 */

namespace Modules\ZabbixIpam\Actions;

use CController;
use CControllerResponseData;

require_once dirname(__DIR__) . '/lib/IpamDb.php';
require_once dirname(__DIR__) . '/lib/LanguageManager.php';

use Modules\ZabbixIpam\Lib\IpamDb;
use Modules\ZabbixIpam\Lib\LanguageManager;

class IpamView extends CController {

    private const PAGE_SIZE_DEFAULT = 50;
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
        IpamDb::install();

        // 从路由名检测页面类型：ipam.planning → planning（IP总体规划）, ipam.domain → domain, ipam.f5map → f5map
        $action  = $this->getAction();
        if (strpos($action, 'f5map') !== false) {
            $type = 'f5map';
        } elseif (strpos($action, 'domain') !== false) {
            $type = 'domain';
        } else {
            $type = 'planning';
        }
        $search  = trim((string)$this->getInput('search', ''));
        $page     = max(1, (int)$this->getInput('page', 1));
        $pageSize = (int)$this->getInput('page_size', self::PAGE_SIZE_DEFAULT);
        $pageSize = max(1, min(self::PAGE_SIZE_MAX, $pageSize));

        // 获取自定义字段
        $fields = IpamDb::getFields($type);

        // 计算分页
        $totalCount = IpamDb::getItemCount($type, $search);
        $totalPages = max(1, (int)ceil($totalCount / $pageSize));
        $page       = min($page, $totalPages);
        $offset     = ($page - 1) * $pageSize;

        // 查询记录列表
        $items = IpamDb::getItems([
            'mode'   => $type,
            'search' => $search,
            'limit'  => $pageSize,
            'offset' => $offset,
        ]);

        // 读取配置（所有模式共享）
        $fieldsLocked = IpamDb::getConfig('fields_locked', '0') === '1';

        // 构建响应数据
        $response = new CControllerResponseData([
            'fields'        => $fields,
            'items'         => $items,
            'search'        => $search,
            'page'          => $page,
            'page_size'     => $pageSize,
            'total_count'   => $totalCount,
            'total_pages'   => $totalPages,
            'type'          => $type,  // 'planning' | 'domain' | 'f5map'
            'fields_locked' => $fieldsLocked,
        ]);

        $pageTitle = match ($type) {
            'domain' => LanguageManager::t('ip_domain_management'),
            'f5map'  => LanguageManager::t('ip_f5_mapping'),
            default  => LanguageManager::t('ip_address_planning'),
        };
        $response->setTitle($pageTitle);
        $this->setResponse($response);
    }
}
