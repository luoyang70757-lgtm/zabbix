<?php

namespace Modules\ZabbixDnsResolve\Actions;

require_once dirname(__DIR__).'/lib/TaskDb.php';
require_once dirname(__DIR__).'/lib/TaskRunner.php';

use CController;
use Modules\ZabbixDnsResolve\Lib\TaskDb;
use Modules\ZabbixDnsResolve\Lib\TaskRunner;

/**
 * AJAX endpoint used by the page's scheduler / manual "execute now".
 */
class TasksRun extends CController {

    public function init(): void {
        if (method_exists($this, 'disableCsrfValidation')) {
            $this->disableCsrfValidation();
        }
        elseif (method_exists($this, 'disableSIDvalidation')) {
            $this->disableSIDvalidation();
        }
    }

    protected function checkInput(): bool {
        return $this->validateInput(['task_id' => 'int32', 'force' => 'in 0,1']);
    }

    protected function checkPermissions(): bool {
        return $this->getUserType() >= USER_TYPE_ZABBIX_USER;
    }

    protected function doAction(): void {
        $only_id = (int) $this->getInput('task_id', 0);
        $force = ((int) $this->getInput('force', 0)) === 1 || $only_id > 0;

        $result = TaskRunner::runAll($force, $only_id);
        $result['ok'] = true;
        $result['history'] = TaskDb::getHistory(20);

        echo json_encode($result, JSON_UNESCAPED_UNICODE);
        exit;
    }
}
