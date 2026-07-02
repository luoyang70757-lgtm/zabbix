<?php
/**
 * 设备台账 — 生成 100 条测试数据
 * 用法: php generate_test_data.php          # 追加数据
 *        php generate_test_data.php --clear  # 清除旧数据后重新生成
 */

$DB = [
    'TYPE'     => 'POSTGRESQL',
    'SERVER'   => '127.0.0.1',
    'PORT'     => '5433',
    'DATABASE' => 'zabbix',
    'USER'     => 'zabbix',
    'PASSWORD' => 'zabbix_pwd',
    'SCHEMA'   => '',
];

$dsn = "pgsql:host={$DB['SERVER']};port={$DB['PORT']};dbname={$DB['DATABASE']}";
$pdo = new PDO($dsn, $DB['USER'], $DB['PASSWORD'], [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);

echo "=== 设备台账测试数据生成工具 ===\n\n";

// ── 检测已有字段，如无则创建默认字段 ──
$fields = $pdo->query("SELECT * FROM ledger_fields WHERE mode='offline' ORDER BY sort_order, field_id")->fetchAll();

$defaultFields = [
    ['name' => '设备名称', 'field_type' => 'text', 'required' => 1, 'is_pk' => 1],
    ['name' => 'IP地址', 'field_type' => 'text', 'required' => 0, 'is_pk' => 0],
    ['name' => '设备型号', 'field_type' => 'text', 'required' => 0, 'is_pk' => 0],
    ['name' => '所属部门', 'field_type' => 'select', 'options' => '["技术部","运维部","研发部","安全部","测试部"]', 'required' => 0, 'is_pk' => 0],
    ['name' => '位置', 'field_type' => 'text', 'required' => 0, 'is_pk' => 0],
    ['name' => '负责人', 'field_type' => 'text', 'required' => 0, 'is_pk' => 0],
    ['name' => '采购日期', 'field_type' => 'date', 'required' => 0, 'is_pk' => 0],
    ['name' => '状态', 'field_type' => 'select', 'options' => '["在库","使用中","维修中","已报废"]', 'required' => 0, 'is_pk' => 0],
];

if (empty($fields)) {
    echo "未检测到字段，正在创建默认字段...\n";
    $max = (int)$pdo->query("SELECT COALESCE(MAX(sort_order),-1) FROM ledger_fields WHERE mode='offline'")->fetchColumn();
    $stmt = $pdo->prepare("INSERT INTO ledger_fields (name,field_type,sort_order,options,required,is_pk,mode) VALUES (:n,:t,:o,:opt,:r,:pk,'offline') RETURNING *");
    $fields = [];
    foreach ($defaultFields as $i => $df) {
        $stmt->execute([
            'n'   => $df['name'],
            't'   => $df['field_type'],
            'o'   => $max + 1 + $i,
            'opt' => $df['options'] ?? null,
            'r'   => (int)($df['required'] ?? 0),
            'pk'  => (int)($df['is_pk'] ?? 0),
        ]);
        $fields[] = $stmt->fetch();
    }
    echo "创建了 " . count($fields) . " 个字段\n\n";
} else {
    echo "已有 " . count($fields) . " 个字段，直接使用\n\n";
}

// 兼容旧表无 is_pk 列
foreach ($fields as &$f) {
    if (!array_key_exists('is_pk', $f)) $f['is_pk'] = 0;
}
unset($f);

// 显示字段列表
echo "字段列表:\n";
foreach ($fields as $i => $f) {
    $pk = ($f['is_pk'] ?? 0) == 1 ? ' [PK]' : '';
    echo "  {$f['field_id']}. {$f['name']} ({$f['field_type']}){$pk}\n";
}
echo "\n";

// ── 生成测试数据 ──
$departments = ['技术部', '运维部', '研发部', '安全部', '测试部'];
$statuses    = ['在库', '使用中', '维修中', '已报废'];
$models      = ['ThinkPad X1 Carbon', 'Dell OptiPlex 7080', 'MacBook Pro 14"', 'HP EliteDesk 800', 'Lenovo P340', 'Dell PowerEdge R740', 'Huawei S5720', 'Cisco ISR 4331', 'H3C S5560', 'Inspur NF5280M5'];
$people      = ['张伟', '王芳', '李强', '赵敏', '刘洋', '陈静', '杨磊', '黄丽', '周明', '吴秀英'];
$locations   = ['A栋3楼机房', 'A栋5楼办公区', 'B栋2楼机房', 'B栋4楼研发区', 'C栋1楼数据中心', 'C栋6楼会议室', 'D栋2楼运维中心', 'D栋5楼安全中心'];

$fieldCount = count($fields);
$now = time();

// ── 清除旧数据（--clear 参数）──
if (in_array('--clear', $_SERVER['argv'] ?? [])) {
    echo "正在清除旧数据...\n";
    $pdo->exec("DELETE FROM ledger_field_values");
    $pdo->exec("DELETE FROM ledger_devices");
    echo "旧数据已清除\n\n";
}

echo "正在生成 100 条测试数据...\n";

$pdo->beginTransaction();
try {
    $insertDevice = $pdo->query("INSERT INTO ledger_devices DEFAULT VALUES RETURNING device_id");
    $insertValue  = $pdo->prepare("INSERT INTO ledger_field_values (device_id, field_id, value) VALUES (:d, :f, :v) ON CONFLICT (device_id, field_id) DO UPDATE SET value=EXCLUDED.value");

    for ($i = 1; $i <= 100; $i++) {
        $insertDevice->execute();
        $deviceId = (int)$insertDevice->fetchColumn();

        $deviceName = sprintf("DEV-%s-%03d", chr(65 + ($i % 26)), $i);
        $ip = "10.0." . intdiv($i - 1, 254) . "." . ((($i - 1) % 254) + 1);

        // 关键词映射：根据字段名关键词智能生成值
        foreach ($fields as $f) {
            $name = $f['name'] ?? '';
            $val = '测试数据_' . $i;
            if (str_contains($name, '名称') || str_contains($name, '设备名')) {
                $val = $deviceName;
            } elseif (str_contains($name, 'IP') || str_contains($name, '管理地址')) {
                $val = $ip;
            } elseif (str_contains($name, '型号') || str_contains($name, '品牌')) {
                $val = $models[array_rand($models)];
            } elseif (str_contains($name, '部门') || str_contains($name, '处室')) {
                $val = $departments[array_rand($departments)];
            } elseif (str_contains($name, '位置') || str_contains($name, '机架')) {
                $val = $locations[array_rand($locations)];
            } elseif (str_contains($name, '联系人') || str_contains($name, '负责人')) {
                $val = $people[array_rand($people)];
            } elseif (str_contains($name, '日期') || str_contains($name, '时间') || $f['field_type'] === 'date') {
                $val = date('Y-m-d', $now - rand(30, 1095) * 86400);
            } elseif (str_contains($name, '状态') || str_contains($name, '类型')) {
                $val = $statuses[array_rand($statuses)];
            } elseif (str_contains($name, '编号') || str_contains($name, '序列号')) {
                $val = sprintf("SN-%06d", $i);
            } elseif (str_contains($name, '版本')) {
                $val = 'v' . rand(1, 5) . '.' . rand(0, 9) . '.' . rand(0, 99);
            } elseif (str_contains($name, '补丁')) {
                $val = 'PATCH-' . date('Ym') . '-' . rand(1, 10);
            }
            $insertValue->execute(['d' => $deviceId, 'f' => $f['field_id'], 'v' => $val]);
        }
    }

    $pdo->commit();
    echo "成功生成 100 条测试数据！\n\n";

} catch (Exception $e) {
    $pdo->rollBack();
    echo "错误: " . $e->getMessage() . "\n";
    exit(1);
}

// ── 展示样例（取前4个字段作为表头）──
$displayFields = array_slice($fields, 0, min(4, count($fields)));

echo "样例数据（前5条）:\n";
$header = str_pad('序号', 6);
foreach ($displayFields as $f) {
    $header .= str_pad(mb_substr($f['name'], 0, 12), 16);
}
echo $header . "\n" . str_repeat('-', 6 + count($displayFields) * 16) . "\n";

$sample = $pdo->query("
    SELECT d.device_id, fv.value, f.name as fname, f.sort_order
    FROM ledger_devices d
    LEFT JOIN ledger_field_values fv ON d.device_id = fv.device_id
    LEFT JOIN ledger_fields f ON fv.field_id = f.field_id AND f.mode='offline'
    ORDER BY d.device_id, f.sort_order
    LIMIT " . (5 * count($fields) + 1) . "
")->fetchAll();

$grouped = [];
foreach ($sample as $s) {
    $did = $s['device_id'];
    if (!isset($grouped[$did])) $grouped[$did] = [];
    $fname = $s['fname'] ?? '';
    if ($fname !== '') $grouped[$did][$fname] = $s['value'];
}

$idx = 0;
foreach ($grouped as $did => $vals) {
    $idx++;
    if ($idx > 5) break;
    $line = str_pad((string)$idx, 6);
    foreach ($displayFields as $f) {
        $line .= str_pad(mb_substr($vals[$f['name']] ?? '', 0, 14), 16);
    }
    echo $line . "\n";
}

echo "\n=== 完成 ===\n";
