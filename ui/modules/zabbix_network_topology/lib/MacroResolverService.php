<?php
/**
 * SNMP 宏变量解析服务
 *
 * 解析 {$SNMP_COMMUNITY} 等 Zabbix 宏为实际值。
 * 使用 CMacrosResolverHelper（Zabbix 原生解析器）优先，
 * 回退到 API::UserMacro()->get() 手动解析。
 */

namespace Modules\ZabbixNetworkTopology\Lib;

use API;

class MacroResolverService {

    private string $hostid;
    private \Closure $log_callback;

    public function __construct(string $hostid, \Closure $log_callback) {
        $this->hostid = $hostid;
        $this->log_callback = $log_callback;
    }

    private function log(string $message): void {
        ($this->log_callback)($message);
    }

    /**
     * 解析宏变量
     *
     * @param string $value 可能包含 {$MACRO} 的字符串
     * @param string $default 解析失败时的默认值
     * @return string
     */
    public function resolve(string $value, string $default = 'public'): string {
        if (!preg_match('/\{\$[^}]+\}/', $value)) {
            return $value;
        }

        // 尝试 Zabbix 原生宏解析器
        if (class_exists('CMacrosResolverHelper')) {
            try {
                $resolved = \CMacrosResolverHelper::resolve([
                    'config' => [],
                    'data' => [
                        [
                            'hostid' => $this->hostid,
                            'macro' => $value,
                        ]
                    ]
                ]);
                if (!empty($resolved[0]) && $resolved[0] !== $value) {
                    $this->log("MacroResolver: Resolved via CMacrosResolverHelper: $value → $resolved[0]");
                    return $resolved[0];
                }
            } catch (\Throwable $e) {
                // fall through
            }
        }

        // 手动解析：主机级宏 → 全局宏
        $macroMap = [];

        try {
            $hostMacros = API::UserMacro()->get([
                'output' => ['macro', 'value'],
                'hostids' => [$this->hostid],
            ]);
            if (is_array($hostMacros)) {
                foreach ($hostMacros as $m) {
                    $macroMap[$m['macro']] = $m['value'];
                }
            }
        } catch (\Throwable $e) {}

        try {
            $globalMacros = API::UserMacro()->get([
                'output' => ['macro', 'value'],
                'globalmacro' => true,
            ]);
            if (is_array($globalMacros)) {
                foreach ($globalMacros as $m) {
                    if (!isset($macroMap[$m['macro']])) {
                        $macroMap[$m['macro']] = $m['value'];
                    }
                }
            }
        } catch (\Throwable $e) {}

        foreach ($macroMap as $macro => $macroValue) {
            $value = str_replace($macro, $macroValue, $value);
        }

        if (preg_match('/\{\$[^}]+\}/', $value)) {
            $this->log("MacroResolver: Could not resolve all macros in '$value', using default");
            return $default;
        }

        $this->log("MacroResolver: Resolved via API fallback: → $value");
        return $value;
    }
}
