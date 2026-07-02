# Zabbix IP Address Management (IPAM) Module

IP地址管理模块，包含两个子页面：IP总体规划和IP域名管理。

## Features

- **Two sub-pages**: IP Overall Planning and IP Domain Management
- **Fully customizable fields**: Add, edit, delete, reorder custom columns (text, number, select, date)
- **Full CRUD**: Add, edit, delete, batch delete records
- **Import/Export**: CSV and XLSX import with auto field mapping; CSV export with BOM (Excel-compatible)
- **Pagination**: 10-500 rows per page
- **Search**: Full-text search across all fields
- **SPA-style UI**: Modal dialogs for create/edit/import, inline field editing
- **i18n**: Chinese and English interfaces
- **Zero external dependencies**: Pure PHP XLSX parser included

## Installation

1. Copy the `zabbix_ipam` directory to `zabbix/ui/modules/`
2. Log in to Zabbix frontend as a Super Admin
3. Go to **Administration → General → Modules**
4. Click **Scan** to detect the new module
5. Find "Zabbix IP Address Management" in the list and click **Enable**

## Usage

After installation, two new menu items appear under **Inventory**:

- **IP Overall Planning** (`ipam.planning`) - Manage IP address assignments and planning
- **IP Domain Management** (`ipam.domain`) - Manage domain names and DNS records

### Managing Fields

Click **Manage Fields** to add custom fields. Each sub-page has its own set of fields:

- **IP Overall Planning** fields might include: IP Address, Subnet Mask, Gateway, VLAN, Location, Status
- **IP Domain Management** fields might include: Domain Name, IP Address, Registrar, Expiry Date, DNS Records

### Importing Data

1. Click **Import** → Choose CSV or XLSX file
2. Preview the data and map columns to existing fields
3. Click **Confirm Import** to import all records
4. Unmatched columns can be auto-created as new fields

### Exporting Data

1. Select records using checkboxes
2. Click **Export Selected** to download as CSV
3. Or export all records by clicking Export without selection

## Database

The module creates three tables in the Zabbix database on first access:

- `ipam_fields` — Custom field definitions (with `mode` column: planning/domain)
- `ipam_items` — Record entries (with `mode` column: planning/domain)
- `ipam_values` — EAV field values (cascade delete)

## File Structure

```
zabbix_ipam/
├── manifest.json            # Module manifest
├── Module.php               # Module entry (menu registration)
├── actions/                 # Controller classes
│   ├── IpamView.php         # Main page (planning/domain)
│   ├── IpamSave.php         # Create/update record
│   ├── IpamDelete.php       # Delete record
│   ├── IpamBatchDelete.php  # Batch delete records
│   ├── IpamExport.php       # CSV export
│   ├── IpamImport.php       # CSV/XLSX import
│   ├── IpamTemplate.php     # CSV template download
│   ├── IpamFieldSave.php    # Edit field definition
│   ├── IpamFieldDelete.php  # Delete field
│   ├── IpamFieldBatch.php   # Batch create fields
│   └── IpamFieldBatchDelete.php  # Batch delete fields
├── lib/                     # Libraries
│   ├── IpamDb.php           # Database layer (PDO + PostgreSQL)
│   ├── LanguageManager.php  # i18n
│   ├── ViewRenderer.php     # Zabbix compat view renderer
│   ├── XlsxReader.php       # Pure PHP XLSX parser
│   └── ZabbixVersion.php    # Version detection
├── views/
│   └── ipam.view.php        # Main SPA view template
└── README.md                # This file
```

## Author

Major
