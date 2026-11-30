# TradePilot bridges (read-only)

| Folder | What |
|---|---|
| `python/` | Windows sync service using the official `MetaTrader5` package (recommended) |
| `mql5/` | `TradePilotExporter.mq5` Expert Advisor using `WebRequest` |
| `csv/` | CSV import template |

Neither bridge asks for an MT5 password or contains any code that places, modifies or closes trades.

## Python service

```bash
pip install -r requirements.txt
python tradepilot_bridge.py setup   # URL, MT5 account number, bridge token (stored in Windows Credential Manager)
python tradepilot_bridge.py run     # keep running while MetaTrader 5 is open
```

Run the tests (any OS, no MetaTrader needed): `python -m unittest discover -s tests`.

## MQL5 Expert Advisor

1. Copy `TradePilotExporter.mq5` to `MQL5/Experts`, compile in MetaEditor.
2. Tools → Options → Expert Advisors → allow WebRequest for your TradePilot URL.
3. Attach to any chart and paste the bridge token.

## Price candles for market analysis (version 1.1)

Both bridges also send closed OHLC candles for the symbols and timeframes you
pick in TradePilot (Market Analysis → Price data from MT5). Nothing to
configure here: the list comes from TradePilot. Only closed bars are sent, and
no trading function exists in either bridge.

Protocol and data rules: `docs/MT5_SYNC.md` and `docs/MARKET_ANALYSIS.md`.
