<?php
// Pure JSON output — no Zabbix page wrapper
$json = $data['json'] ?? ['success' => false, 'error' => 'No data'];
header('Content-Type: application/json; charset=UTF-8');
echo json_encode($json);
