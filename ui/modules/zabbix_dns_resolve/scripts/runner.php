<?php
/**
 * DNS 定时任务后台执行器（CLI）。
 *
 * 不依赖浏览器，按每个任务的 interval_sec 执行检查并发送失败告警。
 *
 * 用法：
 *   DNS_DB_HOST=127.0.0.1 DNS_DB_PORT=5433 php runner.php --interval=3
 *
 * 环境变量：
 *   DNS_DB_TYPE / DNS_DB_HOST / DNS_DB_PORT / DNS_DB_NAME / DNS_DB_USER / DNS_DB_PASSWORD
 *   TZ
 */

if (!function_exists('_')) {
    function _($text) { return $text; }
}
if (!function_exists('_s')) {
    function _s($format, ...$args) { return vsprintf($format, $args); }
}

date_default_timezone_set(getenv('TZ') ?: 'Asia/Shanghai');

$DB = [
    'TYPE' => getenv('DNS_DB_TYPE') ?: 'POSTGRESQL',
    'SERVER' => getenv('DNS_DB_HOST') ?: '127.0.0.1',
    'PORT' => getenv('DNS_DB_PORT') ?: '5433',
    'DATABASE' => getenv('DNS_DB_NAME') ?: 'zabbix',
    'USER' => getenv('DNS_DB_USER') ?: 'zabbix',
    'PASSWORD' => getenv('DNS_DB_PASSWORD') ?: 'zabbix',
    'SCHEMA' => ''
];

require_once __DIR__.'/../lib/TaskDb.php';
require_once __DIR__.'/../lib/DnsClient.php';
require_once __DIR__.'/../lib/DnsChecker.php';
require_once __DIR__.'/../lib/Mailer.php';
require_once __DIR__.'/../lib/TaskRunner.php';

use Modules\ZabbixDnsResolve\Lib\TaskDb;
use Modules\ZabbixDnsResolve\Lib\TaskRunner;

$interval = 3;
foreach ($argv as $arg) {
    if (preg_match('/^--interval=(\d+)$/', $arg, $m)) {
        $interval = max(1, (int) $m[1]);
    }
}

fwrite(STDOUT, '['.date('Y-m-d H:i:s')."] dns task runner started (interval={$interval}s)\n");

$installed = false;
while (!$installed) {
    try {
        TaskDb::install();
        $installed = true;
    }
    catch (\Throwable $e) {
        fwrite(STDERR, '['.date('Y-m-d H:i:s').'] install/db error: '.$e->getMessage()."\n");
        sleep(5);
    }
}

while (true) {
    try {
        // Heartbeat lets the web page know a background executor is active.
        TaskDb::saveConfig(['runner_heartbeat' => time()]);

        $result = TaskRunner::runAll(false, 0);
        $checked = count($result['tasks']);

        if ($checked > 0 || $result['failing'] > 0) {
            fwrite(STDOUT, '['.date('Y-m-d H:i:s')."] checked={$checked} failing={$result['failing']}\n");
        }
    }
    catch (\Throwable $e) {
        fwrite(STDERR, '['.date('Y-m-d H:i:s').'] run error: '.$e->getMessage()."\n");
    }

    sleep($interval);
}
