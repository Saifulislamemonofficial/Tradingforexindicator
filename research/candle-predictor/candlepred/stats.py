"""Honest scoring: hit rate, Wilson interval, binomial tests, Holm correction."""
from __future__ import annotations

import math
from dataclasses import dataclass, asdict

import numpy as np
from scipy.stats import binomtest, norm


def wilson(hits: int, n: int, level: float = 0.95) -> tuple[float, float]:
    if n == 0:
        return (float("nan"), float("nan"))
    z = norm.ppf(0.5 + level / 2)
    p = hits / n
    den = 1 + z * z / n
    centre = (p + z * z / (2 * n)) / den
    half = z * math.sqrt(p * (1 - p) / n + z * z / (4 * n * n)) / den
    return (centre - half, centre + half)


def breakeven_winrate(payout: float) -> float:
    """Binary option: win pays ``payout`` x stake, loss loses the stake."""
    return 1.0 / (1.0 + payout)


@dataclass
class Score:
    n_bars: int          # bars with a known next candle
    n_trades: int        # calls made (signal != 0) on non-doji outcomes
    n_doji: int          # calls whose next candle closed exactly at its open
    hits: int
    accuracy: float
    ci_low: float
    ci_high: float
    coverage: float      # share of bars where a call was made
    p_vs_50: float       # two-sided binomial test against 50%
    p_beats_breakeven: float  # one-sided: accuracy > break-even win rate
    breakeven: float

    def as_dict(self):
        return asdict(self)


def score(signal: np.ndarray, target: np.ndarray, payout: float = 0.80) -> Score:
    signal = np.asarray(signal, dtype=float)
    target = np.asarray(target, dtype=float)
    called = signal != 0
    doji = called & (target == 0)
    graded = called & (target != 0)
    n = int(graded.sum())
    hits = int((signal[graded] == target[graded]).sum())
    lo, hi = wilson(hits, n)
    be = breakeven_winrate(payout)
    if n:
        p50 = binomtest(hits, n, 0.5).pvalue
        pbe = binomtest(hits, n, be, alternative="greater").pvalue
    else:
        p50 = pbe = float("nan")
    return Score(
        n_bars=len(signal), n_trades=n, n_doji=int(doji.sum()), hits=hits,
        accuracy=hits / n if n else float("nan"), ci_low=lo, ci_high=hi,
        coverage=float(called.mean()) if len(signal) else float("nan"),
        p_vs_50=p50, p_beats_breakeven=pbe, breakeven=be,
    )


def holm(pvalues: list[float]) -> list[float]:
    """Holm-Bonferroni adjusted p-values (controls family-wise error)."""
    p = np.asarray(pvalues, dtype=float)
    order = np.argsort(np.where(np.isnan(p), np.inf, p))
    m = int(np.sum(~np.isnan(p)))
    adj = np.full(len(p), np.nan)
    running = 0.0
    for rank, idx in enumerate(order):
        if np.isnan(p[idx]):
            continue
        running = max(running, min(1.0, (m - rank) * p[idx]))
        adj[idx] = running
    return adj.tolist()


def calibration(conf: np.ndarray, signal: np.ndarray, target: np.ndarray,
                edges=(0.5, 0.52, 0.54, 0.56, 0.58, 0.60, 0.65, 1.0001)) -> list[dict]:
    """Does a stated confidence of X% actually win X% of the time?"""
    graded = (signal != 0) & (target != 0)
    rows = []
    for a, b in zip(edges[:-1], edges[1:]):
        m = graded & (conf >= a) & (conf < b)
        n = int(m.sum())
        hits = int((signal[m] == target[m]).sum())
        lo, hi = wilson(hits, n)
        rows.append({"conf_from": a, "conf_to": min(b, 1.0), "n": n,
                     "mean_conf": float(conf[m].mean()) if n else float("nan"),
                     "accuracy": hits / n if n else float("nan"), "ci_low": lo, "ci_high": hi})
    return rows
