<?php
/**
 * SNMP 发现服务
 *
 * 从 zabbix_discovery-neighbors 移植的核心 SNMP 操作：
 *   - SNMP Walk 封装（超时 2 秒，零重试）
 *   - LLDP/CDP/EDP 三种协议发现
 *   - Hex-STRING 解码
 *   - ifName/ifDescr 端口映射
 *   - 分发设备识别（交换机/路由器 vs 终端）
 */

namespace Modules\ZabbixNetworkTopology\Lib;

class SnmpDiscoveryService {

    private float $last_walk_duration = 0.0;
    private bool $last_walk_success = false;

    public function getLastWalkDuration(): float {
        return $this->last_walk_duration;
    }

    public function getLastWalkSuccess(): bool {
        return $this->last_walk_success;
    }

    private function log(string $message): void {
        error_log('[NetworkTopology] ' . $message);
    }

    /**
     * 判断邻居是分发设备（交换机/路由器）还是终端设备
     */
    public function isDistributionDevice(string $name, string $port): bool {
        $name_lower = strtolower($name);
        $port_lower = strtolower($port);

        // MAC 地址 → 终端设备
        if (preg_match('/([0-9a-fA-F]{2}[:-]){5}[0-9a-fA-F]{2}/', $port)) {
            return false;
        }

        // 名称含 switch/router/gateway 关键字 → 分发设备
        if (preg_match('/\b(sw\d*|switch|router|rtr|gw|route|hub)\b/', $name_lower) || preg_match('/-sw\d*/', $name_lower)) {
            return true;
        }

        // 端口名符合交换机端口格式
        if (preg_match('/(gigabit|fastethernet|ethernet|tgigabit|ten-gigabit|xe-|ge-|fa\d+\/\d+|gi\d+\/\d+|slot|unit\s*\d+)/', $port_lower)) {
            if (!preg_match('/(eth0|wlan0|lan|wan|port\s*1\b|port1\b)/', $port_lower)) {
                return true;
            }
        }

        return false;
    }

    /**
     * 执行 SNMP Walk，安全抑制 PHP 警告
     */
    public function snmpWalk(string $ip, string $community, string $oid, int $version): array {
        $timeout = 2000000; // 2 秒
        $retries = 0;
        $walk_data = false;
        $walk_start = microtime(true);

        try {
            if ($version == 1) {
                if (function_exists('snmprealwalk')) {
                    $walk_data = @snmprealwalk($ip, $community, $oid, $timeout, $retries);
                }
            } else {
                if (function_exists('snmp2_real_walk')) {
                    $walk_data = @snmp2_real_walk($ip, $community, $oid, $timeout, $retries);
                } elseif (function_exists('snmprealwalk')) {
                    $walk_data = @snmprealwalk($ip, $community, $oid, $timeout, $retries);
                }
            }
        } catch (\Throwable $e) {
            $this->last_walk_duration = microtime(true) - $walk_start;
            $this->last_walk_success = false;
            return [];
        }

        $duration = microtime(true) - $walk_start;
        $this->last_walk_duration = $duration;

        if ($walk_data === false) {
            $this->last_walk_success = false;
            return [];
        }

        $this->last_walk_success = true;
        $this->log(sprintf("snmpWalk: OID %s on %s — %d lines in %.4fs", $oid, $ip, count($walk_data), $duration));

        $results = [];
        try {
            foreach ($walk_data as $key => $val) {
                $normalized_key = ltrim((string)$key, '.');
                $val = trim((string)$val, '" ');
                $val = $this->decodeHexSnmpString($val);
                if (function_exists('mb_convert_encoding')) {
                    $val = mb_convert_encoding($val, 'UTF-8', 'UTF-8, ISO-8859-1, ASCII');
                }
                $results[$normalized_key] = $val;
            }
        } catch (\Throwable $e) {
            // skip parse errors
        }

        return $results;
    }

    /**
     * 解码 SNMP Hex-STRING 格式
     * "53 4D 45 44 2D 53 57 30 31 00 00" → "SMED-SW01"
     */
    public function decodeHexSnmpString(string $val): string {
        $val = trim($val, '" ');
        $is_hex_prefixed = (bool)preg_match('/^(Hex-STRING|Hex-String|HEX-STRING):\s*/i', $val);
        $val = preg_replace('/^(Hex-STRING|Hex-String|HEX-STRING|STRING):\s*/i', '', $val);
        $val = trim($val);

        $is_hex = $is_hex_prefixed || (bool)preg_match('/^([a-fA-F0-9]{2}[ \s:-]+)+[a-fA-F0-9]{2}$/', $val);
        if (!$is_hex) {
            return $val;
        }

        $clean_hex = preg_replace('/[^a-fA-F0-9]/', '', $val);
        $clean_hex_len = strlen($clean_hex);

        if ($clean_hex_len > 0 && $clean_hex_len % 2 === 0 && preg_match('/^[a-fA-F0-9\s:-]+$/', $val)) {
            $binary = @pack('H*', $clean_hex);
            if ($binary !== false) {
                $decoded = trim($binary, "\x00\r\n\t ");
                $len = strlen($decoded);
                if ($len > 0) {
                    $is_safe_ascii = (bool)preg_match('/^[a-zA-Z0-9\-_.\/\(\)\s\:]+$/', $decoded);
                    if ($is_safe_ascii) return $decoded;
                    if ($clean_hex_len === 12) return strtoupper(implode(':', str_split($clean_hex, 2)));
                    if ($clean_hex_len <= 8) return (string)hexdec($clean_hex);
                    $printable = preg_match_all('/[\x20-\x7E\x0A\x0D]/', $decoded);
                    if ($printable / $len > 0.75) return $decoded;
                }
            }
        }
        return $val;
    }

    /**
     * 读取设备接口名（ifName/ifDescr）映射
     */
    public function getInterfaceMap(string $ip, string $community, int $version): array {
        $if_names = $this->snmpWalk($ip, $community, '1.3.6.1.2.1.31.1.1.1.1', $version);
        if (empty($if_names)) {
            $this->log("getInterfaceMap: ifName empty, fallback to ifDescr");
            $if_names = $this->snmpWalk($ip, $community, '1.3.6.1.2.1.2.2.1.2', $version);
        }

        $if_map = [];
        foreach ($if_names as $key => $val) {
            $parts = explode('.', (string)$key);
            $if_index = end($parts);
            if ($if_index !== false) {
                $if_map[$if_index] = $val;
            }
        }
        return $if_map;
    }

    /**
     * 发现邻居（LLDP → CDP → EDP 依次尝试）
     */
    public function discoverNeighbors(string $ip, string $community, int $version, array $if_map): array {
        $neighbors = $this->discoverLldp($ip, $community, $version, $if_map);
        if (empty($neighbors)) {
            $neighbors = $this->discoverCdp($ip, $community, $version, $if_map);
        }
        if (empty($neighbors)) {
            $neighbors = $this->discoverEdp($ip, $community, $version, $if_map);
        }
        return $neighbors;
    }

    // ────────────── LLDP ──────────────

    private function discoverLldp(string $ip, string $community, int $version, array $if_map): array {
        $neighbors = [];

        $lldp_ports = $this->snmpWalk($ip, $community, '1.0.8802.1.1.2.1.4.1.1.7', $version);
        if (empty($lldp_ports)) return [];

        $lldp_names  = $this->snmpWalk($ip, $community, '1.0.8802.1.1.2.1.4.1.1.9', $version);
        $lldp_chassis = $this->snmpWalk($ip, $community, '1.0.8802.1.1.2.1.4.1.1.5', $version);
        $lldp_descs  = $this->snmpWalk($ip, $community, '1.0.8802.1.1.2.1.4.1.1.8', $version);
        $lldp_ips    = $this->snmpWalk($ip, $community, '1.0.8802.1.1.2.1.4.2.1.3', $version);
        $lldp_loc    = $this->snmpWalk($ip, $community, '1.0.8802.1.1.2.1.3.7.1.3', $version);

        // 本地端口映射 lldpLocPortNum → lldpLocPortId
        $lldp_loc_port_ids = [];
        foreach ($lldp_loc as $key => $val) {
            $parts = explode('.', (string)$key);
            $num = end($parts);
            if ($num !== false) $lldp_loc_port_ids[$num] = $val;
        }

        // 索引化各 LLDP 表
        $indexed = [];
        foreach (['ports' => $lldp_ports, 'names' => $lldp_names, 'chassis' => $lldp_chassis, 'descs' => $lldp_descs] as $key => $data) {
            ${"lldp_{$key}_idx"} = [];
            foreach ($data as $k => $v) {
                $suffix = $this->getLLDPSuffix((string)$k);
                if ($suffix !== '') {
                    $parts = explode('.', $suffix);
                    $norm = implode('.', array_slice($parts, -2));
                    ${"lldp_{$key}_idx"}[$norm] = $v;
                }
            }
        }

        // IP 地址特殊解析
        $lldp_ips_idx = [];
        foreach ($lldp_ips as $key => $val) {
            if (preg_match('/\.8802\.1\.1\.2\.1\.4\.2\.1\.3\.(.+)$/', (string)$key, $m)) {
                $parts = explode('.', $m[1]);
                $cnt = count($parts);
                if ($cnt >= 6) {
                    $subtype = (int)$parts[$cnt - 6];
                    $addr_len = (int)$parts[$cnt - 5];
                    if ($subtype === 1 && $addr_len === 4) {
                        $ip_octets = array_slice($parts, -4);
                        $norm = implode('.', array_slice($parts, 0, $cnt - 6));
                        $lldp_ips_idx[implode('.', array_slice(explode('.', $norm), -2))] = implode('.', $ip_octets);
                    }
                }
            }
        }

        // 收集所有标准后缀
        $norms = [];
        foreach ($lldp_ports as $key => $val) {
            $suffix = $this->getLLDPSuffix((string)$key);
            if ($suffix !== '') {
                $parts = explode('.', $suffix);
                $norms[implode('.', array_slice($parts, -2))] = $parts;
            }
        }

        foreach ($norms as $norm => $parts) {
            $local_port_index = (count($parts) >= 3) ? $parts[1] : ($parts[0] ?? '');
            $neighbor_name = $lldp_names_idx[$norm] ?? '';
            $remote_port   = $lldp_ports_idx[$norm] ?? '';
            $remote_desc   = $lldp_descs_idx[$norm] ?? '';
            $neighbor_ip   = $lldp_ips_idx[$norm] ?? '-';
            $chassis_id    = $lldp_chassis_idx[$norm] ?? '';

            $mac = $this->extractMacAddress($chassis_id) ?? $this->extractMacAddress($remote_port) ?? $this->extractMacAddress($neighbor_name);

            $neighbor_port = $remote_port;
            if ($remote_desc !== '' && $remote_desc !== $remote_port) {
                $neighbor_port .= ' (' . $remote_desc . ')';
            }

            // 本地端口名
            $local_port_name = '';
            if (isset($lldp_loc_port_ids[$local_port_index])) {
                $candidate = $lldp_loc_port_ids[$local_port_index];
                if (preg_match('/^[a-zA-Z0-9\-_.\/\(\)\s\:]+$/', $candidate) && !preg_match('/([0-9a-fA-F]{2}[:-]){5}[0-9a-fA-F]{2}/', $candidate)) {
                    $local_port_name = $candidate;
                }
            }
            if ($local_port_name === '') {
                $local_port_name = $if_map[$local_port_index] ?? $local_port_index;
            }
            $local_port_display = ($local_port_name != $local_port_index) ? "$local_port_name ($local_port_index)" : $local_port_index;

            $display_name = $neighbor_name ?: ($chassis_id ?: '(Desconhecido)');

            $neighbors[] = [
                'protocol' => 'LLDP',
                'local_port' => $local_port_display,
                'neighbor_name' => $display_name,
                'neighbor_ip' => $neighbor_ip,
                'neighbor_port' => $neighbor_port ?: '(Desconhecida)',
                'mac' => $mac,
                'is_distribution' => $this->isDistributionDevice($display_name, $remote_port),
            ];
        }

        return $neighbors;
    }

    // ────────────── CDP ──────────────

    private function discoverCdp(string $ip, string $community, int $version, array $if_map): array {
        $neighbors = [];
        $cdp_names = $this->snmpWalk($ip, $community, '1.3.6.1.4.1.9.9.23.1.2.1.1.6', $version);
        if (empty($cdp_names)) return [];

        $cdp_ports = $this->snmpWalk($ip, $community, '1.3.6.1.4.1.9.9.23.1.2.1.1.7', $version);
        $cdp_ips   = $this->snmpWalk($ip, $community, '1.3.6.1.4.1.9.9.23.1.2.1.1.4', $version);

        $cdp_ports_idx = [];
        foreach ($cdp_ports as $key => $val) {
            $s = $this->getCDPSuffix((string)$key);
            if ($s !== '') $cdp_ports_idx[$s] = $val;
        }
        $cdp_ips_idx = [];
        foreach ($cdp_ips as $key => $val) {
            $s = $this->getCDPSuffix((string)$key);
            if ($s !== '') $cdp_ips_idx[$s] = $val;
        }

        foreach ($cdp_names as $key => $neighbor_name) {
            $suffix = $this->getCDPSuffix((string)$key);
            if ($suffix === '') continue;
            $suffix_parts = explode('.', $suffix);
            $local_port_index = $suffix_parts[0] ?? '';

            $neighbor_port = $cdp_ports_idx[$suffix] ?? '';
            $neighbor_ip   = isset($cdp_ips_idx[$suffix]) ? $this->parseSnmpIp($cdp_ips_idx[$suffix]) : '-';

            $local_port_name = $if_map[$local_port_index] ?? $local_port_index;
            $local_port_display = ($local_port_name != $local_port_index) ? "$local_port_name ($local_port_index)" : $local_port_index;

            $mac = $this->extractMacAddress($neighbor_port) ?? $this->extractMacAddress($neighbor_name ?? '');

            $neighbors[] = [
                'protocol' => 'CDP',
                'local_port' => $local_port_display,
                'neighbor_name' => $neighbor_name ?: '(Desconhecido)',
                'neighbor_ip' => $neighbor_ip,
                'neighbor_port' => $neighbor_port ?: '(Desconhecida)',
                'mac' => $mac,
                'is_distribution' => $this->isDistributionDevice($neighbor_name ?? '', $neighbor_port),
            ];
        }

        return $neighbors;
    }

    // ────────────── EDP ──────────────

    private function discoverEdp(string $ip, string $community, int $version, array $if_map): array {
        $neighbors = [];
        $edp_names = $this->snmpWalk($ip, $community, '1.3.6.1.4.1.1916.1.13.2.1.2', $version);
        if (empty($edp_names)) return [];

        $edp_ports = $this->snmpWalk($ip, $community, '1.3.6.1.4.1.1916.1.13.2.1.6', $version);
        $edp_ips   = $this->snmpWalk($ip, $community, '1.3.6.1.4.1.1916.1.13.2.1.3', $version);

        $edp_ports_idx = [];
        foreach ($edp_ports as $key => $val) {
            $s = $this->getEDPSuffix((string)$key);
            if ($s !== '') $edp_ports_idx[$s] = $val;
        }
        $edp_ips_idx = [];
        foreach ($edp_ips as $key => $val) {
            $s = $this->getEDPSuffix((string)$key);
            if ($s !== '') $edp_ips_idx[$s] = $val;
        }

        foreach ($edp_names as $key => $neighbor_name) {
            $suffix = $this->getEDPSuffix((string)$key);
            if ($suffix === '') continue;
            $suffix_parts = explode('.', $suffix);
            $local_port_index = $suffix_parts[0] ?? '';

            $neighbor_port = $edp_ports_idx[$suffix] ?? '';
            $neighbor_ip   = isset($edp_ips_idx[$suffix]) ? $this->parseSnmpIp($edp_ips_idx[$suffix]) : '-';

            $local_port_name = $if_map[$local_port_index] ?? $local_port_index;
            $local_port_display = ($local_port_name != $local_port_index) ? "$local_port_name ($local_port_index)" : $local_port_index;

            $mac = $this->extractMacAddress($neighbor_port) ?? $this->extractMacAddress($neighbor_name ?? '');

            $neighbors[] = [
                'protocol' => 'EDP',
                'local_port' => $local_port_display,
                'neighbor_name' => $neighbor_name ?: '(Desconhecido)',
                'neighbor_ip' => $neighbor_ip,
                'neighbor_port' => $neighbor_port ?: '(Desconhecida)',
                'mac' => $mac,
                'is_distribution' => $this->isDistributionDevice($neighbor_name ?? '', $neighbor_port),
            ];
        }

        return $neighbors;
    }

    // ────────────── OID 后缀提取 ──────────────

    private function getLLDPSuffix(string $key): string {
        if (preg_match('/\.8802\.1\.1\.2\.1\.4\.1\.1\.[5789]\.(.+)$/', $key, $m)) return $m[1];
        $parts = explode('.', $key);
        return (count($parts) >= 2) ? implode('.', array_slice($parts, -2)) : '';
    }

    private function getCDPSuffix(string $key): string {
        if (preg_match('/\.9\.9\.23\.1\.2\.1\.1\.[67]\.(.+)$/', $key, $m)) return $m[1];
        $parts = explode('.', $key);
        return (count($parts) >= 2) ? implode('.', array_slice($parts, -2)) : '';
    }

    private function getEDPSuffix(string $key): string {
        if (preg_match('/\.1916\.1\.13\.2\.1\.[26]\.(.+)$/', $key, $m)) return $m[1];
        $parts = explode('.', $key);
        return (count($parts) >= 2) ? implode('.', array_slice($parts, -2)) : '';
    }

    // ────────────── 工具方法 ──────────────

    public function parseSnmpIp(string $val): string {
        $val = trim($val, '" ');
        if (filter_var($val, FILTER_VALIDATE_IP)) return $val;
        $clean_hex = preg_replace('/[^a-fA-F0-9]/', '', $val);
        if (strlen($clean_hex) === 8) {
            $octets = [];
            for ($i = 0; $i < 8; $i += 2) $octets[] = hexdec(substr($clean_hex, $i, 2));
            $ip = implode('.', $octets);
            if (filter_var($ip, FILTER_VALIDATE_IP)) return $ip;
        }
        return $val;
    }

    public function extractMacAddress(string $val): ?string {
        $val = trim($val, '" ');
        if (preg_match('/([0-9a-fA-F]{2}[:-]){5}[0-9a-fA-F]{2}/', $val, $m)) {
            return strtoupper(str_replace('-', ':', $m[0]));
        }
        $clean = preg_replace('/[^a-fA-F0-9]/', '', $val);
        if (strlen($clean) === 12) {
            return strtoupper(implode(':', str_split($clean, 2)));
        }
        return null;
    }
}
