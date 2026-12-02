"""Robustness check: is the small mean-reversion edge an artefact of bid-only prices?

Builds M1 bars from bid, ask and mid (bid+ask)/2 of the same Dukascopy tick files and
scores the rule predictors on each. Writes reports/bid_vs_mid.csv.
Usage: python scripts/bid_vs_mid.py TICK_DIR [label]
"""
import sys
from pathlib import Path

import pandas as pd

sys.path.insert(0, str(Path(__file__).resolve().parent.parent))
from candlepred import data, features, predictors, stats  # noqa: E402

tick_dir, label = sys.argv[1], (sys.argv[2] if len(sys.argv) > 2 else "ticks")
parts = []
for f in sorted(Path(tick_dir).rglob("*_ticks.csv")):
    d = pd.read_csv(f, header=None, usecols=[0, 1, 2], names=["t", "bid", "ask"])
    if not d.empty:
        d["t"] = pd.to_datetime(d["t"], format="%Y.%m.%d %H:%M:%S.%f")
        parts.append(d)
ticks = pd.concat(parts).set_index("t").sort_index()
ticks["mid"] = (ticks.bid + ticks.ask) / 2
rows = []
for col in ["bid", "ask", "mid"]:
    m1 = data._clean(ticks[col].resample("1min").ohlc().dropna())
    for tf in ["1min", "5min"]:
        o = data.resample(m1, tf).to_numpy()
        X, y = features.compute(o), features.next_direction(o)
        v = X.notna().all(axis=1).to_numpy().copy()
        v[-1] = False
        for p in [predictors.Reversal(), predictors.RsiExtreme(), predictors.StreakReversal()]:
            s, _ = p.predict(X[v])
            sc = stats.score(s, y[v])
            rows.append({"data": label, "price": col, "timeframe": tf, "predictor": p.name,
                         "n_trades": sc.n_trades, "accuracy": sc.accuracy, "ci_low": sc.ci_low, "ci_high": sc.ci_high})
out = Path(__file__).resolve().parent.parent / "reports" / "bid_vs_mid.csv"
pd.DataFrame(rows).to_csv(out, index=False)
print(pd.DataFrame(rows).to_string())
