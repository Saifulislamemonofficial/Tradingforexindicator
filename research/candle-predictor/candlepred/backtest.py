"""Walk-forward backtest of next-candle predictors on real OHLC data.

For every (instrument, timeframe):
  * the bars are split by time: first ``train_frac`` for fitting models, the rest
    is the out-of-sample test period. All reported numbers come from the test
    period only, rule predictors included, so everything is compared on the same bars.
  * target = colour of the next candle; a doji (close == open) is not graded.
"""
from __future__ import annotations

from dataclasses import dataclass

import numpy as np
import pandas as pd

from . import features, predictors, stats
from .data import resample


@dataclass
class Result:
    dataset: str
    timeframe: str
    predictor: str
    score: stats.Score
    test_start: str
    test_end: str
    up_share_test: float   # share of bullish candles among non-doji test candles
    calib: list | None = None


def run_one(name: str, m1: pd.DataFrame, tf: str, train_frac: float = 0.7,
            payout: float = 0.80, with_models: bool = True) -> list[Result]:
    bars = resample(m1, tf)
    ohlc = bars[["open", "high", "low", "close"]].to_numpy()
    X = features.compute(ohlc)
    y = features.next_direction(ohlc)
    valid = X.notna().all(axis=1).to_numpy().copy()
    valid[-1] = False  # last bar has no known next candle
    idx = np.nonzero(valid)[0]
    cut = int(len(idx) * train_frac)
    tr, te = idx[:cut], idx[cut:]
    Xtr, ytr = X.iloc[tr], y[tr]
    Xte, yte = X.iloc[te], y[te]
    nz = yte[yte != 0]
    up_share = float((nz > 0).mean()) if len(nz) else float("nan")

    preds = predictors.rule_predictors() + (predictors.model_predictors() if with_models else [])
    out = []
    for p in preds:
        if p.trainable:
            p.fit(Xtr, ytr)
        sig, conf = p.predict(Xte)
        sc = stats.score(sig, yte, payout)
        cal = stats.calibration(conf, sig, yte) if p.trainable else None
        out.append(Result(name, tf, p.name, sc, str(bars.index[te[0]]), str(bars.index[te[-1]]),
                          up_share, cal))
    return out


def to_frame(results: list[Result]) -> pd.DataFrame:
    rows = []
    for r in results:
        d = r.score.as_dict()
        d.update(dataset=r.dataset, timeframe=r.timeframe, predictor=r.predictor,
                 test_start=r.test_start, test_end=r.test_end, up_share_test=r.up_share_test)
        rows.append(d)
    df = pd.DataFrame(rows)
    df["p_vs_50_holm"] = stats.holm(df["p_vs_50"].tolist())
    df["p_beats_breakeven_holm"] = stats.holm(df["p_beats_breakeven"].tolist())
    return df


def pooled(df: pd.DataFrame, payout: float = 0.80) -> pd.DataFrame:
    """Sum hits and trades over all datasets for each predictor x timeframe."""
    g = df.groupby(["timeframe", "predictor"], sort=False)[["hits", "n_trades"]].sum().reset_index()
    rows = []
    be = stats.breakeven_winrate(payout)
    from scipy.stats import binomtest
    for _, r in g.iterrows():
        n, h = int(r.n_trades), int(r.hits)
        lo, hi = stats.wilson(h, n)
        rows.append({"timeframe": r.timeframe, "predictor": r.predictor, "n_trades": n, "hits": h,
                     "accuracy": h / n if n else np.nan, "ci_low": lo, "ci_high": hi,
                     "p_vs_50": binomtest(h, n, 0.5).pvalue if n else np.nan,
                     "p_beats_breakeven": binomtest(h, n, be, alternative="greater").pvalue if n else np.nan})
    out = pd.DataFrame(rows)
    out["p_vs_50_holm"] = stats.holm(out["p_vs_50"].tolist())
    out["p_beats_breakeven_holm"] = stats.holm(out["p_beats_breakeven"].tolist())
    return out
