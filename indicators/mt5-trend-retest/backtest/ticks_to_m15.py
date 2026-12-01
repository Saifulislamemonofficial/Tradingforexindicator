"""Convert Dukascopy hourly tick CSV files (FX-Data/FX-Data-<SYMBOL>-DS on GitHub)
into 15-minute BID OHLC bars with the mean spread.

Tick file columns: time, bid, ask, bid_volume, ask_volume
(checked on the data: column 2 is always >= column 1, so column 1 is the bid).
Gold (XAUUSD) and JPY pairs in this dataset are stored divided by 100: pass --scale 100 for them.

Usage: python ticks_to_m15.py <tick_folder> <out.csv> [--scale 100]
"""
import argparse, glob, os
import pandas as pd

ap = argparse.ArgumentParser()
ap.add_argument("src"); ap.add_argument("out")
ap.add_argument("--scale", type=float, default=1.0)
a = ap.parse_args()
parts = []
for f in sorted(glob.glob(os.path.join(a.src, "**", "*_ticks.csv"), recursive=True)):
    try:
        d = pd.read_csv(f, header=None, names=["t", "bid", "ask", "bv", "av"], usecols=[0, 1, 2])
    except Exception:
        continue
    if d.empty:
        continue
    d["t"] = pd.to_datetime(d["t"], format="%Y.%m.%d %H:%M:%S.%f")
    d = d.set_index("t")
    g = (d["bid"] * a.scale).resample("15min").ohlc()
    g["spread"] = ((d["ask"] - d["bid"]) * a.scale).resample("15min").mean()
    g["ticks"] = d["bid"].resample("15min").count()
    parts.append(g.dropna())
df = pd.concat(parts).sort_index()
df = df[~df.index.duplicated()]
df.index.name = "time"
df.to_csv(a.out)
print(a.out, len(df))
