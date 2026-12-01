# Zabbix Reports Module

[中文](README.md)

Turn Zabbix's month-based infrastructure data into a **Monthly Operations Overview** designed for management review and wall displays.

The module has a single page entry. It opens directly on the current year/month and does not provide a custom report builder or show legacy report titles.

> **v1.3.0 changes**: removed the custom-report page, export, routes, menu item and strings; kept month-based data only and rebuilt the view as a dark dashboard. The dashboard keeps the left Zabbix sidebar visible and covers only the content area to its right. Daily and weekly reports were already removed in v1.2.0.

## ✨ Compatibility

Compatible with Zabbix 6.0 / 7.0+ / 8.0+.

- ✅ Zabbix 6.0.x
- ✅ Zabbix 7.0.x
- ✅ Zabbix 7.4.x
- ✅ Zabbix 8.0.x

The module includes version detection for Zabbix API and class differences.

## Menu

| Menu item | Action | Description |
|-----------|--------|-------------|
| **Reports → Monthly Operations Overview** | `reports.monthly` | Current year/month overview with period and host-group filters |

The action id `reports.monthly` is intentionally kept so existing bookmarks, links and module registrations keep working. The menu label, page title and export title use dashboard wording.

## Dashboard Content

| Area | Content |
|------|---------|
| **Header** | Data period, host-group filter, health status, live clock |
| **KPI cards** | Alert events, resolved (with recovery-rate meter), unresolved, monitored hosts, high-severity alerts (High+Disaster) |
| **Severity distribution** | 0–5 severity donut plus count/percentage legend, with high-severity share below |
| **Host-group alerts** | Alert counts and share by host group, up to 8 groups |
| **Top problem hosts** | Top 8 hosts by alert count, tagged with host group |
| **New alerts this month** | 10 most recent alerts that started in the selected month: time, severity, host, description, recovery time and state; unresolved problems from earlier months are not repeated here |

### Interactions

| Feature | Description |
|---------|-------------|
| **Period switch** | Select year and month; data refreshes immediately |
| **Host-group filter** | Restrict alerts and hosts to one host group |
| **Fullscreen** | Browser fullscreen for meeting-room displays |
| **Export report** | Reuses the export action to generate a real PDF (built-in TCPDF, no HTML fallback) |
| **Return to dashboard** | Leave the overlay and return to the standard Zabbix dashboard |

## Data Sources

```
Zabbix API
├── Problem.get()       → alerts, recovery time, severity in the period
├── Event.get()         → alert event history
├── Host.get()          → hosts, host groups, enabled state
└── HostGroup.get()     → host-group list (including member hosts in one call)
```

`actions/MonthlyReport.php` prepares the data; the view only renders it. The page queries only alerts, hosts, and host groups; CPU / memory values are queried by `ItemFinder` only during PDF export and no longer slow down page refreshes.

## Project Layout

```
zabbix_reports/
├── Module.php                     # Registers the dashboard under Reports
├── manifest.json                  # Module metadata and 3 action routes
├── actions/
│   ├── MonthlyReport.php          # Data preparation + page rendering
│   ├── MonthlyReportExport.php    # PDF export (fixed application/pdf)
│   └── MonthlyReportSend.php      # Retained mail-send action
├── lib/
│   ├── ReportViewHelper.php       # Legacy HTML report helpers (unused by PDF)
│   ├── PdfGenerator.php           # PDF generation (built-in TCPDF + dual fonts)
│   ├── tcpdf/                     # Bundled TCPDF 6.11.4 and DroidSansFallback font
│   ├── ProblemFinder.php          # Alert lookup and aggregation
│   ├── ItemFinder.php             # CPU / memory item lookup (PDF export only)
│   ├── LanguageManager.php        # Chinese / English strings
│   └── ZabbixVersion.php          # Version detection
├── views/
│   └── reports.monthly.php        # Dashboard view (inline CSS + plain JS)
├── images/                        # Historical screenshots
├── README.md / README_en.md
└── DEVELOPMENT.md
```

`manifest.json` actions:

| Action | Class | Layout |
|--------|-------|--------|
| `reports.monthly` | `MonthlyReport` | page layout |
| `reports.monthly.export` | `MonthlyReportExport` | `layout.json` |
| `reports.monthly.send` | `MonthlyReportSend` | `layout.json` |

## Installation

```bash
# Zabbix 6.0 / 7.0
git clone https://github.com/X-Mars/zabbix_modules.git /usr/share/zabbix/modules/

# Zabbix 7.4 / 8.0
git clone https://github.com/X-Mars/zabbix_modules.git /usr/share/zabbix/ui/modules/
```

### ⚠️ manifest.json (Zabbix 6.0 only)

```bash
sed -i 's/"manifest_version": 2.0/"manifest_version": 1.0/' zabbix_reports/manifest.json
```

### Enable

1. **Administration → General → Modules** → **Scan directory**.
2. Enable the “Zabbix Reports” module.
3. Open **Reports → Monthly Operations Overview**.

> After changing `manifest.json` or deleting action files, run **Scan directory** again and re-enable the module to refresh route caches.

## PDF Export

The export action always returns a real PDF; it no longer falls back to HTML and does not require Composer packages inside the Zabbix container:

- **TCPDF 6.11.4** is bundled under `lib/tcpdf/` and works as soon as the module is deployed;
- **Dual-font rendering**: `DroidSansFallback` for Chinese/Japanese/Korean, TCPDF's built-in `Helvetica` for ASCII, numbers and host names;
- Landscape A4, three-part layout: page 1 summary (KPIs, severity, host-group distribution, top problem hosts, CPU/memory TOP5); page 2 alert details (up to 500); page 3+ host details (up to 100, with page breaks and repeated table headers). The PDF is a print layout: dashboard donut charts become severity/share tables.

Export filename: `operations_report_<YYYY-MM>.pdf`; response header is `Content-Type: application/pdf`. A generation failure throws an error and is logged instead of returning HTML with a `.pdf` extension.

Font source and license: `lib/tcpdf/fonts/DroidSansFallback-NOTICE.txt`.

## Notes

- **Performance**: page requests only query alerts, hosts, and host groups, normally completing within one second; one data pass fetches at most 500 problem events, so use the host-group filter on large environments.
- **Items**: CPU / memory statistics in the PDF depend on `system.cpu.util` and `vm.memory.size[...]`; missing data renders as `N/A` and does not slow down the page.
- **Mail**: the `reports.monthly.send` route is retained, but the dashboard has no send button. It always reports the current month; without sendmail it returns `{"success":false,"message":"Mail transport is not configured"}` instead of HTTP 500.
- **Language**: dashboard labels come from `LanguageManager` Chinese / English strings.
- **Browser**: in windowed mode the dashboard covers only the content area right of the sidebar, which can still be expanded/collapsed; the Fullscreen button makes it fill the whole screen, and the return button exits it.

## Changelog

### v1.4.0

- Export now produces real PDFs with bundled TCPDF 6.11.4; removed FPDF and HTML fallbacks.
- Chinese uses DroidSansFallback, Latin text uses Helvetica; fixed landscape-A4 three-part layout.
- Responses are always `Content-Type: application/pdf` with filename `operations_report_<YYYY-MM>.pdf`; failures no longer downgrade to HTML.
- Alert and host tables repeat headers across pages and prevent rows from being split at page boundaries.
- The monthly dashboard background now matches the left Zabbix sidebar (`#0a466a`).
- Removed per-host CPU / memory queries from page requests; refresh time with 211 hosts dropped from 6–10 seconds to 0.3–1.3 seconds.
- The **New alerts this month** table now only lists the 10 most recent alerts that started in the selected month; unresolved problems from earlier months are no longer mixed in.

### v1.3.0

- Removed custom-report page, export, routes, menu item and strings.
- Kept month-based data only; the page opens on the current year/month.
- Rebuilt the view as a dark Operations Dashboard with KPIs, a severity donut (including high-severity share), host-group bars, top problem hosts and latest alerts.
- Removed the resource-utilization ranking; the fifth KPI is now high-severity alerts and the table shows the latest 10 events with recovery time and state.
- Flattened the menu into a single **Monthly Operations Overview** entry; removed the old two-level parent/child labels.
- Brighter blue-gray gradient background with a grid glow; reset the Zabbix theme's white backgrounds, min-width and default spacing on `header` / `main` / `section` / `footer`.
- The dashboard is positioned inside `.wrapper`, keeping the left Zabbix sidebar visible; it widens automatically when the sidebar collapses.
- Refined height breakpoints (1060 / 900 / 820px) and made windows ≤740px scroll as a whole; no panel clipping at 1600×900, 1440×900 or 1366×768.
- Fixed the `reports.monthly.send` namespace error and return a JSON send status.
- Dashboard, export and mail titles now use infrastructure-operations wording.
- Export files renamed to `operations_report_*`.
- Reduced `manifest.json` actions from 5 to 3.

### v1.2.0

- Removed daily/weekly pages, exports, mail and debug actions.
- Kept month-based data and the legacy custom report (removed in v1.3.0).

### v1.1.0

- Supported daily, weekly, month-based and custom reports.

## License

Follows the Zabbix license.
