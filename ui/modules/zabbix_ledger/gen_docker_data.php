<?php
/**
 * 设备台账 — 生成 100 条测试数据（直连 Docker PostgreSQL）
 * 用法: php generate_test_data_docker.php
 *
 * 注意：Docker PG 端口映射与 Host PG 冲突（都是 5433），
 * 本脚本通过 docker exec 方式运行。
 */

// 需要插入的字段信息（必须与 Docker PG 中 ledger_fields 一致）
$fields = [
    ['fid' => 60, 'name' => '资产编号', 'type' => 'text'],
    ['fid' => 61, 'name' => '资产类型', 'type' => 'text'],
    ['fid' => 62, 'name' => '资产描述', 'type' => 'text'],
    ['fid' => 63, 'name' => '品牌', 'type' => 'text'],
    ['fid' => 64, 'name' => '型号', 'type' => 'text'],
    ['fid' => 65, 'name' => '序列号', 'type' => 'text'],
    ['fid' => 66, 'name' => '机架位置', 'type' => 'text'],
    ['fid' => 67, 'name' => '设备名称', 'type' => 'text'],
    ['fid' => 68, 'name' => '业务区域', 'type' => 'text'],
    ['fid' => 69, 'name' => '管理地址', 'type' => 'text'],
    ['fid' => 70, 'name' => '版本', 'type' => 'text'],
    ['fid' => 71, 'name' => '补丁信息', 'type' => 'text'],
    ['fid' => 72, 'name' => '维护处室', 'type' => 'text'],
    ['fid' => 73, 'name' => '维护联系人', 'type' => 'text'],
    ['fid' => 74, 'name' => '入网时间', 'type' => 'date'],
    ['fid' => 75, 'name' => '维保开始时间', 'type' => 'date'],
    ['fid' => 76, 'name' => '维保结束时间', 'type' => 'date'],
    ['fid' => 77, 'name' => '备注', 'type' => 'text'],
];

$departments = ['技术部', '运维部', '研发部', '安全部', '测试部'];
$statuses    = ['在库', '使用中', '维修中', '已报废'];
$models      = ['ThinkPad X1 Carbon', 'Dell OptiPlex 7080', 'MacBook Pro 14"', 'HP EliteDesk 800',
                'Lenovo P340', 'Dell PowerEdge R740', 'Huawei S5720', 'Cisco ISR 4331',
                'H3C S5560', 'Inspur NF5280M5'];
$people      = ['张伟', '王芳', '李强', '赵敏', '刘洋', '陈静', '杨磊', '黄丽', '周明', '吴秀英'];
$locations   = ['A栋3楼机房', 'A栋5楼办公区', 'B栋2楼机房', 'B栋4楼研发区',
                'C栋1楼数据中心', 'C栋6楼会议室', 'D栋2楼运维中心', 'D栋5楼安全中心'];
$brands      = ['联想', '戴尔', '苹果', 'HP', '华为', '思科', '华三', '浪潮'];
$assetTypes  = ['服务器', '交换机', '路由器', '防火墙', '工作站', '笔记本', '台式机', '存储设备'];

$now = time();
$rows = [];

for ($i = 1; $i <= 100; $i++) {
    $deviceName = sprintf("DEV-%s-%03d", chr(65 + (($i-1) % 26)), $i);
    $sn = sprintf("SN-%06d", $i);
    $ip = "10.0." . intdiv($i - 1, 254) . "." . ((($i - 1) % 254) + 1);
    $model = $models[array_rand($models)];

    $vals = [
        $sn,                                          // 资产编号 (PK)
        $assetTypes[array_rand($assetTypes)],          // 资产类型
        "设备描述-" . $i,                              // 资产描述
        $brands[array_rand($brands)],                  // 品牌
        $model,                                       // 型号
        $sn,                                          // 序列号
        $locations[array_rand($locations)],            // 机架位置
        $deviceName,                                  // 设备名称
        $departments[array_rand($departments)],        // 业务区域
        $ip,                                          // 管理地址
        'v' . rand(1,5) . '.' . rand(0,9),            // 版本
        'PATCH-' . date('Ym') . '-' . rand(1,10),     // 补丁信息
        $departments[array_rand($departments)],        // 维护处室
        $people[array_rand($people)],                  // 维护联系人
        date('Y-m-d', $now - rand(30, 1095) * 86400), // 入网时间
        date('Y-m-d', $now - rand(30, 365) * 86400),  // 维保开始时间
        date('Y-m-d', $now + rand(0, 730) * 86400),   // 维保结束时间
        '',                                           // 备注
    ];

    $rows[] = $vals;
}

// 生成 SQL 脚本
$sql = "-- 清空旧数据\n";
$sql .= "DELETE FROM ledger_field_values;\n";
$sql .= "DELETE FROM ledger_devices;\n\n";
$sql .= "-- 插入 100 条测试数据\n";

foreach ($rows as $i => $vals) {
    $sql .= "INSERT INTO ledger_devices DEFAULT VALUES;\n";
}

$sql .= "\n-- 获取 device_id 并插入字段值\n";
$sql .= "DO \$\$\n";
$sql .= "DECLARE\n";
$sql .= "  did bigint;\n";
$sql .= "BEGIN\n";
foreach ($rows as $i => $vals) {
    $sql .= "  INSERT INTO ledger_devices DEFAULT VALUES RETURNING device_id INTO did;\n";
    foreach ($vals as $j => $v) {
        if ($v === '') continue;
        $escaped = str_replace("'", "''", $v);
        $sql .= "  INSERT INTO ledger_field_values (device_id, field_id, value) VALUES (did, {$fields[$j]['fid']}, '{$escaped}') ON CONFLICT (device_id, field_id) DO UPDATE SET value=EXCLUDED.value;\n";
    }
}
$sql .= "END;\n\$\$;\n";

// 输出到 stdout
echo $sql;
