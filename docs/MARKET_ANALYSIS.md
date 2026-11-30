# Market Analysis (Phase 13)

Decision support for traders, especially new ones: support and resistance
zones found from real price data, how often price broke out of and retested
each zone, the trend, rule-based trade ideas with their reasons, and a
TP / SL / lot size planner. Page: `/analysis` (sidebar: Trading → Market Analysis).

**It is not a signal service and never trades.** Every idea is labelled as
an idea, shows each rule it passed or failed, and the page carries a
permanent disclaimer. No accuracy, win rate or probability is ever shown,
because the rules have not been proven to predict anything. Nothing in this
module can place, modify or close an order.

## Price data

No third-party market data API (and no API key) is needed. Candles come from
the user's own sources:

| Source | How |
|---|---|
| MT5 bridge (Python 1.1+) / MQL5 EA 1.1+ | The user chooses symbols (exact Market Watch names, e.g. `XAUUSDm`) and timeframes per MT5 account on the analysis page. `GET /api/v1/sync/status` returns them under `market_data`; the bridge sends the last 300 **closed** bars of each series every 5 minutes (`copy_rates_from_pos(symbol, tf, 1, n)` / `CopyRates(sym, tf, 1, n)`: position 1 skips the forming bar). |
| CSV upload | MT5 export (View → Symbols → Bars → Export: `<DATE> <TIME> <OPEN> <HIGH> <LOW> <CLOSE> <TICKVOL>`, tab separated) or any CSV with `time, open, high, low, close[, volume]`. Comma, semicolon and tab are detected. Times without a zone are converted with the "server time − UTC" offset the user enters; unix times are taken as UTC. Up to 5,000 rows / 4 MB. |

### API

`POST /api/v1/market/candles` (same bridge token, middleware and rate limits as `/api/v1/sync`):

```json
{
  "bridge": {"type": "python", "version": "1.1.0"},
  "utc_offset_seconds": 7200,
  "series": [
    {"symbol": "XAUUSDm", "timeframe": "H1",
     "candles": [{"time": 1795176000, "open": "2650.10", "high": "2655.00", "low": "2648.30", "close": "2652.70", "tick_volume": 1500}]}
  ]
}
```

- `time` is the bar open time in broker server time; `utc_offset_seconds` converts it to UTC.
- Up to 20 series per request, 1,000 bars per series. Timeframes: M5, M15, M30, H1, H4, D1, W1.
- Bars with invalid numbers or high/low that do not contain open/close are skipped and counted, not stored.
- Response: per series `received`, `stored`, `skipped`.

### Storage (`market_candles`)

One row per (`user_id`, `symbol`, `timeframe`, `opened_at`), upserted, so re-sending bars never
duplicates them and a corrected bar replaces the old one. Prices `decimal(20,8)`. Only the newest
3,000 bars per series are kept. Tenant-scoped like every user table; the bridge can only write
candles for the token's owner. `trading_accounts.market_watchlist` (json) holds the chosen symbols
and timeframes.

## Analysis (`App\Services\MarketAnalysis`)

Runs on the newest 400 bars of the selected series. All parameters are fixed and documented so a
trader can check every result on their own chart.

| Step | Rule |
|---|---|
| ATR | ATR(14), Wilder smoothing. Used to size zones and stop buffers. |
| Swings (`SwingDetector`) | Bar i is a swing high when its high is above the `n` bars before and not below the `n` bars after (lows mirrored). `n` = 5 / 3 / 2 for Low / Normal / High sensitivity. |
| Zones (`LevelDetector`) | Swing prices sorted and grouped while within `k × ATR` of the group average (`k` = 0.6 / 0.5 / 0.4). A group with 2+ swings becomes a zone spanning its swings, at least `k × ATR` wide; overlapping zones merge. **Touches** = number of swings in the zone (times price turned there). |
| Role | Support when the last close is above the zone, resistance when below; inside the zone it keeps the role of the side price came from. |
| Breakout (`BreakoutDetector`) | A close beyond the zone after the last close outside it was on the other side. |
| Retest held | Within 20 bars of a breakout, price first trades completely clear of the zone, then comes back into it and closes on the breakout side again. |
| Failed breakout | Within 20 bars of a breakout, price closes back on the original side (also cancels an earlier retest). Not counted as a new breakout. |
| Which zones are shown | Score = touches + 1.5 × retests held + 1 if touched in the latest quarter of the data; top 8. |
| Trend (`TrendDetector`) | Four votes, each shown: close vs EMA 50, EMA 20 vs EMA 50, EMA 50 slope over 10 bars, swing structure (higher highs + higher lows or the reverse). ≥ +3 uptrend, ≤ −3 downtrend, otherwise range. |

### Trade ideas (`SetupSuggester`)

1. **Breakout retest**: a zone's latest event is a held retest within the last 10 bars and price is still on the breakout side. Entry at the last close, or at the zone edge ("on pullback") if price is already more than 1 ATR away.
2. **Level bounce**: price is inside a zone or within 0.5 ATR of it: buy at support, sell at resistance, at the last close.

Stop loss: beyond the far edge of the zone + 0.25 ATR. Target: the near edge of the next opposing
zone (second target shown too); if there is none, 2R, or the recent 20-bar high/low when a pullback
entry's 2R is already behind price. Each idea lists pass/fail checks: trend agreement, zone strength
(3+ touches), retest confirmation or a rejection candle, and reward:risk against the user's own
minimum from their risk rules (default 1.5). Failed breakouts at the zone are flagged. Ideas are
sorted by checks passed, then reward:risk; at most 3. When nothing matches, the page says so.

### Planner (`PositionSizer`, exact decimals)

```
risk money    = balance × risk % ÷ 100
loss per lot  = |entry − SL| × contract size × rate (quote → account currency at entry)
lots          = risk money ÷ loss per lot, rounded DOWN to the lot step
actual risk   = lots × loss per lot;  reward at TP = |TP − entry| × contract × lots × rate
```

Balance comes from the chosen account, risk % from the user's default risk rule. Cross pairs ask for
a conversion rate; a risk too small for the minimum lot is explained instead of rounded up. Level
rows have Entry / SL / TP buttons and ideas have "Plan this idea". "Record in journal" opens the
journal form prefilled as an open trade, for after the trader placed it themselves in MT5.

The chart is a server-rendered SVG (last 90 bars, zones, breakout ▲▼ / retest ● / failed ✕ markers,
plan lines), so no new JavaScript dependency was added.

## Tests

- `tests/Fixtures/candles/*.csv`: hand-designed scenarios (generator: `generate.php`): EURUSD range → breakout → retest → uptrend; XAUUSD support held three times → failed breakdown → bounce in a downtrend.
- `tests/Unit/MarketAnalysis`: ATR/EMA by hand, swings, zone grouping/merging, breakout/retest/failed cases, full analysis of both fixtures (levels, counts, event bars, ideas, stops, targets, checks), lot sizes by hand (EURUSD, gold, USDJPY, cross pair, minimum lot), CSV formats.
- `tests/Feature/MarketAnalysis`: candle API (UTC conversion, upsert, skipped bars, validation, tokens, tenancy, pruning, status watchlist, no trading calls in the EA), page (ideas with reasons, planner sizing, level buttons, CSV upload, watchlist, delete, tenancy, journal prefill).
- `bridge/python/tests`: candle mapping, closed bars only, interval, empty watchlist.
