import gzip
import struct

import numpy as np
import pandas as pd
import pytest

from candlepred import data, features, predictors, render, stats, vision


def _bars(n=120, seed=0):
    """Deterministic test bars (a fixed sine-plus-steps path, not market data)."""
    t = np.arange(n)
    close = 1.10 + 0.002 * np.sin(t / 5.0) + 0.0005 * ((t * 7) % 5 - 2)
    open_ = np.r_[close[0], close[:-1]]
    high = np.maximum(open_, close) + 0.0003
    low = np.minimum(open_, close) - 0.0003
    return np.c_[open_, high, low, close]


# ---------- statistics ----------

def test_wilson_matches_reference():
    lo, hi = stats.wilson(55, 100)
    assert lo == pytest.approx(0.4524, abs=1e-3)
    assert hi == pytest.approx(0.6438, abs=1e-3)


def test_breakeven_winrate():
    assert stats.breakeven_winrate(0.80) == pytest.approx(0.5556, abs=1e-4)
    assert stats.breakeven_winrate(1.0) == pytest.approx(0.5)


def test_score_excludes_doji_and_no_trade():
    sig = np.array([1, -1, 0, 1, 1])
    tgt = np.array([1, 1, 1, 0, -1])
    s = stats.score(sig, tgt)
    assert s.n_trades == 3 and s.hits == 1 and s.n_doji == 1
    assert s.coverage == pytest.approx(0.8)


def test_holm_is_monotone_and_capped():
    adj = stats.holm([0.01, 0.04, 0.03, float("nan")])
    assert adj[0] == pytest.approx(0.03)
    assert adj[2] == pytest.approx(0.06)
    assert adj[1] == pytest.approx(0.06)
    assert np.isnan(adj[3])


# ---------- features ----------

def test_features_have_no_lookahead():
    a = _bars()
    b = a.copy()
    b[100:] *= 1.05  # change the future
    fa, fb = features.compute(a), features.compute(b)
    pd.testing.assert_frame_equal(fa.iloc[:100], fb.iloc[:100])


def test_features_are_scale_invariant():
    a = _bars()
    b = a * 1000 + 0  # same shape, different price units (like pixels)
    fa, fb = features.compute(a), features.compute(b)
    np.testing.assert_allclose(fa.dropna().to_numpy(), fb.dropna().to_numpy(), rtol=1e-6, atol=1e-9)


def test_next_direction_and_streak():
    ohlc = np.array([[1, 2, 0.5, 1.5], [1.5, 2, 1, 1.2], [1.2, 1.3, 1, 1.2], [1.2, 2, 1, 1.9]])
    assert features.next_direction(ohlc).tolist() == [-1, 0, 1, 0]
    assert features._signed_streak(np.array([1, 1, -1, -1, -1, 0, 1])).tolist() == [1, 2, -1, -2, -3, 0, 1]


# ---------- predictors ----------

def test_persistence_and_reversal_are_opposites():
    X = features.compute(_bars()).dropna()
    s1, _ = predictors.Persistence().predict(X)
    s2, _ = predictors.Reversal().predict(X)
    assert np.all(s1 == -s2)


def test_coin_flip_is_reproducible():
    X = features.compute(_bars()).dropna()
    a, _ = predictors.CoinFlip(7).predict(X)
    b, _ = predictors.CoinFlip(7).predict(X)
    assert np.array_equal(a, b) and set(np.unique(a)) <= {-1.0, 1.0}


def test_model_trains_and_respects_confidence_threshold():
    ohlc = np.tile(_bars(), (5, 1))
    X = features.compute(ohlc)
    y = features.next_direction(ohlc)
    m = X.notna().all(axis=1).to_numpy()
    p = predictors.boosting(0.6).fit(X[m], y[m])
    sig, conf = p.predict(X[m])
    assert np.all((sig == 0) == (conf < 0.6))


# ---------- data ----------

def test_read_hst_roundtrip(tmp_path):
    header = struct.pack("<i", 401) + b"\0" * 144
    rec = np.zeros(3, dtype=data.HST_DTYPE)
    rec["t"] = [1609711200, 1609711265, 1609711320]
    rec["o"] = [1.0, 1.1, 1.2]; rec["h"] = [1.2, 1.2, 1.3]
    rec["l"] = [0.9, 1.0, 1.1]; rec["c"] = [1.1, 1.15, 1.25]
    f = tmp_path / "X1.hst.gz"
    f.write_bytes(gzip.compress(header + rec.tobytes()))
    df = data.load(f)
    assert len(df) == 3
    assert str(df.index[1]) == "2021-01-03 22:01:00"  # floored to the minute
    assert df["close"].tolist() == [1.1, 1.15, 1.25]


def test_clean_drops_impossible_bars():
    df = pd.DataFrame({"open": [1.0, 1.0], "high": [1.1, 0.9], "low": [0.9, 0.8], "close": [1.05, 1.0]},
                      index=pd.to_datetime(["2021-01-01 00:00", "2021-01-01 00:01"]))
    assert len(data._clean(df)) == 1


def test_resample_to_5min():
    idx = pd.date_range("2021-01-01", periods=10, freq="1min")
    df = pd.DataFrame({"open": np.arange(10.0), "high": np.arange(10.0) + 1,
                       "low": np.arange(10.0) - 1, "close": np.arange(10.0) + 0.5}, index=idx)
    r = data.resample(df, "5min")
    assert r.iloc[0].tolist() == [0.0, 5.0, -1.0, 4.5]


# ---------- vision ----------

@pytest.mark.parametrize("theme", range(len(render.THEMES)))
def test_vision_recovers_rendered_candles(theme):
    ohlc = _bars(60)
    img = render.render(ohlc, render.RenderSpec(theme=theme, jpeg_quality=80))
    ex = vision.extract(img)
    assert len(ex.ohlc) == 60
    true_col = np.where(ohlc[:, 3] >= ohlc[:, 0], 1, -1)
    assert (ex.colors == true_col).mean() == 1.0
    # shapes match after normalising both to the window range
    def norm(a):
        return (a - a[:, 2].min()) / (a[:, 1].max() - a[:, 2].min())
    assert np.abs(norm(ex.ohlc) - norm(ohlc)).mean() < 0.02


def test_vision_drop_last():
    ohlc = _bars(40)
    img = render.render(ohlc, render.RenderSpec(jpeg_quality=None))
    assert len(vision.extract(img, drop_last=True).ohlc) == 39


def test_vision_blank_image():
    from PIL import Image
    ex = vision.extract(Image.new("RGB", (300, 200), (20, 20, 30)))
    assert len(ex.ohlc) == 0
