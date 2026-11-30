import sys
import unittest
from pathlib import Path
from types import SimpleNamespace

sys.path.insert(0, str(Path(__file__).resolve().parents[1]))

import tradepilot_bridge as tb  # noqa: E402


def deal(**kw):
    base = dict(ticket=1001, order=2001, position_id=5001, symbol="XAUUSDm", type=0, entry=0,
                volume=0.2, price=2650.12, profit=0.0, commission=-1.4, swap=0.0, fee=0.0,
                magic=0, comment="", time=1795168800, time_msc=1795168800123, sl=2645.0, tp=0.0)
    base.update(kw)
    return SimpleNamespace(**base)


class FakeApi:
    def __init__(self, last_deal_at=None):
        self.pushed = []
        self.candles = []
        self.last_deal_at = last_deal_at

    def status(self):
        return {"last_deal_at": self.last_deal_at, "sync_requested": False}

    def push(self, body):
        self.pushed.append(body)
        return {"status": "success"}

    def push_candles(self, body):
        self.candles.append(body)
        return {"series": []}


class FakeMt5:
    def __init__(self, login=81234567, deals=(), positions=()):
        self.login = login
        self._deals = deals
        self._positions = positions
        self.calls = []

    def account_info(self):
        return SimpleNamespace(login=self.login, server="Exness-MT5Real8", currency="USD",
                               balance=10250.75, equity=10301.2, leverage=500)

    def history_deals_get(self, date_from, date_to):
        self.calls.append(("history_deals_get", date_from, date_to))
        return self._deals

    def positions_get(self):
        return self._positions

    def symbol_select(self, symbol, enable):
        return True

    def symbol_info_tick(self, symbol):
        return None

    def last_error(self):
        return (0, "ok")

    TIMEFRAME_H1 = 16385
    TIMEFRAME_D1 = 16408

    def symbol_info(self, symbol):
        return SimpleNamespace(digits=2 if symbol.startswith("XAU") else 5)

    def copy_rates_from_pos(self, symbol, timeframe, start, count):
        self.calls.append(("copy_rates_from_pos", symbol, timeframe, start, count))
        return [
            {"time": 1795168800, "open": 2650.1, "high": 2655.0, "low": 2648.3, "close": 2652.7, "tick_volume": 1500},
            {"time": 1795172400, "open": 2652.7, "high": 2653.9, "low": 2649.95, "close": 2651.05, "tick_volume": 1320},
        ]


class MappingTest(unittest.TestCase):
    def test_dec_avoids_float_noise(self):
        self.assertEqual(tb.dec(0.1 + 0.2, 2), "0.30")
        self.assertEqual(tb.dec(1.09199, 8), "1.09199000")
        self.assertEqual(tb.dec(-1.005, 2), "-1.01")  # str(-1.005) is exact text, half up
        self.assertEqual(tb.dec(None, 2), "0.00")

    def test_deal_payload(self):
        p = tb.deal_to_payload(deal())
        self.assertEqual(p["ticket"], "1001")
        self.assertEqual(p["position_id"], "5001")
        self.assertEqual(p["type"], "buy")
        self.assertEqual(p["entry"], "in")
        self.assertEqual(p["volume"], "0.2000")
        self.assertEqual(p["price"], "2650.12000000")
        self.assertEqual(p["commission"], "-1.40")
        self.assertEqual(p["sl"], "2645.00000000")
        self.assertNotIn("tp", p)  # 0 means no take profit
        self.assertEqual(p["time_msc"], 1795168800123)

    def test_deal_types_and_entries(self):
        self.assertEqual(tb.deal_to_payload(deal(type=1, entry=1))["type"], "sell")
        self.assertEqual(tb.deal_to_payload(deal(type=1, entry=1))["entry"], "out")
        self.assertEqual(tb.deal_to_payload(deal(type=2, entry=0))["type"], "balance")
        self.assertEqual(tb.deal_to_payload(deal(type=8))["type"], "commission")
        self.assertEqual(tb.deal_to_payload(deal(type=99))["type"], "other")
        self.assertEqual(tb.deal_to_payload(deal(entry=3))["entry"], "out_by")

    def test_position_payload(self):
        pos = SimpleNamespace(ticket=9555, identifier=9001, symbol="EURUSD", type=1, volume=1.0, price_open=1.095, sl=1.1, tp=0.0, time=1795168800)
        p = tb.position_to_payload(pos)
        self.assertEqual(p["ticket"], "9001")
        self.assertEqual(p["type"], "sell")
        self.assertEqual(p["sl"], "1.10000000")
        self.assertIsNone(p["tp"])

    def test_utc_offset_estimate(self):
        now = 1795168800.0
        self.assertEqual(tb.estimate_utc_offset(int(now + 7200 - 3), now), 7200)  # XM-style GMT+2
        self.assertEqual(tb.estimate_utc_offset(int(now - 1), now), 0)  # Exness GMT+0
        self.assertEqual(tb.estimate_utc_offset(int(now + 10800 + 20), now), 10800)
        self.assertIsNone(tb.estimate_utc_offset(int(now - 2 * 86400 + 4000), now))  # stale weekend tick

    def test_https_required(self):
        self.assertEqual(tb.check_url("https://app.example.com/"), "https://app.example.com")
        with self.assertRaises(tb.BridgeError):
            tb.check_url("http://app.example.com")
        with self.assertRaises(tb.BridgeError):
            tb.check_url("http://example.com", allow_http=True)
        self.assertEqual(tb.check_url("http://127.0.0.1:8000", allow_http=True), "http://127.0.0.1:8000")

    def test_batches(self):
        self.assertEqual([len(b) for b in tb.batches(list(range(2500)), 1000)], [1000, 1000, 500])
        self.assertEqual(list(tb.batches([])), [[]])  # still one push for balance/positions


class SyncTest(unittest.TestCase):
    def cfg(self, **kw):
        return tb.Config(url="https://app.example.com", login="81234567", utc_offset_hours=0, **kw)

    def test_sync_pushes_account_deals_and_positions(self):
        api = FakeApi()
        mt5 = FakeMt5(deals=[deal(), deal(ticket=1002, type=1, entry=1, price=2662.5, profit=250.0)])
        tb.Bridge(mt5, api, self.cfg()).sync_once()

        self.assertEqual(len(api.pushed), 1)
        body = api.pushed[0]
        self.assertEqual(body["account"]["login"], "81234567")
        self.assertEqual(body["account"]["balance"], "10250.75")
        self.assertEqual(body["account"]["utc_offset_seconds"], 0)
        self.assertEqual([d["ticket"] for d in body["deals"]], ["1001", "1002"])
        self.assertEqual(body["positions"], [])
        self.assertEqual(body["bridge"]["type"], "python")

    def test_wrong_terminal_account_is_refused(self):
        with self.assertRaises(tb.BridgeError):
            tb.Bridge(FakeMt5(login=99999999), FakeApi(), self.cfg()).sync_once()

    def test_resumes_from_last_deal_with_overlap(self):
        mt5 = FakeMt5()
        tb.Bridge(mt5, FakeApi(last_deal_at="2026-11-20T10:00:00+00:00"), self.cfg()).sync_once()
        _, date_from, _ = mt5.calls[0]
        self.assertEqual(date_from.isoformat(), "2026-11-18T10:00:00")

    def test_rates_to_candles(self):
        candles = tb.rates_to_candles([{"time": 1795168800, "open": 1.1, "high": 1.100250000001, "low": 1.0999, "close": 1.10012, "tick_volume": 7}], 5)
        self.assertEqual(candles, [{"time": 1795168800, "open": "1.10000", "high": "1.10025", "low": "1.09990", "close": "1.10012", "tick_volume": 7}])

    def test_market_data_sends_closed_candles_for_chosen_series(self):
        api, mt5 = FakeApi(), FakeMt5()
        status = {"market_data": {"symbols": ["XAUUSDm"], "timeframes": ["H1", "D1", "X9"], "candles": 300, "interval_seconds": 300}}
        bridge = tb.Bridge(mt5, api, self.cfg())

        self.assertEqual(bridge.sync_market_data(status), 2)
        body = api.candles[0]
        self.assertEqual(body["utc_offset_seconds"], 0)
        self.assertEqual([(s["symbol"], s["timeframe"]) for s in body["series"]], [("XAUUSDm", "H1"), ("XAUUSDm", "D1")])
        self.assertEqual(body["series"][0]["candles"][1]["low"], "2649.95")
        # Position 1 = the forming candle is skipped.
        self.assertEqual([c[3] for c in mt5.calls if c[0] == "copy_rates_from_pos"], [1, 1])
        # Not again before the interval passes.
        self.assertEqual(bridge.sync_market_data(status), 0)

    def test_market_data_skipped_without_watchlist(self):
        api = FakeApi()
        self.assertEqual(tb.Bridge(FakeMt5(), api, self.cfg()).sync_market_data({"market_data": {"symbols": [], "timeframes": ["H1"]}}), 0)
        self.assertEqual(api.candles, [])

    def test_no_order_functions_in_source(self):
        source = Path(tb.__file__).read_text(encoding="utf-8")
        for forbidden in ("order_send", "order_check", "Buy(", "Sell(", "PositionClose"):
            self.assertNotIn(forbidden, source)


if __name__ == "__main__":
    unittest.main()
