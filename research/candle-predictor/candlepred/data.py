"""Loading real historical OHLC data.

Supported inputs:
  * MetaTrader 4 history files (``*.hst`` / ``*.hst.gz``, format 401), as published
    by the FX-Data project (Dukascopy ticks aggregated to M1).
  * Plain CSV with columns ``t,open,high,low,close`` (``t`` parseable as a datetime).
    This is also the format of ``python -m candlepred ticks-to-m1``.

Everything is returned as a pandas DataFrame indexed by UTC minute with float
columns open/high/low/close. No synthetic or random data is ever produced here.
"""
from __future__ import annotations

import gzip
import struct
from pathlib import Path

import numpy as np
import pandas as pd

HST_HEADER = 148
HST_DTYPE = np.dtype([
    ("t", "<i8"), ("o", "<f8"), ("h", "<f8"), ("l", "<f8"), ("c", "<f8"),
    ("v", "<i8"), ("s", "<i4"), ("rv", "<i8"),
])

COLS = ["open", "high", "low", "close"]


def read_hst(path: str | Path) -> pd.DataFrame:
    path = Path(path)
    raw = gzip.open(path).read() if path.suffix == ".gz" else path.read_bytes()
    version = struct.unpack("<i", raw[:4])[0]
    if version != 401:
        raise ValueError(f"Unsupported HST version {version} in {path}")
    rec = np.frombuffer(raw[HST_HEADER:], dtype=HST_DTYPE)
    df = pd.DataFrame({
        "open": rec["o"], "high": rec["h"], "low": rec["l"], "close": rec["c"],
    }, index=pd.to_datetime(rec["t"], unit="s").floor("min"))
    df.index.name = "t"
    return _clean(df)


def read_csv(path: str | Path) -> pd.DataFrame:
    df = pd.read_csv(path)
    tcol = df.columns[0]
    df[tcol] = pd.to_datetime(df[tcol])
    df = df.set_index(tcol)
    df.index.name = "t"
    df.columns = [c.lower() for c in df.columns]
    return _clean(df[COLS].astype(float))


def load(path: str | Path) -> pd.DataFrame:
    p = str(path)
    if p.endswith(".hst") or p.endswith(".hst.gz"):
        return read_hst(path)
    return read_csv(path)


def _clean(df: pd.DataFrame) -> pd.DataFrame:
    df = df.sort_index()
    df = df[~df.index.duplicated(keep="last")]
    ok = (
        np.isfinite(df[COLS]).all(axis=1)
        & (df["high"] >= df[["open", "close"]].max(axis=1))
        & (df["low"] <= df[["open", "close"]].min(axis=1))
        & (df["low"] > 0)
    )
    return df[ok]


def resample(df: pd.DataFrame, rule: str) -> pd.DataFrame:
    """Aggregate M1 bars to a larger timeframe ("5min", "15min", "1h")."""
    if rule in ("1min", "M1"):
        return df
    out = df.resample(rule, label="left", closed="left").agg(
        {"open": "first", "high": "max", "low": "min", "close": "last"}
    )
    return out.dropna()


def ticks_to_m1(tick_files: list[Path], price_scale: float = 1.0) -> pd.DataFrame:
    """Build M1 bars from Dukascopy-style tick CSVs (``time,bid,ask,...``, no header)."""
    parts = []
    for f in sorted(tick_files):
        d = pd.read_csv(f, header=None, usecols=[0, 1], names=["t", "bid"])
        if d.empty:
            continue
        d["t"] = pd.to_datetime(d["t"], format="%Y.%m.%d %H:%M:%S.%f")
        s = d.set_index("t")["bid"] * price_scale
        parts.append(s.resample("1min").ohlc().dropna())
    m = pd.concat(parts)
    m.index.name = "t"
    return _clean(m)
