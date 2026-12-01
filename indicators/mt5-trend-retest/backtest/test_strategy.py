"""Tests: no look-ahead / no repaint, and correct win/loss accounting.

Run: python -m pytest -q   (from this folder)
"""
import numpy as np
import pandas as pd

from strategy import Params, backtest, compute_signals, summarize


def synthetic(n=3000, seed=1):
    rng = np.random.default_rng(seed)
    idx = pd.date_range("2020-01-01", periods=n * 4, freq="15min")
    steps = rng.normal(0, 0.0004, len(idx)) + 0.00002 * np.sin(np.arange(len(idx)) / 400)
    close = 1.1 + np.cumsum(steps)
    open_ = np.r_[close[0], close[:-1]]
    high = np.maximum(open_, close) + rng.uniform(0, 0.0003, len(idx))
    low = np.minimum(open_, close) - rng.uniform(0, 0.0003, len(idx))
    m15 = pd.DataFrame(dict(open=open_, high=high, low=low, close=close, spread=0.00002), index=idx)
    h1 = m15.resample("1h").agg(dict(open="first", high="max", low="min", close="last", spread="mean"))
    return m15, h1


def test_signals_do_not_repaint():
    _, h1 = synthetic()
    p = Params(use_pullback=True)
    full = compute_signals(h1, p)["signal"]
    assert (full != 0).sum() > 5, "need some signals for the test to mean anything"
    for cut in (1200, 1800, 2500):
        part = compute_signals(h1.iloc[:cut], p)["signal"]
        pd.testing.assert_series_equal(part, full.iloc[:cut], check_names=False)


def test_backtest_accounting():
    m15, h1 = synthetic()
    p = Params(use_pullback=True, tp_atr=1.5, sl_atr=1.5)
    res = backtest(compute_signals(h1, p), m15, p, 0.0001, "1h")
    tr = res.trades
    assert len(tr) > 0
    # a win is +tp/sl R, a loss is exactly -1R
    assert np.allclose(tr.loc[tr.outcome == "loss", "r"], -1.0)
    assert np.allclose(tr.loc[tr.outcome == "win", "r"], 1.0)
    # one position at a time: each entry after the previous exit
    t = pd.to_datetime(tr["time"]) + pd.Timedelta("1h")
    assert (t.iloc[1:].to_numpy() >= pd.to_datetime(tr["exit_time"]).iloc[:-1].to_numpy()).all()
    s = res.stats
    assert s["trades"] == len(tr)
    assert abs(s["win_rate"] - 100 * (tr.outcome == "win").mean()) < 0.1


def test_summarize_known_numbers():
    tr = pd.DataFrame(dict(outcome=["win", "win", "loss"], r=[0.5, 0.5, -1.0], pnl_pips=[10, 10, -20]))
    s = summarize(tr)
    assert s["win_rate"] == 66.7
    assert s["expectancy_r"] == 0.0
    assert s["profit_factor"] == 1.0
