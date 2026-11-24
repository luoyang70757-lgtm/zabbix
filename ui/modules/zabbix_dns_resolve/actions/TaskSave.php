<?php

namespace Modules\ZabbixDnsResolve\Actions;

require_once dirname(__DIR__).'/lib/TaskDb.php';

use CController;
use Modules\ZabbixDnsResolve\Lib\TaskDb;

class TaskSave extends CController {

    public function init(): void {
        if (method_exists($this, 'disableCsrfValidation')) {
            $this->disableCsrfValidation();
        } elseif (method_exists($this, 'disableSIDvalidation')) {
            $this->disableSIDvalidation();
        }
    }

    protected function checkInput(): bool {
        return $this->validateInput([
            'task_id' => 'int32',
            'name' => 'string',
            'domain' => 'string',
            'rtype' => 'string',
            'server_ip' => 'string',
            'expected' => 'string',
            'email' => 'string',
            'interval_sec' => 'int32',
            'enabled' => 'in 0,1',
            'nx' => 'in 0,1',
            'include_ipv6' => 'in 0,1'
        ]);
    }

    protected function checkPermissions(): bool {
        return $this->getUserType() >= USER_TYPE_ZABBIX_USER;
    }

    protected function doAction(): void {
        $domain = trim((string) $this->getInput('domain', ''));
        $rtype = strtoupper(trim((string) $this->getInput('rtype', 'A')));
        $server_ip = trim((string) $this->getInput('server_ip', ''));
        $email = trim((string) $this->getInput('email', ''));
        $name = trim((string) $this->getInput('name', ''));
        $interval = (int) $this->getInput('interval_sec', 3);
        if ($interval < 1) {
            $interval = 3;
        }
        if ($interval > 3600) {
            $interval = 3600;
        }

        $error = '';
        if (!preg_match('/^[A-Za-z0-9._-]{1,253}$/', $domain)) {
            $error = '域名格式不合法';
        }
        elseif (!in_array($rtype, ['A', 'AAAA', 'CNAME', 'MX', 'TXT', 'NS', 'SOA'], true)) {
            $error = '不支持的记录类型';
        }
        elseif ($server_ip !== '' && !filter_var($server_ip, FILTER_VALIDATE_IP)) {
            $error = '权威 DNS IP 不合法';
        }
        elseif ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = '收件邮箱不合法';
        }

        if ($error !== '') {
            echo json_encode(['ok' => false, 'error' => $error], JSON_UNESCAPED_UNICODE);
            exit;
        }

        if ($name === '') {
            $name = $domain.' '.$rtype;
        }

        TaskDb::install();
        $duplicate = TaskDb::findDuplicate(
            $domain,
            $rtype,
            $server_ip,
            (int) $this->getInput('task_id', 0)
        );
        if ($duplicate) {
            echo json_encode([
                'ok' => false,
                'error' => '相同域名/类型/权威 IP 的任务已存在：'.$duplicate['name'].'（#'.$duplicate['task_id'].'）'
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $result = TaskDb::saveTask([
            'task_id' => (int) $this->getInput('task_id', 0),
            'name' => $name,
            'domain' => $domain,
            'rtype' => $rtype,
            'server_ip' => $server_ip,
            'expected' => trim((string) $this->getInput('expected', '')),
            'nx' => (int) $this->getInput('nx', 0),
            'include_ipv6' => (int) $this->getInput('include_ipv6', 0),
            'interval_sec' => $interval,
            'email' => $email,
            'enabled' => (int) $this->getInput('enabled', 0)
        ]);

        echo json_encode(['ok' => true, 'task_id' => $result['task_id']], JSON_UNESCAPED_UNICODE);
        exit;
    }
}
