<?php
/**
 * ItemID 数据库访问层
 *
 * 封装 Zabbix 数据库查询逻辑，使用 DBselect() / DBfetch() 接口
 * 实现跨数据库（MySQL / PostgreSQL）兼容。
 *
 * 核心查询：根据 itemid 和时间范围，联表查询关联的问题事件。
 *
 * @package Modules\ZabbixItemId\Lib
 */

namespace Modules\ZabbixItemId\Lib;

class ItemIdDb {

    /**
     * 根据 itemid 查询问题事件
     *
     * 执行多表 JOIN 查询，关联 events、functions、triggers、items、hosts、problem 表，
     * 获取指定监控项在时间范围内的所有问题事件及恢复信息。
     *
     * 查询条件：
     * - 仅查询问题事件（source=0, object=0, value=1）
     * - 时间范围由 $from / $till 参数控制
     * - 结果按事件发生时间倒序排列
     * - 最多返回 1000 行
     *
     * @param int $itemid 监控项 ID
     * @param int $from   开始时间（Unix 时间戳）
     * @param int $till   结束时间（Unix 时间戳）
     * @return array 事件列表，每行包含事件/触发器/监控项/主机的关联信息
     */
    public static function getEventsByItemId(int $itemid, int $from, int $till): array {
        // 安全检查：DBselect 仅在 Zabbix 模块上下文中存在
        if (!function_exists('DBselect')) {
            return [];
        }

        $itemidStr = zbx_dbstr($itemid);
        $fromStr = zbx_dbstr($from);
        $tillStr = zbx_dbstr($till);

        $sql = <<<SQL
SELECT
    e.eventid,
    e.clock AS start_clock,
    e.name AS event_name,
    e.severity,
    e.acknowledged,
    er.r_eventid,
    COALESCE(re.clock, 0) AS end_clock,
    t.triggerid,
    t.description AS trigger_description,
    i.itemid,
    i.name AS item_name,
    i.key_ AS item_key,
    h.hostid,
    h.name AS host_name
FROM events e
INNER JOIN functions f ON f.triggerid = e.objectid
INNER JOIN triggers t ON t.triggerid = f.triggerid
INNER JOIN items i ON i.itemid = f.itemid
INNER JOIN hosts h ON h.hostid = i.hostid
LEFT JOIN event_recovery er ON er.eventid = e.eventid
LEFT JOIN events re ON re.eventid = er.r_eventid
WHERE e.source = 0      -- 事件来源：问题事件
  AND e.object = 0      -- 事件对象类型：触发器
  AND e.value = 1       -- 事件值：问题（problem）
  AND f.itemid = {$itemidStr}
  AND e.clock <= {$tillStr}
  AND (COALESCE(re.clock, 0) = 0 OR re.clock >= {$fromStr})
ORDER BY e.clock DESC
SQL;

        $result = DBselect($sql, 1000);
        $events = [];

        while ($row = DBfetch($result)) {
            $events[] = self::formatRow($row);
        }

        return $events;
    }

    /**
     * 格式化数据库行记录
     *
     * 将数据库原始行转换为统一格式的数组，
     * 包含方便前端展示的格式化字段（可读时间、持续时间等）。
     *
     * @param array $row 数据库原始行
     * @return array 格式化后的事件数据
     */
    private static function formatRow(array $row): array {
        $start = (int)$row['start_clock'];
        $end = (int)$row['end_clock'];
        $duration = $end > 0 ? $end - $start : time() - $start;

        return [
            'eventid'             => $row['eventid'],
            'start_clock'         => $start,                         // Unix 时间戳
            'start_time'          => date('Y-m-d H:i:s', $start),    // 人类可读
            'end_clock'           => $end,
            'end_time'            => $end > 0 ? date('Y-m-d H:i:s', $end) : null, // null 表示未恢复
            'is_resolved'         => $end > 0,                       // 是否已恢复
            'duration_seconds'    => $duration,                      // 持续秒数
            'duration_human'      => self::secondsToHuman($duration),// 人类可读时长
            'name'                => $row['event_name'],
            'severity'            => (int)$row['severity'],          // 0-5 严重级别
            'acknowledged'        => (int)$row['acknowledged'],      // 是否已确认
            'triggerid'           => $row['triggerid'],
            'trigger_description' => $row['trigger_description'],
            'itemid'              => $row['itemid'],
            'item_name'           => $row['item_name'],
            'item_key'            => $row['item_key'],
            'hostid'              => $row['hostid'],
            'host_name'           => $row['host_name'],
            'r_eventid'           => $row['r_eventid'],             // 恢复事件 ID
        ];
    }

    /**
     * 将秒数转换为人类可读的持续时间字符串
     *
     * 格式：30s / 5m 30s / 2h 15m / 3d 12h
     *
     * @param int $seconds 持续时间（秒）
     * @return string 格式化后的持续时间
     */
    private static function secondsToHuman(int $seconds): string {
        if ($seconds < 60) {
            return $seconds . 's';
        }
        if ($seconds < 3600) {
            return floor($seconds / 60) . 'm ' . ($seconds % 60) . 's';
        }
        if ($seconds < 86400) {
            $h = floor($seconds / 3600);
            $m = floor(($seconds % 3600) / 60);
            return "{$h}h {$m}m";
        }
        $d = floor($seconds / 86400);
        $h = floor(($seconds % 86400) / 3600);
        return "{$d}d {$h}h";
    }
}
