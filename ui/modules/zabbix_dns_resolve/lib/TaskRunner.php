<?php

namespace Modules\ZabbixDnsResolve\Lib;

/**
 * Shared task execution logic used by both the web AJAX endpoint and the
 * background CLI runner. Alerts are claimed atomically in the DB so two
 * executors (page + runner) cannot both send the same failure mail.
 */
class TaskRunner {

    public const ALERT_COOLDOWN = 600;

    public static function runAll(bool $force = false, int $only_id = 0): array {
        TaskDb::install();

        $config = TaskDb::zabbixMailConfig();
        $default_recipient = TaskDb::zabbixDefaultRecipient();
        $tasks = TaskDb::getTasks();
        $now = time();
        $checked_at = date('H:i:s');
        $out = [];
        $failing = 0;

        $mail_configured = trim((string) ($config['mail_host'] ?? '')) !== ''
            && trim((string) ($config['mail_from'] ?? $config['mail_user'] ?? '')) !== '';

        foreach ($tasks as $task) {
            if ($only_id > 0 && (int) $task['task_id'] !== $only_id) {
                continue;
            }
            if ($only_id === 0 && (int) $task['enabled'] !== 1) {
                continue;
            }

            $interval = max(1, (int) ($task['interval_sec'] ?? 3));
            if (!$force && $only_id === 0 && ($now - (int) $task['last_check']) < $interval) {
                continue;
            }

            $result = DnsChecker::run(
                (string) $task['domain'],
                (string) $task['rtype'],
                (string) $task['server_ip'],
                (string) $task['expected'],
                (bool) $task['nx'],
                (bool) $task['include_ipv6']
            );

            $ok = $result['error'] === '' && $result['all_ok'] === true;
            $detail = self::buildDetail($result, $ok);
            $previous_status = $task['last_status'] === null ? null : (int) $task['last_status'];
            $previous_streak = (int) ($task['fail_streak'] ?? 0);
            $new_streak = $ok ? 0 : $previous_streak + 1;

            TaskDb::setStatus((int) $task['task_id'], $ok, $detail, $now, $new_streak);
            $alert_sent = false;
            $alert_error = '';

            if (!$ok) {
                $failing++;
                $recipient = trim((string) $task['email']) !== ''
                    ? trim((string) $task['email'])
                    : $default_recipient;

                if ($mail_configured && $recipient !== '' && $new_streak >= 2) {
                    // Only alert after the task failed in two consecutive cycles.
                    // A single UDP loss is shown in the UI but does not page anyone.
                    if (TaskDb::claimAlert((int) $task['task_id'], $now, self::ALERT_COOLDOWN)) {
                        $subject = '[DNS解析失败] '.$task['name'].' '.$task['domain'].' '.$task['rtype'];
                        $body = self::buildMailBody($task, $result);
                        $mail = Mailer::send($config, $recipient, $subject, $body);
                        if ($mail['ok']) {
                            $alert_sent = true;
                        }
                        else {
                            $alert_error = $mail['error'];
                        }
                    }
                    else {
                        $alert_error = '告警冷却中（10 分钟内只发一次）';
                    }
                }
            }

            // Record only meaningful events: first observation, confirmed failure
            // (streak reaches 2), recovery from a confirmed failure, and real alerts.
            // A single UDP flap does not pollute the history.
            $cooldown_msg = '告警冷却中（10 分钟内只发一次）';
            $real_alert_error = $alert_error !== '' && $alert_error !== $cooldown_msg;
            $log_event = $previous_status === null
                || (!$ok && $new_streak === 2)
                || ($ok && $previous_streak >= 2)
                || $alert_sent
                || $real_alert_error;
            if ($log_event) {
                TaskDb::logHistory($task, $ok, $detail, $now, $alert_sent, $alert_error);
            }

            $out[] = [
                'task_id' => (int) $task['task_id'],
                'ok' => $ok,
                'detail' => $detail,
                'last_check' => $now,
                'last_check_hms' => $checked_at,
                'fail_streak' => $new_streak,
                'alert_sent' => $alert_sent,
                'alert_error' => $alert_error
            ];
        }

        return [
            'checked_at' => $checked_at,
            'failing' => $failing,
            'mail_configured' => $mail_configured,
            'tasks' => $out
        ];
    }

    private static function buildDetail(array $result, bool $ok): string {
        if ($result['error'] !== '') {
            return $result['error'];
        }
        if ($ok) {
            $count = count($result['results']);
            return 'rcode=NOERROR; authorities='.$count.'; consistent='.
                ($result['consistent'] === null ? 'n/a' : ($result['consistent'] ? 'yes' : 'no'));
        }

        $parts = [];
        foreach ($result['results'] as $row) {
            if (!$row['ok']) {
                $parts[] = $row['ns'].'('.$row['ip'].') '.
                    ($row['rcode'] !== '' ? $row['rcode'].' ' : '').$row['detail'];
            }
        }
        return implode('; ', $parts) ?: 'FAIL';
    }

    private static function buildMailBody(array $task, array $result): string {
        $lines = [];
        $lines[] = 'DNS 定时任务失败';
        $lines[] = '';
        $lines[] = '任务: '.$task['name'];
        $lines[] = '目标: '.$task['domain'].' '.($task['nx'] ? 'NX ' : $task['rtype']);
        $lines[] = '权威: '.($task['server_ip'] !== '' ? $task['server_ip'] : '自动发现 NS');
        $lines[] = '检查时间: '.date('Y-m-d H:i:s');
        $lines[] = '';
        $lines[] = '明细:';

        if ($result['error'] !== '') {
            $lines[] = '- '.$result['error'];
        }
        else {
            foreach ($result['results'] as $row) {
                $lines[] = '- '.$row['ns'].' ('.$row['ip'].'): rcode='.
                    ($row['rcode'] !== '' ? $row['rcode'] : 'NO-RESPONSE').
                    '; '.$row['detail'];
            }
        }

        $lines[] = '';
        $lines[] = '由 Zabbix DNS 定时任务后台执行器自动发送。';
        return implode("\n", $lines);
    }
}
