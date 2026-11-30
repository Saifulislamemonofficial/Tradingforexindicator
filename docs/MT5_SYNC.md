# MT5 Sync and CSV Import (read-only)

TradePilot reads MT5 data with a small **bridge** that runs on the trader's Windows computer next to a MetaTrader 5 terminal they have logged in to. The bridge pushes data to TradePilot over HTTPS. It is the same for Exness, XM and every other MT5 broker.

```
MetaTrader 5 (logged in by the user)
   │  MetaTrader5 Python package  or  MQL5 EA (WebRequest)
   ▼
Bridge ── HTTPS + Bearer tp_… token ──▶ /api/v1/sync ──▶ broker_raw_deals ──▶ PositionBuilder ──▶ trades
```

## Security rules

- **No passwords.** Neither TradePilot nor the bridge ever asks for the MT5 password. The terminal is logged in by the user.
- **No trading.** The bridges contain no order functions (tested: `CsvImportAndSyncPageTest::test_bridge_sources_contain_no_trading_calls`, Python `test_no_order_functions_in_source`). The API only accepts data; it cannot send instructions to the terminal.
- **Per-account token.** `tp_` + 48 random characters, shown once, stored only as SHA-256. Every request needs it (`AuthenticateBridgeToken`). Disconnect or delete revokes it.
- **Login check.** A push is refused (422, account set to `error`) unless the terminal's login (and server, when set) match the account the token belongs to. One account's token can never write to another account or user.
- **HTTPS.** Enforced by the API when `TRADEPILOT_BRIDGE_REQUIRE_HTTPS=true` (default in production) and by both bridges (`https://` only; Python allows `http://localhost` with `--allow-http` for testing).
- **Rate limits.** 120 requests/min per IP before authentication, 30/min per account after (`TRADEPILOT_BRIDGE_RATE_LIMIT`).
- **Secrets on the client.** The Python bridge keeps the token in Windows Credential Manager (`keyring`, DPAPI encrypted); `config.ini` holds no secret. EA inputs are stored unencrypted by MetaTrader, so the Python bridge is recommended.

## API

All endpoints: `Authorization: Bearer tp_…`, JSON.

| Method | Path | Purpose |
|---|---|---|
| GET | `/api/v1/sync/status` | Heartbeat. Returns `last_deal_at` (UTC, for incremental sync) and `sync_requested` (user pressed **Sync now**). |
| POST | `/api/v1/sync` | One push: `account` snapshot (required), `deals[]` (≤ 2000), `positions[]` (≤ 500), `trigger`, `bridge`. Atomic: all or nothing. |
| POST | `/api/v1/sync/error` | Bridge-side error (terminal closed, not logged in…). Shown on the account. |
| POST | `/api/v1/market/candles` | Closed OHLC candles for market analysis (symbols/timeframes from `market_data` in the status response). See `docs/MARKET_ANALYSIS.md`. |

`account`: `login`, `server`, `currency`, `balance`, `equity`, `leverage`, `utc_offset_seconds` (broker server time − UTC).
`deals[]`: `ticket`, `order`, `position_id`, `symbol`, `type` (buy, sell, balance, credit, charge, correction, bonus, commission, other), `entry` (in, out, inout, out_by, none), `volume`, `price`, `profit`, `commission`, `swap`, `fee`, `sl`, `tp`, `magic`, `comment`, `time` / `time_msc` (server time).
`positions[]`: `ticket` (position identifier), `symbol`, `type`, `volume`, `price_open`, `sl`, `tp`, `time`.

Numbers may be JSON numbers or decimal strings; they are converted with exact decimal maths.

## From deals to trades (`App\Services\Sync\PositionBuilder`)

Raw deals are stored unchanged in `broker_raw_deals` (unique per account + deal ticket). After each push, every affected position is rebuilt from **all** its deals:

| Case | Handling |
|---|---|
| Duplicate push / overlap | Deal ticket already stored → skipped. Rebuilding is idempotent. |
| Scaling in (several `in` deals) | Entry = volume-weighted average price; volume = total opened. |
| Partial close | Trade stays **open** with `closed_volume` and realised profit; closes when closed volume = opened volume. Exit = volume-weighted average of `out`/`out_by` deals. |
| Costs | Commission (+ fees) and swap summed over all deals of the position. |
| Opening deal outside history window | Warning on the sync run; trade created once the deal arrives. If the open-position snapshot was received earlier, its entry is used. |
| Closed volume > opened volume | Warning, trade not created until missing deals arrive. |
| Reversal (`inout`, netting accounts) | Warning; left for manual review. |
| Broker symbols (`XAUUSDm`, `GOLD`, `EURUSD.`) | Mapped to the instrument (`Instrument::resolveFor`); the raw symbol stays in raw data. Unknown symbols import with a warning. |
| Cross pairs | Risk uses the conversion rate implied by the broker's own profit. |
| Server time | Converted to UTC with `utc_offset_seconds`. |
| User edits | Journal fields (strategy, notes, emotions, rating, tags, screenshots) are never overwritten. A trade the user deleted is not brought back. |
| Balance/credit/commission deals | Kept as raw data, not trades. |

Each push is a `broker_sync_runs` row (source, trigger, counts, warnings, status `success` / `partial` / `failed`). Failures are recorded outside the rolled-back transaction, and the account shows `last_sync_error`.

## Connection status

`pending` (token issued) → `connected` (first successful push) → `error` (failed push or bridge error; next success recovers) / `disconnected` (token revoked). A connected account whose bridge has not reported for 15 minutes is shown as **Not reporting**.

**Sync now** sets `sync_requested_at`; the bridge sees it on its next status poll (30 s) and pushes immediately with `trigger=manual`.

## Bridges (`bridge/`)

- `python/tradepilot_bridge.py`: `setup`, `run`, `once`, `forget-token`. Incremental sync from `last_deal_at` minus 2 days; first sync imports 365 days. Detects the server UTC offset from live ticks (or `utc_offset_hours` in `config.ini`). Tests: `python -m unittest discover -s bridge/python/tests`.
- `mql5/TradePilotExporter.mq5`: same protocol via `WebRequest`; offset = `TimeTradeServer() − TimeGMT()`.

Both are downloadable from the account's **Sync & import** page.

## CSV import (all brokers, MT4 included)

`Accounts → Sync & import → Import a CSV statement`.

- Columns (any order, case-insensitive aliases): Ticket/Position, Open time, Type, Volume, Symbol, Open price, Close time, Close price, Profit; optional Commission, Swap, S/L, T/P. Template: `bridge/csv/tradepilot_import_template.csv`.
- The **Positions** table of an MT5 history report (Report → Open XML, saved as CSV from Excel) is detected, including its repeated Time/Price headers; the Orders/Deals sections are ignored.
- Comma, semicolon or tab separated; `2026.11.20 09:15:32` or ISO times in the chosen statement time zone (suggested: Exness UTC+0, XM UTC+2/+3).
- Each row is kept in `broker_import_rows` with its outcome (`imported`, `duplicate`, `invalid`). Tickets already on the account are skipped, so re-importing is safe. Invalid rows are listed as warnings and do not block valid rows.
