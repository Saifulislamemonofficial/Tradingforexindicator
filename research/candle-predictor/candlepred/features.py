"""Scale-invariant candle features.

Every feature is divided by the average candle range (ATR-like) of the recent
bars, so the same code works on real prices and on pixel coordinates extracted
from a screenshot (where the price scale is unknown). Only bars up to and
including bar ``i`` are used for the features at row ``i`` (no look-ahead).
"""
from __future__ import annotations

import numpy as np
import pandas as pd

ATR_N = 14
LAGS = 5


def _arr(ohlc) -> tuple[np.ndarray, np.ndarray, np.ndarray, np.ndarray]:
    a = np.asarray(ohlc, dtype=float)
    return a[:, 0], a[:, 1], a[:, 2], a[:, 3]


def compute(ohlc) -> pd.DataFrame:
    """Return one feature row per bar. Rows before warm-up contain NaN."""
    o, h, l, c = _arr(ohlc)
    s_o, s_h, s_l, s_c = (pd.Series(x) for x in (o, h, l, c))
    rng = (s_h - s_l)
    atr = rng.rolling(ATR_N).mean()
    atr = atr.where(atr > 0)

    f = {}
    body = (s_c - s_o)
    for k in range(LAGS):
        f[f"body_{k}"] = body.shift(k) / atr
    upper = s_h - np.maximum(s_o, s_c)
    lower = np.minimum(s_o, s_c) - s_l
    for k in range(3):
        f[f"upw_{k}"] = upper.shift(k) / atr
        f[f"low_{k}"] = lower.shift(k) / atr
    for n in (3, 5, 10):
        f[f"ret_{n}"] = (s_c - s_c.shift(n)) / atr
    hh = s_h.rolling(10).max()
    ll = s_l.rolling(10).min()
    f["stoch_10"] = ((s_c - ll) / (hh - ll).where(hh > ll)) - 0.5
    for n in (10, 20):
        f[f"dist_sma{n}"] = (s_c - s_c.rolling(n).mean()) / atr
    f["rsi_14"] = _rsi(s_c, 14) / 100.0 - 0.5
    f["streak"] = _signed_streak(np.sign(body.to_numpy()))
    f["range_0"] = rng / atr
    return pd.DataFrame(f)


def _rsi(c: pd.Series, n: int) -> pd.Series:
    d = c.diff()
    up = d.clip(lower=0).rolling(n).mean()
    dn = (-d.clip(upper=0)).rolling(n).mean()
    rs = up / dn.replace(0, np.nan)
    rsi = 100 - 100 / (1 + rs)
    return rsi.where(dn > 0, 100.0).where(up.notna())


def _signed_streak(sign: np.ndarray) -> np.ndarray:
    """+k after k consecutive bullish candles, -k after k bearish ones, 0 on doji."""
    out = np.zeros(len(sign))
    run = 0
    for i, s in enumerate(sign):
        if s == 0:
            run = 0
        elif run != 0 and np.sign(run) == s:
            run += s
        else:
            run = s
        out[i] = run
    return out


def next_direction(ohlc) -> np.ndarray:
    """Target for row i: +1 if bar i+1 closes above its open, -1 below, 0 doji/unknown."""
    o, _, _, c = _arr(ohlc)
    d = np.sign(c - o)
    t = np.zeros(len(d))
    t[:-1] = d[1:]
    return t
