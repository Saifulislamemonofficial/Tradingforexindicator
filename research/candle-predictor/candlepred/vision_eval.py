"""End-to-end check of the screenshot path on charts drawn from real data.

For each sampled window of real bars: render a chart image, extract candles
back out of the pixels, compare with the true bars, then let a predictor call
the next candle from the *extracted* candles and grade it against the real
next candle.
"""
from __future__ import annotations

import numpy as np
import pandas as pd

from . import features, render, stats, vision


def sample_windows(bars: pd.DataFrame, n_windows: int, rng: np.random.Generator,
                   min_len: int = 30, max_len: int = 70):
    ohlc = bars[["open", "high", "low", "close"]].to_numpy()
    out = []
    for _ in range(n_windows):
        L = int(rng.integers(min_len, max_len + 1))
        end = int(rng.integers(L, len(ohlc) - 1))
        out.append((ohlc[end - L:end], ohlc[end]))
    return out


def evaluate(windows, predictor, rng: np.random.Generator, payout: float = 0.80) -> dict:
    count_ok = 0
    color_hits = color_total = 0
    rel_err = []
    sig_img, sig_true, target = [], [], []
    for win, nxt in windows:
        spec = render.RenderSpec(
            width=int(rng.integers(700, 1400)), height=int(rng.integers(420, 800)),
            theme=int(rng.integers(0, len(render.THEMES))),
            jpeg_quality=int(rng.choice([60, 75, 85, 95])),
        )
        img = render.render(win, spec)
        ex = vision.extract(img)
        if len(ex.ohlc) == len(win):
            count_ok += 1
            true_col = np.where(win[:, 3] >= win[:, 0], 1, -1)
            color_hits += int((true_col == ex.colors).sum())
            color_total += len(win)
            # compare shapes after normalising both to 0..1 of the window range
            def norm(a):
                lo, hi = a[:, 2].min(), a[:, 1].max()
                return (a - lo) / (hi - lo if hi > lo else 1)
            rel_err.append(np.abs(norm(ex.ohlc) - norm(win)).mean())
        t = np.sign(nxt[3] - nxt[0])
        target.append(t)
        sig_true.append(_last_signal(win, predictor))
        sig_img.append(_last_signal(ex.ohlc, predictor) if len(ex.ohlc) >= 25 else 0.0)

    sig_img, sig_true, target = map(np.array, (sig_img, sig_true, target))
    both = (sig_img != 0) & (sig_true != 0)
    return {
        "windows": len(windows),
        "candle_count_exact": count_ok / len(windows),
        "candle_color_accuracy": color_hits / color_total if color_total else float("nan"),
        "mean_abs_shape_error": float(np.mean(rel_err)) if rel_err else float("nan"),
        "same_call_as_true_data": float((sig_img[both] == sig_true[both]).mean()) if both.any() else float("nan"),
        "score_from_screenshot": stats.score(sig_img, target, payout).as_dict(),
        "score_from_true_bars": stats.score(sig_true, target, payout).as_dict(),
    }


def _last_signal(ohlc: np.ndarray, predictor) -> float:
    if len(ohlc) < 25:
        return 0.0
    X = features.compute(ohlc).iloc[[-1]]
    if X.isna().any(axis=1).iloc[0]:
        return 0.0
    sig, _ = predictor.predict(X)
    return float(sig[0])
