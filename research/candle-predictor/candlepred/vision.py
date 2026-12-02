"""Extract candles from a chart screenshot with classic computer vision.

Approach (no AI model, fully deterministic):
  1. Classify pixels as bullish (green/teal hue) or bearish (red hue) using HSV
     thresholds. Grey grid lines, text and dark/white backgrounds are ignored
     because they have low saturation.
  2. Group neighbouring coloured columns into vertical segments, one per candle.
     Segments much wider than a typical candle (price tags, buttons) are dropped.
  3. Inside a segment, rows as wide as the body are the body, thin rows are the
     wicks. That gives open/high/low/close in pixel units (y axis flipped so
     "up" is larger), which is enough for scale-invariant predictors.

Limits: indicator overlays drawn in green/red, heavy annotations, line or
Heikin-Ashi charts, and very small candles (< 3 px wide) are not supported.
The right-most candle in a live screenshot is usually still forming; drop it
(``drop_last=True``) unless the screenshot was taken right after a candle closed.
"""
from __future__ import annotations

from dataclasses import dataclass

import numpy as np
from PIL import Image


@dataclass
class ColorRules:
    bull_hue: tuple[float, float] = (75.0, 185.0)      # degrees: green .. teal
    bear_hue: tuple[float, float] = (335.0, 25.0)      # degrees, wraps around 0: red
    min_sat: float = 0.35
    min_val: float = 0.30


@dataclass
class Extraction:
    ohlc: np.ndarray              # (n, 4) pseudo prices, larger = higher on screen
    boxes: list[tuple[int, int, int, int]]  # x0, x1, y_top, y_bottom per candle
    colors: np.ndarray            # +1 bull / -1 bear
    image_size: tuple[int, int]


def _hsv(rgb: np.ndarray) -> tuple[np.ndarray, np.ndarray, np.ndarray]:
    r, g, b = (rgb[..., i] for i in range(3))
    mx = rgb.max(axis=-1)
    mn = rgb.min(axis=-1)
    delta = mx - mn
    s = np.where(mx > 0, delta / np.maximum(mx, 1e-9), 0)
    h = np.zeros_like(mx)
    nz = delta > 1e-9
    rm = nz & (mx == r)
    gm = nz & (mx == g) & ~rm
    bm = nz & ~rm & ~gm
    h[rm] = (60 * ((g[rm] - b[rm]) / delta[rm])) % 360
    h[gm] = 60 * ((b[gm] - r[gm]) / delta[gm]) + 120
    h[bm] = 60 * ((r[bm] - g[bm]) / delta[bm]) + 240
    return h, s, mx


def _in_hue(h, lo, hi):
    return (h >= lo) & (h <= hi) if lo <= hi else (h >= lo) | (h <= hi)


def color_masks(img: Image.Image, rules: ColorRules = ColorRules()):
    rgb = np.asarray(img.convert("RGB"), dtype=float) / 255.0
    h, s, v = _hsv(rgb)
    strong = (s >= rules.min_sat) & (v >= rules.min_val)
    bull = strong & _in_hue(h, *rules.bull_hue)
    bear = strong & _in_hue(h, *rules.bear_hue)
    return bull, bear


def _segments(cols: np.ndarray) -> list[tuple[int, int]]:
    segs, start = [], None
    for x, on in enumerate(cols):
        if on and start is None:
            start = x
        elif not on and start is not None:
            segs.append((start, x - 1))
            start = None
    if start is not None:
        segs.append((start, len(cols) - 1))
    return segs


def extract(img: Image.Image, rules: ColorRules = ColorRules(), drop_last: bool = False,
            min_pixels: int = 4) -> Extraction:
    bull, bear = color_masks(img, rules)
    mask = bull | bear
    col_count = mask.sum(axis=0)
    segs = [s for s in _segments(col_count >= 1) if mask[:, s[0]:s[1] + 1].sum() >= min_pixels]
    if not segs:
        return Extraction(np.zeros((0, 4)), [], np.zeros(0), img.size)

    widths = np.array([b - a + 1 for a, b in segs])
    typical = np.median(widths)
    keep = [s for s, w in zip(segs, widths) if 0.5 * typical <= w <= 2.2 * typical]

    rows_out, boxes, colors = [], [], []
    for a, b in keep:
        sub = mask[:, a:b + 1]
        row_w = sub.sum(axis=1)
        filled = np.nonzero(row_w)[0]
        if len(filled) == 0:
            continue
        seg_w = b - a + 1
        body_rows = np.nonzero(row_w >= max(2, 0.6 * seg_w))[0]
        if len(body_rows) == 0:
            body_rows = filled
        high_y, low_y = filled.min(), filled.max()
        body_top, body_bot = body_rows.min(), body_rows.max()
        nb = int(bull[:, a:b + 1].sum())
        nr = int(bear[:, a:b + 1].sum())
        color = 1 if nb >= nr else -1
        H = mask.shape[0]
        hi_p, lo_p = H - high_y, H - low_y
        top_p, bot_p = H - body_top, H - body_bot
        if body_bot - body_top <= 1:
            o = c = (top_p + bot_p) / 2.0  # doji: body too thin to tell open from close
        elif color > 0:
            o, c = bot_p, top_p
        else:
            o, c = top_p, bot_p
        rows_out.append((o, hi_p, lo_p, c))
        boxes.append((a, b, int(high_y), int(low_y)))
        colors.append(color)

    ohlc = np.array(rows_out, dtype=float).reshape(-1, 4)
    colors = np.array(colors)
    if drop_last and len(ohlc):
        ohlc, boxes, colors = ohlc[:-1], boxes[:-1], colors[:-1]
    return Extraction(ohlc, boxes, colors, img.size)
