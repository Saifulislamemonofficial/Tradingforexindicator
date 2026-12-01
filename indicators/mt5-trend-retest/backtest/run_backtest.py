"""Run the TrendRetest backtest on 15-minute OHLC files.

Input : a folder with <SYMBOL>_<YEAR>.csv files (columns: time,open,high,low,close,spread,ticks),
        built from Dukascopy tick data with ticks_to_m15.py.
Output: results/summary.csv, results/trades_<SYMBOL>_<TF>.csv and a printed table.

Usage:
    python run_backtest.py --data ../data/m15 --tf 1h --symbols EURUSD GBPUSD USDJPY AUDUSD XAUUSD
"""
from __future__ import annotations

import argparse
import glob
import os
from dataclasses import asdict, replace

import pandas as pd

from strategy import Params, backtest, compute_signals

PIP = {"JPY": 0.01, "XAU": 0.1}
# extra cost on top of the recorded raw spread, roughly an Exness Standard account
EXTRA_COST_PIPS = {"EURUSD": 0.8, "GBPUSD": 0.9, "USDJPY": 0.8, "AUDUSD": 0.9, "XAUUSD": 1.0}


def pip_size(sym: str) -> float:
    for k, v in PIP.items():
        if k in sym:
            return v
    return 0.0001


def load(folder: str, sym: str, years: list[str] | None) -> pd.DataFrame:
    files = sorted(glob.glob(os.path.join(folder, f"{sym}_*.csv")))
    if years:
        files = [f for f in files if any(f.endswith(f"_{y}.csv") for y in years)]
    df = pd.concat([pd.read_csv(f, index_col=0, parse_dates=True) for f in files]).sort_index()
    return df[~df.index.duplicated()]


def resample(m15: pd.DataFrame, tf: str) -> pd.DataFrame:
    agg = {"open": "first", "high": "max", "low": "min", "close": "last", "spread": "mean"}
    return m15.resample(tf).agg(agg).dropna()


def main() -> None:
    ap = argparse.ArgumentParser()
    ap.add_argument("--data", required=True)
    ap.add_argument("--tf", default="1h")
    ap.add_argument("--symbols", nargs="+", default=["EURUSD", "GBPUSD", "USDJPY", "AUDUSD", "XAUUSD"])
    ap.add_argument("--years", nargs="*")
    ap.add_argument("--tp", type=float, nargs="*", help="list of TP multiples to scan")
    ap.add_argument("--sl", type=float, default=None)
    ap.add_argument("--out", default="results")
    ap.add_argument("--tag", default="")
    ap.add_argument("--raw-spread-only", action="store_true", help="do not add the Exness Standard extra cost")
    args = ap.parse_args()
    os.makedirs(args.out, exist_ok=True)

    base = Params()
    if args.sl:
        base = replace(base, sl_atr=args.sl)
    tps = args.tp or [base.tp_atr]
    rows = []
    for sym in args.symbols:
        m15 = load(args.data, sym, args.years)
        bars = resample(m15, args.tf)
        for tp in tps:
            p = replace(base, tp_atr=tp, extra_cost_pips=0.0 if args.raw_spread_only else EXTRA_COST_PIPS.get(sym, 0.0))
            sig = compute_signals(bars, p)
            res = backtest(sig, m15, p, pip_size(sym), args.tf)
            st = dict(symbol=sym, tf=args.tf, period=f"{m15.index[0].date()}..{m15.index[-1].date()}",
                      sl_atr=p.sl_atr, tp_atr=tp, rr=round(tp / p.sl_atr, 2), **res.stats)
            if not res.trades.empty:
                for s, name in ((1, "pullback"), (2, "retest")):
                    t = res.trades[res.trades.setup == s]
                    st[f"{name}_trades"] = len(t)
                    st[f"{name}_win"] = round(100 * (t.outcome == "win").mean(), 1) if len(t) else None
                res.trades.to_csv(os.path.join(args.out, f"trades_{sym}_{args.tf}_tp{tp}{args.tag}.csv"), index=False)
            rows.append(st)
            print(st)
    summ = pd.DataFrame(rows)
    path = os.path.join(args.out, f"summary_{args.tf}{args.tag}.csv")
    summ.to_csv(path, index=False)
    print(summ.to_string(index=False))
    print("params:", asdict(base))


if __name__ == "__main__":
    main()
