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
        self.last_deal_at = last_deal_at

    def status(self):
        return {"last_deal_at": self.last_deal_at, "sync_requested": False}

    def push(self, body):
        self.pushed.append(body)
        return {"status": "success"}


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

    def test_no_order_functions_in_source(self):
        source = Path(tb.__file__).read_text(encoding="utf-8")
        for forbidden in ("order_send", "order_check", "Buy(", "Sell(", "PositionClose"):
            self.assertNotIn(forbidden, source)


if __name__ == "__main__":
    unittest.main()
