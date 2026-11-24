<?php

namespace Modules\ZabbixDnsResolve\Lib;

/**
 * Minimal SMTP client (SSL or STARTTLS, optional AUTH LOGIN).
 * No external dependencies; enough for the DNS task failure alerts.
 */
class Mailer {

    public static function send(array $cfg, string $to, string $subject, string $body): array {
        $host = trim((string) ($cfg['mail_host'] ?? ''));
        $port = (int) ($cfg['mail_port'] ?? 465);
        $secure = strtolower(trim((string) ($cfg['mail_secure'] ?? 'ssl')));
        $user = trim((string) ($cfg['mail_user'] ?? ''));
        $pass = (string) ($cfg['mail_pass'] ?? '');
        $from = trim((string) ($cfg['mail_from'] ?? ''));
        if ($from === '') {
            $from = $user;
        }
        $helo = trim((string) ($cfg['mail_helo'] ?? '')) ?: 'zabbix-dns-resolve';

        if ($host === '') {
            return ['ok' => false, 'error' => 'SMTP 主机未配置'];
        }
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return ['ok' => false, 'error' => '收件邮箱不合法'];
        }
        if (!filter_var($from, FILTER_VALIDATE_EMAIL)) {
            return ['ok' => false, 'error' => '发件邮箱不合法'];
        }

        $transport = ($secure === 'ssl') ? 'ssl://' : 'tcp://';
        $context = stream_context_create([
            'ssl' => ['verify_peer' => false, 'verify_peer_name' => false, 'allow_self_signed' => true]
        ]);

        $errno = 0;
        $errstr = '';
        $sock = @stream_socket_client($transport.$host.':'.$port, $errno, $errstr, 10, STREAM_CLIENT_CONNECT, $context);
        if (!$sock) {
            return ['ok' => false, 'error' => '连接 SMTP 失败: '.$errstr];
        }

        stream_set_timeout($sock, 10);

        $read = static function () use ($sock): array {
            $lines = [];
            $code = 0;
            $deadline = time() + 10;
            while (!feof($sock) && time() < $deadline) {
                $line = fgets($sock, 515);
                if ($line === false) {
                    break;
                }
                $line = rtrim($line, "\r\n");
                $lines[] = $line;
                if (preg_match('/^(\d{3})([ -])/', $line, $m)) {
                    $code = (int) $m[1];
                    if ($m[2] === ' ') {
                        break;
                    }
                }
            }
            return [$code, implode("\n", $lines)];
        };

        $send = static function (string $data) use ($sock): void {
            fwrite($sock, $data);
        };

        try {
            [$code, $text] = $read();
            if ($code !== 220) {
                throw new \RuntimeException('SMTP greeting failed: '.$text);
            }

            $send("EHLO ".$helo."\r\n");
            [$code, $text] = $read();
            if ($code !== 250) {
                throw new \RuntimeException('EHLO failed: '.$text);
            }

            if ($secure === 'tls') {
                $send("STARTTLS\r\n");
                [$code, $text] = $read();
                if ($code !== 220) {
                    throw new \RuntimeException('STARTTLS failed: '.$text);
                }
                $ok = stream_socket_enable_crypto($sock, true, STREAM_CRYPTO_METHOD_TLS_CLIENT);
                if (!$ok) {
                    throw new \RuntimeException('TLS negotiation failed');
                }
                $send("EHLO ".$helo."\r\n");
                [$code, $text] = $read();
                if ($code !== 250) {
                    throw new \RuntimeException('EHLO after STARTTLS failed: '.$text);
                }
            }

            if ($user !== '') {
                $send("AUTH LOGIN\r\n");
                [$code, $text] = $read();
                if ($code !== 334) {
                    throw new \RuntimeException('AUTH LOGIN not accepted: '.$text);
                }
                $send(base64_encode($user)."\r\n");
                [$code, $text] = $read();
                if ($code !== 334) {
                    throw new \RuntimeException('SMTP username rejected: '.$text);
                }
                $send(base64_encode($pass)."\r\n");
                [$code, $text] = $read();
                if ($code !== 235) {
                    throw new \RuntimeException('SMTP auth failed: '.$text);
                }
            }

            $send('MAIL FROM:<'.$from.">\r\n");
            [$code, $text] = $read();
            if ($code !== 250) {
                throw new \RuntimeException('MAIL FROM failed: '.$text);
            }

            $send('RCPT TO:<'.$to.">\r\n");
            [$code, $text] = $read();
            if (!in_array($code, [250, 251], true)) {
                throw new \RuntimeException('RCPT TO failed: '.$text);
            }

            $send("DATA\r\n");
            [$code, $text] = $read();
            if ($code !== 354) {
                throw new \RuntimeException('DATA failed: '.$text);
            }

            $subject_encoded = '=?UTF-8?B?'.base64_encode($subject).'?=';
            $headers =
                'From: '.$subject_encoded.' <'.$from.">\r\n".
                'To: <'.$to.">\r\n".
                'Subject: '.$subject_encoded."\r\n".
                'Date: '.date('r')."\r\n".
                'MIME-Version: 1.0'."\r\n".
                'Content-Type: text/plain; charset=UTF-8'."\r\n".
                'Content-Transfer-Encoding: base64'."\r\n";

            $encoded_body = chunk_split(base64_encode($body), 76, "\r\n");
            $send($headers."\r\n".$encoded_body."\r\n.\r\n");

            [$code, $text] = $read();
            if ($code !== 250) {
                throw new \RuntimeException('Message rejected: '.$text);
            }

            $send("QUIT\r\n");
            fclose($sock);
            return ['ok' => true, 'error' => ''];
        }
        catch (\Throwable $e) {
            @fclose($sock);
            return ['ok' => false, 'error' => $e->getMessage()];
        }
    }
}
