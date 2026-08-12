<?php
/**
 * Spreadsheet main view - Handsontable
 */

require_once dirname(__DIR__) . '/lib/LanguageManager.php';
require_once dirname(__DIR__) . '/lib/ViewRenderer.php';

use Modules\ZabbixSpreadsheet\Lib\LanguageManager;
use Modules\ZabbixSpreadsheet\Lib\ViewRenderer;

$data   = $data ?? [];
$fields = $data['fields'] ?? [];
$rows   = $data['rows'] ?? [];
$total  = $data['total'] ?? 0;

$pageTitle = LanguageManager::t('Spreadsheet');

$fieldsJson = json_encode($fields, JSON_UNESCAPED_UNICODE);

// Build column headers and data
$headers = [LanguageManager::t('ID')];
foreach ($fields as $f) {
    $headers[] = $f['name'];
}

$tableData = [];
foreach ($rows as $r) {
    $row = [$r['row_id']];
    foreach ($fields as $f) {
        $row[] = $r['values'][$f['field_id']] ?? '';
    }
    $tableData[] = $row;
}

$headersJson = json_encode($headers, JSON_UNESCAPED_UNICODE);
$tableDataJson = json_encode($tableData, JSON_UNESCAPED_UNICODE);

// Module asset URL
$assetUrl = 'modules/zabbix_spreadsheet/assets';

$css = '
:root { --ss-bg: #f5f6fa; --ss-text: #1a1a2e; --ss-primary: #2563eb; }
body { background: var(--ss-bg); font-family: Arial, Tahoma, Verdana, sans-serif; margin:0; }
.ss-wrap { padding: 10px; }
.ss-toolbar { display: flex; gap: 6px; margin-bottom: 8px; align-items: center; flex-wrap: wrap; }
.ss-btn { padding: 5px 12px; border: none; border-radius: 4px; font-size: 12px; cursor: pointer; font-weight: 600; }
.ss-btn-primary { background: #2563eb; color: #fff; }
.ss-btn-primary:hover { background: #1d4ed8; }
.ss-btn-danger { background: #dc2626; color: #fff; }
.ss-btn-outline { background: #fff; color: #374151; border: 1px solid #d1d5db; }
.ss-stats { font-size: 12px; color: #6b7280; margin-left: auto; }
.ss-table-wrap { background: #fff; border: 1px solid #e5e7eb; border-radius: 6px; overflow: hidden; }
#ss-grid { height: calc(100vh - 140px); width: 100%; }
.handsontable .htContextMenu table tbody td { font-size: 12px; }
.handsontable .changeType { display: none; }
/* Import Modal */
.ss-overlay { display:none; position:fixed; top:0; left:0; right:0; bottom:0; background:rgba(0,0,0,0.4); z-index:9999; }
.ss-modal { position:fixed; top:50%; left:50%; transform:translate(-50%,-50%); background:#fff; border-radius:8px; padding:24px; min-width:400px; box-shadow:0 8px 30px rgba(0,0,0,0.2); z-index:10000; }
.ss-modal h3 { margin:0 0 16px; font-size:16px; color:#1f2937; }
.ss-modal label { display:block; font-size:13px; color:#374151; margin-bottom:6px; font-weight:600; }
.ss-modal input[type=file] { display:block; margin-bottom:12px; font-size:13px; }
.ss-modal .ss-hint { font-size:12px; color:#9ca3af; margin-bottom:12px; }
.ss-modal-actions { display:flex; gap:8px; justify-content:flex-end; margin-top:16px; }
.ss-progress { display:none; margin-top:12px; padding:8px 12px; border-radius:4px; font-size:13px; background:#f0fdf4; color:#16a34a; }
.ss-progress.error { background:#fef2f2; color:#dc2626; }
';

$styleTag = new CTag('style', true, $css);

// ── Toolbar ──
$toolbar = (new CDiv())->addClass('ss-toolbar');
$toolbar->addItem((new CTag('button', true, '+ ' . LanguageManager::t('Add Row')))->setAttribute('onclick', 'SS.addRow()')->addClass('ss-btn ss-btn-primary'));
$toolbar->addItem((new CTag('button', true, LanguageManager::t('Delete Selected')))->setAttribute('onclick', 'SS.deleteSelected()')->addClass('ss-btn ss-btn-danger'));
$toolbar->addItem((new CTag('button', true, LanguageManager::t('Import')))->setAttribute('onclick', 'SS.doImport()')->addClass('ss-btn ss-btn-primary'));
$toolbar->addItem((new CTag('button', true, LanguageManager::t('Export')))->setAttribute('onclick', 'SS.doExport()')->addClass('ss-btn ss-btn-primary'));
$toolbar->addItem((new CTag('button', true, LanguageManager::t('Manage Fields')))->setAttribute('onclick', 'SS.toggleFields()')->addClass('ss-btn ss-btn-outline'));
$toolbar->addItem((new CTag('span', true, LanguageManager::t('Records') . ': ' . $total))->addClass('ss-stats'));

$container = (new CDiv())->addClass('ss-wrap');

// Field dropdown
$fieldDropdown = '';
$fieldDropdown .= '<div class="ss-field-dropdown" id="ss-field-dropdown" style="display:none;position:absolute;top:36px;left:0;background:#fff;border:1px solid #e5e7eb;border-radius:6px;padding:12px;z-index:100;min-width:240px;box-shadow:0 4px 12px rgba(0,0,0,0.1)">';
$fieldDropdown .= '<h4 style="margin:0 0 8px;font-size:13px">' . LanguageManager::t('Manage Fields') . '</h4>';
$fieldDropdown .= '<div id="ss-field-list"></div>';
$fieldDropdown .= '<hr style="margin:6px 0">';
$fieldDropdown .= '<div style="display:flex;align-items:center;gap:6px">';
$fieldDropdown .= '<input type="text" id="ss-new-field-name" placeholder="' . LanguageManager::t('Name') . '" style="flex:1;padding:4px 8px;border:1px solid #d1d5db;border-radius:4px;font-size:12px">';
$fieldDropdown .= '<select id="ss-new-field-type" style="padding:4px;border:1px solid #d1d5db;border-radius:4px;font-size:12px"><option value="text">Text</option><option value="number">Number</option><option value="select">Select</option><option value="date">Date</option></select>';
$fieldDropdown .= '<button onclick="SS.addField()" class="ss-btn ss-btn-primary" style="padding:2px 8px;font-size:14px">+</button>';
$fieldDropdown .= '</div></div>';

$container->addItem($toolbar);
echo '<div style="position:relative;display:inline-block;margin-bottom:8px">' . $fieldDropdown . '</div>';

// ── Import Modal ──
echo '<div class="ss-overlay" id="ss-import-overlay" onclick="if(event.target===this)SS.closeImport()">
  <div class="ss-modal">
    <h3>' . LanguageManager::t('Import') . '</h3>
    <label for="ss-import-file">' . LanguageManager::t('Select File') . '</label>
    <input type="file" id="ss-import-file" accept=".csv,.xlsx,.xls">
    <p class="ss-hint">' . LanguageManager::t('Supported formats: CSV, XLSX. The first row must be column headers.') . '</p>
    <div class="ss-progress" id="ss-import-progress"></div>
    <div class="ss-modal-actions">
      <button class="ss-btn ss-btn-outline" onclick="SS.closeImport()">' . LanguageManager::t('Cancel') . '</button>
      <button class="ss-btn ss-btn-primary" onclick="SS.startImport()">' . LanguageManager::t('Import') . '</button>
    </div>
  </div>
</div>';

$container->addItem(new CTag('div', true, '', ['id' => 'ss-grid', 'class' => 'ss-table-wrap']));

// ── JavaScript ──
$i18n = [
    'save_failed' => LanguageManager::t('save_failed'),
    'delete_failed' => LanguageManager::t('delete_failed'),
    'confirm_delete' => LanguageManager::t('Confirm') . ' ' . LanguageManager::t('Delete') . '?',
    'no_row_selected' => 'No rows selected',
    'add_row' => LanguageManager::t('Add Row'),
];
$i18nJson = json_encode($i18n, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);

$js = <<<JS
<script>
(function() {
    "use strict";
    var i18n = {$i18nJson};
    var fields = {$fieldsJson};
    var headers = {$headersJson};
    var tableData = {$tableDataJson};

    var container = document.getElementById('ss-grid');
    var hot = null;

    // 动态加载 Handsontable JS 和 CSS
    function loadHandsontable(cb) {
        if (typeof Handsontable !== 'undefined') { cb(); return; }
        var link = document.createElement('link');
        link.rel = 'stylesheet'; link.href = '{$assetUrl}/handsontable.full.min.css';
        document.head.appendChild(link);
        var script = document.createElement('script');
        script.src = '{$assetUrl}/handsontable.full.min.js';
        script.onload = cb;
        document.head.appendChild(script);
    }

    function initHandsontable() {
        if (typeof Handsontable === 'undefined') {
            container.innerHTML = '<div style="padding:40px;text-align:center;color:#999">Loading Handsontable...</div>';
            setTimeout(initHandsontable, 500);
            return;
        }

        hot = new Handsontable(container, {
            data: tableData,
            colHeaders: headers,
            rowHeaders: true,
            height: 'auto',
            stretchH: 'all',
            licenseKey: 'non-commercial-and-evaluation', // GPL version
            contextMenu: {
                items: {
                    'row_above': {name: 'Insert row above'},
                    'row_below': {name: 'Insert row below'},
                    'remove_row': {name: 'Delete row'},
                    'hsep1': '---------',
                    'copy': {name: 'Copy'},
                    'cut': {name: 'Cut'},
                    'paste': {name: 'Paste'},
                    'hsep2': '---------',
                    'undo': {name: 'Undo (Ctrl+Z)'},
                    'redo': {name: 'Redo (Ctrl+Y)'},
                }
            },
            comments: true,
            fillHandle: true,
            undo: true,
            sortIndicator: true,
            columnSorting: true,
            manualColumnResize: true,
            manualColumnMove: true,
            manualRowResize: true,
            autoWrapRow: true,
            autoWrapCol: true,
            enterMoves: {row: 1, col: 0},
            tabMoves: {row: 0, col: 1},
            minSpareRows: 1,
            afterChange: function(changes, source) {
                if (source === 'loadData' || !changes) return;
                // Save changed cells
                changes.forEach(function(c) {
                    var rowIdx = c[0];
                    var colIdx = c[1];
                    var oldVal = c[2];
                    var newVal = c[3];
                    if (oldVal === newVal) return;
                    if (colIdx === 0) return; // ID column

                    var rowId = hot.getDataAtCell(rowIdx, 0);
                    if (rowId === null || rowId === undefined) return;

                    var fid = fields[colIdx - 1] ? fields[colIdx - 1].field_id : null;
                    if (!fid) return;

                    var fd = new FormData();
                    fd.append('action', 'spreadsheet.save');
                    fd.append('row_id', rowId);
                    fd.append('field_' + fid, newVal);
                    fetch('zabbix.php?action=spreadsheet.save', {method:'POST', body:fd})
                        .then(function(r){return r.json()})
                        .then(function(d){ if(!d.success) SS.toast(d.error||i18n.save_failed,'error'); });
                });
            }
        });
    }
    loadHandsontable(initHandsontable);

    window.SS = {
        addRow: function() {
            var fd = new FormData();
            fd.append('action', 'spreadsheet.save');
            fd.append('row_id', '0');
            fetch('zabbix.php?action=spreadsheet.save', {method:'POST', body:fd})
                .then(function(r){return r.json()})
                .then(function(d){
                    if(d.success) { location.reload(); }
                    else alert(d.error||'Failed');
                });
        },

        deleteSelected: function() {
            var sel = hot.getSelected();
            if (!sel) { alert(i18n.no_row_selected); return; }
            var rows = [];
            sel.forEach(function(r) { rows.push(r[0]); });
            rows = Array.from(new Set(rows)).sort(function(a,b){return b-a}); // desc
            var ids = [];
            rows.forEach(function(idx) {
                var id = hot.getDataAtCell(idx, 0);
                if (id !== null && String(id) !== 'null' && !String(id).startsWith('new_')) ids.push(id);
            });
            if (!ids.length) { location.reload(); return; }
            if (!confirm(i18n.confirm_delete)) return;
            var fd = new FormData();
            fd.append('action', 'spreadsheet.delete');
            fd.append('ids', ids.join(','));
            fetch('zabbix.php?action=spreadsheet.delete', {method:'POST', body:fd})
                .then(function(r){return r.json()})
                .then(function(d){
                    if(d.success) location.reload();
                    else alert(d.error||i18n.delete_failed);
                });
        },

        doExport: function() {
            if (!hot) return;
            var csv = hot.getDataAsCSV({columnHeaders: true});
            var blob = new Blob(['﻿' + csv], {type: 'text/csv;charset=utf-8;'});
            var link = document.createElement('a');
            link.href = URL.createObjectURL(blob);
            link.download = 'spreadsheet_export.csv';
            link.click();
        },

        doImport: function() {
            var overlay = document.getElementById('ss-import-overlay');
            if (overlay) { overlay.style.display = 'block'; }
        },
        closeImport: function() {
            var overlay = document.getElementById('ss-import-overlay');
            if (overlay) { overlay.style.display = 'none'; }
            var prog = document.getElementById('ss-import-progress');
            if (prog) { prog.style.display = 'none'; prog.textContent = ''; prog.className = 'ss-progress'; }
            var inp = document.getElementById('ss-import-file');
            if (inp) inp.value = '';
        },
        startImport: function() {
            var inp = document.getElementById('ss-import-file');
            if (!inp || !inp.files || !inp.files[0]) {
                SS.toast('Please select a file', 'error');
                return;
            }
            var prog = document.getElementById('ss-import-progress');
            prog.style.display = 'block';
            prog.textContent = 'Importing...';
            prog.className = 'ss-progress';

            var fd = new FormData();
            fd.append('csv_file', inp.files[0]);
            fetch('zabbix.php?action=spreadsheet.import', {method:'POST', body:fd})
                .then(function(r){ return r.json(); })
                .then(function(d){
                    if (d.success) {
                        prog.className = 'ss-progress';
                        prog.textContent = d.message || (d.imported + ' / ' + d.total + ' rows imported');
                        setTimeout(function(){ location.reload(); }, 1500);
                    } else {
                        prog.className = 'ss-progress error';
                        prog.textContent = d.error || 'Import failed';
                    }
                })
                .catch(function(err){
                    prog.className = 'ss-progress error';
                    prog.textContent = 'Network error: ' + err.message;
                });
        },

        toggleFields: function() {
            var dd = document.getElementById('ss-field-dropdown');
            if (!dd) return;
            dd.style.display = dd.style.display === 'none' ? 'block' : 'none';
            if (dd.style.display === 'block') SS.renderFieldList();
        },

        renderFieldList: function() {
            var list = document.getElementById('ss-field-list');
            if (!list) return;
            list.innerHTML = '';
            if (!fields.length) { list.innerHTML = '<p style="color:#9ca3af;font-size:12px">No fields</p>'; return; }
            fields.forEach(function(f) {
                var row = document.createElement('div');
                row.style.cssText = 'display:flex;align-items:center;gap:6px;padding:3px 0;font-size:12px';
                row.innerHTML = '<span style="flex:1">' + SS.esc(f.name) + ' <span style="color:#9ca3af">('+f.field_type+')</span></span>' +
                    '<button class="ss-btn ss-btn-danger" style="padding:2px 6px;font-size:11px" onclick="SS.deleteField('+f.field_id+')">x</button>';
                list.appendChild(row);
            });
        },

        addField: function() {
            var inp = document.getElementById('ss-new-field-name');
            var sel = document.getElementById('ss-new-field-type');
            if (!inp || !inp.value.trim()) return;
            var fd = new FormData();
            fd.append('action', 'spreadsheet.save');
            fd.append('name', inp.value.trim());
            fd.append('field_type', sel ? sel.value : 'text');
            fetch('zabbix.php?action=spreadsheet.save', {method:'POST', body:fd})
                .then(function(r){return r.json()})
                .then(function(d){ if(d.success) location.reload(); else alert(d.error||'Failed'); });
        },

        deleteField: function(fid) {
            if (!confirm('Delete field?')) return;
            var fd = new FormData();
            fd.append('action', 'spreadsheet.save');
            fd.append('delete_field', fid);
            fetch('zabbix.php?action=spreadsheet.save', {method:'POST', body:fd})
                .then(function(r){return r.json()})
                .then(function(d){ if(d.success) location.reload(); else alert(d.error||'Failed'); });
        },

        toast: function(msg, type) {
            var t = document.createElement('div');
            t.style.cssText = 'position:fixed;bottom:20px;right:20px;padding:10px 20px;border-radius:6px;color:#fff;font-size:13px;z-index:999;background:' + (type==='error'?'#dc2626':'#16a34a');
            t.textContent = msg;
            document.body.appendChild(t);
            setTimeout(function(){ t.remove(); }, 3000);
        },
        esc: function(s){ var d=document.createElement('div'); d.appendChild(document.createTextNode(s)); return d.innerHTML; }
    };

    document.addEventListener('click', function(e) {
        var dd = document.getElementById('ss-field-dropdown');
        if (dd && dd.style.display !== 'none' && !e.target.closest('#ss-field-dropdown') && e.target.textContent !== 'Manage Fields') {
            dd.style.display = 'none';
        }
    });
})();
</script>
JS;

$container->addItem(new CJsScript($js));

// Render head scripts first
ViewRenderer::render($pageTitle, $styleTag, $container);
