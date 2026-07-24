<?php
/**
 * IP Address Management main view template.
 *
 * Renders the full SPA-like page: dynamic table, modals for
 * record CRUD / field management / CSV import, and all inline JS.
 * Supports two modes: 'planning' (IP总体规划) and 'domain' (IP域名管理).
 *
 * @var array $data  Controller response data (fields, items, pagination, type)
 * @package ZabbixIpam\Views
 */

require_once dirname(__DIR__) . '/lib/LanguageManager.php';
require_once dirname(__DIR__) . '/lib/ViewRenderer.php';

use Modules\ZabbixIpam\Lib\LanguageManager;
use Modules\ZabbixIpam\Lib\ViewRenderer;

// ── Extract controller data ──
$data = $data ?? [];
$fields     = $data['fields'] ?? [];
$items      = $data['items'] ?? [];
$search     = $data['search'] ?? '';
$page       = $data['page'] ?? 1;
$pageSize   = $data['page_size'] ?? 10;
$totalCount = $data['total_count'] ?? 0;
$totalPages = $data['total_pages'] ?? 1;
$fieldsLocked = $data['fields_locked'] ?? false;
$type       = $data['type'] ?? 'planning'; // 'planning' or 'domain'

$pageTitle = match ($type) {
    'domain' => LanguageManager::t('ip_domain_management'),
    'f5map'  => LanguageManager::t('ip_f5_mapping'),
    default  => LanguageManager::t('ip_address_planning'),
};

$ipamAction = match ($type) {
    'domain' => 'ipam.domain',
    'f5map'  => 'ipam.f5map',
    default  => 'ipam.planning',
};


$css = '
:root { --ipam-bg: #f5f6fa; --ipam-card: #fff; --ipam-border: #e2e6ed; --ipam-text: #1a1a2e; --ipam-muted: #6b7280; --ipam-primary: #2563eb; --ipam-primary-hover: #1d4ed8; --ipam-danger: #dc2626; --ipam-success: #16a34a; --ipam-radius: 8px; --ipam-shadow: 0 1px 3px rgba(0,0,0,0.06); }
body { background: var(--ipam-bg); font-family: Arial, Tahoma, Verdana, sans-serif; }
.ipam-container { max-width: 1400px; margin: 0 auto; padding: 20px; }
.ipam-header { display: flex; justify-content: flex-end; align-items: center; margin-bottom: 16px; gap: 8px; }
.ipam-title { font-size: 22px; font-weight: 700; color: var(--ipam-text); margin: 0; }
#page-title-general { background: var(--ipam-primary); color: #fff; padding: 8px 16px; border-radius: 6px; font-size: 16px; display: inline-block; }
.ipam-top-bar { display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px; flex-wrap: wrap; gap: 12px; }
.ipam-stats { display: flex; gap: 12px; flex-wrap: wrap; }
.ipam-stat-card { background: var(--ipam-card); border: 1px solid var(--ipam-border); border-radius: var(--ipam-radius); padding: 8px 16px; box-shadow: var(--ipam-shadow); display: flex; align-items: baseline; gap: 4px; white-space: nowrap; }
.ipam-stat-value { font-size: 20px; font-weight: 700; color: var(--ipam-primary); }
.ipam-stat-label { font-size: 13px; color: var(--ipam-muted); }
.ipam-search-bar { display: flex; gap: 8px; margin-bottom: 16px; align-items: center; }
.ipam-search-bar input { flex: 1; max-width: 400px; padding: 8px 12px; border: 1px solid var(--ipam-border); border-radius: 6px; font-size: 14px; outline: none; }
.ipam-search-bar input:focus { border-color: var(--ipam-primary); box-shadow: 0 0 0 2px rgba(37,99,235,0.15); }
.ipam-btn { padding: 8px 16px; border: none; border-radius: 6px; font-size: 14px; cursor: pointer; font-weight: 500; transition: all 0.15s; display: inline-flex; align-items: center; gap: 6px; box-sizing: border-box; line-height: 1.2; font-family: inherit; height: 36px; }
a.ipam-btn { display: inline-flex; align-items: center; box-sizing: border-box; text-decoration: none; line-height: 1.2; font-family: inherit; height: 36px; }
.ipam-search-bar input { height: 36px; box-sizing: border-box; }.ipam-btn-primary { background: var(--ipam-primary); color: #fff; }
.ipam-btn-primary:hover { background: var(--ipam-primary-hover); }
a.ipam-btn-primary, a.ipam-btn-primary:hover { color: #fff; text-decoration: none; }
.ipam-btn-success { background: var(--ipam-success); color: #fff; }
.ipam-btn-danger { background: var(--ipam-danger); color: #fff; }
.ipam-btn-outline { background: #fff !important; color: var(--ipam-text) !important; border: 1px solid var(--ipam-border); }
.ipam-btn-outline:hover { background: #f9fafb !important; color: var(--ipam-text) !important; }
.ipam-btn-outline:focus, .ipam-btn-outline:active { background: #fff !important; color: var(--ipam-text) !important; outline: none !important; box-shadow: none !important; }
button.ipam-btn:focus { outline: none !important; box-shadow: none !important; }
.ipam-btn-sm { padding: 4px 10px; font-size: 12px; }
.ipam-table-wrap { background: var(--ipam-card); border: 1px solid var(--ipam-border); border-radius: var(--ipam-radius); overflow-x: auto; box-shadow: var(--ipam-shadow); margin-bottom: 16px; max-width: 100%; }
.ipam-table { width: 100%; border-collapse: collapse; font-size: 14px; table-layout: fixed; }
.ipam-table th { background: #f8fafc; padding: 10px 12px; text-align: left; font-weight: 600; color: var(--ipam-muted); border-bottom: 2px solid var(--ipam-border); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.ipam-table th a { color: var(--ipam-muted); text-decoration: none; }
.ipam-table th a:hover { color: var(--ipam-primary); }
.ipam-table td { padding: 10px 12px; border-bottom: 1px solid var(--ipam-border); color: var(--ipam-text); vertical-align: middle; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; text-align: left; }
.ipam-table tbody tr { cursor: pointer; }
.ipam-table tbody tr:hover td { background: #f8fafc; }
.actions-col { white-space: nowrap; text-align: right; }
.ipam-pagination { display: flex; justify-content: space-between; align-items: center; padding: 12px 0; font-size: 13px; color: var(--ipam-muted); }
.ipam-pagination .page-links { display: flex; gap: 4px; }
.ipam-pagination .page-links a, .ipam-pagination .page-links span { padding: 4px 10px; border-radius: 4px; text-decoration: none; border: 1px solid var(--ipam-border); color: var(--ipam-text); }
.ipam-pagination .page-links a:hover { background: var(--ipam-primary); color: #fff; border-color: var(--ipam-primary); }
.ipam-pagination .page-links .active { background: var(--ipam-primary); color: #fff; border-color: var(--ipam-primary); }
.ipam-pagination .page-links .disabled { opacity: 0.5; pointer-events: none; }
.ipam-modal-overlay { display: none; position: fixed; inset: 0; background: rgba(0,0,0,0.4); z-index: 1000; justify-content: center; align-items: flex-start; padding-top: 60px; }
.ipam-modal-overlay.active { display: flex; }
.ipam-modal { background: #fff; border-radius: 12px; width: 95%; max-width: 600px; max-height: 80vh; overflow-y: auto; box-shadow: 0 20px 60px rgba(0,0,0,0.15); animation: ipamModalIn 0.2s ease; }
@keyframes ipamModalIn { from { opacity:0; transform:translateY(-20px); } to { opacity:1; transform:translateY(0); } }
.ipam-modal-header { padding: 16px 20px; border-bottom: 1px solid var(--ipam-border); display: flex; justify-content: space-between; align-items: center; }
.ipam-modal-header h3 { margin: 0; font-size: 16px; }
.ipam-modal-close { background: none; border: none; font-size: 20px; cursor: pointer; color: var(--ipam-muted); padding: 4px 8px; border-radius: 4px; }
.ipam-modal-close:hover { background: #f1f5f9; }
.ipam-modal-body { padding: 20px; }
.ipam-modal-footer { padding: 12px 20px; border-top: 1px solid var(--ipam-border); display: flex; justify-content: flex-end; gap: 8px; }
.ipam-form-group { margin-bottom: 14px; }
.ipam-form-group label { display: block; font-size: 13px; font-weight: 600; color: var(--ipam-text); margin-bottom: 4px; }
.ipam-form-group label .required-star { color: var(--ipam-danger); }
.ipam-form-control { width: 100%; padding: 8px 12px; border: 1px solid var(--ipam-border); border-radius: 6px; font-size: 14px; outline: none; box-sizing: border-box; }
.ipam-form-control:focus { border-color: var(--ipam-primary); box-shadow: 0 0 0 2px rgba(37,99,235,0.15); }
.ipam-form-group.has-error .ipam-form-control { border-color: var(--ipam-danger); }
.ipam-form-error { color: var(--ipam-danger); font-size: 12px; margin-top: 4px; display: none; }
.ipam-form-group.has-error .ipam-form-error { display: block; }
.ipam-field-list { margin-bottom: 16px; }
.ipam-field-row { display: flex; align-items: center; gap: 8px; padding: 8px 10px; border: 1px solid var(--ipam-border); border-radius: 6px; margin-bottom: 6px; background: #fafbfc; }
.ipam-field-row .field-info { flex: 1; font-size: 13px; }
.ipam-field-row .field-name { font-weight: 600; }
.ipam-field-row .field-meta { color: var(--ipam-muted); font-size: 12px; }
.ipam-empty { text-align: center; padding: 40px; color: var(--ipam-muted); }
.ipam-empty p { margin: 8px 0; }

/* 表头 (与表格同一 table-layout，保证竖线对齐) */
.ipam-table thead td {
    background: var(--ipam-primary, #2563eb);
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
.ipam-table thead td:last-child {
    border-right: none;
}
.ipam-table thead .ipam-th-cb {
    width: 40px;
    text-align: center;
    padding: 0;
    vertical-align: middle;
}
.ipam-table thead .ipam-th-index {
    width: 40px;
    text-align: center;
}
.ipam-table th,
.ipam-table td { border-right: 1px solid var(--ipam-border); }
.ipam-table th:last-child,
.ipam-table td:last-child { border-right: none; }
.ipam-col-resize { position: relative; }
.ipam-col-resize-handle {
    position: absolute; right: -3px; top: 0; bottom: 0; width: 7px;
    cursor: col-resize; z-index: 10;
}
.ipam-col-resize-handle:hover,
.ipam-col-resize-handle.dragging {
    background: var(--ipam-primary);
    opacity: 0.25;
}
';

$styleTag = new CTag('style', true, $css);

// ── Container ──
$container = (new CDiv())->addClass('ipam-container');

// Top bar: stats (left) + action buttons (right)
$topBar = (new CDiv())->addClass('ipam-top-bar');

$stats = (new CDiv())->addClass('ipam-stats');
$stats->addItem((new CDiv())->addItem((new CSpan($totalCount))->addClass('ipam-stat-value'))->addItem((new CSpan(LanguageManager::t('records')))->addClass('ipam-stat-label'))->addClass('ipam-stat-card'));
$stats->addItem((new CDiv())->addItem((new CSpan(count($fields)))->addClass('ipam-stat-value'))->addItem((new CSpan(LanguageManager::t('fields')))->addClass('ipam-stat-label'))->addClass('ipam-stat-card'));
$topBar->addItem($stats);

$topBar->addItem(
    (new CDiv())
        ->addItem((new CTag('button', true, ($fieldsLocked ? '🔒 ' : '') . LanguageManager::t('Manage Fields')))->setAttribute('onclick', 'FieldManager.openModal()')->addClass('ipam-btn ' . ($fieldsLocked ? 'ipam-btn-outline' : 'ipam-btn-primary')))
        ->addItem((new CTag('button', true, '+ ' . LanguageManager::t('Add Record')))->setAttribute('onclick', 'ItemManager.openAdd()')->addClass('ipam-btn ipam-btn-primary')->setAttribute('style', 'margin-left:8px'))
        ->addItem((new CTag('button', true, LanguageManager::t('Import')))->setAttribute('onclick', 'ImportManager.openModal()')->addClass('ipam-btn ipam-btn-primary')->setAttribute('style', 'margin-left:8px'))
);
$container->addItem($topBar);

// Search
$searchForm = (new CForm())->setMethod('get')->setAction('zabbix.php');
$searchForm->addItem((new CInput('hidden', 'action', $ipamAction)));
$searchForm->addItem((new CDiv())->addClass('ipam-search-bar')
    ->addItem((new CTextBox('search', $search))->setAttribute('placeholder', LanguageManager::t('search_placeholder')))
    ->addItem((new CButton('search_btn', LanguageManager::t('Search')))->addClass('ipam-btn ipam-btn-primary')->setAttribute('onclick', 'this.form.submit()'))
    ->addItem($search !== '' ? (new CLink(LanguageManager::t('Clear'), "zabbix.php?action={$ipamAction}"))->addClass('ipam-btn ipam-btn-primary') : null)
);
$container->addItem($searchForm);

// Batch bar
$batchBar = (new CDiv())->setAttribute('id', 'item-batch-bar')->setAttribute('style', 'display:none;margin-bottom:12px;padding:8px 12px;background:#fff3cd;border:1px solid #ffc107;border-radius:6px;align-items:center;gap:8px')
    ->addItem((new CTag('button', true, LanguageManager::t('Export Selected')))->setAttribute('onclick', 'ItemManager.exportSelected()')->addClass('ipam-btn ipam-btn-primary ipam-btn-sm'))
    ->addItem((new CTag('button', true, LanguageManager::t('Edit')))->setAttribute('onclick', 'ItemManager.editSelected()')->addClass('ipam-btn ipam-btn-primary ipam-btn-sm'))
    ->addItem((new CTag('button', true, LanguageManager::t('Delete Selected')))->setAttribute('onclick', 'ItemManager.batchDelete()')->addClass('ipam-btn ipam-btn-danger ipam-btn-sm'))
    ->addItem((new CSpan(''))->setAttribute('id', 'item-selected-count')->setAttribute('style', 'font-size:13px;color:#856404'));
$container->addItem($batchBar);

// Table
$tableWrap = (new CDiv())->addClass('ipam-table-wrap');

if (empty($fields)) {
    $tableWrap->addItem((new CDiv())->addClass('ipam-empty')
        ->addItem((new CTag('p', true, LanguageManager::t('No custom fields defined.'))))
    );
} else {
    $table = new CTable();
    $table->addClass('ipam-table');
	$table->setAttribute('id', 'ipam-data-table');
	$table->setAttribute('data-mode', $type);

	$hdrCells = [];
	$cbContainer = new CDiv();
	$cbContainer->addStyle('display:flex;align-items:center;justify-content:center;height:100%');
	$cbContainer->addItem((new CInput("checkbox", "select_all", "1"))->setAttribute("onchange", "ItemManager.toggleAll(this)")->addClass("item-select-all"));
	$hdrCells[] = (new CCol($cbContainer))->addClass('ipam-th-cb');
	$hdrCells[] = (new CCol(LanguageManager::t('#')))->addClass('ipam-th-index');
	foreach ($fields as $field) {
	    $fieldName = htmlspecialchars($field['name']);
	    $hdrCells[] = (new CCol($fieldName))->addClass('ipam-th-field')->setAttribute('data-field-id', (string)$field['field_id'])->setAttribute('title', $fieldName);
	}
	$table->setHeader($hdrCells);

    if (empty($items)) {
        $emptyMsg = $search !== '' ? LanguageManager::t('No records match your search.') : LanguageManager::t('No records found.');
        $colCount = count($fields) + 2;
        $table->addRow([(new CCol($emptyMsg))->setAttribute('colspan', (string)$colCount)->addStyle('text-align:center;padding:20px;color:var(--font-color,#8b949e)')]);
    } else {
	    $rowNum = ($page - 1) * $pageSize;
    foreach ($items as $item) {
        $rowNum++;
        $row = [];
        $cb = (new CInput('checkbox', 'item_cb_' . $item['item_id'], (string)$item['item_id']))
            ->setAttribute('onchange', 'ItemManager.updateBatchBar()')->addClass('item-checkbox');
        $row[] = new CCol($cb);
        $row[] = new CCol((string)$rowNum); // 自增序号

        foreach ($fields as $field) {
            $val = $item['field_values'][$field['field_id']] ?? '';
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
    $pagination = (new CDiv())->addClass('ipam-pagination');
    $pgBase = "zabbix.php?action={$ipamAction}" . ($search !== '' ? '&search=' . urlencode($search) : '');
    $pagination->addItem((new CSpan(LanguageManager::t('Total') . ' ' . $totalCount . ' ' . LanguageManager::t('records'))));
    $sizeSel = (new CDiv())->setAttribute('style', 'display:flex;align-items:center;gap:6px;font-size:13px');
    $sizeSel->addItem((new CSpan(LanguageManager::t('Show'))));
    $sizeSel->addItem((new CSelect('page_size'))->setAttribute('onchange', "location.href='{$pgBase}&page=1&page_size='+this.value")
        ->addOption(new CSelectOption('10', '10'))
        ->addOption(new CSelectOption('50', '50'))
        ->addOption(new CSelectOption('100', '100'))
        ->addOption(new CSelectOption('200', '200'))
        ->addOption(new CSelectOption('500', '500'))
        ->setValue((string)$pageSize)
        ->addClass('ipam-form-control')->setAttribute('style', 'width:80px;padding:4px 8px'));
    $pagination->addItem($sizeSel);
    if ($totalPages > 1) {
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

// ── Item Modal ──
$itemModal = (new CDiv())->addClass('ipam-modal-overlay')->setAttribute('id', 'item-modal');
$modalBody = (new CDiv())->addClass('ipam-modal-body')->setAttribute('id', 'item-modal-body');
$modalBody->addItem((new CInput('hidden', 'item_id', ''))->setAttribute('id', 'item-id'));
$modalBody->addItem((new CInput('hidden', 'mode', $type))->setAttribute('id', 'item-mode'));
$modalBody->addItem((new CDiv())->setAttribute('id', 'item-custom-fields'));

$itemModal->addItem((new CDiv())->addClass('ipam-modal')
    ->addItem((new CDiv())->addClass('ipam-modal-header')
        ->addItem((new CTag('h3', true, LanguageManager::t('Add Record')))->setAttribute('id', 'item-modal-title'))
        ->addItem((new CTag('button', true, '×'))->setAttribute('onclick', 'ItemManager.closeModal()')->addClass('ipam-modal-close')))
    ->addItem($modalBody)
    ->addItem((new CDiv())->addClass('ipam-modal-footer')
        ->addItem((new CTag('button', true, LanguageManager::t('Cancel')))->setAttribute('onclick', 'ItemManager.closeModal()')->addClass('ipam-btn ipam-btn-outline'))
        ->addItem((new CTag('button', true, LanguageManager::t('Save')))->setAttribute('onclick', 'ItemManager.save()')->addClass('ipam-btn ipam-btn-primary')))
);
$container->addItem($itemModal);

// ── Field Modal ──
$fieldLockIcon = $fieldsLocked ? '🔒' : '🔓';
$fieldLockBtnText = LanguageManager::t($fieldsLocked ? 'Unlock Fields' : 'Lock Fields');
$fieldModal = (new CDiv())->addClass('ipam-modal-overlay')->setAttribute('id', 'field-modal');
$fieldModal->addItem((new CDiv())->addClass('ipam-modal')
    ->addItem((new CDiv())->addClass('ipam-modal-header')
        ->addItem((new CTag('h3', true, LanguageManager::t('Manage Fields'))))
        ->addItem((new CDiv())->setAttribute('style', 'display:flex;align-items:center;gap:6px')
            ->addItem((new CTag('button', true, $fieldLockIcon . ' ' . $fieldLockBtnText))->setAttribute('id', 'field-lock-btn')->setAttribute('onclick', 'FieldManager.toggleLock()')->addClass('ipam-btn ipam-btn-outline ipam-btn-sm'))
            ->addItem((new CTag('button', true, '×'))->setAttribute('onclick', 'FieldManager.closeModal()')->addClass('ipam-modal-close'))))
    ->addItem((new CDiv())->addClass('ipam-modal-body')
        ->addItem((new CDiv())->setAttribute('id', 'field-batch-bar')->setAttribute('style', 'margin-bottom:8px;display:flex;align-items:center;gap:6px')
            ->addItem((new CTag('button', true, LanguageManager::t('Select All')))->setAttribute('onclick', 'FieldManager.selectAll()')->addClass('ipam-btn ipam-btn-outline ipam-btn-sm'))
            ->addItem((new CTag('button', true, LanguageManager::t('Deselect All')))->setAttribute('onclick', 'FieldManager.deselectAll()')->addClass('ipam-btn ipam-btn-outline ipam-btn-sm'))
            ->addItem((new CTag('button', true, LanguageManager::t('Delete Selected')))->setAttribute('onclick', 'FieldManager.batchDelete()')->addClass('ipam-btn ipam-btn-danger ipam-btn-sm'))
            ->addItem((new CSpan(''))->setAttribute('id', 'field-selected-count')->setAttribute('style', 'font-size:12px;color:var(--ipam-muted)')))
        ->addItem((new CDiv())->addClass('ipam-field-list')->setAttribute('id', 'field-list'))
        ->addItem((new CTag('h4', true, LanguageManager::t('Add Field')))->setAttribute('style', 'margin-top:16px'))
        ->addItem((new CDiv())->addClass('ipam-form-group')
            ->addItem(new CTag('label', true, LanguageManager::t('batch_fields_hint')))
            ->addItem((new CTag('textarea', true, ''))->setAttribute('id', 'batch-field-names')->setAttribute('rows', '4')->setAttribute('placeholder', "IP地址\n子网掩码\n网关\nDNS\n域名\n...")->addClass('ipam-form-control')))
        ->addItem((new CDiv())->setAttribute('style', 'display:flex;gap:8px;align-items:center;margin-bottom:16px')
            ->addItem((new CSelect('batch_field_type'))->setAttribute('id', 'batch-field-type')->addOption(new CSelectOption('text', LanguageManager::t('text')))->addOption(new CSelectOption('number', LanguageManager::t('number')))->addOption(new CSelectOption('select', LanguageManager::t('select')))->addOption(new CSelectOption('date', LanguageManager::t('date')))->addClass('ipam-form-control')->setAttribute('style', 'width:140px'))
            ->addItem((new CTag('button', true, LanguageManager::t('Batch Create')))->setAttribute('onclick', 'FieldManager.batchCreate()')->addClass('ipam-btn ipam-btn-success'))))
    ->addItem((new CDiv())->addClass('ipam-modal-footer')
        ->addItem((new CTag('button', true, LanguageManager::t('Close')))->setAttribute('onclick', 'FieldManager.closeModal()')->addClass('ipam-btn ipam-btn-outline')))
);
$container->addItem($fieldModal);

// ── Confirm Modal ──
$confirmModal = (new CDiv())->addClass('ipam-modal-overlay')->setAttribute('id', 'confirm-modal');
$confirmModal->addItem((new CDiv())->addClass('ipam-modal')->setAttribute('style', 'max-width:420px')
    ->addItem((new CDiv())->addClass('ipam-modal-header')
        ->addItem((new CTag('h3', true, LanguageManager::t('Confirm'))))
        ->addItem((new CTag('button', true, '×'))->setAttribute('onclick', 'Common.hideConfirm()')->addClass('ipam-modal-close')))
    ->addItem((new CDiv())->addClass('ipam-modal-body')->addItem((new CTag('p', true, ''))->setAttribute('id', 'confirm-message')))
    ->addItem((new CDiv())->addClass('ipam-modal-footer')
        ->addItem((new CTag('button', true, LanguageManager::t('Cancel')))->setAttribute('onclick', 'Common.hideConfirm()')->addClass('ipam-btn ipam-btn-outline'))
        ->addItem((new CTag('button', true, LanguageManager::t('Delete')))->setAttribute('onclick', 'Common.executeDelete()')->addClass('ipam-btn ipam-btn-danger')))
);
$container->addItem($confirmModal);

// ── Import Modal ──
$importModal = (new CDiv())->addClass('ipam-modal-overlay')->setAttribute('id', 'import-modal');
$importModal->addItem((new CDiv())->addClass('ipam-modal')->setAttribute('style', 'max-width:700px')
    ->addItem((new CDiv())->addClass('ipam-modal-header')
        ->addItem((new CTag('h3', true, LanguageManager::t('Import Records'))))
        ->addItem((new CTag('button', true, '×'))->setAttribute('onclick', 'ImportManager.closeModal()')->addClass('ipam-modal-close')))
    ->addItem((new CDiv())->addClass('ipam-modal-body')
        ->addItem((new CDiv())->addClass('ipam-form-group')
            ->addItem(new CTag('label', true, LanguageManager::t('Choose CSV File')))
            ->addItem((new CInput('file', 'csv_file', ''))->setAttribute('id', 'import-csv-file')->setAttribute('accept', '.csv,.xlsx')->addClass('ipam-form-control'))
            ->addItem((new CDiv(LanguageManager::t('drag_csv_hint')))->addClass('ipam-form-error')->setAttribute('style', 'display:block;color:var(--ipam-muted)'))
            ->addItem((new CLink(LanguageManager::t('Download Template'), "zabbix.php?action=ipam.template&type={$type}"))->addClass('ipam-btn ipam-btn-outline ipam-btn-sm')->setAttribute('style', 'margin-top:8px;display:inline-block')))
        ->addItem((new CDiv())->setAttribute('id', 'import-preview')->setAttribute('style', 'margin-top:16px')))
    ->addItem((new CDiv())->addClass('ipam-modal-footer')
        ->addItem((new CTag('button', true, LanguageManager::t('Cancel')))->setAttribute('onclick', 'ImportManager.closeModal()')->addClass('ipam-btn ipam-btn-outline'))
        ->addItem((new CTag('button', true, LanguageManager::t('Confirm Import')))->setAttribute('onclick', 'ImportManager.doImport()')->setAttribute('id', 'import-confirm-btn')->addClass('ipam-btn ipam-btn-primary')->setAttribute('disabled', 'disabled')))
);
$container->addItem($importModal);

// ── JavaScript ──
$fieldsLockedJson = $fieldsLocked ? 'true' : 'false';
$fieldsJson = json_encode($fields, JSON_UNESCAPED_UNICODE);
$itemsJson  = json_encode($items, JSON_UNESCAPED_UNICODE);
$typeJson   = json_encode($type, JSON_UNESCAPED_UNICODE);

$noFieldsMsg          = addslashes(LanguageManager::t('No custom fields defined.'));
$editLabel            = addslashes(LanguageManager::t('Edit'));
$saveLabel            = addslashes(LanguageManager::t('Save'));
$cancelLabel          = addslashes(LanguageManager::t('Cancel'));
$deleteLabel          = addslashes(LanguageManager::t('Delete'));
$deleteFailedLabel    = addslashes(LanguageManager::t('delete_failed'));
$saveFailedLabel      = addslashes(LanguageManager::t('save_failed'));
$importNoData         = addslashes(LanguageManager::t('import_no_data'));
$previewLabel         = addslashes(LanguageManager::t('Preview'));
$skipLabel            = addslashes('-- ' . LanguageManager::t('Skip'));
$importSuccess        = addslashes(LanguageManager::t('import_success'));
$importFailed         = addslashes(LanguageManager::t('import_failed'));
$confirmImport        = addslashes(LanguageManager::t('Confirm Import'));
$fieldNameRequired    = addslashes(LanguageManager::t('field_name_required'));
$confirmBatchDelete   = addslashes(LanguageManager::t('confirm_batch_delete'));
$confirmBatchDeleteItems = addslashes(LanguageManager::t('confirm_batch_delete_items'));
$selectedLabel        = addslashes(LanguageManager::t('selected'));
$noFieldsDefinedMsg   = addslashes(LanguageManager::t('no_fields_defined'));
$createFieldsHint     = addslashes(LanguageManager::t('create_fields_hint'));
$createAllFieldsBtn   = addslashes(LanguageManager::t('create_all_fields_btn'));
$createFieldsBtn      = addslashes(LanguageManager::t('create_fields_btn'));
$columnsNotMatch      = addslashes(LanguageManager::t('columns_not_match'));
$allMatchedMsg        = addslashes(LanguageManager::t('all_matched_msg'));

$i18n = [
    'add_record' => LanguageManager::t('Add Record'),
    'edit_record' => LanguageManager::t('Edit Record'),
    'save_failed' => LanguageManager::t('save_failed'),
    'delete_failed' => LanguageManager::t('delete_failed'),
    'confirm_delete_item' => LanguageManager::t('confirm_delete_item'),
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
    var allItemsData = {};
    var itemsRaw = {$itemsJson};
    var ipamType = {$typeJson};
    itemsRaw.forEach(function(d) { allItemsData[d.item_id] = d; });
    var fieldsLocked = {$fieldsLockedJson};
    window.fieldsLocked = fieldsLocked;

    var Common = {
        _deleteCallback: null,
        showConfirm: function(msg, cb) { document.getElementById('confirm-message').textContent = msg; document.getElementById('confirm-modal').classList.add('active'); Common._deleteCallback = cb; },
        hideConfirm: function() { document.getElementById('confirm-modal').classList.remove('active'); Common._deleteCallback = null; },
        executeDelete: function() { if (Common._deleteCallback) Common._deleteCallback(); Common.hideConfirm(); }
    };
    window.Common = Common;

    var ItemManager = {
        openAdd: function() {
            document.getElementById('item-id').value = '';
            document.getElementById('item-modal-title').textContent = i18n.add_record;
            ItemManager.renderCustomFields({});
            document.getElementById('item-modal').classList.add('active');
        },
        openEdit: function(itemId) {
            var d = allItemsData[itemId];
            if (!d) { alert('Record not found'); return; }
            document.getElementById('item-id').value = d.item_id || '';
            document.getElementById('item-modal-title').textContent = i18n.edit_record;
            ItemManager.renderCustomFields(d.field_values || {});
            document.getElementById('item-modal').classList.add('active');
        },
        closeModal: function() { document.getElementById('item-modal').classList.remove('active'); },

        renderCustomFields: function(values) {
            var container = document.getElementById('item-custom-fields');
            container.innerHTML = '';
            fieldsData.forEach(function(field) {
                var val = values[field.field_id] || '';
                var group = document.createElement('div');
                group.className = 'ipam-form-group';
                var label = document.createElement('label');
                label.textContent = field.name;
                if (field.required == 1) { var star = document.createElement('span'); star.className = 'required-star'; star.textContent = ' *'; label.appendChild(star); }
                group.appendChild(label);

                var input;
                if (field.field_type === 'select') {
                    input = document.createElement('select'); input.className = 'ipam-form-control';
                    var opts = []; try { opts = JSON.parse(field.options || '[]'); } catch(e) {}
                    if (!Array.isArray(opts)) opts = [];
                    var empty = document.createElement('option'); empty.value = ''; empty.textContent = '--'; input.appendChild(empty);
                    opts.forEach(function(o) { var opt = document.createElement('option'); opt.value = o; opt.textContent = o; if (o === val) opt.selected = true; input.appendChild(opt); });
                } else if (field.field_type === 'date') {
                    input = document.createElement('input'); input.type = 'date'; input.className = 'ipam-form-control'; input.value = val;
                } else if (field.field_type === 'number') {
                    input = document.createElement('input'); input.type = 'number'; input.className = 'ipam-form-control'; input.value = val;
                } else {
                    input = document.createElement('input'); input.type = 'text'; input.className = 'ipam-form-control'; input.value = val;
                }
                input.setAttribute('data-field-id', field.field_id);
                group.appendChild(input);
                container.appendChild(group);
            });
        },

        save: function() {
            var formData = new FormData();
            formData.append('action', 'ipam.save');
            formData.append('mode', ipamType);
            var itemId = document.getElementById('item-id').value;
            if (itemId) formData.append('item_id', itemId);
            var inputs = document.querySelectorAll('#item-custom-fields [data-field-id]');
            inputs.forEach(function(inp) { formData.append('field_' + inp.getAttribute('data-field-id'), inp.value); });
            fetch('zabbix.php', {method:'POST', body:formData})
                .then(function(r){return r.json()})
                .then(function(d){ if(d.success) location.reload(); else alert(d.error||i18n.save_failed); })
                .catch(function(){ alert(i18n.save_failed); });
        },

        toggleAll: function(el) {
            document.querySelectorAll('.item-checkbox').forEach(function(cb){cb.checked=el.checked});
            ItemManager.updateBatchBar();
        },
        updateBatchBar: function() {
            var c = document.querySelectorAll('.item-checkbox:checked');
            var bar = document.getElementById('item-batch-bar');
            var cnt = document.getElementById('item-selected-count');
            if(c.length>0){bar.style.display='flex';cnt.textContent=c.length+' {$selectedLabel}';}
            else{bar.style.display='none';var a=document.querySelector('.item-select-all');if(a)a.checked=false;}
        },
        exportSelected: function() {
            var c = document.querySelectorAll('.item-checkbox:checked');
            var ids = Array.from(c).map(function(cb){return cb.value});
            var url = 'zabbix.php?action=ipam.export&type='+ipamType;
            if(ids.length>0) url+='&ids='+ids.join(',');
            window.open(url,'_blank');
        },
        batchDelete: function() {
            var c = document.querySelectorAll('.item-checkbox:checked');
            if(!c.length) return;
            var ids = Array.from(c).map(function(cb){return cb.value});
            var msg = '{$confirmBatchDeleteItems}'.replace('{count}',ids.length);
            Common.showConfirm(msg,function(){
                var fd=new FormData();fd.append('action','ipam.batchdelete');fd.append('ids',ids.join(','));fd.append('mode', ipamType);
                fetch('zabbix.php',{method:'POST',body:fd})
                    .then(function(r){return r.json()})
                    .then(function(d){if(d.success)location.reload();else alert(d.error||'{$deleteFailedLabel}');})
                    .catch(function(){alert('{$deleteFailedLabel}');});
            });
        },
        editSelected: function() {
            var c = document.querySelectorAll('.item-checkbox:checked');
            if (!c.length) return;
            var id = parseInt(c[0].value);
            ItemManager.openEdit(id);
        },
        confirmDelete: function(itemId, name) {
            var msg = i18n.confirm_delete_item.replace('{name}', name);
            Common.showConfirm(msg, function() {
                var fd=new FormData();fd.append('action','ipam.delete');fd.append('item_id',itemId);fd.append('mode', ipamType);
                fetch('zabbix.php',{method:'POST',body:fd})
                    .then(function(r){return r.json()})
                    .then(function(d){if(d.success)location.reload();else alert(d.error||i18n.delete_failed);})
                    .catch(function(){alert(i18n.delete_failed);});
            });
        }
    };
    window.ItemManager = ItemManager;

    var FieldManager = {
        openModal: function(){ FieldManager.renderList(); FieldManager.updateLockUI(); document.getElementById('field-modal').classList.add('active'); },
        closeModal: function(){ document.getElementById('field-modal').classList.remove('active'); },
        renderList: function() {
            var list = document.getElementById('field-list'); list.innerHTML = '';
            FieldManager.updateBatchBar();
            if (!fieldsData.length) { list.innerHTML='<p style="color:var(--ipam-muted);text-align:center">{$noFieldsMsg}</p>'; return; }
            fieldsData.forEach(function(field) {
                var row = document.createElement('div'); row.className = 'ipam-field-row'; row.setAttribute('data-fid', field.field_id);
                if (!fieldsLocked) {
                var cb = document.createElement('input'); cb.type='checkbox'; cb.value=field.field_id; cb.className='field-checkbox'; cb.style.marginRight='8px'; cb.onchange=function(){FieldManager.updateBatchBar()}; row.appendChild(cb);
                }
                var info = document.createElement('div'); info.className = 'field-info';
                info.innerHTML = '<span class="field-name">'+FieldManager.esc(field.name)+'</span> <span class="field-meta">('+(i18n[field.field_type]||field.field_type);
                if(field.required==1) info.innerHTML+=', required';
                if(field.field_type==='select'&&field.options){try{var o=JSON.parse(field.options);if(Array.isArray(o))info.innerHTML+=': '+o.join(', ')}catch(e){}}
                info.innerHTML+=')</span>'; row.appendChild(info);
                if (!fieldsLocked) {
                var btns = document.createElement('div');
                var eb = document.createElement('button'); eb.className='ipam-btn ipam-btn-primary ipam-btn-sm'; eb.textContent='{$editLabel}'; eb.onclick=function(){FieldManager.startEdit(field)}; btns.appendChild(eb);
                row.appendChild(btns);
                }
                list.appendChild(row);
            });
        },
        startEdit: function(field) {
            if (fieldsLocked) return;
            var row = document.querySelector('#field-list [data-fid="'+field.field_id+'"]');
            row.innerHTML = '';
            row.className = 'ipam-field-row';
            row.style.flexWrap = 'wrap';
            row.style.gap = '6px';
            var inp = document.createElement('input');
            inp.type = 'text'; inp.value = field.name; inp.className = 'ipam-form-control';
            inp.style.cssText = 'flex:1;min-width:120px;padding:4px 8px;font-size:13px';
            row.appendChild(inp);
            var sel = document.createElement('select');
            sel.className = 'ipam-form-control';
            sel.style.cssText = 'width:100px;padding:4px;font-size:12px';
            ['text','number','select','date'].forEach(function(t){
                var o = document.createElement('option'); o.value = t; o.textContent = i18n[t] || t;
                if (t === field.field_type) o.selected = true; sel.appendChild(o);
            });
            row.appendChild(sel);
            var saveBtn = document.createElement('button');
            saveBtn.className = 'ipam-btn ipam-btn-primary ipam-btn-sm';
            saveBtn.textContent = '{$saveLabel}';
            saveBtn.onclick = function() {
                var fd = new FormData();
                fd.append('action', 'ipam.field.save');
                fd.append('field_id', field.field_id);
                fd.append('name', inp.value.trim());
                fd.append('field_type', sel.value);
                fd.append('required', field.required || 0);
                fd.append('mode', ipamType);
                if (field.options) fd.append('options', field.options);
                fetch('zabbix.php', {method:'POST', body:fd})
                    .then(function(r){return r.json()})
                    .then(function(d){
                        if(d.success){ field.name = d.field.name; field.field_type = d.field.field_type; FieldManager.renderList(); }
                        else alert(d.error || '{$saveFailedLabel}');
                    });
            };
            row.appendChild(saveBtn);
            var cancelBtn = document.createElement('button');
            cancelBtn.className = 'ipam-btn ipam-btn-outline ipam-btn-sm';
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
            Common.showConfirm(msg,function(){var fd=new FormData();fd.append('action','ipam.field.batchdelete');fd.append('ids',ids.join(','));fd.append('mode', ipamType);fetch('zabbix.php',{method:'POST',body:fd}).then(function(r){return r.json()}).then(function(d){if(!d.success){alert(d.error||'{$deleteFailedLabel}');return}if(d.message){alert(d.message);if(d.deleted===0)return}location.reload()}).catch(function(){alert('{$deleteFailedLabel}')})});
        },
        batchCreate: function() {
            if (fieldsLocked) return;
            var names=document.getElementById('batch-field-names').value.trim();
            if(!names){alert('{$fieldNameRequired}');return}
            var fd=new FormData();fd.append('action','ipam.field.batch');fd.append('names',names);fd.append('field_type',document.getElementById('batch-field-type').value);fd.append('mode', ipamType);
            fetch('zabbix.php',{method:'POST',body:fd}).then(function(r){return r.json()}).then(function(d){if(d.success)location.reload();else alert(d.error||'{$saveFailedLabel}')}).catch(function(){alert('{$saveFailedLabel}')});
        },
        toggleLock: function() {
            var newVal = fieldsLocked ? '0' : '1';
            var fd = new FormData();
            fd.append('action', 'ipam.config.toggle');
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
                var fd = new FormData(); fd.append('action', 'ipam.import'); fd.append('csv_file', file);
                fd.append('preview_only', '1'); fd.append('mode', ipamType);
                document.getElementById('import-preview').innerHTML = '<p style="color:var(--ipam-muted)">Parsing XLSX...</p>';
                fetch('zabbix.php', {method:'POST', body:fd})
                    .then(function(r){return r.json()})
                    .then(function(d){
                        if(d.success && d.preview){
                            ImportManager._headers = d.preview.headers;
                            ImportManager._rows = d.preview.rows;
                            ImportManager.renderPreview();
                            document.getElementById('import-confirm-btn').disabled = false;
                        } else {
                            document.getElementById('import-preview').innerHTML = '<p style="color:var(--ipam-danger)">'+(d.error||'{$importNoData}')+'</p>';
                        }
                    })
                    .catch(function(){ document.getElementById('import-preview').innerHTML='<p style="color:var(--ipam-danger)">{$importNoData}</p>'; });
            } else {
                var reader=new FileReader();
                reader.onload=function(e){
                    var lines=e.target.result.split('\\n').filter(function(l){return l.trim()!==''});
                    if(lines.length<2){document.getElementById('import-preview').innerHTML='<p style="color:var(--ipam-danger)">{$importNoData}</p>';return}
                    var allRows=[]; for(var i=0;i<lines.length;i++){var cols=ImportManager.parseCSVLine(lines[i]); if(cols.length>0)allRows.push(cols)}
                    if(allRows.length<2){document.getElementById('import-preview').innerHTML='<p style="color:var(--ipam-danger)">{$importNoData}</p>';return}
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
            html+='<table class="ipam-table" style="font-size:12px"><thead><tr>';
            ImportManager._headers.forEach(function(h){html+='<th>'+ImportManager.esc(h)+'</th>'});
            html+='</tr></thead><tbody>';
            previewRows.forEach(function(row){html+='<tr>';ImportManager._headers.forEach(function(h){html+='<td>'+ImportManager.esc(row[h]||'')+'</td>'});html+='</tr>'});
            html+='</tbody></table>';

            var unmatched=[];
            ImportManager._headers.forEach(function(h){
                if(!ImportManager.autoDetect(h)) unmatched.push(h);
            });

            if(unmatched.length>0){
                if(fieldsData.length===0){
                    html+='<div style="margin:12px 0;padding:12px;background:#fff3cd;border:1px solid #ffc107;border-radius:6px">';
                    html+='<p style="margin:0 0 8px;font-size:13px"><b>{$noFieldsDefinedMsg}</b> {$createFieldsHint} '+ImportManager._headers.length+'</p>';
                    html+='<button type="button" class="ipam-btn ipam-btn-success" onclick="ImportManager.createFieldsFromHeaders()">{$createAllFieldsBtn}</button></div>';
                }else{
                    html+='<h4 style="margin:12px 0 8px;color:var(--ipam-danger)">'+unmatched.length+' {$columnsNotMatch}</h4>';
                    html+='<button type="button" class="ipam-btn ipam-btn-success ipam-btn-sm" style="margin-bottom:8px" onclick="ImportManager.createFieldsFromHeaders()">{$createFieldsBtn}</button>';
                    var targets=[['{$skipLabel}','']]; fieldsData.forEach(function(f){targets.push([f.name,String(f.field_id)])});
                    unmatched.forEach(function(h){
                        html+='<div style="display:flex;align-items:center;gap:8px;margin-bottom:6px;padding:4px 0">';
                        html+='<span style="width:140px;font-size:13px;font-weight:500;flex-shrink:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap" title="'+ImportManager.esc(h)+'">'+ImportManager.esc(h)+'</span>';
                        html+='<span style="color:var(--ipam-muted);flex-shrink:0">→</span>';
                        html+='<select class="ipam-form-control" style="min-width:180px;flex:1" data-col="'+ImportManager.esc(h)+'">';
                        targets.forEach(function(t){html+='<option value="'+ImportManager.esc(t[1])+'">'+ImportManager.esc(t[0])+'</option>'});
                        html+='</select></div>';
                    });
                }
            } else {
                html+='<div style="margin:12px 0;padding:8px 12px;background:#e8f5e9;border-radius:6px;color:#2e7d32;font-size:13px">{$allMatchedMsg}</div>';
            }
            preview.innerHTML=html;
        },
        autoDetect: function(col){var l=col.replace(/\\s/g,'');for(var i=0;i<fieldsData.length;i++){var fn=fieldsData[i].name.replace(/\\s/g,'');if(l===fn)return String(fieldsData[i].field_id)}for(var i=0;i<fieldsData.length;i++){var fn=fieldsData[i].name.replace(/\\s/g,'').toLowerCase();var cl=l.toLowerCase();if(cl.indexOf(fn)>=0||fn.indexOf(cl)>=0)return String(fieldsData[i].field_id);var match=0, total=Math.max(cl.length,fn.length);for(var j=0;j<cl.length;j++){if(fn.indexOf(cl[j])>=0)match++}if(match/total>=0.8)return String(fieldsData[i].field_id)}return''},
        doImport: function() {
            var btn=document.getElementById('import-confirm-btn'); btn.disabled=true; btn.textContent='Importing...';
            var fd=new FormData();fd.append('action','ipam.import');fd.append('mode', ipamType);
            var fi=document.getElementById('import-csv-file'); if(fi.files[0])fd.append('csv_file',fi.files[0]);
            ImportManager._headers.forEach(function(h){
                var fid=ImportManager.autoDetect(h);
                if(fid)fd.append('map_'+h, fid);
            });
            document.querySelectorAll('#import-preview select[data-col]').forEach(function(s){if(s.value)fd.append('map_'+s.getAttribute('data-col'),s.value)});
            fetch('zabbix.php',{method:'POST',body:fd}).then(function(r){return r.json()}).then(function(d){
                if(d.success){var msg='{$importSuccess}'.replace('{imported}',d.imported).replace('{total}',d.total);if(d.errors&&d.errors.length)msg+='\\n'+d.errors.join('\\n');alert(msg);location.reload()}
                else{alert(d.error||'{$importFailed}');btn.disabled=false;btn.textContent='{$confirmImport}'}
            }).catch(function(){alert('{$importFailed}');btn.disabled=false;btn.textContent='{$confirmImport}'});
        },
        createFieldsFromHeaders: function() {
            var unmatched=[];
            ImportManager._headers.forEach(function(h){
                if(!ImportManager.autoDetect(h)) unmatched.push(h);
            });
            if(!unmatched.length) return;
            var fd=new FormData();fd.append('action','ipam.field.batch');
            fd.append('names',unmatched.join('\\n'));fd.append('field_type','text');fd.append('mode', ipamType);
            var btn=event.target; btn.disabled=true; btn.textContent='Creating...';
            fetch('zabbix.php',{method:'POST',body:fd}).then(function(r){return r.json()}).then(function(d){
                if(d.success){
                    d.fields.forEach(function(f){fieldsData.push(f)});
                    ImportManager.renderPreview();
                    btn.disabled=false; btn.textContent='{$createFieldsBtn}';
                } else { alert(d.error||'Failed'); btn.disabled=false; }
            });
        },
        esc: function(s){var d=document.createElement('div');d.appendChild(document.createTextNode(s));return d.innerHTML}
    };
    window.ImportManager = ImportManager;
    document.getElementById('import-csv-file').addEventListener('change',function(){ImportManager.handleFile(this)});

    document.addEventListener('keydown',function(e){if(e.key==='Escape'){ItemManager.closeModal();FieldManager.closeModal();ImportManager.closeModal();Common.hideConfirm()}});
    document.querySelectorAll('.ipam-modal-overlay').forEach(function(m){m.addEventListener('click',function(e){if(e.target===this)this.classList.remove('active')})});
    // 双击行编辑
    document.querySelector('.ipam-table tbody').addEventListener('dblclick', function(e){
        var tr = e.target.closest('tr');
        if (!tr) return;
        var cb = tr.querySelector('.item-checkbox');
        if (cb) ItemManager.openEdit(parseInt(cb.value));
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
    var table = document.querySelector('.ipam-table');
    if (!table) return;
    var thead = table.querySelector('thead');
    if (!thead) return;
    var hdrItems = thead.querySelectorAll('td');

    // 列宽拖拽
    var dragging = null, startX = 0, startW = 0, colIdx = 0;
    hdrItems.forEach(function(item, idx) {
        if (idx < 2 || idx === hdrItems.length - 1) return;
        item.style.position = 'relative';
        var handle = document.createElement('div');
        handle.className = 'ipam-col-resize-handle';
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
        // table nth-child = colIdx + 1 (0=☐,1=#,2+=字段)
        var nth = colIdx + 1;
        var cells = document.querySelectorAll('.ipam-table tr td:nth-child(' + nth + ')');
        cells.forEach(function(c) { c.style.width = newW + 'px'; c.style.maxWidth = 'none'; });
        hdrItems[colIdx].style.width = newW + 'px';
    });
    document.addEventListener('mouseup', function() {
        if (dragging) {
            var h = dragging.querySelector('.ipam-col-resize-handle');
            if (h) h.classList.remove('dragging');
            dragging = null;
            document.body.style.cursor = '';
            document.body.style.userSelect = '';
        }
    });


    // ── 列头拖动排序 ──
    (function() {
        var table = document.querySelector('.ipam-table');
        if (!table) return;
        var thead = table.querySelector('thead');
        if (!thead) return;
        var hdrRow = thead.querySelector('tr');
        if (!hdrRow) return;
        var cells = [].slice.call(hdrRow.children);
        var dragSrc = null, dragSrcIdx = -1;

        cells.forEach(function(cell, idx) {
            if (idx < 2 || !cell.hasAttribute('data-field-id')) return;
            cell.setAttribute('draggable', 'true');
            cell.style.cursor = 'grab';

            cell.addEventListener('dragstart', function(e) {
                if (window.fieldsLocked) { e.preventDefault(); return; }
                if (e.target.classList.contains('ipam-col-resize-handle')) { e.preventDefault(); return; }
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

                var toIdx = [].indexOf.call(hdrRow.children, this);
                if (dragSrcIdx < toIdx) {
                    hdrRow.insertBefore(dragSrc, this.nextSibling);
                } else {
                    hdrRow.insertBefore(dragSrc, this);
                }
                cells = [].slice.call(hdrRow.children);

                var tbody = table.querySelector('tbody');
                if (tbody) {
                    tbody.querySelectorAll('tr').forEach(function(row) {
                        var rc = [].slice.call(row.children);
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
                [].forEach.call(hdrRow.children, function(c) {
                    var fid = c.getAttribute('data-field-id');
                    if (fid) newOrder.push(fid);
                });
                if (newOrder.length > 0) {
                    var xhr = new XMLHttpRequest();
                    xhr.open('POST', 'zabbix.php?action=ipam.field.reorder', false);
                    xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
                    try {
                        xhr.send('field_ids=' + encodeURIComponent(newOrder.join(',')) + '&mode=' + encodeURIComponent(table.getAttribute('data-mode') || 'planning'));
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
