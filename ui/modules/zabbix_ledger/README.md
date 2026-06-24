# Zabbix Device Ledger (设备台账)

A Zabbix 7.0 module for managing device/asset records with fully customizable table headers.

## Features

- **Fully customizable columns** — All table headers are user-defined via Manage Fields
- **Field types** — Text, Number, Select (dropdown), Date
- **Batch import** — CSV import with auto-matching column names
- **Batch export** — Export selected/all devices to CSV
- **Template download** — Download CSV template with current field headers
- **Batch operations** — Select all/deselect, batch delete fields and devices
- **Search** — Full-text search across all field values
- **Pagination** — Automatic pagination with configurable page size

## Installation

1. Copy the `zabbix_ledger` folder to your Zabbix `modules/` directory:
   ```
   cp -r zabbix_ledger /usr/share/zabbix/modules/
   ```

2. In Zabbix web interface, go to **Administration → General → Modules → Scan directory**

3. The module "Zabbix Device Ledger" will appear — click **Enable**

4. Access via sidebar: **Inventory → Device Ledger**

Database tables are auto-created on first access (PostgreSQL).

## Requirements

- Zabbix 7.0.x (also compatible with 6.0.x)
- PHP 8.0+
- PostgreSQL (tables auto-created via `CREATE TABLE IF NOT EXISTS`)

## Usage

### Define custom fields
Click "管理表头" (Manage Fields) → enter field names (one per line) → select type → Batch Create

### Add a device
Click "+ 添加设备" (Add Device) → fill in custom fields → Save

### Import CSV
Click "批量导入" (Import) → select CSV file → preview auto-matched columns → Confirm Import

CSV format: first row is headers (must match field names), subsequent rows are data.

### Export
Select devices via checkboxes → "导出选中" (Export Selected), or click without selection to export all.

## Database Tables

Three tables are auto-created in the Zabbix database:

- `ledger_fields` — Custom field definitions (name, type, order, options)
- `ledger_devices` — Device records (ID, timestamps)
- `ledger_field_values` — EAV field values (device_id, field_id, value)

## Migration

This module is self-contained. To migrate to another Zabbix instance:

1. Copy `zabbix_ledger/` to the new instance's `modules/` directory
2. Scan and enable the module
3. To migrate data, export from old instance via CSV (Export button) and import on new instance
4. For PostgreSQL dump, export these tables:
   ```sql
   pg_dump -t ledger_fields -t ledger_devices -t ledger_field_values > ledger_data.sql
   ```

## License

AGPL-3.0
