<?php

namespace Modules\ZabbixDnsResolve\Actions;

require_once dirname(__DIR__).'/lib/TaskDb.php';

use CController;
use Modules\ZabbixDnsResolve\Lib\TaskDb;

/**
 * Read-only task list used by the page when the background runner is active.
 */
class TasksList extends CController {

    public function init(): void {
        if (method_exists($this, 'disableCsrfValidation')) {
            $this->disableCsrfValidation();
        }
        elseif (method_exists($this, 'disableSIDvalidation')) {
            $this->disableSIDvalidation();
        }
    }

    protected function checkInput(): bool {
        return true;
    }

    protected function checkPermissions(): bool {
        return $this->getUserType() >= USER_TYPE_ZABBIX_USER;
    }

    protected function doAction(): void {
        TaskDb::install();
        echo json_encode([
            'ok' => true,
            'runner_active' => TaskDb::runnerActive(),
            'tasks' => TaskDb::getTasks(),
            'history' => TaskDb::getHistory(20)
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }
}
