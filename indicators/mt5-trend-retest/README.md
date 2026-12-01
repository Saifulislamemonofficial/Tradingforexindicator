# TrendRetest Signals — MT5 indicator (Exness compatible)

A MetaTrader 5 indicator that marks **BUY / SELL** arrows with an ATR-based
**Stop Loss** and **Take Profit**, plus popup / sound / phone push / email alerts.
It never repaints (signals only on closed candles) and **it never places trades**.

> **সত্যি কথা আগে:** কোনো indicator ৬০–৭০% লাভজনক signal এর গ্যারান্টি দিতে পারে না।
> আমরা এই indicator টা আসল historical data তে test করেছি। নিচে আসল ফলাফল দেওয়া আছে,
> বানানো সংখ্যা না। Win rate বাড়ানো যায় TP ছোট করে, কিন্তু তাতে লাভ বাড়ে না।

## Files

| Path | What it is |
|---|---|
| `MQL5/Indicators/TrendRetestSignals.mq5` | The indicator (arrows, SL/TP marks, EMA lines, alerts, last-signal panel) |
| `MQL5/Experts/TrendRetestTester.mq5` | Backtest-only EA for the MT5 Strategy Tester. Refuses to run on a live/demo chart |
| `backtest/strategy.py` | Same rules in Python + bar-by-bar backtester |
| `backtest/run_backtest.py` | Runs the test on many symbols / R:R values |
| `backtest/ticks_to_m15.py` | Turns Dukascopy tick files into 15-minute bars |
| `backtest/test_strategy.py` | Tests: no repaint / no look-ahead, win/loss accounting |
| `backtest/results/` | Summary tables and every simulated trade (CSV) |

## Signal rules

1. **Trend filter:** EMA 50 above EMA 200 and price above EMA 200 → only BUY. Opposite → only SELL.
2. **Trend strength:** ADX(14) ≥ 20, so sideways markets are skipped.
3. **Breakout-Retest (default ON):** price closes above the last confirmed swing high
   (5 candles each side), comes back to that level within 12 candles, and the next
   bullish candle closes back above it → **BUY**. Mirror image for **SELL**.
4. **EMA Pullback (default OFF):** price dips into EMA 20 and closes back in the trend
   direction with RSI back over/under 50. It lost money in testing, so it is off; you can turn it on.
5. **Stop Loss = 1.5 × ATR(14)**, **Take Profit = 1.5 × ATR(14)** (both editable).

---

## MT5 তে কিভাবে install করবেন (Exness)

1. **MT5 খুলুন** (Exness এর MT5, Real বা Demo যেকোনোটা)।
2. উপরের মেনু থেকে **File → Open Data Folder** এ ক্লিক করুন। একটা folder খুলবে।
3. ঐ folder এ **MQL5 → Indicators** এ যান। `TrendRetestSignals.mq5` ফাইলটা এখানে copy করুন।
4. (Backtest করতে চাইলে) **MQL5 → Experts** এ `TrendRetestTester.mq5` copy করুন।
5. MT5 এ ফিরে এসে **Navigator** (Ctrl+N) এ **Indicators** এর উপর right-click করে **Refresh** দিন।
6. প্রথমবার: Navigator এ `TrendRetestSignals` এ right-click → **Modify** (MetaEditor খুলবে) → উপরের **Compile** বাটন (F7) চাপুন।
   নিচে "0 errors" দেখলে ঠিক আছে। MetaEditor বন্ধ করুন।
7. যে chart এ ব্যবহার করবেন সেটা খুলুন, যেমন **EURUSDm** বা **XAUUSDm** (Exness এর নামের শেষে `m` বা অন্য
   suffix থাকতে পারে, indicator সব নামেই কাজ করে)। Timeframe **H1** দিন (আমরা H1 এ test করেছি)।
8. Navigator থেকে `TrendRetestSignals` টেনে chart এ ছাড়ুন। **Inputs** tab এ setting বদলাতে পারবেন। **OK** দিন।

### Chart এ কি দেখবেন

- 🟢 **সবুজ উপরমুখী তীর** = BUY signal, 🔴 **লাল নিচমুখী তীর** = SELL signal (candle close হওয়ার পর আসে, পরে মুছে যায় না)।
- ছোট **কমলা দাগ** = Stop Loss, ছোট **নীল দাগ** = Take Profit।
- হলুদ লাইন EMA 50, বেগুনি লাইন EMA 200, ধূসর ডট লাইন EMA 20।
- বাম কোণে শেষ signal এর Entry / SL / TP লেখা থাকে।

### মোবাইলে alert পেতে

1. ফোনের MT5 app এ **Settings → Messages** এ গিয়ে **MetaQuotes ID** কপি করুন।
2. PC MT5 এ **Tools → Options → Notifications** এ ID বসিয়ে **Enable Push Notifications** টিক দিন।
3. Indicator এর Inputs এ **InpAlertPush = true** করুন।

### নিজের Exness data তে নিজে test করুন (Strategy Tester)

1. **View → Strategy Tester** (Ctrl+R)।
2. Expert: `TrendRetestTester`, Symbol: যেমন `XAUUSDm`, Timeframe: **H1**, Modelling: **Every tick based on real ticks**।
3. তারিখ বেছে **Start** দিন। শেষে **Backtest** tab এ win rate (Profit trades %) আর Profit Factor দেখবেন।
4. এই EA শুধু Strategy Tester এ চলে। Real বা Demo chart এ লাগালে নিজে থেকেই বন্ধ হয়ে যাবে, কোনো trade খুলবে না।

---

## Backtest results (real data, honest)

**Data:** Dukascopy tick data (public mirror `FX-Data/FX-Data-<SYMBOL>-DS` on GitHub),
built into 15-minute bars, signals on **H1**.
**Method:** signal on candle close → entry at next candle open (buy at ask) → SL/TP checked
on every 15-minute bar; if SL and TP are hit in the same 15-minute bar it counts as a **loss**.
One trade at a time. **Costs:** recorded raw spread **plus** an extra 0.8–0.9 pip (FX) / $0.10 (gold)
to approximate an Exness Standard account.
**No tuning on the test period:** settings were chosen on 2016 only, then tested unchanged on
2017–2018 (the public data for GBPUSD, USDJPY, AUDUSD, XAUUSD ends mid-2018) and on EURUSD 2019–2022.

`R` = multiples of the risk (1R = the stop-loss amount). Expectancy above 0 means profitable on average.

### Out-of-sample 2017 – mid 2018, H1, SL 1.5×ATR

| Symbol | TP | R:R | Trades | Win rate | Expectancy | Total | Profit factor |
|---|---|---|---|---|---|---|---|
| EURUSD | 0.75 ATR | 1:0.5 | 133 | **60.9%** | −0.086R | −11.5R | 0.77 |
| EURUSD | 1.5 ATR | 1:1 | 127 | 43.3% | −0.134R | −17.0R | 0.73 |
| GBPUSD | 0.75 ATR | 1:0.5 | 94 | **68.1%** | +0.021R | +2.0R | 1.06 |
| GBPUSD | 1.5 ATR | 1:1 | 92 | 51.1% | +0.022R | +2.0R | 1.01 |
| USDJPY | 0.75 ATR | 1:0.5 | 95 | **61.1%** | −0.084R | −8.0R | 0.78 |
| USDJPY | 1.5 ATR | 1:1 | 94 | 44.7% | −0.106R | −10.0R | 0.81 |
| AUDUSD | 0.75 ATR | 1:0.5 | 71 | 54.9% | −0.176R | −12.5R | 0.62 |
| AUDUSD | 1.5 ATR | 1:1 | 70 | 44.3% | −0.114R | −8.0R | 0.82 |
| XAUUSD | 0.75 ATR | 1:0.5 | 84 | **61.9%** | −0.071R | −6.0R | 0.86 |
| XAUUSD | 1.5 ATR | 1:1 | 82 | 47.6% | −0.049R | −4.0R | 0.91 |
| **All 5** | 0.75 ATR | 1:0.5 | 477 | **61.6%** | −0.075R | −36.0R | — |
| **All 5** | 1.5 ATR | 1:1 | 465 | 46.0% | −0.080R | −37.0R | — |

### Out-of-sample EURUSD 2019 – Jul 2022, H1, SL 1.5×ATR

| TP | R:R | Trades | Win rate | Expectancy | Total | Profit factor | Max drawdown |
|---|---|---|---|---|---|---|---|
| 0.75 ATR | 1:0.5 | 239 | **61.9%** | −0.071R | −17.0R | 0.83 | 22R |
| 1.5 ATR | 1:1 | 230 | 44.8% | −0.104R | −24.0R | 0.78 | 28R |
| 2.25 ATR | 1:1.5 | 219 | 30.1% | −0.247R | −54.0R | 0.64 | 56.5R |

### What this means

- **60–70% win rate is reachable** with TP = 0.5 × SL (1:0.5). The indicator hit **61.6%** across 5 symbols
  in the unseen period. But each win is half the size of each loss, so after spread it still **lost money (−0.075R per trade)**.
- With 1:1 R:R the win rate is ~46%, also slightly negative after costs.
- 2016 (the period the settings were picked on) looked profitable (+0.08R/trade). That edge **did not hold**
  on new data. This is normal: most indicator edges are smaller than the trading costs.
- Without the extra Exness cost (raw spread only, like a Raw/Zero account before commission) the 2017–2018
  result is close to break-even, still slightly negative.
- **Use it as a filter / alert tool, not as an auto money machine.** Only GBPUSD stayed slightly positive. Test on
  your own Exness history with the Strategy Tester, demo-trade it first, and risk at most 1% per trade.

## Reproduce

```bash
cd backtest
pip install pandas numpy pytest
# 1. get tick data (one branch per year), e.g. EURUSD 2017
GIT_LFS_SKIP_SMUDGE=1 git clone --depth 1 -b EURUSD-2017 https://github.com/FX-Data/fx-data-eurusd-ds raw
python ticks_to_m15.py raw data/EURUSD_2017.csv          # add --scale 100 for XAUUSD and JPY pairs
# 2. run
python run_backtest.py --data data --years 2017 --symbols EURUSD --tp 0.75 1.5 2.25
python -m pytest -q
```

Past results never guarantee future results. This is an analysis tool, not financial advice.
