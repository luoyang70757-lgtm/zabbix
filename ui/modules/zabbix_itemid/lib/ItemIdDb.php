<?php
/**
 * ItemID database access layer
 *
 * Uses DBselect() for cross-database compatibility (MySQL / PostgreSQL).
 *
 * @package Modules\ZabbixItemId\Lib
 */

namespace Modules\ZabbixItemId\Lib;

class ItemIdDb {

    /**
     * Fetch problem events and their recovery info for a given itemid.
     *
     * @param int $itemid
     * @param int $from Unix timestamp
     * @param int $till Unix timestamp
     * @return array List of event rows with host/item/trigger info
     */
    public static function getEventsByItemId(int $itemid, int $from, int $till): array {
        // DBselect / DBfetch are provided by Zabbix core — available in all module contexts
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
    p.r_eventid,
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
LEFT JOIN problem p ON p.eventid = e.eventid
LEFT JOIN events re ON re.eventid = p.r_eventid
WHERE e.source = 0
  AND e.object = 0
  AND e.value = 1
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

    private static function formatRow(array $row): array {
        $start = (int)$row['start_clock'];
        $end = (int)$row['end_clock'];
        $duration = $end > 0 ? $end - $start : time() - $start;

        return [
            'eventid'             => $row['eventid'],
            'start_clock'         => $start,
            'start_time'          => date('Y-m-d H:i:s', $start),
            'end_clock'           => $end,
            'end_time'            => $end > 0 ? date('Y-m-d H:i:s', $end) : null,
            'is_resolved'         => $end > 0,
            'duration_seconds'    => $duration,
            'duration_human'      => self::secondsToHuman($duration),
            'name'                => $row['event_name'],
            'severity'            => (int)$row['severity'],
            'acknowledged'        => (int)$row['acknowledged'],
            'triggerid'           => $row['triggerid'],
            'trigger_description' => $row['trigger_description'],
            'itemid'              => $row['itemid'],
            'item_name'           => $row['item_name'],
            'item_key'            => $row['item_key'],
            'hostid'              => $row['hostid'],
            'host_name'           => $row['host_name'],
            'r_eventid'           => $row['r_eventid'],
        ];
    }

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
