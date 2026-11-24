<?php

namespace Modules\ZabbixDnsResolve\Actions;

require_once dirname(__DIR__).'/lib/TaskDb.php';

use CController;
use Modules\ZabbixDnsResolve\Lib\TaskDb;

class TaskDelete extends CController {

    public function init(): void {
        if (method_exists($this, 'disableCsrfValidation')) {
            $this->disableCsrfValidation();
        } elseif (method_exists($this, 'disableSIDvalidation')) {
            $this->disableSIDvalidation();
        }
    }

    protected function checkInput(): bool {
        return $this->validateInput(['task_id' => 'required|int32']);
    }

    protected function checkPermissions(): bool {
        return $this->getUserType() >= USER_TYPE_ZABBIX_USER;
    }

    protected function doAction(): void {
        TaskDb::install();
        TaskDb::deleteTask((int) $this->getInput('task_id', 0));
        echo json_encode(['ok' => true], JSON_UNESCAPED_UNICODE);
        exit;
    }
}
