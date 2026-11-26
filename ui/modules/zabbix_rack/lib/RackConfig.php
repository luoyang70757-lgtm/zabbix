<?php
/**
 * 机柜配置管理器
 * 负责机房、机柜数据的存储和读取（数据库版）
 *
 * 与旧版 config.json 文件存储不同，本版本使用 Zabbix 数据库中的
 * rack_room 和 rack_rack 表。首次使用时自动建表并从 config.json 迁移数据。
 */

namespace Modules\ZabbixRack\Lib;

class RackConfig {

    /**
     * 获取所有机房
     *
     * @return array 机房列表，每条记录包含 id, name, description, created_at, updated_at
     */
    public static function getRooms(): array {
        $result = DBselect('SELECT roomid AS id, name, description, created_at, updated_at FROM rack_room ORDER BY name');

        $rooms = [];
        while ($row = DBfetch($result)) {
            $rooms[] = $row;
        }

        return $rooms;
    }

    /**
     * 获取单个机房
     *
     * @param string|int $roomId 机房ID
     * @return array|null
     */
    public static function getRoom($roomId): ?array {
        $result = DBselect(
            'SELECT roomid AS id, name, description, created_at, updated_at FROM rack_room WHERE roomid='.(int)($roomId)
        );
        $row = DBfetch($result);

        return $row ?: null;
    }

    /**
     * 获取所有机柜（可按机房筛选）
     *
     * @param string|null $roomId 机房ID，null 返回所有
     * @return array 机柜列表
     */
    public static function getRacks(?string $roomId = null): array {
        $sql = 'SELECT rackid AS id, roomid AS room_id, name, height, description, created_at, updated_at FROM rack_rack';

        if ($roomId !== null && $roomId !== '') {
            $sql .= ' WHERE roomid='.(int)$roomId;
        }

        $sql .= ' ORDER BY name';

        $result = DBselect($sql);

        $racks = [];
        while ($row = DBfetch($result)) {
            $racks[] = $row;
        }

        return $racks;
    }

    /**
     * 获取单个机柜
     *
     * @param string|int $rackId 机柜ID
     * @return array|null
     */
    public static function getRack($rackId): ?array {
        $result = DBselect(
            'SELECT rackid AS id, roomid AS room_id, name, height, description, created_at, updated_at'.
            ' FROM rack_rack WHERE rackid='.(int)($rackId)
        );
        $row = DBfetch($result);

        return $row ?: null;
    }

    /**
     * 添加或更新机房
     *
     * @param array $room 包含 id, name, description
     * @return bool 是否成功
     */
    public static function saveRoom(array $room): bool {
        $now = date('Y-m-d H:i:s O');
        $roomId = $room['id'] ?? '';

        try {
            if ($roomId === '' || $roomId === '0') {
                // 新建机房
                $newId = self::generateId('rack_room', 'roomid');
                $ret = DBexecute(
                    'INSERT INTO rack_room (roomid, name, description, created_at, updated_at)'.
                    ' VALUES ('.(int)($newId).','.
                    zbx_dbstr($room['name']).','.
                    zbx_dbstr($room['description'] ?? '').','.
                    zbx_dbstr($now).','.
                    zbx_dbstr($now).')'
                );
            } else {
                // 更新机房
                $ret = DBexecute(
                    'UPDATE rack_room SET name='.zbx_dbstr($room['name']).
                    ', description='.zbx_dbstr($room['description'] ?? '').
                    ', updated_at='.zbx_dbstr($now).
                    ' WHERE roomid='.(int)$roomId
                );
            }
        } catch (\Exception $e) {
            error_log('RackConfig::saveRoom error: '.$e->getMessage());
            return false;
        }

        return $ret !== false;
    }

    /**
     * 统计机房下已分配机柜的主机数量（排除模板）
     *
     * @param string|int $roomId 机房ID
     * @return int 主机数量
     */
    public static function countHostsInRoom($roomId): int {
        $room = self::getRoom($roomId);
        if (!$room) {
            return 0;
        }

        $row = DBfetch(DBselect(
            'SELECT COUNT(DISTINCT h.hostid) AS cnt FROM hosts h'.
            ' JOIN host_tag t ON t.hostid=h.hostid AND t.tag='.zbx_dbstr('rack_room').
            ' AND t.value='.zbx_dbstr($room['name']).
            ' WHERE h.status IN (0,1)'
        ));

        return $row ? (int)$row['cnt'] : 0;
    }

    /**
     * 统计机柜中已分配的主机数量（排除模板）
     *
     * @param string|int $rackId 机柜ID
     * @return int 主机数量
     */
    public static function countHostsInRack($rackId): int {
        $rack = self::getRack($rackId);
        if (!$rack) {
            return 0;
        }

        $room = self::getRoom($rack['room_id']);
        if (!$room) {
            return 0;
        }

        $row = DBfetch(DBselect(
            'SELECT COUNT(DISTINCT h.hostid) AS cnt FROM hosts h'.
            ' JOIN host_tag t1 ON t1.hostid=h.hostid AND t1.tag='.zbx_dbstr('rack_name').
            ' AND t1.value='.zbx_dbstr($rack['name']).
            ' JOIN host_tag t2 ON t2.hostid=h.hostid AND t2.tag='.zbx_dbstr('rack_room').
            ' AND t2.value='.zbx_dbstr($room['name']).
            ' WHERE h.status IN (0,1)'
        ));

        return $row ? (int)$row['cnt'] : 0;
    }

    /**
     * 删除机房及其所有机柜
     *
     * 安全保护：机房下仍有主机分配时拒绝删除，避免级联删除机柜后
     * 主机标签变成孤儿、在机柜视图中静默消失。
     *
     * @param string|int $roomId 机房ID
     * @return bool 是否成功
     */
    public static function deleteRoom($roomId): bool {
        if (self::countHostsInRoom($roomId) > 0) {
            error_log('RackConfig::deleteRoom blocked: room '.$roomId.' still has assigned hosts');
            return false;
        }

        try {
            DBexecute('DELETE FROM rack_rack WHERE roomid='.(int)$roomId);
            DBexecute('DELETE FROM rack_room WHERE roomid='.(int)$roomId);
            return true;
        } catch (\Exception $e) {
            error_log('RackConfig::deleteRoom error: '.$e->getMessage());
            return false;
        }
    }

    /**
     * 添加或更新机柜
     *
     * @param array $rack 包含 id, name, room_id, height, description
     * @return bool 是否成功
     */
    public static function saveRack(array $rack): bool {
        $now = date('Y-m-d H:i:s O');
        $rackId = (int)($rack['id'] ?? 0);

        try {
            if ($rackId === 0) {
                // 新建机柜
                $newId = self::generateId('rack_rack', 'rackid');
                $ret = DBexecute(
                    'INSERT INTO rack_rack (rackid, roomid, name, height, description, created_at, updated_at)'.
                    ' VALUES ('.(int)$newId.','.
                    (int)($rack['room_id'] ?? 0).','.
                    zbx_dbstr($rack['name']).','.
                    (int)($rack['height'] ?? 42).','.
                    zbx_dbstr($rack['description'] ?? '').','.
                    zbx_dbstr($now).','.
                    zbx_dbstr($now).')'
                );
            } else {
                // 更新机柜
                $ret = DBexecute(
                    'UPDATE rack_rack SET name='.zbx_dbstr($rack['name']).
                    ', roomid='.(int)($rack['room_id'] ?? 0).
                    ', height='.(int)($rack['height'] ?? 42).
                    ', description='.zbx_dbstr($rack['description'] ?? '').
                    ', updated_at='.zbx_dbstr($now).
                    ' WHERE rackid='.(int)$rackId
                );
            }
        } catch (\Exception $e) {
            error_log('RackConfig::saveRack error: '.$e->getMessage());
            return false;
        }

        return $ret !== false;
    }

    /**
     * 删除机柜
     *
     * @param string|int $rackId 机柜ID
     * @return bool 是否成功
     */
    public static function deleteRack($rackId): bool {
        if (self::countHostsInRack($rackId) > 0) {
            error_log('RackConfig::deleteRack blocked: rack '.$rackId.' still has assigned hosts');
            return false;
        }

        try {
            $ret = DBexecute('DELETE FROM rack_rack WHERE rackid='.(int)$rackId);
            return $ret !== false;
        } catch (\Exception $e) {
            error_log('RackConfig::deleteRack error: '.$e->getMessage());
            return false;
        }
    }

    /**
     * 搜索机柜（支持按名称和所属机房名称搜索）
     *
     * @param string $keyword 关键字
     * @return array
     */
    public static function searchRacks(string $keyword): array {
        $keywordLower = '%' . mb_strtolower($keyword) . '%';

        $sql = 'SELECT r.rackid AS id, r.roomid AS room_id, r.name, r.height, r.description,'.
               ' r.created_at, r.updated_at, rm.name AS room_name'.
               ' FROM rack_rack r'.
               ' LEFT JOIN rack_room rm ON r.roomid = rm.roomid'.
               ' WHERE LOWER(r.name) LIKE '.zbx_dbstr($keywordLower).
               ' OR LOWER(rm.name) LIKE '.zbx_dbstr($keywordLower).
               ' ORDER BY r.name';

        $result = DBselect($sql);

        $results = [];
        while ($row = DBfetch($result)) {
            $results[] = $row;
        }

        return $results;
    }

    /**
     * 生成新 ID（兼容新旧 ID 格式）
     *
     * @param string $table 表名
     * @param string $field 字段名
     * @return int
     */
    private static function generateId(string $table, string $field): int {
        // 尝试用 get_dbid 从 ids 表获取
        $id = get_dbid($table, $field);
        if ($id > 0) {
            return (int)$id;
        }

        // 如果 get_dbid 返回 0（新表或 ids 条目不存在），取当前最大 ID + 1
        $row = DBfetch(DBselect('SELECT COALESCE(MAX('.$field.'), 0) + 1 AS nextid FROM '.$table));
        return $row ? (int)$row['nextid'] : 1;
    }

    // ==================== 旧接口兼容 ====================

    /**
     * @deprecated 使用数据库后不再需要检查文件可写性
     * @return bool
     */
    public static function isDataDirWritable(): bool {
        return true;
    }

    /**
     * @deprecated 数据存储在数据库中
     * @return string
     */
    public static function getDataDir(): string {
        return '[database]';
    }

    /**
     * @deprecated 数据库版本直接执行查询，无需加载缓存
     * @return array
     */
    public static function load(): array {
        return [
            'rooms' => self::getRooms(),
            'racks' => self::getRacks()
        ];
    }
}
