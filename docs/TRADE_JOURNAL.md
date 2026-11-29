# Trade Journal and Calculations

The manual trade journal (`/journal`) records trades with full context: prices, costs, risk, strategy, emotions, mistakes, lessons and screenshots. Money values are calculated from the instrument specification, never typed in as free numbers unless the user explicitly overrides them with broker-reported values.

## Instrument specifications (`/instruments`)

Table `instruments`. A row with `user_id = NULL` is a global default; a row with a `user_id` is that user's private override (for example, a broker that quotes US30 with a contract size of 10).

| Field | Meaning |
| --- | --- |
| `symbol` | Canonical symbol (e.g. `XAUUSD`) |
| `asset_class` | `forex`, `metal`, `crypto`, `index` |
| `base_currency` / `quote_currency` | Profit is earned in the quote currency |
| `contract_size` | Units per 1.00 lot (FX 100000, XAUUSD 100, XAGUSD 5000, BTC 1, indices 1) |
| `pip_size` | Size of one pip/point (FX 0.0001, JPY pairs 0.01, XAUUSD 0.1) |
| `price_digits`, `min_lot`, `lot_step` | Display and validation helpers |

Seeded defaults: 10 FX majors/crosses, XAUUSD, XAGUSD, BTCUSD, ETHUSD, US30, NAS100, SPX500, GER40 (EUR), UK100 (GBP).

Resolution (`Instrument::resolveFor($user, $brokerSymbol)`): the user's override wins over the global row; broker suffixes are handled by stripping non-alphanumerics, applying `config('tradepilot.symbol_aliases')`, then the longest prefix match (`XAUUSDm`, `XAUUSD.r`, `EURUSD#` all resolve).

Users can customise any symbol (creates an override) or reset to the default. Only administrators edit global rows.

## Formulas (`App\Services\Trading\TradeCalculator`)

All arithmetic uses `brick/math` `BigDecimal` and rounds HALF_UP at the end, so there is no float error.

```
move          = exit − entry            (buy)
              = entry − exit            (sell)
rate          = 1                       if quote currency = account currency
              = 1 / price               if base currency  = account currency (e.g. USDJPY on a USD account)
              = conversion_rate         otherwise (user enters quote→account rate, e.g. EURGBP on USD → GBPUSD)
gross profit  = move × contract_size × volume × rate        (rounded to 2 dp)
net profit    = gross + commission + swap                    (costs are negative numbers)
initial risk  = |entry − stop loss| × contract_size × volume × rate(entry)
R-multiple    = net profit / initial risk                    (2 dp; null without risk)
pips          = move / pip_size
planned R:R   = |take profit − entry| / |entry − stop loss|
```

- If the broker statement shows a different gross profit (e.g. a different conversion), the user can enter it in **Gross profit (optional)**; net profit and R still follow.
- **Initial risk (optional)** overrides the stop-loss-based risk.
- Warnings are shown (not blocking) for a stop loss or take profit on the wrong side of the entry.
- Open trades store no profit; their risk is still calculated.
- `Trade` recomputes `net_profit` and `r_multiple` on every save, so stored values are always consistent.

Each formula has a hand-worked test in `tests/Feature/Journal/TradeCalculatorTest.php`.

## Journal pages

| Route | Page |
| --- | --- |
| `/journal` | List with search (symbol, ticket, reasons, mistakes, lessons, notes), filters (account, broker, asset class, side, status, result, strategy, date range), sortable columns, 15 per page. Filters live in the URL. |
| `/journal/create` | Form with a live "Calculated" panel |
| `/journal/{trade}` | Details, journal notes, screenshots, delete |
| `/journal/{trade}/edit` | Edit; values are recalculated on save |

- Times are entered in the user's timezone and stored in UTC.
- A blank ticket gets `M-<ULID>`; tickets are unique per account.
- A new strategy can be created inline from the form.
- Screenshots: PNG/JPG/WebP, up to 5 MB, stored on the private `local` disk under `users/{id}/screenshots`, served only to the owner through `/screenshots/{public_id}` with `nosniff` and a strict CSP. Plan limits apply (Free 2, Pro 10, Elite 25 per trade). A failed save rolls back the trade and files.
- Delete is a soft delete and also removes the screenshots.

## Isolation

Trades, strategies, screenshots and instrument overrides are tenant-scoped. Foreign trades and screenshots return 404, foreign accounts or strategies cannot be selected, and another user's instrument override is never used in someone else's calculation. Covered by `tests/Feature/Journal/JournalTest.php`.
