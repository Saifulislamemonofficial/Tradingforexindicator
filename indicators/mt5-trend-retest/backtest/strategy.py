"""TrendRetest signal logic + honest bar-by-bar backtester.

This file is the reference implementation of the MQL5 indicator
(../MQL5/Indicators/TrendRetestSignals.mq5). Both use the same rules:

  1. Trend filter   : EMA(fast) vs EMA(slow) and close vs EMA(slow).
  2. Strength filter: ADX >= adx_min (skip choppy markets).
  3. Setup A  (Pullback):  price dipped into the EMA(pullback) zone during the
     last `pb_lookback` bars and the signal candle closes back beyond it in
     the trend direction, with RSI back above / below 50.
  4. Setup B  (Breakout-Retest): close broke the last confirmed swing
     high/low (pivot), then within `retest_bars` price came back to that
     level and the signal candle rejected it (closed back on the breakout side).
  5. Stop  = entry -/+ sl_atr * ATR,  Target = entry +/- tp_atr * ATR.

No look-ahead: signals use only closed bars; pivots are confirmed only after
`pivot_len` bars to the right have closed; entry is the NEXT bar's open.
Exits are checked on 15-minute sub-bars; if SL and TP are both touched inside
one sub-bar the trade is counted as a LOSS (conservative).
"""
from __future__ import annotations

from dataclasses import dataclass, field
import numpy as np
import pandas as pd


@dataclass
class Params:
    ema_fast: int = 50
    ema_slow: int = 200
    ema_pb: int = 20
    rsi_len: int = 14
    atr_len: int = 14
    adx_len: int = 14
    adx_min: float = 20.0
    pb_lookback: int = 3
    pivot_len: int = 5
    retest_bars: int = 12
    retest_tol_atr: float = 0.25
    sl_atr: float = 1.5
    tp_atr: float = 1.5
    min_body_atr: float = 0.2
    cooldown: int = 3
    use_pullback: bool = False  # off by default: lost money in the 2016 development test
    use_retest: bool = True
    extra_cost_pips: float = 0.0  # added on top of the recorded spread


# ---------------------------------------------------------------- indicators
def ema(s: pd.Series, n: int) -> pd.Series:
    # MT5 iMA(MODE_EMA) seeds with the first value and uses alpha = 2/(n+1)
    return s.ewm(span=n, adjust=False).mean()


def wilder(s: pd.Series, n: int) -> pd.Series:
    return s.ewm(alpha=1.0 / n, adjust=False).mean()


def rsi(close: pd.Series, n: int) -> pd.Series:
    d = close.diff()
    up = wilder(d.clip(lower=0), n)
    dn = wilder((-d).clip(lower=0), n)
    rs = up / dn.replace(0, np.nan)
    return (100 - 100 / (1 + rs)).fillna(50)


def atr(df: pd.DataFrame, n: int) -> pd.Series:
    pc = df["close"].shift()
    tr = pd.concat([df["high"] - df["low"], (df["high"] - pc).abs(), (df["low"] - pc).abs()], axis=1).max(axis=1)
    return wilder(tr, n)


def adx(df: pd.DataFrame, n: int) -> pd.Series:
    up = df["high"].diff()
    dn = -df["low"].diff()
    pdm = np.where((up > dn) & (up > 0), up, 0.0)
    ndm = np.where((dn > up) & (dn > 0), dn, 0.0)
    a = atr(df, n)
    pdi = 100 * wilder(pd.Series(pdm, index=df.index), n) / a
    ndi = 100 * wilder(pd.Series(ndm, index=df.index), n) / a
    dx = 100 * (pdi - ndi).abs() / (pdi + ndi).replace(0, np.nan)
    return wilder(dx.fillna(0), n)


# ---------------------------------------------------------------- signals
def compute_signals(df: pd.DataFrame, p: Params) -> pd.DataFrame:
    """Return df with columns signal (+1 buy / -1 sell / 0), sl, tp, setup."""
    o, h, l, c = (df[k].to_numpy() for k in ("open", "high", "low", "close"))
    ef = ema(df["close"], p.ema_fast).to_numpy()
    es = ema(df["close"], p.ema_slow).to_numpy()
    ep = ema(df["close"], p.ema_pb).to_numpy()
    r = rsi(df["close"], p.rsi_len).to_numpy()
    a = atr(df, p.atr_len).to_numpy()
    x = adx(df, p.adx_len).to_numpy()
    n = len(df)

    sig = np.zeros(n, dtype=int)
    setup = np.zeros(n, dtype=int)  # 1 pullback, 2 retest
    L = p.pivot_len
    last_ph = np.nan  # last confirmed pivot high level
    last_pl = np.nan
    bo_up_level, bo_up_bar = np.nan, -10**9
    bo_dn_level, bo_dn_bar = np.nan, -10**9
    last_sig_bar = -10**9
    warm = max(p.ema_slow, 2 * L + 1, p.adx_len * 3)

    for i in range(n):
        # confirm pivot at bar i-L (needs L bars on both sides, all closed)
        j = i - L
        if j - L >= 0:
            if h[j] == h[j - L:i + 1].max() and h[j] > max(h[j - L:j].max(initial=-np.inf), h[j + 1:i + 1].max(initial=-np.inf)):
                last_ph = h[j]
            if l[j] == l[j - L:i + 1].min() and l[j] < min(l[j - L:j].min(initial=np.inf), l[j + 1:i + 1].min(initial=np.inf)):
                last_pl = l[j]
        # breakout tracking (close beyond last confirmed pivot)
        if not np.isnan(last_ph) and c[i] > last_ph and (i == 0 or c[i - 1] <= last_ph):
            bo_up_level, bo_up_bar = last_ph, i
        if not np.isnan(last_pl) and c[i] < last_pl and (i == 0 or c[i - 1] >= last_pl):
            bo_dn_level, bo_dn_bar = last_pl, i
        if i < warm or np.isnan(a[i]) or a[i] <= 0:
            continue
        if i - last_sig_bar <= p.cooldown:
            continue

        up_trend = ef[i] > es[i] and c[i] > es[i]
        dn_trend = ef[i] < es[i] and c[i] < es[i]
        strong = x[i] >= p.adx_min
        body = abs(c[i] - o[i]) >= p.min_body_atr * a[i]
        bull, bear = c[i] > o[i], c[i] < o[i]
        lo_win = l[i - p.pb_lookback + 1:i + 1].min()
        hi_win = h[i - p.pb_lookback + 1:i + 1].max()

        s, st = 0, 0
        if strong and body:
            if up_trend and bull:
                if p.use_pullback and lo_win <= ep[i] and c[i] > ep[i] and r[i] > 50 and r[i - 1] <= 55:
                    s, st = 1, 1
                elif (p.use_retest and 0 < i - bo_up_bar <= p.retest_bars
                      and l[i] <= bo_up_level + p.retest_tol_atr * a[i] and c[i] > bo_up_level):
                    s, st = 1, 2
            elif dn_trend and bear:
                if p.use_pullback and hi_win >= ep[i] and c[i] < ep[i] and r[i] < 50 and r[i - 1] >= 45:
                    s, st = -1, 1
                elif (p.use_retest and 0 < i - bo_dn_bar <= p.retest_bars
                      and h[i] >= bo_dn_level - p.retest_tol_atr * a[i] and c[i] < bo_dn_level):
                    s, st = -1, 2
        if s:
            sig[i], setup[i], last_sig_bar = s, st, i
            if st == 2:  # one retest trade per breakout
                if s == 1:
                    bo_up_bar = -10**9
                else:
                    bo_dn_bar = -10**9

    out = df.copy()
    out["signal"], out["setup"], out["atr"] = sig, setup, a
    return out


# ---------------------------------------------------------------- backtest
@dataclass
class Result:
    trades: pd.DataFrame
    stats: dict = field(default_factory=dict)


def backtest(sig: pd.DataFrame, sub: pd.DataFrame, p: Params, pip: float, tf: str) -> Result:
    """sig: higher-TF bars with signal column. sub: 15-minute bars (bid OHLC + spread)."""
    sub_idx = sub.index.to_numpy()
    so, sh, sl_, sc = (sub[k].to_numpy() for k in ("open", "high", "low", "close"))
    sp = sub["spread"].to_numpy() + p.extra_cost_pips * pip
    tf_delta = pd.Timedelta(tf)
    rows = []
    busy_until = np.datetime64("1970-01-01")
    for t, row in sig[sig["signal"] != 0].iterrows():
        bar_close = np.datetime64(t + tf_delta)
        if bar_close < busy_until:
            continue  # one position at a time
        k = np.searchsorted(sub_idx, bar_close)
        if k >= len(sub_idx):
            break
        d = int(row["signal"])
        a = row["atr"]
        # entry next bar open: buy at ask (bid+spread), sell at bid
        entry = so[k] + (sp[k] if d == 1 else 0.0)
        stop = entry - d * p.sl_atr * a
        target = entry + d * p.tp_atr * a
        outcome, exit_px, m = None, None, k
        while m < len(sub_idx):
            if d == 1:  # long exits at bid
                hit_sl, hit_tp = sl_[m] <= stop, sh[m] >= target
            else:  # short exits at ask
                hit_sl, hit_tp = sh[m] + sp[m] >= stop, sl_[m] + sp[m] <= target
            if hit_sl:
                outcome, exit_px = "loss", stop
                break
            if hit_tp:
                outcome, exit_px = "win", target
                break
            m += 1
        if outcome is None:
            break
        pnl = d * (exit_px - entry)
        rows.append(dict(time=t, dir=d, setup=int(row["setup"]), entry=entry, sl=stop, tp=target,
                         exit_time=sub_idx[m], outcome=outcome, pnl_pips=pnl / pip, r=pnl / (p.sl_atr * a)))
        busy_until = sub_idx[m]
    tr = pd.DataFrame(rows)
    return Result(tr, summarize(tr))


def summarize(tr: pd.DataFrame) -> dict:
    if tr.empty:
        return dict(trades=0)
    wins = tr[tr.outcome == "win"]
    losses = tr[tr.outcome == "loss"]
    gp, gl = wins.pnl_pips.sum(), -losses.pnl_pips.sum()
    eq = tr.r.cumsum()
    dd = (eq.cummax() - eq).max()
    return dict(
        trades=len(tr),
        win_rate=round(100 * len(wins) / len(tr), 1),
        avg_win_r=round(wins.r.mean(), 2) if len(wins) else 0,
        avg_loss_r=round(losses.r.mean(), 2) if len(losses) else 0,
        expectancy_r=round(tr.r.mean(), 3),
        total_r=round(tr.r.sum(), 1),
        profit_factor=round(gp / gl, 2) if gl > 0 else float("inf"),
        max_dd_r=round(dd, 1),
        net_pips=round(tr.pnl_pips.sum(), 0),
    )
