"""Next-candle direction predictors.

Each predictor maps a feature frame (see ``features.compute``) to two arrays:
  * ``signal``: +1 (call / bullish), -1 (put / bearish) or 0 (no trade)
  * ``confidence``: the predictor's own probability for its call, 0.5..1.0

Rule predictors need no training. Model predictors are fitted on an earlier
time period only and then evaluated on a later one.
"""
from __future__ import annotations

from dataclasses import dataclass, field

import numpy as np
import pandas as pd
from sklearn.ensemble import HistGradientBoostingClassifier
from sklearn.linear_model import LogisticRegression
from sklearn.pipeline import make_pipeline
from sklearn.preprocessing import StandardScaler


def _sign(x: pd.Series) -> np.ndarray:
    return np.sign(np.nan_to_num(x.to_numpy(dtype=float)))


@dataclass
class Predictor:
    name: str
    description: str
    trainable: bool = False

    def fit(self, X: pd.DataFrame, y: np.ndarray) -> "Predictor":
        return self

    def predict(self, X: pd.DataFrame) -> tuple[np.ndarray, np.ndarray]:
        raise NotImplementedError


class CoinFlip(Predictor):
    def __init__(self, seed: int = 12345):
        super().__init__("coin_flip", "Random up/down with a fixed seed (pure chance baseline)")
        self.seed = seed

    def predict(self, X):
        rng = np.random.default_rng(self.seed)
        sig = rng.choice([-1.0, 1.0], size=len(X))
        return sig, np.full(len(X), 0.5)


class AlwaysUp(Predictor):
    def __init__(self):
        super().__init__("always_up", "Always predicts a bullish candle")

    def predict(self, X):
        return np.ones(len(X)), np.full(len(X), 0.5)


class Persistence(Predictor):
    def __init__(self):
        super().__init__("same_as_last", "Next candle has the same colour as the last one")

    def predict(self, X):
        return _sign(X["body_0"]), np.full(len(X), 0.5)


class Reversal(Predictor):
    def __init__(self):
        super().__init__("opposite_of_last", "Next candle has the opposite colour of the last one")

    def predict(self, X):
        return -_sign(X["body_0"]), np.full(len(X), 0.5)


class StreakReversal(Predictor):
    def __init__(self, k: int = 3):
        super().__init__(f"streak{k}_reversal",
                         f"After {k}+ same-coloured candles, bet on the opposite colour; otherwise no trade")
        self.k = k

    def predict(self, X):
        s = X["streak"].to_numpy(dtype=float)
        sig = np.where(s >= self.k, -1.0, np.where(s <= -self.k, 1.0, 0.0))
        return sig, np.full(len(X), 0.5)


class Engulfing(Predictor):
    def __init__(self):
        super().__init__("engulfing", "Bullish/bearish engulfing pattern on the last two candles; otherwise no trade")

    def predict(self, X):
        b0 = X["body_0"].to_numpy(dtype=float)
        b1 = X["body_1"].to_numpy(dtype=float)
        bull = (b0 > 0) & (b1 < 0) & (np.abs(b0) > np.abs(b1))
        bear = (b0 < 0) & (b1 > 0) & (np.abs(b0) > np.abs(b1))
        return np.where(bull, 1.0, np.where(bear, -1.0, 0.0)), np.full(len(X), 0.5)


class PinBar(Predictor):
    def __init__(self):
        super().__init__("pin_bar", "Long lower wick (hammer) -> up, long upper wick (shooting star) -> down; otherwise no trade")

    def predict(self, X):
        b = np.abs(X["body_0"].to_numpy(dtype=float))
        up = X["upw_0"].to_numpy(dtype=float)
        lo = X["low_0"].to_numpy(dtype=float)
        r = X["range_0"].to_numpy(dtype=float)
        valid = r > 0
        hammer = valid & (lo > 2 * b) & (lo > 0.6 * r)
        star = valid & (up > 2 * b) & (up > 0.6 * r)
        return np.where(hammer, 1.0, np.where(star, -1.0, 0.0)), np.full(len(X), 0.5)


class RsiExtreme(Predictor):
    def __init__(self):
        super().__init__("rsi_30_70", "RSI(14) below 30 -> up, above 70 -> down; otherwise no trade")

    def predict(self, X):
        r = X["rsi_14"].to_numpy(dtype=float) + 0.5
        return np.where(r < 0.30, 1.0, np.where(r > 0.70, -1.0, 0.0)), np.full(len(X), 0.5)


class SmaTrend(Predictor):
    def __init__(self):
        super().__init__("sma20_trend", "Close above 20-candle average -> up, below -> down")

    def predict(self, X):
        return _sign(X["dist_sma20"]), np.full(len(X), 0.5)


class _Model(Predictor):
    def __init__(self, name, description, model, min_conf: float = 0.5):
        super().__init__(name, description, trainable=True)
        self.model = model
        self.min_conf = min_conf
        self.columns: list[str] = []

    def fit(self, X, y):
        m = (y != 0) & X.notna().all(axis=1).to_numpy()
        self.columns = list(X.columns)
        self.model.fit(X.loc[m, self.columns].to_numpy(), (y[m] > 0).astype(int))
        return self

    def predict(self, X):
        p_up = self.model.predict_proba(X[self.columns].to_numpy())[:, 1]
        sig = np.where(p_up >= 0.5, 1.0, -1.0)
        conf = np.maximum(p_up, 1 - p_up)
        sig = np.where(conf >= self.min_conf, sig, 0.0)
        return sig, conf


def logistic(min_conf: float = 0.5) -> _Model:
    tag = "" if min_conf <= 0.5 else f"_conf{int(min_conf * 100)}"
    return _Model(
        f"logistic{tag}",
        "Logistic regression on 20 candle features" + (f", trades only when confidence >= {min_conf:.0%}" if tag else ""),
        make_pipeline(StandardScaler(), LogisticRegression(C=0.1, max_iter=500)),
        min_conf,
    )


def boosting(min_conf: float = 0.5) -> _Model:
    tag = "" if min_conf <= 0.5 else f"_conf{int(min_conf * 100)}"
    return _Model(
        f"gboost{tag}",
        "Gradient-boosted trees on 20 candle features" + (f", trades only when confidence >= {min_conf:.0%}" if tag else ""),
        HistGradientBoostingClassifier(max_iter=200, learning_rate=0.05, max_leaf_nodes=31,
                                       l2_regularization=1.0, random_state=0),
        min_conf,
    )


def rule_predictors() -> list[Predictor]:
    return [CoinFlip(), AlwaysUp(), Persistence(), Reversal(), StreakReversal(3),
            Engulfing(), PinBar(), RsiExtreme(), SmaTrend()]


def model_predictors() -> list[Predictor]:
    return [logistic(), boosting(), boosting(0.55), boosting(0.60)]


BASELINES = {"coin_flip", "always_up", "same_as_last"}
