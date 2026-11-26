<?php
/**
 * 机柜设备管理器（占位/配线架一类的非监控设备）
 *
 * 与主机不同：
 *   - 设备存放在模块自己的 rack_device 表，不创建 Zabbix 主机，不计入主机总数
 *   - 一个设备可以有任意多条位置（rack_device_placement），
 *     因而可以同时占用多个机柜的不同 U 位区间
 *   - 位置计入机柜"空间使用率"，并阻止真实主机分配到同一 U 位
 *
 * @package Modules\ZabbixRack\Lib
 */

namespace Modules\ZabbixRack\Lib;

require_once __DIR__ . '/RackConfig.php';
require_once __DIR__ . '/HostRackManager.php';

class DeviceManager {

    // ==================== 设备 ====================

    /**
     * 获取全部设备（含位置数量）
     *
     * @return array
     */
    public static function listDevices(): array {
        $result = DBselect(
            'SELECT d.deviceid AS id, d.name, d.type, d.description,'.
            ' (SELECT COUNT(*) FROM rack_device_placement p WHERE p.deviceid=d.deviceid) AS placement_count'.
            ' FROM rack_device d ORDER BY d.name'
        );

        $rows = [];
        while ($row = DBfetch($result)) {
            $rows[] = [
                'id' => (int)$row['id'],
                'name' => $row['name'],
                'type' => $row['type'],
                'description' => $row['description'],
                'placement_count' => (int)$row['placement_count']
            ];
        }

        return $rows;
    }

    /**
     * 获取单个设备
     */
    public static function getDevice($id): ?array {
        $row = DBfetch(DBselect(
            'SELECT deviceid AS id, name, type, description FROM rack_device WHERE deviceid='.(int)$id
        ));

        if (!$row) {
            return null;
        }

        return [
            'id' => (int)$row['id'],
            'name' => $row['name'],
            'type' => $row['type'],
            'description' => $row['description']
        ];
    }

    /**
     * 保存设备（新建或更新）
     *
     * @param array $data id(可选)/name/type/description
     * @return array ['success'=>bool,'error'=>string,'id'=>int]
     */
    public static function saveDevice(array $data): array {
        $id = (int)($data['id'] ?? 0);
        $name = trim((string)($data['name'] ?? ''));
        $type = trim((string)($data['type'] ?? 'patch_panel'));
        $description = (string)($data['description'] ?? '');

        if ($name === '') {
            return ['success' => false, 'error' => 'device_name_required', 'id' => 0];
        }
        if ($type === '') {
            $type = 'patch_panel';
        }

        // 同名设备去重（更新自身时排除自己）
        $dup = DBfetch(DBselect(
            'SELECT deviceid FROM rack_device WHERE name='.zbx_dbstr($name).
            ($id > 0 ? ' AND deviceid<>'.(int)$id : '').
            ' LIMIT 1'
        ));
        if ($dup) {
            return ['success' => false, 'error' => 'device_name_exists', 'id' => 0];
        }

        $now = date('Y-m-d H:i:s O');

        try {
            if ($id > 0) {
                DBexecute(
                    'UPDATE rack_device SET name='.zbx_dbstr($name).
                    ', type='.zbx_dbstr($type).
                    ', description='.zbx_dbstr($description).
                    ', updated_at='.zbx_dbstr($now).
                    ' WHERE deviceid='.(int)$id
                );
            } else {
                $newId = self::generateDeviceId();
                DBexecute(
                    'INSERT INTO rack_device (deviceid, name, type, description, created_at, updated_at)'.
                    ' VALUES ('.(int)$newId.','.zbx_dbstr($name).','.zbx_dbstr($type).','.
                    zbx_dbstr($description).','.zbx_dbstr($now).','.zbx_dbstr($now).')'
                );
                $id = $newId;
            }
        } catch (\Exception $e) {
            error_log('DeviceManager::saveDevice error: '.$e->getMessage());
            return ['success' => false, 'error' => 'save_failed', 'id' => 0];
        }

        return ['success' => true, 'error' => '', 'id' => $id];
    }

    /**
     * 删除设备（其所有位置随外键级联删除）
     */
    public static function deleteDevice($id): bool {
        if (!self::getDevice($id)) {
            return false;
        }

        try {
            $ret = DBexecute('DELETE FROM rack_device WHERE deviceid='.(int)$id);
            return $ret !== false;
        } catch (\Exception $e) {
            error_log('DeviceManager::deleteDevice error: '.$e->getMessage());
            return false;
        }
    }

    // ==================== 位置 ====================

    /**
     * 获取位置列表
     *
     * @param int|null $deviceId 限定设备；null 表示全部
     * @return array
     */
    public static function getPlacements(?int $deviceId = null): array {
        $sql = 'SELECT p.placementid AS id, p.deviceid, p.rackid, p.u_start, p.u_end, p.description,'.
               ' d.name AS device_name, d.type AS device_type,'.
               ' r.name AS rack_name, rm.name AS room_name'.
               ' FROM rack_device_placement p'.
               ' JOIN rack_device d ON d.deviceid=p.deviceid'.
               ' JOIN rack_rack r ON r.rackid=p.rackid'.
               ' JOIN rack_room rm ON rm.roomid=r.roomid';

        if ($deviceId !== null) {
            $sql .= ' WHERE p.deviceid='.(int)$deviceId;
        }
        $sql .= ' ORDER BY r.name, p.u_start';

        $result = DBselect($sql);
        $rows = [];
        while ($row = DBfetch($result)) {
            $rows[] = [
                'id' => (int)$row['id'],
                'deviceid' => (int)$row['deviceid'],
                'device_name' => $row['device_name'],
                'device_type' => $row['device_type'],
                'rackid' => (int)$row['rackid'],
                'rack_name' => $row['rack_name'],
                'room_name' => $row['room_name'],
                'u_start' => (int)$row['u_start'],
                'u_end' => (int)$row['u_end'],
                'description' => $row['description']
            ];
        }

        return $rows;
    }

    /**
     * 获取单个位置
     */
    public static function getPlacement($id): ?array {
        foreach (self::getPlacements() as $p) {
            if ($p['id'] === (int)$id) {
                return $p;
            }
        }

        return null;
    }

    /**
     * 保存位置（新建或更新）
     *
     * @param array $data id(可选)/deviceid/rackid/u_start/u_end/description
     * @return array ['success'=>bool,'error'=>string,'id'=>int]
     */
    public static function savePlacement(array $data): array {
        $id = (int)($data['id'] ?? 0);
        $deviceId = (int)($data['deviceid'] ?? 0);
        $rackId = (int)($data['rackid'] ?? 0);
        $uStart = (int)($data['u_start'] ?? 0);
        $uEnd = (int)($data['u_end'] ?? 0);
        $description = (string)($data['description'] ?? '');

        if (!self::getDevice($deviceId)) {
            return ['success' => false, 'error' => 'device_not_found', 'id' => 0];
        }

        $rack = RackConfig::getRack($rackId);
        if (!$rack) {
            return ['success' => false, 'error' => 'rack_not_found', 'id' => 0];
        }

        $height = (int)($rack['height'] ?? 42);
        if ($uStart < 1 || $uEnd < 1 || $uStart > $height || $uEnd > $height || $uStart > $uEnd) {
            return ['success' => false, 'error' => 'invalid_position', 'id' => 0];
        }

        $room = RackConfig::getRoom($rack['room_id']);
        if (!$room) {
            return ['success' => false, 'error' => 'room_not_found', 'id' => 0];
        }

        // 与真实主机冲突
        $hosts = HostRackManager::getHostsInRack($room['name'], $rack['name']);
        foreach ($hosts as $host) {
            $hs = $host['u_start'];
            $he = $host['u_end'];
            if ($hs === null || $he === null) {
                continue;
            }
            if (!($uEnd < $hs || $uStart > $he)) {
                return ['success' => false, 'error' => 'position_occupied', 'id' => 0];
            }
        }

        // 与其他位置冲突
        if (self::isOccupied($rackId, $uStart, $uEnd, $id)) {
            return ['success' => false, 'error' => 'placeholder_occupied', 'id' => 0];
        }

        $now = date('Y-m-d H:i:s O');

        try {
            if ($id > 0) {
                DBexecute(
                    'UPDATE rack_device_placement SET deviceid='.(int)$deviceId.
                    ', rackid='.(int)$rackId.
                    ', u_start='.(int)$uStart.
                    ', u_end='.(int)$uEnd.
                    ', description='.zbx_dbstr($description).
                    ', updated_at='.zbx_dbstr($now).
                    ' WHERE placementid='.(int)$id
                );
            } else {
                $newId = self::generatePlacementId();
                DBexecute(
                    'INSERT INTO rack_device_placement (placementid, deviceid, rackid, u_start, u_end, description, created_at, updated_at)'.
                    ' VALUES ('.(int)$newId.','.(int)$deviceId.','.(int)$rackId.','.
                    (int)$uStart.','.(int)$uEnd.','.zbx_dbstr($description).','.
                    zbx_dbstr($now).','.zbx_dbstr($now).')'
                );
                $id = $newId;
            }
        } catch (\Exception $e) {
            error_log('DeviceManager::savePlacement error: '.$e->getMessage());
            return ['success' => false, 'error' => 'save_failed', 'id' => 0];
        }

        return ['success' => true, 'error' => '', 'id' => $id];
    }

    /**
     * 删除位置
     */
    public static function deletePlacement($id): bool {
        if (!self::getPlacement($id)) {
            return false;
        }

        try {
            $ret = DBexecute('DELETE FROM rack_device_placement WHERE placementid='.(int)$id);
            return $ret !== false;
        } catch (\Exception $e) {
            error_log('DeviceManager::deletePlacement error: '.$e->getMessage());
            return false;
        }
    }

    // ==================== 机柜视图用 ====================

    /**
     * 获取某机柜的全部设备位置（用于渲染）
     */
    public static function getPlacementsForRack($rackId): array {
        $result = DBselect(
            'SELECT p.placementid AS id, p.deviceid, p.rackid, p.u_start, p.u_end, p.description,'.
            ' d.name AS device_name, d.type AS device_type'.
            ' FROM rack_device_placement p'.
            ' JOIN rack_device d ON d.deviceid=p.deviceid'.
            ' WHERE p.rackid='.(int)$rackId.
            ' ORDER BY p.u_start'
        );

        $rows = [];
        while ($row = DBfetch($result)) {
            $rows[] = [
                'id' => (int)$row['id'],
                'deviceid' => (int)$row['deviceid'],
                'rackid' => (int)$row['rackid'],
                'name' => $row['device_name'],
                'type' => $row['device_type'],
                'u_start' => (int)$row['u_start'],
                'u_end' => (int)$row['u_end'],
                'description' => $row['description']
            ];
        }

        return $rows;
    }

    /**
     * 统计机柜中被设备占用的 U 数
     */
    public static function countUForRack($rackId): int {
        $row = DBfetch(DBselect(
            'SELECT COALESCE(SUM(u_end - u_start + 1), 0) AS cnt FROM rack_device_placement WHERE rackid='.(int)$rackId
        ));

        return $row ? (int)$row['cnt'] : 0;
    }

    /**
     * 判断 U 区间是否被设备位置占用（供主机分配校验）
     */
    public static function isOccupied($rackId, int $uStart, int $uEnd, int $excludePlacementId = 0): bool {
        $result = DBselect(
            'SELECT placementid, u_start, u_end FROM rack_device_placement WHERE rackid='.(int)$rackId
        );

        while ($row = DBfetch($result)) {
            if ($excludePlacementId > 0 && (int)$row['placementid'] === $excludePlacementId) {
                continue;
            }
            $ps = (int)$row['u_start'];
            $pe = (int)$row['u_end'];
            if (!($uEnd < $ps || $uStart > $pe)) {
                return true;
            }
        }

        return false;
    }

    // ==================== 内部 ====================

    private static function generateDeviceId(): int {
        $id = get_dbid('rack_device', 'deviceid');
        if ($id > 0) {
            return (int)$id;
        }

        $row = DBfetch(DBselect('SELECT COALESCE(MAX(deviceid), 0) + 1 AS nextid FROM rack_device'));
        return $row ? (int)$row['nextid'] : 1;
    }

    private static function generatePlacementId(): int {
        $id = get_dbid('rack_device_placement', 'placementid');
        if ($id > 0) {
            return (int)$id;
        }

        $row = DBfetch(DBselect('SELECT COALESCE(MAX(placementid), 0) + 1 AS nextid FROM rack_device_placement'));
        return $row ? (int)$row['nextid'] : 1;
    }
}
