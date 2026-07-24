<?php
/**
 * Device Ledger main view template.
 *
 * Renders the full SPA-like page: dynamic table, modals for
 * device CRUD / field management / CSV import, and all inline JS.
 * Data is passed from LedgerView controller via $data array.
 *
 * @var array $data  Controller response data (fields, devices, pagination)
 * @package ZabbixLedger\Views
 */

require_once dirname(__DIR__) . '/lib/LanguageManager.php';
require_once dirname(__DIR__) . '/lib/ViewRenderer.php';

use Modules\ZabbixLedger\Lib\LanguageManager;
use Modules\ZabbixLedger\Lib\ViewRenderer;

// ── Extract controller data ──
$data = $data ?? [];
$fields     = $data['fields'] ?? [];
$devices    = $data['devices'] ?? [];
$search     = $data['search'] ?? '';
$page       = $data['page'] ?? 1;
$pageSize   = $data['page_size'] ?? 10;
$totalCount = $data['total_count'] ?? 0;
$totalPages = $data['total_pages'] ?? 1;
$fieldsLocked = $data['fields_locked'] ?? false;

$pageTitle = LanguageManager::t('device_ledger');
$ledgerAction = 'ledger.view';


$css = '
:root { --ledger-bg: #f5f6fa; --ledger-card: #fff; --ledger-border: #e2e6ed; --ledger-text: #1a1a2e; --ledger-muted: #6b7280; --ledger-primary: #2563eb; --ledger-primary-hover: #1d4ed8; --ledger-danger: #dc2626; --ledger-success: #16a34a; --ledger-radius: 8px; --ledger-shadow: 0 1px 3px rgba(0,0,0,0.06); }
body { background: var(--ledger-bg); font-family: Arial, Tahoma, Verdana, sans-serif; }
.ledger-container { max-width: 1400px; margin: 0 auto; padding: 20px; }
.ledger-header { display: flex; justify-content: flex-end; align-items: center; margin-bottom: 16px; gap: 8px; }
.ledger-title { font-size: 22px; font-weight: 700; color: var(--ledger-text); margin: 0; }
#page-title-general { background: var(--ledger-primary); color: #fff; padding: 8px 16px; border-radius: 6px; font-size: 16px; display: inline-block; }
.ledger-top-bar { display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px; flex-wrap: wrap; gap: 12px; }
.ledger-stats { display: flex; gap: 12px; flex-wrap: wrap; }
.ledger-stat-card { background: var(--ledger-card); border: 1px solid var(--ledger-border); border-radius: var(--ledger-radius); padding: 8px 16px; box-shadow: var(--ledger-shadow); display: flex; align-items: baseline; gap: 4px; white-space: nowrap; }
.ledger-stat-value { font-size: 20px; font-weight: 700; color: var(--ledger-primary); }
.ledger-stat-label { font-size: 13px; color: var(--ledger-muted); }
.ledger-search-bar { display: flex; gap: 8px; margin-bottom: 16px; align-items: center; }
.ledger-search-bar input { flex: 1; max-width: 400px; padding: 8px 12px; border: 1px solid var(--ledger-border); border-radius: 6px; font-size: 14px; outline: none; }
.ledger-search-bar input:focus { border-color: var(--ledger-primary); box-shadow: 0 0 0 2px rgba(37,99,235,0.15); }
.ledger-btn { padding: 8px 16px; border: none; border-radius: 6px; font-size: 14px; cursor: pointer; font-weight: 500; transition: all 0.15s; display: inline-flex; align-items: center; gap: 6px; box-sizing: border-box; line-height: 1.2; font-family: inherit; height: 36px; }
a.ledger-btn { display: inline-flex; align-items: center; box-sizing: border-box; text-decoration: none; line-height: 1.2; font-family: inherit; height: 36px; }
.ledger-search-bar input { height: 36px; box-sizing: border-box; }
.ledger-btn-primary { background: var(--ledger-primary); color: #fff; }
.ledger-btn-primary:hover { background: var(--ledger-primary-hover); }
a.ledger-btn-primary, a.ledger-btn-primary:hover { color: #fff; text-decoration: none; }
.ledger-btn-success { background: var(--ledger-success); color: #fff; }
.ledger-btn-danger { background: var(--ledger-danger); color: #fff; }
.ledger-btn-outline { background: #fff !important; color: var(--ledger-text) !important; border: 1px solid var(--ledger-border); }
.ledger-btn-outline:hover { background: #f9fafb !important; color: var(--ledger-text) !important; }
.ledger-btn-outline:focus, .ledger-btn-outline:active { background: #fff !important; color: var(--ledger-text) !important; outline: none !important; box-shadow: none !important; }
button.ledger-btn:focus { outline: none !important; box-shadow: none !important; }
.ledger-btn-sm { padding: 4px 10px; font-size: 12px; }
.ledger-table-wrap { background: var(--ledger-card); border: 1px solid var(--ledger-border); border-radius: var(--ledger-radius); overflow-x: auto; box-shadow: var(--ledger-shadow); margin-bottom: 16px; max-width: 100%; }
.ledger-table { width: 100%; border-collapse: collapse; font-size: 14px; table-layout: fixed; }
.ledger-table th { background: #f8fafc; padding: 10px 12px; text-align: left; font-weight: 600; color: var(--ledger-muted); border-bottom: 2px solid var(--ledger-border); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.ledger-table th a { color: var(--ledger-muted); text-decoration: none; }
.ledger-table th a:hover { color: var(--ledger-primary); }
.ledger-table td { padding: 10px 12px; border-bottom: 1px solid var(--ledger-border); color: var(--ledger-text); vertical-align: middle; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.ledger-table tbody tr { cursor: pointer; }
.ledger-table tbody tr:hover td { background: #f8fafc; }
.actions-col { white-space: nowrap; text-align: right; }
.ledger-pagination { display: flex; justify-content: space-between; align-items: center; padding: 12px 0; font-size: 13px; color: var(--ledger-muted); }
.ledger-pagination .page-links { display: flex; gap: 4px; }
.ledger-pagination .page-links a, .ledger-pagination .page-links span { padding: 4px 10px; border-radius: 4px; text-decoration: none; border: 1px solid var(--ledger-border); color: var(--ledger-text); }
.ledger-pagination .page-links a:hover { background: var(--ledger-primary); color: #fff; border-color: var(--ledger-primary); }
.ledger-pagination .page-links .active { background: var(--ledger-primary); color: #fff; border-color: var(--ledger-primary); }
.ledger-pagination .page-links .disabled { opacity: 0.5; pointer-events: none; }
.ledger-modal-overlay { display: none; position: fixed; inset: 0; background: rgba(0,0,0,0.4); z-index: 1000; justify-content: center; align-items: flex-start; padding-top: 60px; }
.ledger-modal-overlay.active { display: flex; }
.ledger-modal { background: #fff; border-radius: 12px; width: 95%; max-width: 600px; max-height: 80vh; overflow-y: auto; box-shadow: 0 20px 60px rgba(0,0,0,0.15); animation: ledgerModalIn 0.2s ease; }
@keyframes ledgerModalIn { from { opacity:0; transform:translateY(-20px); } to { opacity:1; transform:translateY(0); } }
.ledger-modal-header { padding: 16px 20px; border-bottom: 1px solid var(--ledger-border); display: flex; justify-content: space-between; align-items: center; }
.ledger-modal-header h3 { margin: 0; font-size: 16px; }
.ledger-modal-close { background: none; border: none; font-size: 20px; cursor: pointer; color: var(--ledger-muted); padding: 4px 8px; border-radius: 4px; }
.ledger-modal-close:hover { background: #f1f5f9; }
.ledger-modal-body { padding: 20px; }
.ledger-modal-footer { padding: 12px 20px; border-top: 1px solid var(--ledger-border); display: flex; justify-content: flex-end; gap: 8px; }
.ledger-form-group { margin-bottom: 14px; }
.ledger-form-group label { display: block; font-size: 13px; font-weight: 600; color: var(--ledger-text); margin-bottom: 4px; }
.ledger-form-group label .required-star { color: var(--ledger-danger); }
.ledger-form-control { width: 100%; padding: 8px 12px; border: 1px solid var(--ledger-border); border-radius: 6px; font-size: 14px; outline: none; box-sizing: border-box; }
.ledger-form-control:focus { border-color: var(--ledger-primary); box-shadow: 0 0 0 2px rgba(37,99,235,0.15); }
.ledger-form-group.has-error .ledger-form-control { border-color: var(--ledger-danger); }
.ledger-form-error { color: var(--ledger-danger); font-size: 12px; margin-top: 4px; display: none; }
.ledger-form-group.has-error .ledger-form-error { display: block; }
.ledger-field-list { margin-bottom: 16px; }
.ledger-field-row { display: flex; align-items: center; gap: 8px; padding: 8px 10px; border: 1px solid var(--ledger-border); border-radius: 6px; margin-bottom: 6px; background: #fafbfc; }
.ledger-field-row .field-info { flex: 1; font-size: 13px; }
.ledger-field-row .field-name { font-weight: 600; }
.ledger-field-row .field-meta { color: var(--ledger-muted); font-size: 12px; }
.ledger-empty { text-align: center; padding: 40px; color: var(--ledger-muted); }
.ledger-empty p { margin: 8px 0; }

/* 表头 (与表格同一 table-layout，保证竖线对齐) */
.ledger-table thead td {
    background: var(--ledger-primary, #2563eb);
    color: #fff;
    font-size: 12px;
    font-weight: 600;
    padding: 10px 12px;
    text-align: center;
    border-right: 1px solid rgba(255,255,255,0.15);
    border-bottom: none;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
    letter-spacing: 0.3px;
}
.ledger-table thead td:last-child {
    border-right: none;
}
.ledger-table thead .ldg-th-cb {
    width: 40px;
    text-align: center;
    padding: 0;
    vertical-align: middle;
}
.ledger-table thead .ldg-th-index {
    width: 40px;
    text-align: center;
}
.ledger-table th,
.ledger-table td { border-right: 1px solid var(--ledger-border); }
.ledger-table th:last-child,
.ledger-table td:last-child { border-right: none; }
.ledger-col-resize-handle {
    position: absolute; right: -3px; top: 0; bottom: 0; width: 7px;
    cursor: col-resize; z-index: 10;
}
.ledger-col-resize-handle:hover,
.ledger-col-resize-handle.dragging {
    background: var(--ledger-primary);
    opacity: 0.25;
}
.ldg-th-draggable { cursor: grab; }
.ldg-th-draggable:active { cursor: grabbing; }
.ldg-th-dragging { opacity: 0.5; }
.ldg-th-drop-hover { background: #e0f2fe !important; border-left: 3px solid var(--ledger-primary, #2563eb) !important; border-right: 3px solid var(--ledger-primary, #2563eb) !important; }
';

$styleTag = new CTag('style', true, $css);

// ── Container ──
$container = (new CDiv())->addClass('ledger-container');

// Top bar: stats (left) + action buttons (right)
$topBar = (new CDiv())->addClass('ledger-top-bar');

$stats = (new CDiv())->addClass('ledger-stats');
$stats->addItem((new CDiv())->addItem((new CSpan($totalCount))->addClass('ledger-stat-value'))->addItem((new CSpan(LanguageManager::t('devices')))->addClass('ledger-stat-label'))->addClass('ledger-stat-card'));
$stats->addItem((new CDiv())->addItem((new CSpan(count($fields)))->addClass('ledger-stat-value'))->addItem((new CSpan(LanguageManager::t('fields')))->addClass('ledger-stat-label'))->addClass('ledger-stat-card'));
$topBar->addItem($stats);

$topBar->addItem(
    (new CDiv())
        ->addItem((new CTag('button', true, ($fieldsLocked ? '🔒 ' : '') . LanguageManager::t('Manage Fields')))->setAttribute('onclick', 'FieldManager.openModal()')->addClass('ledger-btn ' . ($fieldsLocked ? 'ledger-btn-outline' : 'ledger-btn-primary')))
        ->addItem((new CTag('button', true, '+ ' . LanguageManager::t('Add Device')))->setAttribute('onclick', 'DeviceManager.openAdd()')->addClass('ledger-btn ledger-btn-primary')->setAttribute('style', 'margin-left:8px'))
        ->addItem((new CTag('button', true, LanguageManager::t('Import')))->setAttribute('onclick', 'ImportManager.openModal()')->addClass('ledger-btn ledger-btn-primary')->setAttribute('style', 'margin-left:8px'))
);
$container->addItem($topBar);

// Search
$searchForm = (new CForm())->setMethod('get')->setAction('zabbix.php');
$searchForm->addItem((new CInput('hidden', 'action', $ledgerAction)));
$searchForm->addItem((new CDiv())->addClass('ledger-search-bar')
    ->addItem((new CTextBox('search', $search))->setAttribute('placeholder', LanguageManager::t('search_placeholder')))
    ->addItem((new CButton('search_btn', LanguageManager::t('Search')))->addClass('ledger-btn ledger-btn-primary')->setAttribute('onclick', 'this.form.submit()'))
    ->addItem($search !== '' ? (new CLink(LanguageManager::t('Clear'), "zabbix.php?action={$ledgerAction}"))->addClass('ledger-btn ledger-btn-primary') : null)
);
$container->addItem($searchForm);



// Batch bar
$batchBar = (new CDiv())->setAttribute('id', 'device-batch-bar')->setAttribute('style', 'display:none;margin-bottom:12px;padding:8px 12px;background:#fff3cd;border:1px solid #ffc107;border-radius:6px;align-items:center;gap:8px')
    ->addItem((new CTag('button', true, LanguageManager::t('Export Selected')))->setAttribute('onclick', 'DeviceManager.exportSelected()')->addClass('ledger-btn ledger-btn-primary ledger-btn-sm'))
    ->addItem((new CTag('button', true, LanguageManager::t('Edit')))->setAttribute('onclick', 'DeviceManager.editSelected()')->addClass('ledger-btn ledger-btn-primary ledger-btn-sm'))
    ->addItem((new CTag('button', true, LanguageManager::t('Delete Selected')))->setAttribute('onclick', 'DeviceManager.batchDelete()')->addClass('ledger-btn ledger-btn-danger ledger-btn-sm'))
    ->addItem((new CSpan(''))->setAttribute('id', 'device-selected-count')->setAttribute('style', 'font-size:13px;color:#856404'));
$container->addItem($batchBar);

// Table
$tableWrap = (new CDiv())->addClass('ledger-table-wrap');

if (empty($fields)) {
    $tableWrap->addItem((new CDiv())->addClass('ledger-empty')
        ->addItem((new CTag('p', true, LanguageManager::t('No custom fields defined.'))))
    );
} else {
    $table = new CTable();
    $table->addClass('ledger-table');

    $hdrCells = [];
    $cbContainer = new CDiv();
    $cbContainer->addStyle('display:flex;align-items:center;justify-content:center;height:100%');
    $cbContainer->addItem((new CInput("checkbox", "select_all", "1"))->setAttribute("onchange", "DeviceManager.toggleAll(this)")->addClass("device-select-all"));
    $hdrCells[] = (new CCol($cbContainer))->addClass('ldg-th-cb');
    $hdrCells[] = (new CCol(LanguageManager::t('#')))->addClass('ldg-th-index');
    foreach ($fields as $field) {
        $fieldName = htmlspecialchars($field['name']);
        $hdrCells[] = (new CCol($fieldName))->addClass('ldg-th-field')->setAttribute('data-field-id', (string)$field['field_id'])->setAttribute('title', $fieldName);
    }
    $table->setHeader($hdrCells);

    if (empty($devices)) {
        $emptyMsg = $search !== '' ? LanguageManager::t('No devices match your search.') : LanguageManager::t('No devices found.');
        $colCount = count($fields) + 2;
        $table->addRow([(new CCol($emptyMsg))->setAttribute('colspan', (string)$colCount)->addStyle('text-align:center;padding:20px;color:var(--font-color,#8b949e)')]);
    } else {
        $rowNum = ($page - 1) * $pageSize;
        foreach ($devices as $device) {
            $rowNum++;
            $row = [];
            $cb = (new CInput('checkbox', 'device_cb_' . $device['device_id'], (string)$device['device_id']))
                ->setAttribute('onchange', 'DeviceManager.updateBatchBar()')->addClass('device-checkbox');
            $row[] = new CCol($cb);
            $row[] = new CCol((string)$rowNum);

            foreach ($fields as $field) {
                $val = $device['field_values'][$field['field_id']] ?? '';
                $displayVal = htmlspecialchars((string)$val);
                $row[] = (new CCol($displayVal))->setAttribute('title', $displayVal);
            }



            $table->addRow($row);
        }
    }
    $tableWrap->addItem($table);
}
$container->addItem($tableWrap);

// Pagination
{
    $pagination = (new CDiv())->addClass('ledger-pagination');
    $pgBase = "zabbix.php?action={$ledgerAction}" . ($search !== '' ? '&search=' . urlencode($search) : '');
    $pagination->addItem((new CSpan(LanguageManager::t('Total') . ' ' . $totalCount . ' ' . LanguageManager::t('devices'))));
    // Page size selector
    $sizeSel = (new CDiv())->setAttribute('style', 'display:flex;align-items:center;gap:6px;font-size:13px');
    $sizeSel->addItem((new CSpan(LanguageManager::t('Show'))));
    $sizeSel->addItem((new CSelect('page_size'))->setAttribute('onchange', "location.href='{$pgBase}&page=1&page_size='+this.value")
        ->addOption(new CSelectOption('10', '10'))
        ->addOption(new CSelectOption('50', '50'))
        ->addOption(new CSelectOption('100', '100'))
        ->addOption(new CSelectOption('200', '200'))
        ->addOption(new CSelectOption('500', '500'))
        ->setValue((string)$pageSize)
        ->addClass('ledger-form-control')->setAttribute('style', 'width:80px;padding:4px 8px'));
    $pagination->addItem($sizeSel);
    if ($totalPages > 1) {
    // Page links
    $pageLinks = (new CDiv())->addClass('page-links');
    $prevUrl = "{$pgBase}&page=" . ($page - 1) . "&page_size={$pageSize}";
    $pageLinks->addItem($page > 1 ? (new CLink(LanguageManager::t('Prev'), $prevUrl)) : (new CSpan(LanguageManager::t('Prev')))->addClass('disabled'));
    for ($i = max(1, $page - 2); $i <= min($totalPages, $page + 2); $i++) {
        $pUrl = "{$pgBase}&page={$i}&page_size={$pageSize}";
        $pageLinks->addItem($i === $page ? (new CSpan((string)$i))->addClass('active') : (new CLink((string)$i, $pUrl)));
    }
    $nextUrl = "{$pgBase}&page=" . ($page + 1) . "&page_size={$pageSize}";
    $pageLinks->addItem($page < $totalPages ? (new CLink(LanguageManager::t('Next'), $nextUrl)) : (new CSpan(LanguageManager::t('Next')))->addClass('disabled'));
    $pagination->addItem($pageLinks);
    }
    $container->addItem($pagination);
}

// ── Device Modal ──
$deviceModal = (new CDiv())->addClass('ledger-modal-overlay')->setAttribute('id', 'device-modal');
// Build device modal body
$modalBody = (new CDiv())->addClass('ledger-modal-body')->setAttribute('id', 'device-modal-body');
$modalBody->addItem((new CInput('hidden', 'device_id', ''))->setAttribute('id', 'device-id'));
$modalBody->addItem((new CDiv())->setAttribute('id', 'device-custom-fields'));

$deviceModal->addItem((new CDiv())->addClass('ledger-modal')
    ->addItem((new CDiv())->addClass('ledger-modal-header')
        ->addItem((new CTag('h3', true, LanguageManager::t('Add Device')))->setAttribute('id', 'device-modal-title'))
        ->addItem((new CTag('button', true, '×'))->setAttribute('onclick', 'DeviceManager.closeModal()')->addClass('ledger-modal-close')))
    ->addItem($modalBody)
    ->addItem((new CDiv())->addClass('ledger-modal-footer')
        ->addItem((new CTag('button', true, LanguageManager::t('Cancel')))->setAttribute('onclick', 'DeviceManager.closeModal()')->addClass('ledger-btn ledger-btn-outline'))
        ->addItem((new CTag('button', true, LanguageManager::t('Save')))->setAttribute('onclick', 'DeviceManager.save()')->addClass('ledger-btn ledger-btn-primary')))
);
$container->addItem($deviceModal);

// ── Field Modal ──
$fieldLockIcon = $fieldsLocked ? '🔒' : '🔓';
$fieldLockBtnText = LanguageManager::t($fieldsLocked ? 'Unlock Fields' : 'Lock Fields');
$fieldModal = (new CDiv())->addClass('ledger-modal-overlay')->setAttribute('id', 'field-modal');
$fieldModal->addItem((new CDiv())->addClass('ledger-modal')
    ->addItem((new CDiv())->addClass('ledger-modal-header')
        ->addItem((new CTag('h3', true, LanguageManager::t('Manage Fields'))))
        ->addItem((new CDiv())->setAttribute('style', 'display:flex;align-items:center;gap:6px')
            ->addItem((new CTag('button', true, $fieldLockIcon . ' ' . $fieldLockBtnText))->setAttribute('id', 'field-lock-btn')->setAttribute('onclick', 'FieldManager.toggleLock()')->addClass('ledger-btn ledger-btn-outline ledger-btn-sm'))
            ->addItem((new CTag('button', true, '×'))->setAttribute('onclick', 'FieldManager.closeModal()')->addClass('ledger-modal-close'))))
    ->addItem((new CDiv())->addClass('ledger-modal-body')
        ->addItem((new CDiv())->setAttribute('id', 'field-batch-bar')->setAttribute('style', 'margin-bottom:8px;display:flex;align-items:center;gap:6px')
            ->addItem((new CTag('button', true, LanguageManager::t('Select All')))->setAttribute('onclick', 'FieldManager.selectAll()')->addClass('ledger-btn ledger-btn-outline ledger-btn-sm'))
            ->addItem((new CTag('button', true, LanguageManager::t('Deselect All')))->setAttribute('onclick', 'FieldManager.deselectAll()')->addClass('ledger-btn ledger-btn-outline ledger-btn-sm'))
            ->addItem((new CTag('button', true, LanguageManager::t('Delete Selected')))->setAttribute('onclick', 'FieldManager.batchDelete()')->addClass('ledger-btn ledger-btn-danger ledger-btn-sm'))
            ->addItem((new CSpan(''))->setAttribute('id', 'field-selected-count')->setAttribute('style', 'font-size:12px;color:var(--ledger-muted)')))
        ->addItem((new CDiv())->addClass('ledger-field-list')->setAttribute('id', 'field-list'))
        ->addItem((new CTag('h4', true, LanguageManager::t('Add Field')))->setAttribute('style', 'margin-top:16px'))
        ->addItem((new CDiv())->addClass('ledger-form-group')
            ->addItem(new CTag('label', true, LanguageManager::t('batch_fields_hint')))
            ->addItem((new CTag('textarea', true, ''))->setAttribute('id', 'batch-field-names')->setAttribute('rows', '4')->setAttribute('placeholder', "设备名称\nIP地址\n位置\n...")->addClass('ledger-form-control')))
        ->addItem((new CDiv())->setAttribute('style', 'display:flex;gap:8px;align-items:center;margin-bottom:16px')
            ->addItem((new CSelect('batch_field_type'))->setAttribute('id', 'batch-field-type')->addOption(new CSelectOption('text', LanguageManager::t('text')))->addOption(new CSelectOption('number', LanguageManager::t('number')))->addOption(new CSelectOption('select', LanguageManager::t('select')))->addOption(new CSelectOption('date', LanguageManager::t('date')))->addClass('ledger-form-control')->setAttribute('style', 'width:140px'))
            ->addItem((new CTag('button', true, LanguageManager::t('Batch Create')))->setAttribute('onclick', 'FieldManager.batchCreate()')->addClass('ledger-btn ledger-btn-success'))))
    ->addItem((new CDiv())->addClass('ledger-modal-footer')
        ->addItem((new CTag('button', true, LanguageManager::t('Close')))->setAttribute('onclick', 'FieldManager.closeModal()')->addClass('ledger-btn ledger-btn-outline')))
);
$container->addItem($fieldModal);

// ── Confirm Modal ──
$confirmModal = (new CDiv())->addClass('ledger-modal-overlay')->setAttribute('id', 'confirm-modal');
$confirmModal->addItem((new CDiv())->addClass('ledger-modal')->setAttribute('style', 'max-width:420px')
    ->addItem((new CDiv())->addClass('ledger-modal-header')
        ->addItem((new CTag('h3', true, LanguageManager::t('Confirm'))))
        ->addItem((new CTag('button', true, '×'))->setAttribute('onclick', 'Common.hideConfirm()')->addClass('ledger-modal-close')))
    ->addItem((new CDiv())->addClass('ledger-modal-body')->addItem((new CTag('p', true, ''))->setAttribute('id', 'confirm-message')))
    ->addItem((new CDiv())->addClass('ledger-modal-footer')
        ->addItem((new CTag('button', true, LanguageManager::t('Cancel')))->setAttribute('onclick', 'Common.hideConfirm()')->addClass('ledger-btn ledger-btn-outline'))
        ->addItem((new CTag('button', true, LanguageManager::t('Delete')))->setAttribute('onclick', 'Common.executeDelete()')->addClass('ledger-btn ledger-btn-danger')))
);
$container->addItem($confirmModal);

// ── Import Modal ──
$importModal = (new CDiv())->addClass('ledger-modal-overlay')->setAttribute('id', 'import-modal');
$importModal->addItem((new CDiv())->addClass('ledger-modal')->setAttribute('style', 'max-width:700px')
    ->addItem((new CDiv())->addClass('ledger-modal-header')
        ->addItem((new CTag('h3', true, LanguageManager::t('Import Devices'))))
        ->addItem((new CTag('button', true, '×'))->setAttribute('onclick', 'ImportManager.closeModal()')->addClass('ledger-modal-close')))
    ->addItem((new CDiv())->addClass('ledger-modal-body')
        ->addItem((new CDiv())->addClass('ledger-form-group')
            ->addItem(new CTag('label', true, LanguageManager::t('Choose CSV File')))
            ->addItem((new CInput('file', 'csv_file', ''))->setAttribute('id', 'import-csv-file')->setAttribute('accept', '.csv,.xlsx')->addClass('ledger-form-control'))
            ->addItem((new CDiv(LanguageManager::t('drag_csv_hint')))->addClass('ledger-form-error')->setAttribute('style', 'display:block;color:var(--ledger-muted)'))
            ->addItem((new CLink(LanguageManager::t('Download Template'), 'zabbix.php?action=ledger.template'))->addClass('ledger-btn ledger-btn-outline ledger-btn-sm')->setAttribute('style', 'margin-top:8px;display:inline-block')))
        ->addItem((new CDiv())->setAttribute('id', 'import-preview')->setAttribute('style', 'margin-top:16px')))
    ->addItem((new CDiv())->addClass('ledger-modal-footer')
        ->addItem((new CTag('button', true, LanguageManager::t('Cancel')))->setAttribute('onclick', 'ImportManager.closeModal()')->addClass('ledger-btn ledger-btn-outline'))
        ->addItem((new CTag('button', true, LanguageManager::t('Confirm Import')))->setAttribute('onclick', 'ImportManager.doImport()')->setAttribute('id', 'import-confirm-btn')->addClass('ledger-btn ledger-btn-primary')->setAttribute('disabled', 'disabled')))
);
$container->addItem($importModal);

// ── JavaScript ──
$fieldsLockedJson = $fieldsLocked ? 'true' : 'false';
$fieldsJson = json_encode($fields, JSON_UNESCAPED_UNICODE);
$devicesJson = json_encode($devices, JSON_UNESCAPED_UNICODE);

$noFieldsMsg      = addslashes(LanguageManager::t('No custom fields defined.'));
$editLabel        = addslashes(LanguageManager::t('Edit'));
$saveLabel        = addslashes(LanguageManager::t('Save'));
$cancelLabel      = addslashes(LanguageManager::t('Cancel'));
$deleteLabel      = addslashes(LanguageManager::t('Delete'));
$deleteFailedLabel = addslashes(LanguageManager::t('delete_failed'));
$saveFailedLabel  = addslashes(LanguageManager::t('save_failed'));
$importNoData     = addslashes(LanguageManager::t('import_no_data'));
$previewLabel     = addslashes(LanguageManager::t('Preview'));
$skipLabel        = addslashes('-- ' . LanguageManager::t('Skip'));
$importSuccess    = addslashes(LanguageManager::t('import_success'));
$importSkipped    = addslashes(LanguageManager::t('import_skipped'));
$importFailed     = addslashes(LanguageManager::t('import_failed'));
$confirmImport    = addslashes(LanguageManager::t('Confirm Import'));
$pkLabel          = addslashes(LanguageManager::t('pk_label'));
$fieldNameRequired  = addslashes(LanguageManager::t('field_name_required'));
$confirmBatchDelete  = addslashes(LanguageManager::t('confirm_batch_delete'));
$confirmBatchDeleteDevices = addslashes(LanguageManager::t('confirm_batch_delete_devices'));
$selectedLabel      = addslashes(LanguageManager::t('selected'));
$noFieldsDefinedMsg = addslashes(LanguageManager::t('no_fields_defined'));
$createFieldsHint   = addslashes(LanguageManager::t('create_fields_hint'));
$createAllFieldsBtn = addslashes(LanguageManager::t('create_all_fields_btn'));
$createFieldsBtn    = addslashes(LanguageManager::t('create_fields_btn'));
$columnsNotMatch    = addslashes(LanguageManager::t('columns_not_match'));
$allMatchedMsg      = addslashes(LanguageManager::t('all_matched_msg'));

$i18n = [
    'add_device' => LanguageManager::t('Add Device'),
    'edit_device' => LanguageManager::t('Edit Device'),
    'save_failed' => LanguageManager::t('save_failed'),
    'delete_failed' => LanguageManager::t('delete_failed'),
    'confirm_delete_device' => LanguageManager::t('confirm_delete_device'),
    'confirm_delete_field' => LanguageManager::t('confirm_delete_field'),
    'text' => LanguageManager::t('text'),
    'number' => LanguageManager::t('number'),
    'select' => LanguageManager::t('select'),
    'date' => LanguageManager::t('date'),
];
$i18nJson = json_encode($i18n, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);

$js = <<<JS
<script>
(function() {
    "use strict";
    var i18n = {$i18nJson};
    var fieldsData = {$fieldsJson};
    var allDevicesData = {};
    var devicesRaw = {$devicesJson};
    devicesRaw.forEach(function(d) { allDevicesData[d.device_id] = d; });
    var fieldsLocked = {$fieldsLockedJson};
    window.fieldsLocked = fieldsLocked;

    var Common = {
        _deleteCallback: null,
        showConfirm: function(msg, cb) { document.getElementById('confirm-message').textContent = msg; document.getElementById('confirm-modal').classList.add('active'); Common._deleteCallback = cb; },
        hideConfirm: function() { document.getElementById('confirm-modal').classList.remove('active'); Common._deleteCallback = null; },
        executeDelete: function() { if (Common._deleteCallback) Common._deleteCallback(); Common.hideConfirm(); }
    };
    window.Common = Common;

    var DeviceManager = {
        openAdd: function() {
            document.getElementById('device-id').value = '';
            document.getElementById('device-modal-title').textContent = i18n.add_device;
            DeviceManager.renderCustomFields({});
            document.getElementById('device-modal').classList.add('active');
        },
        openEdit: function(deviceId) {
            var d = allDevicesData[deviceId];
            if (!d) { alert('Device not found'); return; }
            document.getElementById('device-id').value = d.device_id || '';
            document.getElementById('device-modal-title').textContent = i18n.edit_device;
            DeviceManager.renderCustomFields(d.field_values || {});
            document.getElementById('device-modal').classList.add('active');
        },
        closeModal: function() { document.getElementById('device-modal').classList.remove('active'); },

        renderCustomFields: function(values) {
            var container = document.getElementById('device-custom-fields');
            container.innerHTML = '';
            fieldsData.forEach(function(field) {
                var val = values[field.field_id] || '';
                var group = document.createElement('div');
                group.className = 'ledger-form-group';
                var label = document.createElement('label');
                label.textContent = field.name;
                if (field.required == 1) { var star = document.createElement('span'); star.className = 'required-star'; star.textContent = ' *'; label.appendChild(star); }
                group.appendChild(label);

                var input;
                if (field.field_type === 'select') {
                    input = document.createElement('select'); input.className = 'ledger-form-control';
                    var opts = []; try { opts = JSON.parse(field.options || '[]'); } catch(e) {}
                    if (!Array.isArray(opts)) opts = [];
                    var empty = document.createElement('option'); empty.value = ''; empty.textContent = '--'; input.appendChild(empty);
                    opts.forEach(function(o) { var opt = document.createElement('option'); opt.value = o; opt.textContent = o; if (o === val) opt.selected = true; input.appendChild(opt); });
                } else if (field.field_type === 'date') {
                    input = document.createElement('input'); input.type = 'date'; input.className = 'ledger-form-control'; input.value = val;
                } else if (field.field_type === 'number') {
                    input = document.createElement('input'); input.type = 'number'; input.className = 'ledger-form-control'; input.value = val;
                } else {
                    input = document.createElement('input'); input.type = 'text'; input.className = 'ledger-form-control'; input.value = val;
                }
                input.setAttribute('data-field-id', field.field_id);
                group.appendChild(input);
                container.appendChild(group);
            });
        },

        save: function() {
            var formData = new FormData();
            formData.append('action', 'ledger.save');
            var deviceId = document.getElementById('device-id').value;
            if (deviceId) formData.append('device_id', deviceId);
            var inputs = document.querySelectorAll('#device-custom-fields [data-field-id]');
            inputs.forEach(function(inp) { formData.append('field_' + inp.getAttribute('data-field-id'), inp.value); });
            fetch('zabbix.php', {method:'POST', body:formData})
                .then(function(r){return r.json()})
                .then(function(d){ if(d.success) location.reload(); else alert(d.error||i18n.save_failed); })
                .catch(function(){ alert(i18n.save_failed); });
        },

        toggleAll: function(el) {
            document.querySelectorAll('.device-checkbox').forEach(function(cb){cb.checked=el.checked});
            DeviceManager.updateBatchBar();
        },
        updateBatchBar: function() {
            var c = document.querySelectorAll('.device-checkbox:checked');
            var bar = document.getElementById('device-batch-bar');
            var cnt = document.getElementById('device-selected-count');
            if(c.length>0){bar.style.display='flex';cnt.textContent=c.length+' {$selectedLabel}';}
            else{bar.style.display='none';var a=document.querySelector('.device-select-all');if(a)a.checked=false;}
        },
        exportSelected: function() {
            var c = document.querySelectorAll('.device-checkbox:checked');
            var ids = Array.from(c).map(function(cb){return cb.value});
            var url = 'zabbix.php?action=ledger.export';
            if(ids.length>0) url+='&ids='+ids.join(',');
            window.open(url,'_blank');
        },
        batchDelete: function() {
            var c = document.querySelectorAll('.device-checkbox:checked');
            if(!c.length) return;
            var ids = Array.from(c).map(function(cb){return cb.value});
            var msg = '{$confirmBatchDeleteDevices}'.replace('{count}',ids.length);
            Common.showConfirm(msg,function(){
                var fd=new FormData();fd.append('action','ledger.batchdelete');fd.append('ids',ids.join(','));
                fetch('zabbix.php',{method:'POST',body:fd})
                    .then(function(r){return r.json()})
                    .then(function(d){if(!d.success){alert(d.error||'{$deleteFailedLabel}');return}if(d.message){alert(d.message);if(d.deleted===0)return}location.reload()})
                    .catch(function(){alert('{$deleteFailedLabel}');});
            });
        },
        editSelected: function() {
            var c = document.querySelectorAll('.device-checkbox:checked');
            if (!c.length) return;
            DeviceManager.openEdit(parseInt(c[0].value));
        },
        confirmDelete: function(deviceId, name) {
            var msg = i18n.confirm_delete_device.replace('{name}', name);
            Common.showConfirm(msg, function() {
                var fd=new FormData();fd.append('action','ledger.delete');fd.append('device_id',deviceId);
                fetch('zabbix.php',{method:'POST',body:fd})
                    .then(function(r){return r.json()})
                    .then(function(d){if(d.success)location.reload();else alert(d.error||i18n.delete_failed);})
                    .catch(function(){alert(i18n.delete_failed);});
            });
        }
    };
    window.DeviceManager = DeviceManager;

    var FieldManager = {
        openModal: function(){ FieldManager.renderList(); FieldManager.updateLockUI(); document.getElementById('field-modal').classList.add('active'); },
        closeModal: function(){ document.getElementById('field-modal').classList.remove('active'); },
        renderList: function() {
            var list = document.getElementById('field-list'); list.innerHTML = '';
            FieldManager.updateBatchBar();
            if (!fieldsData.length) { list.innerHTML='<p style="color:var(--ledger-muted);text-align:center">{$noFieldsMsg}</p>'; return; }
            fieldsData.forEach(function(field) {
                var row = document.createElement('div'); row.className = 'ledger-field-row'; row.setAttribute('data-fid', field.field_id);
                if (!fieldsLocked) {
                var cb = document.createElement('input'); cb.type='checkbox'; cb.value=field.field_id; cb.className='field-checkbox'; cb.style.marginRight='8px'; cb.onchange=function(){FieldManager.updateBatchBar()}; row.appendChild(cb);
                }
                var info = document.createElement('div'); info.className = 'field-info';
                info.innerHTML = '<span class="field-name">'+FieldManager.esc(field.name)+'</span> <span class="field-meta">('+(i18n[field.field_type]||field.field_type);
                if(field.required==1) info.innerHTML+=', required';
                if(field.is_pk==1) info.innerHTML+=', 🔑 PK';
                if(field.field_type==='select'&&field.options){try{var o=JSON.parse(field.options);if(Array.isArray(o))info.innerHTML+=': '+o.join(', ')}catch(e){}}
                info.innerHTML+=')</span>'; row.appendChild(info);
                if (!fieldsLocked) {
                var btns = document.createElement('div');
                var eb = document.createElement('button'); eb.className='ledger-btn ledger-btn-primary ledger-btn-sm'; eb.textContent='{$editLabel}'; eb.onclick=function(){FieldManager.startEdit(field)}; btns.appendChild(eb);
                row.appendChild(btns);
                }
                list.appendChild(row);
            });
        },
        startEdit: function(field) {
            if (fieldsLocked) return;
            var row = document.querySelector('#field-list [data-fid="'+field.field_id+'"]');
            row.innerHTML = '';
            row.className = 'ledger-field-row';
            row.style.flexWrap = 'wrap';
            row.style.gap = '6px';
            var inp = document.createElement('input');
            inp.type = 'text'; inp.value = field.name; inp.className = 'ledger-form-control';
            inp.style.cssText = 'flex:1;min-width:120px;padding:4px 8px;font-size:13px';
            row.appendChild(inp);
            var sel = document.createElement('select');
            sel.className = 'ledger-form-control';
            sel.style.cssText = 'width:100px;padding:4px;font-size:12px';
            ['text','number','select','date'].forEach(function(t){
                var o = document.createElement('option'); o.value = t; o.textContent = i18n[t] || t;
                if (t === field.field_type) o.selected = true; sel.appendChild(o);
            });
            row.appendChild(sel);
            // ── PK toggle ──
            var pkLabel = document.createElement('label');
            pkLabel.style.cssText = 'display:flex;align-items:center;gap:4px;font-size:12px;white-space:nowrap;color:var(--ledger-muted)';
            var pkCb = document.createElement('input');
            pkCb.type = 'checkbox';
            pkCb.checked = (field.is_pk == 1);
            pkCb.style.margin = '0';
            pkLabel.appendChild(pkCb);
            pkLabel.appendChild(document.createTextNode('PK'));
            pkLabel.title = '{$pkLabel}';
            row.appendChild(pkLabel);

            var saveBtn = document.createElement('button');
            saveBtn.className = 'ledger-btn ledger-btn-primary ledger-btn-sm';
            saveBtn.textContent = '{$saveLabel}';
            saveBtn.onclick = function() {
                var fd = new FormData();
                fd.append('action', 'ledger.field.save');
                fd.append('field_id', field.field_id);
                fd.append('name', inp.value.trim());
                fd.append('field_type', sel.value);
                fd.append('required', field.required || 0);
                fd.append('is_pk', pkCb.checked ? '1' : '0');
                if (field.options) fd.append('options', field.options);
                fetch('zabbix.php', {method:'POST', body:fd})
                    .then(function(r){return r.json()})
                    .then(function(d){
                        if(d.success){ field.name = d.field.name; field.field_type = d.field.field_type; field.is_pk = d.field.is_pk; FieldManager.renderList(); }
                        else alert(d.error || '{$saveFailedLabel}');
                    });
            };
            row.appendChild(saveBtn);
            var cancelBtn = document.createElement('button');
            cancelBtn.className = 'ledger-btn ledger-btn-outline ledger-btn-sm';
            cancelBtn.textContent = '{$cancelLabel}';
            cancelBtn.onclick = function(){ FieldManager.renderList(); };
            row.appendChild(cancelBtn);
        },
        selectAll: function() {
            document.querySelectorAll('#field-list .field-checkbox').forEach(function(cb){cb.checked=true});
            FieldManager.updateBatchBar();
        },
        deselectAll: function() {
            document.querySelectorAll('#field-list .field-checkbox').forEach(function(cb){cb.checked=false});
            FieldManager.updateBatchBar();
        },
        updateBatchBar: function() {
            var c = document.querySelectorAll('#field-list .field-checkbox:checked');
            document.getElementById('field-selected-count').textContent = c.length + ' selected';
        },
        batchDelete: function() {
            if (fieldsLocked) return;
            var c = document.querySelectorAll('#field-list .field-checkbox:checked');
            if(!c.length) return;
            var ids = Array.from(c).map(function(cb){return cb.value});
            var msg = '{$confirmBatchDelete}'.replace('{count}',ids.length);
            Common.showConfirm(msg,function(){var fd=new FormData();fd.append('action','ledger.field.batchdelete');fd.append('ids',ids.join(','));fetch('zabbix.php',{method:'POST',body:fd}).then(function(r){return r.json()}).then(function(d){if(!d.success){alert(d.error||'{$deleteFailedLabel}');return}if(d.message){alert(d.message);if(d.deleted===0)return}location.reload()}).catch(function(){alert('{$deleteFailedLabel}')})});
        },
        batchCreate: function() {
            if (fieldsLocked) return;
            var names=document.getElementById('batch-field-names').value.trim();
            if(!names){alert('{$fieldNameRequired}');return}
            var fd=new FormData();fd.append('action','ledger.field.batch');fd.append('names',names);fd.append('field_type',document.getElementById('batch-field-type').value);
            fetch('zabbix.php',{method:'POST',body:fd}).then(function(r){return r.json()}).then(function(d){if(d.success)location.reload();else alert(d.error||'{$saveFailedLabel}')}).catch(function(){alert('{$saveFailedLabel}')});
        },
        toggleLock: function() {
            var newVal = fieldsLocked ? '0' : '1';
            var fd = new FormData();
            fd.append('action', 'ledger.config.toggle');
            fd.append('key', 'fields_locked');
            fd.append('value', newVal);
            fetch('zabbix.php', {method:'POST', body:fd})
                .then(function(r){return r.json()})
                .then(function(d){
                    if(d.success) { location.reload(); }
                    else alert(d.error || 'Toggle failed');
                }).catch(function(){alert('Toggle failed');});
        },
        updateLockUI: function() {
            if (fieldsLocked) {
                var bar = document.getElementById('field-batch-bar');
                if (bar) bar.style.display = 'none';
            }
        },
        esc: function(s){var d=document.createElement('div');d.appendChild(document.createTextNode(s));return d.innerHTML}
    };
    window.FieldManager = FieldManager;

    var ImportManager = {
        _rows:[], _headers:[],
        openModal: function(){ document.getElementById('import-csv-file').value=''; document.getElementById('import-preview').innerHTML=''; document.getElementById('import-confirm-btn').disabled=true; document.getElementById('import-modal').classList.add('active'); },
        closeModal: function(){ document.getElementById('import-modal').classList.remove('active'); },
        handleFile: function(input) {
            var file=input.files[0]; if(!file) return;
            var isXlsx = /\.xlsx?$/i.test(file.name);

            if (isXlsx) {
                // Upload to server for preview
                var fd = new FormData(); fd.append('action', 'ledger.import'); fd.append('csv_file', file);
                fd.append('preview_only', '1');
                document.getElementById('import-preview').innerHTML = '<p style="color:var(--ledger-muted)">Parsing XLSX...</p>';
                fetch('zabbix.php', {method:'POST', body:fd})
                    .then(function(r){return r.json()})
                    .then(function(d){
                        if(d.success && d.preview){
                            ImportManager._headers = d.preview.headers;
                            ImportManager._rows = d.preview.rows;
                            ImportManager.renderPreview();
                            document.getElementById('import-confirm-btn').disabled = false;
                        } else {
                            document.getElementById('import-preview').innerHTML = '<p style="color:var(--ledger-danger)">'+(d.error||'{$importNoData}')+'</p>';
                        }
                    })
                    .catch(function(){ document.getElementById('import-preview').innerHTML='<p style="color:var(--ledger-danger)">{$importNoData}</p>'; });
            } else {
                var reader=new FileReader();
                reader.onload=function(e){
                    var lines=e.target.result.split('\\n').filter(function(l){return l.trim()!==''});
                    if(lines.length<2){document.getElementById('import-preview').innerHTML='<p style="color:var(--ledger-danger)">{$importNoData}</p>';return}
                    var allRows=[]; for(var i=0;i<lines.length;i++){var cols=ImportManager.parseCSVLine(lines[i]); if(cols.length>0)allRows.push(cols)}
                    if(allRows.length<2){document.getElementById('import-preview').innerHTML='<p style="color:var(--ledger-danger)">{$importNoData}</p>';return}
                    // 去除 BOM 字符（﻿）和首尾空格
                    ImportManager._headers = allRows[0].map(function(h){return (h||'').replace(/^﻿/,'').trim()});
                    ImportManager._rows = allRows.slice(1).map(function(row){
                        var o={};
                        ImportManager._headers.forEach(function(h,i){ o[h] = (row[i]||'').trim(); });
                        return o;
                    });
                    ImportManager.renderPreview(); document.getElementById('import-confirm-btn').disabled=false;
                }; reader.readAsText(file);
            }
        },
        parseCSVLine: function(line){var r=[],cur='',q=false;for(var i=0;i<line.length;i++){var ch=line[i];if(q){if(ch=='"'){if(i+1<line.length&&line[i+1]=='"'){cur+='"';i++}else q=false}else cur+=ch}else{if(ch=='"')q=true;else if(ch==','){r.push(cur.trim());cur=''}else cur+=ch}}r.push(cur.trim());return r},
        renderPreview: function() {
            var preview=document.getElementById('import-preview');
            var previewRows=ImportManager._rows.slice(0,5);
            var html='<h4 style="margin-bottom:8px">{$previewLabel} ('+Math.min(5,ImportManager._rows.length)+' / '+ImportManager._rows.length+')</h4>';
            html+='<table class="ledger-table" style="font-size:12px"><thead><tr>';
            ImportManager._headers.forEach(function(h){html+='<th>'+ImportManager.esc(h)+'</th>'});
            html+='</tr></thead><tbody>';
            previewRows.forEach(function(row){html+='<tr>';ImportManager._headers.forEach(function(h){html+='<td>'+ImportManager.esc(row[h]||'')+'</td>'});html+='</tr>'});
            html+='</tbody></table>';

            // Check for unmatched columns
            var unmatched=[];
            ImportManager._headers.forEach(function(h){
                if(!ImportManager.autoDetect(h)) unmatched.push(h);
            });

            if(unmatched.length>0){
                if(fieldsData.length===0){
                    html+='<div style="margin:12px 0;padding:12px;background:#fff3cd;border:1px solid #ffc107;border-radius:6px">';
                    html+='<p style="margin:0 0 8px;font-size:13px"><b>{$noFieldsDefinedMsg}</b> {$createFieldsHint} '+ImportManager._headers.length+'</p>';
                    html+='<button type="button" class="ledger-btn ledger-btn-success" onclick="ImportManager.createFieldsFromHeaders()">{$createAllFieldsBtn}</button></div>';
                }else{
                    html+='<h4 style="margin:12px 0 8px;color:var(--ledger-danger)">'+unmatched.length+' {$columnsNotMatch}</h4>';
                    html+='<button type="button" class="ledger-btn ledger-btn-success ledger-btn-sm" style="margin-bottom:8px" onclick="ImportManager.createFieldsFromHeaders()">{$createFieldsBtn}</button>';
                    var targets=[['{$skipLabel}','']]; fieldsData.forEach(function(f){targets.push([f.name,String(f.field_id)])});
                    unmatched.forEach(function(h){
                        html+='<div style="display:flex;align-items:center;gap:8px;margin-bottom:6px;padding:4px 0">';
                        html+='<span style="width:140px;font-size:13px;font-weight:500;flex-shrink:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap" title="'+ImportManager.esc(h)+'">'+ImportManager.esc(h)+'</span>';
                        html+='<span style="color:var(--ledger-muted);flex-shrink:0">→</span>';
                        html+='<select class="ledger-form-control" style="min-width:180px;flex:1" data-col="'+ImportManager.esc(h)+'">';
                        targets.forEach(function(t){html+='<option value="'+ImportManager.esc(t[1])+'">'+ImportManager.esc(t[0])+'</option>'});
                        html+='</select></div>';
                    });
                }
            } else {
                html+='<div style="margin:12px 0;padding:8px 12px;background:#e8f5e9;border-radius:6px;color:#2e7d32;font-size:13px">{$allMatchedMsg}</div>';
            }
            preview.innerHTML=html;
        },
        autoDetect: function(col){var l=col.replace(/\s/g,'');for(var i=0;i<fieldsData.length;i++){var fn=fieldsData[i].name.replace(/\s/g,'');if(l===fn)return String(fieldsData[i].field_id)}for(var i=0;i<fieldsData.length;i++){var fn=fieldsData[i].name.replace(/\s/g,'').toLowerCase();var cl=l.toLowerCase();if(cl.indexOf(fn)>=0||fn.indexOf(cl)>=0)return String(fieldsData[i].field_id);var match=0, total=Math.max(cl.length,fn.length);for(var j=0;j<cl.length;j++){if(fn.indexOf(cl[j])>=0)match++}if(match/total>=0.8)return String(fieldsData[i].field_id)}return''},
        doImport: function() {
            var btn=document.getElementById('import-confirm-btn'); btn.disabled=true; btn.textContent='Importing...';
            var fd=new FormData();fd.append('action','ledger.import');
            var fi=document.getElementById('import-csv-file'); if(fi.files[0])fd.append('csv_file',fi.files[0]);
            // Auto-matched fields
            ImportManager._headers.forEach(function(h){
                var fid=ImportManager.autoDetect(h);
                if(fid)fd.append('map_'+h, fid);
            });
            // Manual mapping overrides
            document.querySelectorAll('#import-preview select[data-col]').forEach(function(s){if(s.value)fd.append('map_'+s.getAttribute('data-col'),s.value)});
            fetch('zabbix.php',{method:'POST',body:fd}).then(function(r){return r.json()}).then(function(d){
                if(d.success){var msg='{$importSuccess}'.replace('{imported}',d.imported).replace('{total}',d.total);if(d.skipped>0)msg+='\\n'+'{$importSkipped}'.replace('{skipped}',d.skipped);if(d.errors&&d.errors.length)msg+='\\n'+d.errors.join('\\n');alert(msg);location.reload()}
                else{alert(d.error||'{$importFailed}');btn.disabled=false;btn.textContent='{$confirmImport}'}
            }).catch(function(){alert('{$importFailed}');btn.disabled=false;btn.textContent='{$confirmImport}'});
        },
        createFieldsFromHeaders: function() {
            var unmatched=[];
            ImportManager._headers.forEach(function(h){
                if(!ImportManager.autoDetect(h)) unmatched.push(h);
            });
            if(!unmatched.length) return;
            var fd=new FormData();fd.append('action','ledger.field.batch');
            fd.append('names',unmatched.join('\\n'));fd.append('field_type','text');
            var btn=event.target; btn.disabled=true; btn.textContent='Creating...';
            fetch('zabbix.php',{method:'POST',body:fd}).then(function(r){return r.json()}).then(function(d){
                if(d.success){
                    // Add new fields to fieldsData without page reload
                    d.fields.forEach(function(f){fieldsData.push(f)});
                    // Re-render preview with updated fieldsData
                    ImportManager.renderPreview();
                    btn.disabled=false; btn.textContent='Create fields from unmatched headers';
                } else { alert(d.error||'Failed'); btn.disabled=false; }
            });
        },
        esc: function(s){var d=document.createElement('div');d.appendChild(document.createTextNode(s));return d.innerHTML}
    };
    window.ImportManager = ImportManager;
    document.getElementById('import-csv-file').addEventListener('change',function(){ImportManager.handleFile(this)});

    document.addEventListener('keydown',function(e){if(e.key==='Escape'){DeviceManager.closeModal();FieldManager.closeModal();ImportManager.closeModal();Common.hideConfirm()}});
    document.querySelectorAll('.ledger-modal-overlay').forEach(function(m){m.addEventListener('click',function(e){if(e.target===this)this.classList.remove('active')})});
    // 双击行编辑
    document.querySelector('.ledger-table tbody').addEventListener('dblclick', function(e){
        var tr = e.target.closest('tr');
        if (!tr) return;
        var cb = tr.querySelector('.device-checkbox');
        if (cb) DeviceManager.openEdit(parseInt(cb.value));
    });

    })();

    // ── 自定义提示框 ──
    (function() {
        var tipEl = null;
        document.addEventListener('mouseover', function(e) {
            var td = e.target.closest('td[title]');
            if (!td) { if (tipEl) { tipEl.remove(); tipEl = null; } return; }
            var text = td.getAttribute('title');
            if (!text) return;
            if (!tipEl) {
                tipEl = document.createElement('div');
                tipEl.style.cssText = 'position:fixed;background:#1f2937;color:#fff;padding:8px 14px;border-radius:6px;font-size:28px;line-height:1.5;max-width:500px;white-space:pre-wrap;word-break:break-word;z-index:99999;pointer-events:none;box-shadow:0 4px 12px rgba(0,0,0,0.25);font-family:Arial,Tahoma,Verdana,sans-serif;';
                document.body.appendChild(tipEl);
            }
            tipEl.textContent = text;
            var x = e.clientX + 15, y = e.clientY + 15;
            var w = tipEl.offsetWidth, h = tipEl.offsetHeight;
            if (x + w > window.innerWidth) x = e.clientX - w - 15;
            if (y + h > window.innerHeight) y = e.clientY - h - 15;
            tipEl.style.left = x + 'px'; tipEl.style.top = y + 'px'; tipEl.style.display = 'block';
        });
        document.addEventListener('mouseout', function(e) {
            if (tipEl && !e.target.closest('td[title]')) tipEl.style.display = 'none';
        });
    })();

    // ── 表头列宽拖动 ──
    (function() {
        var table = document.querySelector('.ledger-table');
        if (!table) return;
        var thead = table.querySelector('thead');
        if (!thead) return;
        var hdrItems = thead.querySelectorAll('td');
        var dragging = null, startX = 0, startW = 0, colIdx = 0;
        hdrItems.forEach(function(item, idx) {
            if (idx < 2 || idx === hdrItems.length - 1) return;
            item.style.position = 'relative';
            var handle = document.createElement('div');
            handle.className = 'ledger-col-resize-handle';
            handle.addEventListener('mousedown', function(e) {
                e.preventDefault(); e.stopPropagation();
                dragging = item; colIdx = idx;
                startX = e.clientX;
                startW = item.offsetWidth;
                handle.classList.add('dragging');
                document.body.style.cursor = 'col-resize';
                document.body.style.userSelect = 'none';
            });
            item.appendChild(handle);
        });
        document.addEventListener('mousemove', function(e) {
            if (!dragging) return;
            var diff = e.clientX - startX;
            var newW = Math.max(60, startW + diff);
            var nth = colIdx + 1;
            var cells = document.querySelectorAll('.ledger-table tr td:nth-child(' + nth + ')');
            cells.forEach(function(c) { c.style.width = newW + 'px'; c.style.maxWidth = 'none'; });
            hdrItems[colIdx].style.width = newW + 'px';
        });
        document.addEventListener('mouseup', function() {
            if (dragging) {
                var h = dragging.querySelector('.ledger-col-resize-handle');
                if (h) h.classList.remove('dragging');
                dragging = null;
                document.body.style.cursor = '';
                document.body.style.userSelect = '';
            }
        });

        // ── 列头拖动排序 ──
        (function() {
            var table = document.querySelector('.ledger-table');
            if (!table) return;
            var thead = table.querySelector('thead');
            if (!thead) return;
            var hdrRow = thead.querySelector('tr');
            if (!hdrRow) return;
            var cells = Array.from(hdrRow.children);
            var dragSrc = null, dragSrcIdx = -1;

            cells.forEach(function(cell, idx) {
                if (idx < 2 || !cell.hasAttribute('data-field-id')) return;
                cell.setAttribute('draggable', 'true');
                cell.style.cursor = 'grab';

                cell.addEventListener('dragstart', function(e) {
                    if (window.fieldsLocked) { e.preventDefault(); return; }
                    if (e.target.classList.contains('ledger-col-resize-handle')) { e.preventDefault(); return; }
                    dragSrc = this; dragSrcIdx = idx;
                    this.style.opacity = '0.4';
                    e.dataTransfer.effectAllowed = 'move';
                    e.dataTransfer.setData('text/plain', this.getAttribute('data-field-id'));
                });

                cell.addEventListener('dragover', function(e) {
                    e.preventDefault();
                    e.dataTransfer.dropEffect = 'move';
                });

                cell.addEventListener('dragenter', function(e) {
                    e.preventDefault();
                    if (dragSrc !== this) this.style.background = '#e0f2fe';
                });

                cell.addEventListener('dragleave', function() {
                    this.style.background = '';
                });

                cell.addEventListener('drop', function(e) {
                    e.preventDefault();
                    this.style.background = '';
                    if (!dragSrc || dragSrc === this) return;

                    var toIdx = Array.from(hdrRow.children).indexOf(this);
                    if (dragSrcIdx < toIdx) {
                        hdrRow.insertBefore(dragSrc, this.nextSibling);
                    } else {
                        hdrRow.insertBefore(dragSrc, this);
                    }
                    cells = Array.from(hdrRow.children);

                    var tbody = table.querySelector('tbody');
                    if (tbody) {
                        tbody.querySelectorAll('tr').forEach(function(row) {
                            var rc = Array.from(row.children);
                            if (dragSrcIdx < rc.length && toIdx < rc.length) {
                                var col = rc[dragSrcIdx];
                                if (dragSrcIdx < toIdx) {
                                    row.insertBefore(col, rc[toIdx].nextSibling);
                                } else {
                                    row.insertBefore(col, rc[toIdx]);
                                }
                            }
                        });
                    }

                    var newOrder = [];
                    Array.from(hdrRow.children).forEach(function(c) {
                        var fid = c.getAttribute('data-field-id');
                        if (fid) newOrder.push(fid);
                    });
                    if (newOrder.length > 0) {
                        var xhr = new XMLHttpRequest();
                        xhr.open('POST', 'zabbix.php?action=ledger.field.reorder', false);
                        xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
                        try {
                            xhr.send('field_ids=' + encodeURIComponent(newOrder.join(',')) + '&mode=offline');
                            var r = JSON.parse(xhr.responseText);
                            if (!r.success) console.error('[Reorder] error:', r.error);
                        } catch(ex) { console.error('[Reorder] failed:', ex); }
                    }
                });

                cell.addEventListener('dragend', function() {
                    this.style.opacity = '1';
                    cells.forEach(function(c) { c.style.background = ''; });
                    dragSrc = null; dragSrcIdx = -1;
                });
            });
        })();
    })();
</script>
JS;

$container->addItem(new CJsScript($js));
ViewRenderer::render($pageTitle, $styleTag, $container);
