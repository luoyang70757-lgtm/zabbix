<?php declare(strict_types=1);

namespace Modules\SwitchVisual\Actions;

use CControllerDashboardWidgetView;
use CControllerResponseData;

class WidgetView extends CControllerDashboardWidgetView {

    protected function doAction(): void {
        try {
            $f        = $this->fields_values;
            $groupids = $this->extractIds($f['groupids'] ?? []);
            $results  = [];

            if ($groupids !== []) {
                require_once __DIR__ . '/../includes/DataFetcher.php';

                $hosts = $this->resolveHosts($groupids);

                foreach ($hosts as $host) {
                    $hid = (string) ($host['hostid'] ?? '');
                    if ($hid === '') continue;

                    $fetcher = new \Modules\SwitchVisual\Includes\DataFetcher([
                        'hostid'          => $hid,
                        'num_ports'       => (int)    ($f['num_ports']       ?? 24),
                        'num_sfp'         => (int)    ($f['num_sfp']         ?? 2),
                        'bw_in_pattern'   => trim((string) ($f['bw_in_pattern']   ?? 'ifInOctets[*]')),
                        'bw_out_pattern'  => trim((string) ($f['bw_out_pattern']  ?? 'ifOutOctets[*]')),
                        'bw_bits'         => (bool)(int)($f['bw_bits'] ?? 1),
                        'status_pattern'  => trim((string) ($f['status_pattern']  ?? 'ifOperStatus[*]')),
                        'speed_pattern'   => trim((string) ($f['speed_pattern']   ?? 'ifHighSpeed[*]')),
                        'alias_pattern'   => trim((string) ($f['alias_pattern']   ?? '')),
                        'err_in_pattern'  => trim((string) ($f['err_in_pattern']  ?? 'ifInErrors[*]')),
                        'err_out_pattern' => trim((string) ($f['err_out_pattern'] ?? 'ifOutErrors[*]')),
                        'uptime_key'      => trim((string) ($f['uptime_key']      ?? '')),
                        'serial_key'      => trim((string) ($f['serial_key']      ?? '')),
                        'model_key'       => trim((string) ($f['model_key']       ?? '')),
                        'cpu_key'         => trim((string) ($f['cpu_key']         ?? '')),
                        'memory_key'      => trim((string) ($f['memory_key']      ?? '')),
                        'temperature_key'     => trim((string) ($f['temperature_key']     ?? '')),
                        'temperature_threshold' => max(0, (int) ($f['temperature_threshold'] ?? 0)),
                        'poe_total_key'       => trim((string) ($f['poe_total_key']       ?? '')),
                        'poe_max_key'         => trim((string) ($f['poe_max_key']         ?? '')),
                        'port_index_start'    => max(1, (int)  ($f['port_index_start']    ?? 1)),
                        'exclude_ports'       => trim((string) ($f['exclude_ports']       ?? '')),
                        'type_pattern'        => trim((string) ($f['type_pattern']        ?? 'net.if.type[ifType.*]')),
                        'physical_iftypes'    => trim((string) ($f['physical_iftypes']    ?? '6')),
                        'sparkline_minutes'   => max(5, (int)  ($f['sparkline_minutes']   ?? 30)),
                        'auto_detect_ports'   => (bool)(int)  ($f['auto_detect_ports']    ?? 0),
                        'warn_util_threshold' => max(1.0, min(100.0, (float) ($f['util_threshold'] ?? 80))),
                        'poe_pattern'         => trim((string) ($f['poe_pattern']         ?? '')),
                        'poe_pwr_pattern'     => trim((string) ($f['poe_pwr_pattern']     ?? '')),
                        'duplex_pattern'      => trim((string) ($f['duplex_pattern']      ?? '')),
                        'sfp_rx_pwr_pattern'  => trim((string) ($f['sfp_rx_pwr_pattern']  ?? '')),
                        'sfp_tx_pwr_pattern'  => trim((string) ($f['sfp_tx_pwr_pattern']  ?? '')),
                        'fan_pattern'         => trim((string) ($f['fan_pattern']         ?? '')),
                        'fan_ok_value'        => max(1, (int)  ($f['fan_ok_value']        ?? 3)),
                    ]);

                    $result = $fetcher->fetchAll();

                    // When auto-detect is on, sync rendered port counts with what
                    // DataFetcher actually found for THIS host.
                    $det_f  = $f;
                    if (!empty($f['auto_detect_ports'])) {
                        $det_rj = $det_sfp = 0;
                        foreach ($result['ports'] as $port) {
                            ($port['is_sfp'] ?? false) ? $det_sfp++ : $det_rj++;
                        }
                        $det_f['num_ports'] = $det_rj;
                        $det_f['num_sfp']   = $det_sfp;
                    }

                    $results[] = [
                        'hostid'           => $hid,
                        'hostname'         => (string) ($host['name']  ?? ''),
                        'ports'            => $result['ports'],
                        'summary'          => $result['summary'],
                        'port_aliases'     => $result['port_aliases'],
                        'global_sparkline' => (string) ($result['global_sparkline'] ?? ''),
                        'global_peak_rx'   => (string) ($result['global_peak_rx']   ?? ''),
                        'global_peak_tx'   => (string) ($result['global_peak_tx']   ?? ''),
                        'fields'           => $det_f,
                    ];
                }
            }

            // Widget name: try request input first (live name), then fields, then default.
            $widget_name = trim((string) $this->getInput('name', ''));
            if ($widget_name === '' && method_exists($this->widget, 'getName')) {
                $widget_name = trim((string) $this->widget->getName());
            }
            if ($widget_name === '') {
                $widget_name = '交换机可视化';
            }

            $this->setResponse(new CControllerResponseData([
                'name'             => $widget_name,
                'widget_name'      => $widget_name,
                'groupids'         => $groupids,
                'no_host'          => ($groupids === []),
                'results'          => $results,
                'fields'           => $f,
                'user'             => ['debug_mode' => $this->getDebugMode()],
            ]));

        } catch (\Throwable $e) {
            $this->setResponse(new CControllerResponseData([
                'name'             => '交换机可视化',
                'no_host'          => false,
                'error'            => get_class($e) . ': ' . $e->getMessage()
                                     . ' in ' . basename($e->getFile()) . ':' . $e->getLine(),
                'results'          => [],
                'fields'           => [],
                'user'             => ['debug_mode' => false],
            ]));
        }
    }

    /**
     * Resolve the selected host groups into their member hosts.
     *
     * @return array<int, array{hostid: int, name: string}>
     */
    private function resolveHosts(array $groupids): array {
        $groups = \API::HostGroup()->get([
            'output'      => ['groupid', 'name'],
            'groupids'    => $groupids,
            'selectHosts' => ['hostid', 'name'],
        ]);
        if (!is_array($groups)) return [];

        $hosts = [];
        foreach ($groups as $group) {
            foreach ((array) ($group['hosts'] ?? []) as $host) {
                $hosts[(string) $host['hostid']] = [
                    'hostid' => $host['hostid'],
                    'name'   => (string) ($host['name'] ?? ''),
                ];
            }
        }
        return array_values($hosts);
    }

    private function extractIds($value): array {
        $ids  = [];
        $stack = [$value];
        while ($stack !== []) {
            $current = array_pop($stack);
            if (is_array($current)) {
                foreach ($current as $k => $v) {
                    if (is_scalar($k)) {
                        $key = trim((string) $k);
                        if (ctype_digit($key) && (int) $key > 0) {
                            $ids[(int) $key] = (int) $key;
                        }
                    }
                    $stack[] = $v;
                }
                continue;
            }
            if (is_scalar($current)) {
                $text = trim((string) $current);
                if (ctype_digit($text) && (int) $text > 0) {
                    $ids[(int) $text] = (int) $text;
                }
            }
        }
        return array_values($ids);
    }
}