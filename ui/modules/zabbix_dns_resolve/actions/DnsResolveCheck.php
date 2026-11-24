<?php

namespace Modules\ZabbixDnsResolve\Actions;

require_once dirname(__DIR__).'/lib/DnsClient.php';
require_once dirname(__DIR__).'/lib/DnsChecker.php';

use CController;
use Modules\ZabbixDnsResolve\Lib\DnsChecker;

/**
 * AJAX endpoint used by the page's 3-second auto-check.
 * Returns raw JSON and exits (no layout is rendered).
 */
class DnsResolveCheck extends CController {

    public function init(): void {
        if (method_exists($this, 'disableCsrfValidation')) {
            $this->disableCsrfValidation();
        } elseif (method_exists($this, 'disableSIDvalidation')) {
            $this->disableSIDvalidation();
        }
    }

    protected function checkInput(): bool {
        return $this->validateInput([
            'domain' => 'string',
            'rtype' => 'string',
            'server' => 'string',
            'expected' => 'string',
            'nx' => 'in 0,1',
            'ipv6' => 'in 0,1'
        ]);
    }

    protected function checkPermissions(): bool {
        return $this->getUserType() >= USER_TYPE_ZABBIX_USER;
    }

    protected function doAction(): void {
        $domain = trim((string) $this->getInput('domain', ''));
        $rtype = strtoupper(trim((string) $this->getInput('rtype', 'A')));
        $server = trim((string) $this->getInput('server', ''));
        $expected_raw = trim((string) $this->getInput('expected', ''));
        $nx = ((int) $this->getInput('nx', 0)) === 1;
        $ipv6 = ((int) $this->getInput('ipv6', 0)) === 1;

        if ($domain === '') {
            echo json_encode(['error' => 'domain required'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $result = DnsChecker::run($domain, $rtype, $server, $expected_raw, $nx, $ipv6);
        $result['domain'] = $domain;
        $result['rtype'] = $rtype;
        $result['nx'] = $nx;
        $result['checked_at'] = date('H:i:s');

        echo json_encode($result, JSON_UNESCAPED_UNICODE);
        exit;
    }
}
