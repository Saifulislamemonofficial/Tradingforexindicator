"""Render candlestick charts from real OHLC data, in the style of a broker web terminal.

Used to test the screenshot pipeline end to end: the chart is drawn from real
bars, so the true next candle is known and the vision step can be scored.
Theme, size, candle count and JPEG noise are varied so the extractor is not
tuned to one exact picture.
"""
from __future__ import annotations

import io
from dataclasses import dataclass

import numpy as np
from PIL import Image, ImageDraw, ImageFont

THEMES = [
    # background, grid, bull, bear, text
    ((30, 34, 48), (48, 53, 70), (13, 175, 89), (255, 69, 96), (150, 156, 175)),
    ((19, 23, 34), (36, 41, 56), (38, 166, 154), (239, 83, 80), (130, 136, 150)),
    ((255, 255, 255), (230, 232, 236), (8, 153, 129), (242, 54, 69), (90, 90, 100)),
    ((22, 26, 37), (40, 44, 58), (0, 200, 120), (230, 60, 60), (140, 140, 160)),
]


@dataclass
class RenderSpec:
    width: int = 1000
    height: int = 560
    theme: int = 0
    jpeg_quality: int | None = 85
    axis_width: int = 70
    price_line: bool = True


def render(ohlc: np.ndarray, spec: RenderSpec = RenderSpec()) -> Image.Image:
    ohlc = np.asarray(ohlc, dtype=float)
    bg, grid, bull, bear, text = THEMES[spec.theme % len(THEMES)]
    W, H = spec.width, spec.height
    img = Image.new("RGB", (W, H), bg)
    d = ImageDraw.Draw(img)
    font = ImageFont.load_default()

    plot_w = W - spec.axis_width
    top, bottom = 30, H - 40
    lo, hi = ohlc[:, 2].min(), ohlc[:, 1].max()
    pad = (hi - lo) * 0.08 or 1e-6
    lo, hi = lo - pad, hi + pad

    def y(p):
        return bottom - (p - lo) / (hi - lo) * (bottom - top)

    for gy in np.linspace(top, bottom, 7):
        d.line([(0, gy), (plot_w, gy)], fill=grid, width=1)
        price = lo + (bottom - gy) / (bottom - top) * (hi - lo)
        d.text((plot_w + 6, gy - 6), f"{price:.5g}", fill=text, font=font)
    n = len(ohlc)
    step = (plot_w - 40) / n
    for gx in np.arange(20, plot_w, step * 8):
        d.line([(gx, top), (gx, bottom)], fill=grid, width=1)

    body_w = max(3, int(step * 0.62))
    wick_w = 1 if body_w < 9 else 2
    for i, (o, h, l, c) in enumerate(ohlc):
        cx = int(20 + step * i + step / 2)
        col = bull if c >= o else bear
        d.line([(cx, y(h)), (cx, y(l))], fill=col, width=wick_w)
        y0, y1 = sorted((y(o), y(c)))
        if y1 - y0 < 1:
            y1 = y0 + 1
        d.rectangle([cx - body_w // 2, y0, cx - body_w // 2 + body_w - 1, y1], fill=col)

    if spec.price_line:
        py = y(ohlc[-1, 3])
        for x0 in range(0, plot_w, 10):
            d.line([(x0, py), (x0 + 5, py)], fill=text, width=1)

    if spec.jpeg_quality:
        buf = io.BytesIO()
        img.save(buf, "JPEG", quality=spec.jpeg_quality)
        buf.seek(0)
        img = Image.open(buf).convert("RGB")
    return img
