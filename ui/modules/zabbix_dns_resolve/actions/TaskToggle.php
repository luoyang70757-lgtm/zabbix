<?php

namespace Modules\ZabbixDnsResolve\Actions;

require_once dirname(__DIR__).'/lib/TaskDb.php';

use CController;
use Modules\ZabbixDnsResolve\Lib\TaskDb;

/**
 * Quickly enable or disable a task without opening the edit modal.
 */
class TaskToggle extends CController {

    public function init(): void {
        if (method_exists($this, 'disableCsrfValidation')) {
            $this->disableCsrfValidation();
        }
        elseif (method_exists($this, 'disableSIDvalidation')) {
            $this->disableSIDvalidation();
        }
    }

    protected function checkInput(): bool {
        return $this->validateInput(['task_id' => 'required|int32', 'enabled' => 'required|in 0,1']);
    }

    protected function checkPermissions(): bool {
        return $this->getUserType() >= USER_TYPE_ZABBIX_USER;
    }

    protected function doAction(): void {
        TaskDb::install();
        $id = (int) $this->getInput('task_id', 0);
        $enabled = ((int) $this->getInput('enabled', 0)) === 1;
        TaskDb::setEnabled($id, $enabled);
        echo json_encode(['ok' => true, 'task_id' => $id, 'enabled' => $enabled ? 1 : 0], JSON_UNESCAPED_UNICODE);
        exit;
    }
}
