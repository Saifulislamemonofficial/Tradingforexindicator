# Import, export and screenshots (Phase 8)

Everything here is read-only towards brokers: importing a CSV only writes trades into
TradePilot, and nothing is ever sent to a broker.

## CSV import wizard (`/import`, `imports.create`)

Built on the Phase 5 CSV importer (`App\Services\Sync\CsvTradeImporter`), which it extends rather
than duplicates. The quick import on the account sync page still uses the same code path.

| Step | What happens |
|------|--------------|
| 1. Upload | Pick the trading account, the statement time zone (UTC offset of the broker server) and a `.csv` file (comma, semicolon or tab separated, max 5 MB, max 5,000 trades). The file is stored privately at `storage/app/private/users/{id}/imports/{ulid}.csv`. |
| 2. Map columns | The header row and column mapping are detected automatically (MT5 Positions table, TradePilot template/export, most broker statements). The user can change the header row, map each field to a column, choose a date format (`auto`, `d.m.Y`, `d/m/Y`, `m/d/Y`) and turn on decimal commas (`1,08120`). Two fields mapped to the same column, or a missing required field, are validation errors. The mapping is remembered per header layout for the session. |
| 3. Preview | Every row is parsed and validated, nothing is saved yet. Counts of ready / duplicate / error rows, net total and costs are shown so the user can compare with the statement; rows can be filtered by status (first 200 shown). |
| 4. Report | On confirm, all ready rows are written in one DB transaction. The run is recorded as a `BrokerImport` with one `BrokerImportRow` per row (imported / duplicate / invalid, with the error message). The uploaded file is deleted. |

Required fields: open time, type, volume, symbol, open price, close time, close price, profit.
Optional: ticket, S/L, T/P, commission, swap. `buy`/`sell` and `long`/`short` are accepted;
balance and other non-trade rows are reported as errors and skipped.

### Duplicate detection

A row is a duplicate (skipped, not an error) when:

1. its ticket already exists on the account (including soft-deleted trades),
2. its ticket appears earlier in the same file,
3. without a ticket column: a trade with the same symbol, direction, open time (UTC) and volume
   already exists on the account, or appears earlier in the file.

When no ticket column is mapped, a stable ticket `CSV-` + 16 hex chars of
`sha1(symbol|direction|opened_at|volume|open_price)` is generated, so re-importing the same file
never creates copies.

### Error report

`/import/runs/{run}/report.csv` (`imports.report`) downloads every row of a run with its status
and message. It is linked from the wizard's last step and from the account sync history.
Only the owner of the run can download it (policy + tenant scope).

### Housekeeping

`php artisan tradepilot:prune-imports {--hours=24}` deletes abandoned uploads (wizard started but
never confirmed). It is scheduled daily.

## Exports (`/reports`, `reports.index`)

Filters: account, close-date range (user's time zone), symbol, strategy, account currency.
All figures come from `ReportBuilder`, which uses the same trade selection as the dashboard
(`PerformanceAnalytics::selection`), so totals match the dashboard exactly.

| Export | Route | Contents |
|--------|-------|----------|
| Trades CSV | `reports.trades-csv` | All matching trades (open and closed) with prices, costs, net, R-multiple, strategy and psychology. UTF-8 with BOM, CRLF, opens in Excel. Column names match the importer, so an export can be imported again. |
| Excel report (.xlsx) | `reports.xlsx` | Sheets: Summary (KPIs), Trades, Monthly, Strategies, Breakdown (symbol/session/direction), Psychology. Money is written as numeric cells with a number format. |
| PDF performance report | `reports.pdf` | A4: key figures, equity curve, monthly results, strategies, symbols, best/worst trades, psychology summary. Contains no account numbers or passwords. |

Security:

- Text cells starting with `= + - @`, tab or CR are prefixed with `'` (CSV/formula injection).
  Numbers are left untouched.
- Filter values are validated; foreign account or strategy ids return 404.
- Exports are rate limited (`throttle:exports`, 20 per minute per user) and logged in the
  activity log (`export.trades_csv`, `export.xlsx`, `export.pdf`).

Libraries: `openspout/openspout` (XLSX, streaming) and `barryvdh/laravel-dompdf` (PDF, DejaVu Sans).
PHP extensions needed: `zip`, `dom`, `xmlwriter`, `mbstring`, `gd` (optional for PDF images).

## Screenshot management

- Trade page (`/journal/{trade}`): upload several images at once (PNG/JPG/WebP, 5 MB each),
  label each as before / during / after, edit captions, download and delete. The plan limit
  (`screenshots_per_trade`: Free 2, Pro 10, Premium 25) is checked before anything is stored.
- Gallery (`/screenshots`): every screenshot across the user's trades, filterable by account,
  symbol, type and date, with caption/type editing, download, delete and total storage used.
- Files live on the private disk and are served only through `ScreenshotController`, which
  authorizes the trade owner. `?download=1` returns an attachment with a readable file name.
