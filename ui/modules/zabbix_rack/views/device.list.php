<?php
/**
 * 设备库页面
 *
 * 管理不纳入 Zabbix 主机统计的机柜设备（配线架 / 空面板 / 预留位）。
 * 一个设备可以挂多条位置，即同时占用多个机柜的 U 位。
 */

require_once dirname(__DIR__) . '/lib/LanguageManager.php';
require_once dirname(__DIR__) . '/lib/ViewRenderer.php';

use Modules\ZabbixRack\Lib\LanguageManager;
use Modules\ZabbixRack\Lib\ViewRenderer;

$devices = $data['devices'] ?? [];
$placements = $data['placements'] ?? [];
$rooms = $data['rooms'] ?? [];
$racks = $data['racks'] ?? [];

$pageTitle = LanguageManager::t('device_library');

// ==================== 样式 ====================
$styleTag = new CTag('style', true, '
.device-page { font-family: Arial, Tahoma, Verdana, sans-serif; }
.device-toolbar { display: flex; gap: 10px; margin: 12px 0 18px; }
.device-hint { background: #eef4fb; border-left: 4px solid #3498db; padding: 10px 14px; border-radius: 6px; color: #2c3e50; font-size: 13px; margin-bottom: 16px; }
.device-section { margin-bottom: 26px; }
.device-section h3 { font-size: 15px; margin: 0 0 10px; color: #2c3e50; }
.device-table { width: 100%; border-collapse: collapse; background: #fff; border-radius: 8px; overflow: hidden; box-shadow: 0 1px 3px rgba(0,0,0,.1); }
.device-table th { background: #34495e; color: #fff; font-size: 13px; padding: 10px 12px; text-align: left; white-space: nowrap; }
.device-table td { padding: 9px 12px; border-top: 1px solid #eceff1; font-size: 13px; color: #2c3e50; }
.device-table tr:hover td { background: #f7fafc; }
.device-empty { padding: 18px; text-align: center; color: #95a5a6; font-size: 13px; }
.device-badge { display: inline-block; padding: 2px 8px; border-radius: 10px; background: #e8f5e9; color: #2e7d32; font-size: 12px; }
.device-modal-overlay { position: fixed; inset: 0; background: rgba(0,0,0,.45); display: none; align-items: center; justify-content: center; z-index: 9999; }
.device-modal-overlay.visible { display: flex; }
.device-modal { background: #fff; border-radius: 10px; width: 460px; max-width: 92vw; box-shadow: 0 12px 40px rgba(0,0,0,.25); }
.device-modal-header { display: flex; align-items: center; justify-content: space-between; padding: 14px 18px; border-bottom: 1px solid #eceff1; }
.device-modal-header h3 { margin: 0; font-size: 15px; }
.device-modal-close { border: 0; background: transparent; font-size: 20px; cursor: pointer; color: #7f8c8d; }
.device-modal-body { padding: 16px 18px; max-height: 60vh; overflow: auto; }
.device-modal-footer { display: flex; gap: 10px; padding: 12px 18px; border-top: 1px solid #eceff1; }
.device-form-group { margin-bottom: 14px; }
.device-form-group label { display: block; font-size: 13px; color: #34495e; margin-bottom: 6px; }
.device-form-group input, .device-form-group select, .device-form-group textarea { width: 100%; box-sizing: border-box; padding: 8px 10px; border: 1px solid #cfd8dc; border-radius: 6px; font-size: 13px; }
.device-form-row { display: flex; gap: 12px; }
.device-form-row .device-form-group { flex: 1; }
.btn-device { padding: 7px 14px; border-radius: 6px; border: 0; cursor: pointer; font-size: 13px; }
.btn-device.primary { background: #3498db; color: #fff; }
.btn-device.success { background: #27ae60; color: #fff; }
.btn-device.danger { background: #e74c3c; color: #fff; }
.btn-device.secondary { background: #ecf0f1; color: #34495e; }
.btn-device.small { padding: 4px 10px; font-size: 12px; }
');

// ==================== 内容 ====================
$html = '';

$html .= '<div class="device-hint">'
    . LanguageManager::t('device_library_hint')
    . '</div>';

$html .= '<div class="device-toolbar">'
    . '<button class="btn-device primary" onclick="DevicePage.openDeviceModal()">➕ ' . LanguageManager::t('add_device') . '</button>'
    . '<button class="btn-device success" onclick="DevicePage.openPlacementModal(null, null)">🔗 ' . LanguageManager::t('add_placement') . '</button>'
    . '</div>';

// --- 设备表 ---
$html .= '<div class="device-section"><h3>🧩 ' . LanguageManager::t('device') . ' (' . count($devices) . ')</h3>';

if (!$devices) {
    $html .= '<div class="device-empty">' . LanguageManager::t('no_devices') . '</div>';
} else {
    $html .= '<table class="device-table"><thead><tr>'
        . '<th>' . LanguageManager::t('device_name') . '</th>'
        . '<th>' . LanguageManager::t('device_type') . '</th>'
        . '<th>' . LanguageManager::t('placement_count') . '</th>'
        . '<th>' . LanguageManager::t('description') . '</th>'
        . '<th>' . LanguageManager::t('actions') . '</th>'
        . '</tr></thead><tbody>';

    foreach ($devices as $d) {
        $id = (int)$d['id'];
        $name = htmlspecialchars($d['name']);
        $typeLabel = LanguageManager::t('placeholder_' . $d['type']);
        if ($typeLabel === 'placeholder_' . $d['type']) {
            $typeLabel = htmlspecialchars($d['type']);
        }
        $desc = htmlspecialchars($d['description'] ?? '');

        $html .= '<tr>'
            . '<td><strong>' . $name . '</strong></td>'
            . '<td><span class="device-badge">' . $typeLabel . '</span></td>'
            . '<td>' . (int)$d['placement_count'] . '</td>'
            . '<td>' . ($desc !== '' ? $desc : '-') . '</td>'
            . '<td>'
            . '<button class="btn-device secondary small" onclick="DevicePage.openDeviceModal(' . $id . ')">✏️ ' . LanguageManager::t('edit') . '</button> '
            . '<button class="btn-device secondary small" onclick="DevicePage.openPlacementModal(null, ' . $id . ')">🔗 ' . LanguageManager::t('add_placement') . '</button> '
            . '<button class="btn-device danger small" onclick="DevicePage.deleteDevice(' . $id . ')">🗑️</button>'
            . '</td></tr>';
    }

    $html .= '</tbody></table>';
}
$html .= '</div>';

// --- 位置表 ---
$html .= '<div class="device-section"><h3>📍 ' . LanguageManager::t('placements') . ' (' . count($placements) . ')</h3>';

if (!$placements) {
    $html .= '<div class="device-empty">' . LanguageManager::t('no_placements') . '</div>';
} else {
    $html .= '<table class="device-table"><thead><tr>'
        . '<th>' . LanguageManager::t('device_name') . '</th>'
        . '<th>' . LanguageManager::t('room') . '</th>'
        . '<th>' . LanguageManager::t('rack') . '</th>'
        . '<th>' . LanguageManager::t('position') . '</th>'
        . '<th>' . LanguageManager::t('description') . '</th>'
        . '<th>' . LanguageManager::t('actions') . '</th>'
        . '</tr></thead><tbody>';

    foreach ($placements as $p) {
        $pid = (int)$p['id'];
        $html .= '<tr>'
            . '<td><strong>' . htmlspecialchars($p['device_name']) . '</strong></td>'
            . '<td>' . htmlspecialchars($p['room_name']) . '</td>'
            . '<td>' . htmlspecialchars($p['rack_name']) . '</td>'
            . '<td>U' . (int)$p['u_start'] . ' - U' . (int)$p['u_end'] . '</td>'
            . '<td>' . (($p['description'] ?? '') !== '' ? htmlspecialchars($p['description']) : '-') . '</td>'
            . '<td>'
            . '<button class="btn-device secondary small" onclick="DevicePage.openPlacementModal(' . $pid . ')">✏️ ' . LanguageManager::t('edit') . '</button> '
            . '<button class="btn-device danger small" onclick="DevicePage.deletePlacement(' . $pid . ')">🗑️</button>'
            . '</td></tr>';
    }

    $html .= '</tbody></table>';
}
$html .= '</div>';

// ==================== 弹窗 ====================
// 设备弹窗
$html .= '<div class="device-modal-overlay" id="device-modal">'
    . '<div class="device-modal">'
    . '<div class="device-modal-header"><h3 id="device-modal-title">' . LanguageManager::t('add_device') . '</h3>'
    . '<button class="device-modal-close" onclick="DevicePage.closeModal(\'device-modal\')">×</button></div>'
    . '<div class="device-modal-body">'
    . '<input type="hidden" id="device-id" value="">'
    . '<div class="device-form-group"><label>🏷️ ' . LanguageManager::t('device_name') . '</label>'
    . '<input type="text" id="device-name" placeholder="' . LanguageManager::t('placeholder_patch_panel') . '"></div>'
    . '<div class="device-form-group"><label>📂 ' . LanguageManager::t('device_type') . '</label>'
    . '<select id="device-type">'
    . '<option value="patch_panel">' . LanguageManager::t('placeholder_patch_panel') . '</option>'
    . '<option value="blank">' . LanguageManager::t('placeholder_blank') . '</option>'
    . '<option value="reserved">' . LanguageManager::t('placeholder_reserved') . '</option>'
    . '</select></div>'
    . '<div class="device-form-group"><label>📝 ' . LanguageManager::t('description') . '</label>'
    . '<textarea id="device-desc" rows="2"></textarea></div>'
    . '</div>'
    . '<div class="device-modal-footer">'
    . '<button class="btn-device secondary" onclick="DevicePage.closeModal(\'device-modal\')">' . LanguageManager::t('cancel') . '</button>'
    . '<button class="btn-device success" onclick="DevicePage.saveDevice()">✅ ' . LanguageManager::t('confirm') . '</button>'
    . '</div></div></div>';

// 位置弹窗
$rackOptions = '';
foreach ($racks as $rack) {
    $rackOptions .= '<option value="' . (int)$rack['id'] . '">'
        . htmlspecialchars(($rack['room_name'] ?? '') . ' / ' . $rack['name'])
        . '</option>';
}
$deviceOptions = '';
foreach ($devices as $d) {
    $deviceOptions .= '<option value="' . (int)$d['id'] . '">' . htmlspecialchars($d['name']) . '</option>';
}

$html .= '<div class="device-modal-overlay" id="placement-modal">'
    . '<div class="device-modal">'
    . '<div class="device-modal-header"><h3 id="placement-modal-title">' . LanguageManager::t('add_placement') . '</h3>'
    . '<button class="device-modal-close" onclick="DevicePage.closeModal(\'placement-modal\')">×</button></div>'
    . '<div class="device-modal-body">'
    . '<input type="hidden" id="placement-id" value="">'
    . '<div class="device-form-group"><label>🧩 ' . LanguageManager::t('device') . '</label>'
    . '<select id="placement-device">' . $deviceOptions . '</select></div>'
    . '<div class="device-form-group"><label>🗄️ ' . LanguageManager::t('rack') . '</label>'
    . '<select id="placement-rack">' . $rackOptions . '</select></div>'
    . '<div class="device-form-row">'
    . '<div class="device-form-group"><label>⬆️ ' . LanguageManager::t('u_start') . '</label>'
    . '<input type="number" id="placement-u-start" min="1"></div>'
    . '<div class="device-form-group"><label>⬇️ ' . LanguageManager::t('u_end') . '</label>'
    . '<input type="number" id="placement-u-end" min="1"></div>'
    . '</div>'
    . '<div class="device-form-group"><label>📝 ' . LanguageManager::t('description') . '</label>'
    . '<textarea id="placement-desc" rows="2"></textarea></div>'
    . '</div>'
    . '<div class="device-modal-footer">'
    . '<button class="btn-device danger" id="placement-delete-btn" style="display:none;" onclick="DevicePage.deletePlacementFromModal()">🗑️ ' . LanguageManager::t('remove') . '</button>'
    . '<div style="flex:1;"></div>'
    . '<button class="btn-device secondary" onclick="DevicePage.closeModal(\'placement-modal\')">' . LanguageManager::t('cancel') . '</button>'
    . '<button class="btn-device success" onclick="DevicePage.savePlacement()">✅ ' . LanguageManager::t('confirm') . '</button>'
    . '</div></div></div>';

$i18n = [
    'add_device' => LanguageManager::t('add_device'),
    'edit_device' => LanguageManager::t('edit_device'),
    'add_placement' => LanguageManager::t('add_placement'),
    'edit_placement' => LanguageManager::t('edit_placement'),
    'operation_failed' => LanguageManager::t('operation_failed'),
    'patch_panel' => LanguageManager::t('placeholder_patch_panel'),
    'confirm_delete_device' => LanguageManager::t('confirm_delete_device'),
    'confirm_delete_placeholder' => LanguageManager::t('confirm_delete_placeholder')
];

$devicesJson = json_encode($devices, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
$placementsJson = json_encode($placements, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
$i18nJson = json_encode($i18n, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);

$html .= '<script>
var DevicePage = (function () {
    "use strict";

    var devices = ' . $devicesJson . ';
    var placements = ' . $placementsJson . ';
    var i18n = ' . $i18nJson . ';

    function $(id) { return document.getElementById(id); }

    function openModal(id) { $(id).classList.add("visible"); }
    function closeModal(id) { $(id).classList.remove("visible"); }

    function post(action, data) {
        var fd = new FormData();
        fd.append("action", action);
        for (var k in data) { if (data.hasOwnProperty(k)) fd.append(k, data[k]); }
        return fetch("zabbix.php", { method: "POST", body: fd })
            .then(function (r) { return r.json(); });
    }

    function findDevice(id) {
        for (var i = 0; i < devices.length; i++) { if (devices[i].id === parseInt(id)) return devices[i]; }
        return null;
    }
    function findPlacement(id) {
        for (var i = 0; i < placements.length; i++) { if (placements[i].id === parseInt(id)) return placements[i]; }
        return null;
    }

    return {
        closeModal: closeModal,

        openDeviceModal: function (id) {
            var d = id ? findDevice(id) : null;
            $("device-id").value = d ? d.id : "";
            $("device-modal-title").textContent = d ? i18n.edit_device : i18n.add_device;
            $("device-name").value = d ? d.name : i18n.patch_panel;
            $("device-type").value = d ? d.type : "patch_panel";
            $("device-desc").value = d ? (d.description || "") : "";
            openModal("device-modal");
        },

        saveDevice: function () {
            var data = {
                id: $("device-id").value,
                name: $("device-name").value.trim(),
                type: $("device-type").value,
                description: $("device-desc").value
            };
            if (!data.name) { alert(i18n.operation_failed); return; }
            post("device.save", data).then(function (r) {
                if (r.success) { location.reload(); }
                else { alert(r.error || r.message || i18n.operation_failed); }
            }).catch(function () { alert(i18n.operation_failed); });
        },

        deleteDevice: function (id) {
            if (!confirm(i18n.confirm_delete_device)) return;
            post("device.delete", { id: id }).then(function (r) {
                if (r.success) { location.reload(); }
                else { alert(r.error || r.message || i18n.operation_failed); }
            }).catch(function () { alert(i18n.operation_failed); });
        },

        openPlacementModal: function (id, deviceId) {
            var p = id ? findPlacement(id) : null;
            $("placement-id").value = p ? p.id : "";
            $("placement-modal-title").textContent = p ? i18n.edit_placement : i18n.add_placement;

            if (p) {
                $("placement-device").value = p.deviceid;
                $("placement-rack").value = p.rackid;
                $("placement-u-start").value = p.u_start;
                $("placement-u-end").value = p.u_end;
                $("placement-desc").value = p.description || "";
                $("placement-delete-btn").style.display = "inline-block";
            } else {
                if (deviceId) $("placement-device").value = deviceId;
                $("placement-u-start").value = "";
                $("placement-u-end").value = "";
                $("placement-desc").value = "";
                $("placement-delete-btn").style.display = "none";
            }
            openModal("placement-modal");
        },

        savePlacement: function () {
            var data = {
                id: $("placement-id").value,
                deviceid: $("placement-device").value,
                rackid: $("placement-rack").value,
                u_start: $("placement-u-start").value,
                u_end: $("placement-u-end").value,
                description: $("placement-desc").value
            };
            post("placement.save", data).then(function (r) {
                if (r.success) { location.reload(); }
                else { alert(r.error || r.message || i18n.operation_failed); }
            }).catch(function () { alert(i18n.operation_failed); });
        },

        deletePlacement: function (id) {
            if (!confirm(i18n.confirm_delete_placeholder)) return;
            post("placement.delete", { id: id }).then(function (r) {
                if (r.success) { location.reload(); }
                else { alert(r.error || r.message || i18n.operation_failed); }
            }).catch(function () { alert(i18n.operation_failed); });
        },

        deletePlacementFromModal: function () {
            var id = $("placement-id").value;
            if (!id) return;
            if (!confirm(i18n.confirm_delete_placeholder)) return;
            post("placement.delete", { id: id }).then(function (r) {
                if (r.success) { location.reload(); }
                else { alert(r.error || r.message || i18n.operation_failed); }
            }).catch(function () { alert(i18n.operation_failed); });
        }
    };
})();

document.querySelectorAll(".device-modal-overlay").forEach(function (m) {
    m.addEventListener("click", function (e) { if (e.target === this) this.classList.remove("visible"); });
});
</script>';

// CTag/CDiv 会对字符串内容做 htmlspecialchars，这里需要原样输出 HTML，
// 因此用 CJsScript（CObject 容器，不做转义）包裹后再放入外层 div。
$content = (new CDiv())->addClass('device-page');
$content->addItem(new CJsScript($html));

ViewRenderer::render($pageTitle, $styleTag, $content);
