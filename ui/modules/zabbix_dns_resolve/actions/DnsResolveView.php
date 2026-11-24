<?php

namespace Modules\ZabbixDnsResolve\Actions;

require_once dirname(__DIR__).'/lib/DnsClient.php';
require_once dirname(__DIR__).'/lib/TaskDb.php';

use CController;
use CControllerResponseData;
use Modules\ZabbixDnsResolve\Lib\DnsClient;
use Modules\ZabbixDnsResolve\Lib\TaskDb;

/**
 * DNS Resolve Test — task-based page.
 *
 * Tasks are stored in dns_resolve_tasks and checked every 3 seconds by the page.
 * A failing task can send an email through the SMTP settings stored in
 * dns_resolve_config.
 */
class DnsResolveView extends CController {

    public function init(): void {
        if (method_exists($this, 'disableCsrfValidation')) {
            $this->disableCsrfValidation();
        } elseif (method_exists($this, 'disableSIDvalidation')) {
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

        $zabbix_mail = TaskDb::zabbixMailConfig();
        $default_recipient = TaskDb::zabbixDefaultRecipient();

        $data = [
            'tasks' => TaskDb::getTasks(),
            'zabbix_mail' => $zabbix_mail,
            'default_recipient' => $default_recipient,
            'mail_configured' => trim((string) ($zabbix_mail['mail_host'] ?? '')) !== ''
                && trim((string) ($zabbix_mail['mail_from'] ?? $zabbix_mail['mail_user'] ?? '')) !== '',
            'runner_active' => TaskDb::runnerActive(),
            'history' => TaskDb::getHistory(20),
            'types' => DnsClient::supportedTypes()
        ];

        $response = new CControllerResponseData($data);
        $response->setTitle(_('DNS Resolve Test'));
        $this->setResponse($response);
    }
}
