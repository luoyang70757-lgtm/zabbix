<?php

namespace Modules\ZabbixDnsResolve\Lib;

/**
 * Minimal DNS client for the demo page.
 *
 * - query(): UDP query to a specific server IP, RD=0 (no recursion), parses the
 *   answer section including compressed names.
 * - discoverAuthorities(): uses the system resolver only to find NS names and
 *   their IPs; content queries still go directly to each authoritative IP.
 */
class DnsClient {

    private const TYPES = [
        'A' => 1,
        'NS' => 2,
        'CNAME' => 5,
        'SOA' => 6,
        'MX' => 15,
        'TXT' => 16,
        'AAAA' => 28
    ];

    private const TYPE_NAMES = [
        1 => 'A', 2 => 'NS', 5 => 'CNAME', 6 => 'SOA', 12 => 'PTR',
        15 => 'MX', 16 => 'TXT', 28 => 'AAAA', 33 => 'SRV', 41 => 'OPT'
    ];

    private const RCODES = [
        0 => 'NOERROR',
        1 => 'FORMERR',
        2 => 'SERVFAIL',
        3 => 'NXDOMAIN',
        4 => 'NOTIMP',
        5 => 'REFUSED'
    ];

    public static function supportedTypes(): array {
        return array_keys(self::TYPES);
    }

    /**
     * Query one authoritative server.
     *
     * @return array{rcode:string,aa:bool,answers:array,error:string}
     */
    /**
     * Query one authoritative server. UDP loss is common, so each target
     * gets up to two attempts before it is reported as a failure.
     *
     * @return array{rcode:string,aa:bool,answers:array,error:string}
     */
    public static function query(string $ip, string $domain, string $rtype, float $timeout = 1.2): array {
        $last = ['rcode' => '', 'aa' => false, 'answers' => [], 'error' => 'no attempt'];

        // UDP is fast but lossy; try it twice, then fall back to TCP.
        for ($attempt = 0; $attempt < 2; $attempt++) {
            $last = self::queryOnce($ip, $domain, $rtype, $timeout, 'udp');
            if ($last['error'] === '') {
                return $last;
            }
        }

        if ($last['error'] !== '') {
            $last = self::queryOnce($ip, $domain, $rtype, max($timeout, 2.0), 'tcp');
        }

        return $last;
    }

    private static function queryOnce(string $ip, string $domain, string $rtype, float $timeout, string $protocol = 'udp'): array {
        $rtype = strtoupper(trim($rtype));
        $qtype = self::TYPES[$rtype] ?? 1;
        $id = random_int(0, 65535);

        $packet = pack('nnnnnn', $id, 0x0000, 1, 0, 0, 0); // RD=0
        foreach (explode('.', strtolower(trim($domain, '.'))) as $label) {
            if ($label === '') {
                continue;
            }
            $packet .= chr(strlen($label)).$label;
        }
        $packet .= "\0".pack('nn', $qtype, 1);

        $errno = 0;
        $errstr = '';
        $host = (strpos($ip, ':') !== false) ? '['.$ip.']' : $ip;
        $transport = ($protocol === 'tcp') ? 'tcp://' : 'udp://';
        $sock = @stream_socket_client($transport.$host.':53', $errno, $errstr, $timeout);
        if (!$sock) {
            return ['rcode' => '', 'aa' => false, 'answers' => [], 'error' => 'connect: '.$errstr];
        }

        stream_set_timeout($sock, (int) ceil($timeout));
        $sent = @fwrite($sock, $packet);
        $resp = @fread($sock, 4096);
        $meta = stream_get_meta_data($sock);
        fclose($sock);

        if ($sent === false || $sent === 0) {
            return ['rcode' => '', 'aa' => false, 'answers' => [], 'error' => 'send failed'];
        }
        if ($resp === false || $resp === '' || !empty($meta['timed_out'])) {
            return ['rcode' => '', 'aa' => false, 'answers' => [], 'error' => 'timeout/no response'];
        }
        if (strlen($resp) < 12) {
            return ['rcode' => '', 'aa' => false, 'answers' => [], 'error' => 'short response'];
        }

        $hdr = unpack('nid/nflags/nqd/nan/nnscount/narcount', substr($resp, 0, 12));
        if (!is_array($hdr)) {
            return ['rcode' => '', 'aa' => false, 'answers' => [], 'error' => 'parse header failed'];
        }

        $flags = $hdr['flags'];
        $rcode = $flags & 0x0F;
        $aa = (bool) ($flags & 0x0400);
        $offset = 12;

        for ($i = 0; $i < $hdr['qd']; $i++) {
            self::readName($resp, $offset);
            $offset += 4;
        }

        $answers = [];
        $total = $hdr['an'];

        for ($i = 0; $i < $total && $offset < strlen($resp); $i++) {
            $name = self::readName($resp, $offset);
            if ($offset + 10 > strlen($resp)) {
                break;
            }

            $rr = unpack('ntype/nclass/Nttl/nrdlen', substr($resp, $offset, 10));
            if (!is_array($rr)) {
                break;
            }
            $offset += 10;

            $rdata_start = $offset;
            $rdlen = $rr['rdlen'];
            if ($rdata_start + $rdlen > strlen($resp)) {
                break;
            }

            $answers[] = [
                'name' => $name,
                'type' => self::TYPE_NAMES[$rr['type']] ?? (string) $rr['type'],
                'ttl' => $rr['ttl'],
                'data' => self::parseRdata($resp, $rr['type'], $rdata_start, $rdlen)
            ];
            $offset += $rdlen;
        }

        return [
            'rcode' => self::RCODES[$rcode] ?? ('RCODE'.$rcode),
            'aa' => $aa,
            'answers' => $answers,
            'error' => ''
        ];
    }

    /**
     * Discover NS names and their A/AAAA addresses via the system resolver.
     * This is only used for target discovery; correctness queries go direct.
     *
     * @return array<int,array{ns:string,ip:string}>
     */
    public static function discoverAuthorities(string $domain): array {
        // Short-lived cache: the 3-second page check must not re-run NS discovery
        // on every request. Only a complete discovery is cached; a partial
        // result (one NS temporarily failing A/AAAA lookup) is not reused.
        $cache = '/tmp/zabbix-dns-resolve-auth-'.md5(strtolower(trim($domain))).'.json';
        if (is_readable($cache) && (time() - filemtime($cache)) < 300) {
            $cached = json_decode((string) @file_get_contents($cache), true);
            if (is_array($cached) && !empty($cached['complete']) && isset($cached['entries'])
                    && is_array($cached['entries'])) {
                return $cached['entries'];
            }
        }

        $ns_records = @dns_get_record($domain, DNS_NS);
        if (!is_array($ns_records) || !$ns_records) {
            return [];
        }

        $out = [];
        $complete = true;

        foreach ($ns_records as $ns) {
            $nsname = $ns['target'] ?? ($ns['ns'] ?? '');
            if ($nsname === '') {
                continue;
            }
            $nsname = rtrim($nsname, '.');

            $ips = [];
            for ($attempt = 0; $attempt < 2 && !$ips; $attempt++) {
                $a = @dns_get_record($nsname, DNS_A);
                if (is_array($a)) {
                    foreach ($a as $rec) {
                        if (!empty($rec['ip'])) {
                            $ips[] = $rec['ip'];
                        }
                    }
                }
                $aaaa = @dns_get_record($nsname, DNS_AAAA);
                if (is_array($aaaa)) {
                    foreach ($aaaa as $rec) {
                        if (!empty($rec['ipv6'])) {
                            $ips[] = $rec['ipv6'];
                        }
                    }
                }
                $ips = array_values(array_unique($ips));
            }

            if (!$ips) {
                $complete = false;
                continue;
            }

            foreach ($ips as $ip) {
                $out[] = ['ns' => $nsname, 'ip' => $ip];
            }
        }

        if ($out && $complete) {
            @file_put_contents($cache, json_encode(['complete' => true, 'entries' => $out]), LOCK_EX);
        }

        return $out;
    }

    public static function normalizeValue(string $value): string {
        $value = trim($value);
        $value = trim($value, '"');
        $value = strtolower($value);
        $value = preg_replace('/[ \t]+/', ' ', $value) ?? $value;
        return rtrim($value, '.');
    }

    /**
     * @return array{missing:array,unexpected:array}
     */
    public static function compareSets(array $expected, array $actual): array {
        $norm = static function (array $list): array {
            $result = [];
            foreach ($list as $v) {
                $v = self::normalizeValue((string) $v);
                if ($v !== '') {
                    $result[$v] = true;
                }
            }
            return array_keys($result);
        };

        $e = $norm($expected);
        $a = $norm($actual);

        return [
            'missing' => array_values(array_diff($e, $a)),
            'unexpected' => array_values(array_diff($a, $e))
        ];
    }

    private static function readName(string $data, int &$offset, int $depth = 0): string {
        if ($depth > 10) {
            return '';
        }

        $labels = [];
        $len = strlen($data);

        while ($offset < $len) {
            $l = ord($data[$offset]);

            if ($l === 0) {
                $offset++;
                break;
            }

            if (($l & 0xC0) === 0xC0) {
                if ($offset + 1 >= $len) {
                    break;
                }
                $ptr = (($l & 0x3F) << 8) | ord($data[$offset + 1]);
                $offset += 2;
                $save = $offset;
                $offset = $ptr;
                $rest = self::readName($data, $offset, $depth + 1);
                $offset = $save;
                if ($rest !== '') {
                    $labels[] = $rest;
                }
                break;
            }

            $offset++;
            if ($offset + $l > $len) {
                break;
            }
            $labels[] = substr($data, $offset, $l);
            $offset += $l;
        }

        $name = implode('.', $labels);
        return rtrim($name, '.');
    }

    private static function parseRdata(string $data, int $type, int $start, int $len): string {
        $raw = substr($data, $start, $len);

        switch ($type) {
            case 1: // A
                return strlen($raw) === 4 ? inet_ntop($raw) : bin2hex($raw);

            case 28: // AAAA
                return strlen($raw) === 16 ? inet_ntop($raw) : bin2hex($raw);

            case 2: // NS
            case 5: // CNAME
            case 12: // PTR
                $offset = $start;
                return self::readName($data, $offset);

            case 15: // MX
                if ($len < 3) {
                    return bin2hex($raw);
                }
                $pref = unpack('n', substr($raw, 0, 2))[1] ?? 0;
                $offset = $start + 2;
                return $pref.' '.self::readName($data, $offset);

            case 16: // TXT
                $offset = 0;
                $parts = [];
                while ($offset < $len) {
                    $chunk_len = ord($raw[$offset]);
                    $offset++;
                    if ($chunk_len === 0 || $offset + $chunk_len > $len) {
                        break;
                    }
                    $parts[] = substr($raw, $offset, $chunk_len);
                    $offset += $chunk_len;
                }
                return implode(' ', $parts);

            case 6: // SOA
                $offset = $start;
                $mname = self::readName($data, $offset);
                $rname = self::readName($data, $offset);
                if ($offset + 20 <= strlen($data)) {
                    $vals = unpack('Nserial/Nrefresh/Nretry/Nexpire/Nminimum', substr($data, $offset, 20));
                    if (is_array($vals)) {
                        return $mname.' '.$rname.' '.$vals['serial'].' '.$vals['refresh'].' '.
                            $vals['retry'].' '.$vals['expire'].' '.$vals['minimum'];
                    }
                }
                return $mname.' '.$rname;

            default:
                return bin2hex($raw);
        }
    }
}
