# Zabbix Network Dedicated Line Module (网络专线)

网络专线管理模块，用于管理专线链路信息。

## Features

- **Single page**: Network dedicated line management
- **Fully customizable fields**: Add, edit, delete custom columns (text, number, select, date)
- **Full CRUD**: Add, edit, delete, batch delete records
- **Import/Export**: CSV and XLSX import with auto field mapping; CSV export with BOM (Excel-compatible)
- **Pagination**: 10-500 rows per page
- **Search**: Full-text search across all fields
- **SPA-style UI**: Modal dialogs for create/edit/import, inline field editing
- **i18n**: Chinese and English interfaces
- **Dual DB support**: MySQL and PostgreSQL (auto-detected from Zabbix config)
- **Zero external dependencies**: Pure PHP XLSX parser included

## Installation

1. Copy the `zabbix_network_line` directory to `zabbix/ui/modules/`
2. Log in to Zabbix frontend as a Super Admin
3. Go to **Administration → General → Modules**
4. Click **Scan** to detect the new module
5. Find "Zabbix Network Dedicated Line" in the list and click **Enable**

## Usage

After installation, the menu item **Network Dedicated Line** appears under **Inventory**.

### Sample Fields

Suggested custom fields for network line management:
- 专线名称 (Line Name)
- 运营商 (ISP/Carrier)
- 带宽 (Bandwidth)
- 接入点A (POP A)
- 接入点B (POP B)
- 线路类型 (Line Type: MSTP/SDH/PTN/IPSec)
- 开通日期 (Activation Date)
- 联系人 (Contact)
- 联系方式 (Contact Info)
- 备注 (Remarks)

## Database

First access auto-creates 3 independent tables (MySQL/PostgreSQL compatible):

- `netline_fields` — Custom field definitions
- `netline_items` — Record entries
- `netline_values` — EAV field values (cascade delete)

## File Structure

```
zabbix_network_line/
├── manifest.json
├── Module.php
├── actions/  (11 controllers)
├── lib/  (5 libraries)
├── views/netlin.view.php
└── README.md
```
