<?php

namespace Modules\ZabbixDnsResolve\Actions;

require_once dirname(__DIR__).'/lib/TaskDb.php';
require_once dirname(__DIR__).'/lib/Mailer.php';

use CController;
use Modules\ZabbixDnsResolve\Lib\TaskDb;
use Modules\ZabbixDnsResolve\Lib\Mailer;

/**
 * Send a test mail using the SMTP settings of Zabbix's Email media type.
 * No module-local SMTP configuration is used.
 */
class MailTest extends CController {

    public function init(): void {
        if (method_exists($this, 'disableCsrfValidation')) {
            $this->disableCsrfValidation();
        }
        elseif (method_exists($this, 'disableSIDvalidation')) {
            $this->disableSIDvalidation();
        }
    }

    protected function checkInput(): bool {
        return $this->validateInput(['to' => 'string']);
    }

    protected function checkPermissions(): bool {
        return $this->getUserType() >= USER_TYPE_ZABBIX_USER;
    }

    protected function doAction(): void {
        TaskDb::install();

        $config = TaskDb::zabbixMailConfig();
        if (!$config) {
            echo json_encode(['ok' => false, 'error' => '未找到 Zabbix Email 媒体类型'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $to = trim((string) $this->getInput('to', ''));
        if ($to === '') {
            $to = TaskDb::zabbixDefaultRecipient();
        }
        if ($to === '') {
            echo json_encode(['ok' => false, 'error' => '没有可用的收件邮箱（请在任务里填写告警邮箱，或在 Zabbix 用户媒介中配置 Email 地址）'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $result = Mailer::send(
            $config,
            $to,
            '[测试] Zabbix DNS 定时任务邮件告警',
            "这是一封测试邮件。\n\n如果你收到它，说明 DNS 定时任务的失败告警可以正常发送。"
        );

        echo json_encode($result, JSON_UNESCAPED_UNICODE);
        exit;
    }
}
