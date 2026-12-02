"""Command line entry point.

  python -m candlepred predict SCREENSHOT.png [--drop-last] [--model models/gboost_M1.joblib]
  python -m candlepred backtest DATA_FILE [DATA_FILE ...] --out reports/
  python -m candlepred ticks-to-m1 TICK_DIR OUT.csv [--scale 100]
"""
from __future__ import annotations

import argparse
import json
import sys
from pathlib import Path

import numpy as np
import pandas as pd


def cmd_predict(a):
    from PIL import Image
    from . import features, predictors, vision
    ex = vision.extract(Image.open(a.image), drop_last=a.drop_last)
    n = len(ex.ohlc)
    print(f"Candles found in screenshot: {n} "
          f"({int((ex.colors > 0).sum())} bullish, {int((ex.colors < 0).sum())} bearish)")
    if n < 25:
        print("Need at least 25 clear candles to compute features. No call made.")
        return 2
    X = features.compute(ex.ohlc).iloc[[-1]]
    preds = predictors.rule_predictors()[2:]  # skip coin flip / always up
    if a.model:
        import joblib
        preds.append(joblib.load(a.model))
    rows = []
    for p in preds:
        sig, conf = p.predict(X)
        call = {1.0: "UP (bullish)", -1.0: "DOWN (bearish)", 0.0: "no signal"}[float(sig[0])]
        rows.append((p.name, call, conf[0]))
    for name, call, conf in rows:
        extra = f"  model confidence {conf:.1%}" if conf > 0.5 else ""
        print(f"  {name:<22} {call}{extra}")
    pooled = Path(__file__).resolve().parent.parent / "reports" / "pooled.csv"
    if pooled.exists():
        df = pd.read_csv(pooled)
        print("\nMeasured out-of-sample hit rate of these rules on real data (all timeframes pooled):")
        for name, *_ in rows:
            d = df[df.predictor == name]
            if len(d):
                h, t = d.hits.sum(), d.n_trades.sum()
                print(f"  {name:<22} {h / t:.2%} of {t:,} graded calls")
    print("\nResearch prototype. Not a trading signal. See reports/REPORT.md.")
    return 0


def cmd_backtest(a):
    from . import backtest, data, predictors, vision_eval
    out = Path(a.out)
    out.mkdir(parents=True, exist_ok=True)
    results, calib, vision_rows = [], {}, {}
    rng = np.random.default_rng(2026)
    for f in a.files:
        name = Path(f).name.split(".")[0]
        m1 = data.load(f)
        print(f"{name}: {len(m1):,} M1 bars {m1.index[0]} .. {m1.index[-1]}", flush=True)
        for tf in a.timeframes:
            res = backtest.run_one(name, m1, tf, payout=a.payout)
            results += res
            for r in res:
                if r.calib:
                    calib[f"{name}|{tf}|{r.predictor}"] = r.calib
            print(f"  {tf}: done", flush=True)
        if a.vision_windows:
            bars = data.resample(m1, "5min")
            test = bars.iloc[int(len(bars) * 0.7):]
            wins = vision_eval.sample_windows(test, a.vision_windows, rng)
            vision_rows[name] = vision_eval.evaluate(wins, predictors.Persistence(), rng, a.payout)
    df = backtest.to_frame(results)
    df.to_csv(out / "results.csv", index=False)
    backtest.pooled(df, a.payout).to_csv(out / "pooled.csv", index=False)
    (out / "calibration.json").write_text(json.dumps(calib, indent=1, default=float))
    if vision_rows:
        (out / "vision_e2e.json").write_text(json.dumps(vision_rows, indent=1, default=float))
    print(f"Wrote {out}/results.csv, pooled.csv, calibration.json")
    return 0


def cmd_ticks(a):
    from . import data
    files = sorted(Path(a.tick_dir).rglob("*_ticks.csv"))
    m = data.ticks_to_m1(files, a.scale)
    m.to_csv(a.out, float_format="%.5f")
    print(f"{len(m):,} M1 bars written to {a.out}")
    return 0


def main(argv=None):
    ap = argparse.ArgumentParser(prog="candlepred")
    sub = ap.add_subparsers(dest="cmd", required=True)
    p = sub.add_parser("predict")
    p.add_argument("image")
    p.add_argument("--drop-last", action="store_true", help="ignore the right-most (still forming) candle")
    p.add_argument("--model")
    p.set_defaults(fn=cmd_predict)
    b = sub.add_parser("backtest")
    b.add_argument("files", nargs="+")
    b.add_argument("--out", default="reports")
    b.add_argument("--timeframes", nargs="+", default=["1min", "5min", "15min", "1h"])
    b.add_argument("--payout", type=float, default=0.80)
    b.add_argument("--vision-windows", type=int, default=300)
    b.set_defaults(fn=cmd_backtest)
    t = sub.add_parser("ticks-to-m1")
    t.add_argument("tick_dir")
    t.add_argument("out")
    t.add_argument("--scale", type=float, default=1.0)
    t.set_defaults(fn=cmd_ticks)
    a = ap.parse_args(argv)
    return a.fn(a)


if __name__ == "__main__":
    sys.exit(main())
