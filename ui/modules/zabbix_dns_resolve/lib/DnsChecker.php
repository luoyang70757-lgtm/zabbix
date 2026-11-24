<?php

namespace Modules\ZabbixDnsResolve\Lib;

/**
 * Shared DNS check runner used by the page action and the 3-second AJAX action.
 */
class DnsChecker {

    /**
     * @return array{error:string,results:array,consistent:?bool,all_ok:?bool}
     */
    public static function run(string $domain, string $rtype, string $server, string $expected_raw,
            bool $nx, bool $ipv6): array {

        $out = [
            'error' => '',
            'results' => [],
            'consistent' => null,
            'all_ok' => null
        ];

        $domain = trim($domain);
        $rtype = strtoupper(trim($rtype));

        if (!preg_match('/^[A-Za-z0-9._-]{1,253}$/', $domain)) {
            $out['error'] = _('域名格式不合法');
            return $out;
        }
        if (!in_array($rtype, DnsClient::supportedTypes(), true)) {
            $out['error'] = _('不支持的记录类型');
            return $out;
        }

        // Targets: manual server IP or auto-discovered authoritative NS.
        $servers = [];
        if ($server !== '') {
            if (!filter_var($server, FILTER_VALIDATE_IP)) {
                $out['error'] = _('权威 DNS IP 不合法');
                return $out;
            }
            $servers[] = ['ns' => _('手动指定'), 'ip' => $server];
        }
        else {
            $servers = DnsClient::discoverAuthorities($domain);
            if (!$ipv6) {
                $servers = array_values(array_filter($servers, static function (array $s): bool {
                    return (bool) filter_var($s['ip'], FILTER_VALIDATE_IP, FILTER_FLAG_IPV4);
                }));
            }
            if (!$servers) {
                $out['error'] = _('无法自动发现权威 NS，请手动填写权威 DNS IP');
                return $out;
            }
        }

        $expected = preg_split('/[,\n]+/', $expected_raw) ?: [];
        $expected = array_values(array_filter(array_map('trim', $expected), 'strlen'));

        $results = [];
        $sets = [];

        foreach ($servers as $srv) {
            $query_type = $nx ? 'A' : $rtype;
            $q = DnsClient::query($srv['ip'], $domain, $query_type, 1.2);

            $matching = [];
            foreach ($q['answers'] as $answer) {
                if (strtoupper($answer['type']) === $query_type) {
                    $matching[] = $answer;
                }
            }

            $actual = array_map(static function (array $a): string {
                return $a['data'];
            }, $matching);

            $ttl = null;
            foreach ($matching as $answer) {
                $ttl = $ttl === null ? (int) $answer['ttl'] : min($ttl, (int) $answer['ttl']);
            }

            $ok = false;
            $detail = '';

            if ($q['error'] !== '') {
                $detail = $q['error'];
            }
            elseif ($nx) {
                $ok = ($q['rcode'] === 'NXDOMAIN');
                $detail = $ok
                    ? _('NXDOMAIN（符合预期）')
                    : _s('预期 NXDOMAIN，实际 %1$s', $q['rcode']);
            }
            else {
                $cmp = DnsClient::compareSets($expected, $actual);
                $ok = ($q['rcode'] === 'NOERROR');
                if ($expected !== []) {
                    $ok = $ok && !$cmp['missing'] && !$cmp['unexpected'];
                }
                else {
                    $ok = $ok && count($actual) > 0;
                }
                $parts = ['rcode='.$q['rcode']];
                if ($expected !== []) {
                    if ($cmp['missing']) {
                        $parts[] = 'missing='.implode(';', $cmp['missing']);
                    }
                    if ($cmp['unexpected']) {
                        $parts[] = 'unexpected='.implode(';', $cmp['unexpected']);
                    }
                }
                else {
                    $parts[] = 'answers='.count($actual);
                }
                if ($q['rcode'] === 'NOERROR' && !$actual) {
                    $parts[] = 'empty answer';
                }
                $detail = implode('; ', $parts);
            }

            $normalized = [];
            foreach ($actual as $value) {
                $normalized[] = DnsClient::normalizeValue((string) $value);
            }
            $normalized = array_values(array_unique(array_filter($normalized, 'strlen')));
            sort($normalized, SORT_STRING);

            if ($q['error'] === '' && !$nx) {
                $sets[] = implode(';', $normalized);
            }

            $results[] = [
                'ns' => $srv['ns'],
                'ip' => $srv['ip'],
                'rcode' => $q['rcode'],
                'aa' => $q['aa'],
                'ttl' => $ttl,
                'answers' => $actual,
                'ok' => $ok,
                'detail' => $detail,
                'error' => $q['error']
            ];
        }

        $out['results'] = $results;

        if (count($sets) > 1) {
            $out['consistent'] = count(array_unique($sets)) === 1;
        }
        elseif (count($sets) === 1) {
            $out['consistent'] = true;
        }

        $out['all_ok'] = $results !== [] && !in_array(false, array_column($results, 'ok'), true);

        return $out;
    }
}
