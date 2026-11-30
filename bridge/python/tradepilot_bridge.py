#!/usr/bin/env python3
"""
TradePilot MT5 bridge (read-only).

Runs on Windows next to a MetaTrader 5 terminal that YOU have logged in to.
It reads balance, equity, open positions and deal history with the official
MetaTrader5 Python package and sends them to TradePilot over HTTPS. For
market analysis it also sends closed OHLC candles of the symbols and
timeframes you choose in TradePilot (Market Analysis page).

Safety by design:
  * It never asks for, reads or stores your MT5 password. The terminal must
    already be logged in.
  * It contains no trading functions: nothing that can place, modify
    or close trades.
  * The bridge token is stored in Windows Credential Manager (via `keyring`),
    never in the config file. It only lets this bridge push data for one
    trading account, and you can revoke it in TradePilot at any time.

Usage:
  python tradepilot_bridge.py setup         # first-time setup (URL, login, token)
  python tradepilot_bridge.py run           # keep syncing (leave running)
  python tradepilot_bridge.py once          # one sync, then exit
  python tradepilot_bridge.py forget-token  # remove the stored token
"""

from __future__ import annotations

import argparse
import configparser
import getpass
import logging
import os
import sys
import time
from dataclasses import dataclass
from datetime import datetime, timedelta, timezone
from decimal import ROUND_HALF_UP, Decimal
from pathlib import Path
from typing import Any, Iterable
from urllib.parse import urlparse

VERSION = "1.1.0"
KEYRING_SERVICE = "TradePilot MT5 Bridge"
CONFIG_FILE = Path(__file__).with_name("config.ini")
BATCH_SIZE = 1000
HISTORY_OVERLAP = timedelta(days=2)

# MetaTrader 5 ENUM_DEAL_TYPE and ENUM_DEAL_ENTRY values.
DEAL_TYPES = {
    0: "buy", 1: "sell", 2: "balance", 3: "credit", 4: "charge", 5: "correction", 6: "bonus",
    7: "commission", 8: "commission", 9: "commission", 10: "commission", 11: "commission",
}
DEAL_ENTRIES = {0: "in", 1: "out", 2: "inout", 3: "out_by"}
POSITION_TYPES = {0: "buy", 1: "sell"}
# Timeframe names used by TradePilot -> MetaTrader5 package constants.
TIMEFRAMES = {
    "M5": "TIMEFRAME_M5", "M15": "TIMEFRAME_M15", "M30": "TIMEFRAME_M30",
    "H1": "TIMEFRAME_H1", "H4": "TIMEFRAME_H4", "D1": "TIMEFRAME_D1", "W1": "TIMEFRAME_W1",
}
MAX_SERIES_PER_PUSH = 20

log = logging.getLogger("tradepilot")


class BridgeError(Exception):
    """A problem the user can fix (terminal not logged in, wrong account...)."""


# --------------------------------------------------------------------------
# Pure mapping helpers (unit tested without MetaTrader 5)
# --------------------------------------------------------------------------

def dec(value: Any, places: int) -> str:
    """Float from MT5 -> fixed decimal string, without binary float noise."""
    quantum = Decimal(1).scaleb(-places)
    return str(Decimal(str(value if value is not None else 0)).quantize(quantum, rounding=ROUND_HALF_UP))


def deal_to_payload(deal: Any) -> dict[str, Any]:
    payload = {
        "ticket": str(deal.ticket),
        "order": str(deal.order),
        "position_id": str(deal.position_id),
        "symbol": deal.symbol,
        "type": DEAL_TYPES.get(int(deal.type), "other"),
        "entry": DEAL_ENTRIES.get(int(deal.entry), "none"),
        "volume": dec(deal.volume, 4),
        "price": dec(deal.price, 8),
        "profit": dec(deal.profit, 2),
        "commission": dec(deal.commission, 2),
        "swap": dec(deal.swap, 2),
        "fee": dec(getattr(deal, "fee", 0), 2),
        "magic": str(deal.magic),
        "comment": (deal.comment or "")[:255],
        "time": int(deal.time),
        "time_msc": int(getattr(deal, "time_msc", 0)) or None,
    }
    # Newer terminals report the SL/TP active when the deal was executed.
    for key in ("sl", "tp"):
        value = getattr(deal, key, None)
        if value:
            payload[key] = dec(value, 8)
    if payload["time_msc"] is None:
        del payload["time_msc"]
    return payload


def position_to_payload(position: Any) -> dict[str, Any]:
    return {
        # The position identifier is what deals reference as position_id.
        "ticket": str(getattr(position, "identifier", None) or position.ticket),
        "symbol": position.symbol,
        "type": POSITION_TYPES.get(int(position.type), "buy"),
        "volume": dec(position.volume, 4),
        "price_open": dec(position.price_open, 8),
        "sl": dec(position.sl, 8) if position.sl else None,
        "tp": dec(position.tp, 8) if position.tp else None,
        "time": int(position.time),
    }


def account_to_payload(info: Any, utc_offset_seconds: int) -> dict[str, Any]:
    return {
        "login": str(info.login),
        "server": info.server,
        "currency": info.currency,
        "balance": dec(info.balance, 2),
        "equity": dec(info.equity, 2),
        "leverage": int(info.leverage) if info.leverage else None,
        "utc_offset_seconds": int(utc_offset_seconds),
    }


def estimate_utc_offset(server_time: int, utc_now: float, max_tick_age: int = 1800) -> int | None:
    """
    MT5 reports times in trade-server time. The offset is the difference
    between a fresh tick's server time and real UTC, rounded to 30 minutes.
    Returns None when the tick is too old (market closed) to be trusted.
    """
    diff = server_time - utc_now
    offset = int(round(diff / 1800.0)) * 1800
    age = abs(diff - offset)
    if age > max_tick_age or abs(offset) > 14 * 3600:
        return None
    return offset


def rates_to_candles(rates: Iterable[Any], digits: int) -> list[dict[str, Any]]:
    """MT5 rates (copy_rates_from_pos rows) -> candle payloads. Times stay in server time."""
    places = max(0, min(int(digits), 10))
    candles = []
    for rate in rates:
        candles.append({
            "time": int(rate["time"]),
            "open": dec(rate["open"], places),
            "high": dec(rate["high"], places),
            "low": dec(rate["low"], places),
            "close": dec(rate["close"], places),
            "tick_volume": int(rate["tick_volume"]),
        })
    return candles


def batches(items: list[dict[str, Any]], size: int = BATCH_SIZE) -> Iterable[list[dict[str, Any]]]:
    for start in range(0, max(len(items), 1), size):
        yield items[start:start + size]


def check_url(url: str, allow_http: bool = False) -> str:
    parsed = urlparse(url.strip())
    local = parsed.hostname in ("localhost", "127.0.0.1")
    if parsed.scheme != "https" and not (allow_http and local and parsed.scheme == "http"):
        raise BridgeError("The TradePilot URL must start with https:// (plain http is only allowed for localhost with --allow-http).")
    if not parsed.hostname:
        raise BridgeError("Invalid TradePilot URL.")
    return url.strip().rstrip("/")


# --------------------------------------------------------------------------
# Configuration and secret storage
# --------------------------------------------------------------------------

@dataclass
class Config:
    url: str
    login: str
    interval_seconds: int = 60
    poll_seconds: int = 30
    history_days: int = 365
    utc_offset_hours: float | None = None
    offset_symbol: str = "EURUSD"
    terminal_path: str | None = None
    allow_http: bool = False

    @classmethod
    def load(cls, path: Path = CONFIG_FILE) -> "Config":
        if not path.exists():
            raise BridgeError(f"No config found at {path}. Run: python {Path(__file__).name} setup")
        parser = configparser.ConfigParser()
        parser.read(path, encoding="utf-8")
        s = parser["tradepilot"]
        offset = s.get("utc_offset_hours", "").strip()
        return cls(
            url=s.get("url", ""),
            login=s.get("login", "").strip(),
            interval_seconds=max(30, s.getint("interval_seconds", 60)),
            poll_seconds=max(10, s.getint("poll_seconds", 30)),
            history_days=max(1, s.getint("history_days", 365)),
            utc_offset_hours=float(offset) if offset else None,
            offset_symbol=s.get("offset_symbol", "EURUSD").strip() or "EURUSD",
            terminal_path=s.get("terminal_path", "").strip() or None,
            allow_http=s.getboolean("allow_http", False),
        )

    def save(self, path: Path = CONFIG_FILE) -> None:
        parser = configparser.ConfigParser()
        parser["tradepilot"] = {
            "url": self.url,
            "login": self.login,
            "interval_seconds": str(self.interval_seconds),
            "poll_seconds": str(self.poll_seconds),
            "history_days": str(self.history_days),
            "utc_offset_hours": "" if self.utc_offset_hours is None else str(self.utc_offset_hours),
            "offset_symbol": self.offset_symbol,
            "terminal_path": self.terminal_path or "",
            "allow_http": "true" if self.allow_http else "false",
        }
        with path.open("w", encoding="utf-8") as fh:
            fh.write("# TradePilot bridge settings. The token is NOT stored here (see Windows Credential Manager).\n")
            parser.write(fh)


def get_token(login: str) -> str:
    env = os.environ.get("TRADEPILOT_TOKEN")
    if env:
        return env.strip()
    try:
        import keyring  # Windows Credential Manager (DPAPI encrypted)
    except ImportError as exc:  # pragma: no cover - depends on install
        raise BridgeError("The 'keyring' package is missing. Run: pip install -r requirements.txt") from exc
    token = keyring.get_password(KEYRING_SERVICE, login)
    if not token:
        raise BridgeError("No bridge token stored. Run setup again or set TRADEPILOT_TOKEN.")
    return token


def store_token(login: str, token: str) -> None:
    import keyring

    keyring.set_password(KEYRING_SERVICE, login, token)


# --------------------------------------------------------------------------
# TradePilot API client
# --------------------------------------------------------------------------

class Api:
    def __init__(self, url: str, token: str, allow_http: bool = False):
        import requests

        self.root = check_url(url, allow_http)
        self.base = self.root + "/api/v1/sync"
        self.session = requests.Session()
        self.session.headers.update({
            "Authorization": f"Bearer {token}",
            "Accept": "application/json",
            "User-Agent": f"TradePilotBridge/{VERSION}",
        })

    def _check(self, response: Any) -> dict[str, Any]:
        if response.status_code == 401:
            raise BridgeError("TradePilot rejected the token (revoked or wrong). Reconnect the account and run setup again.")
        if response.status_code == 422:
            data = response.json()
            details = "; ".join(msg for msgs in data.get("errors", {}).values() for msg in msgs)
            raise BridgeError("TradePilot refused the data: " + (details or data.get("message", "")))
        if response.status_code == 429:
            raise BridgeError("Too many requests; slowing down.")
        response.raise_for_status()
        return response.json()

    def status(self) -> dict[str, Any]:
        return self._check(self.session.get(self.base + "/status", timeout=30))

    def push(self, body: dict[str, Any]) -> dict[str, Any]:
        return self._check(self.session.post(self.base, json=body, timeout=120))

    def push_candles(self, body: dict[str, Any]) -> dict[str, Any]:
        return self._check(self.session.post(self.root + "/api/v1/market/candles", json=body, timeout=120))

    def report_error(self, message: str) -> None:
        try:
            self.session.post(self.base + "/error", json={"message": message[:1000]}, timeout=30)
        except Exception:  # noqa: BLE001 - best effort
            pass


# --------------------------------------------------------------------------
# Sync
# --------------------------------------------------------------------------

def parse_iso(value: str | None) -> datetime | None:
    if not value:
        return None
    return datetime.fromisoformat(value.replace("Z", "+00:00"))


class Bridge:
    def __init__(self, mt5: Any, api: Api, cfg: Config):
        self.mt5 = mt5
        self.api = api
        self.cfg = cfg
        self.last_offset: int | None = None
        self.last_market_sync = 0.0

    def utc_offset(self, symbols: list[str]) -> int:
        if self.cfg.utc_offset_hours is not None:
            return int(self.cfg.utc_offset_hours * 3600)
        for symbol in symbols + [self.cfg.offset_symbol]:
            if not symbol:
                continue
            self.mt5.symbol_select(symbol, True)
            tick = self.mt5.symbol_info_tick(symbol)
            if tick is None:
                continue
            offset = estimate_utc_offset(int(tick.time), time.time())
            if offset is not None:
                self.last_offset = offset
                return offset
        if self.last_offset is not None:
            return self.last_offset
        raise BridgeError("Could not detect the broker server time zone (market closed?). Set utc_offset_hours in config.ini.")

    def sync_once(self, trigger: str = "auto") -> list[dict[str, Any]]:
        info = self.mt5.account_info()
        if info is None:
            raise BridgeError("MetaTrader 5 is not logged in to a trading account.")
        if str(info.login) != self.cfg.login:
            raise BridgeError(f"MetaTrader 5 is logged in to {info.login}, but this bridge is set up for {self.cfg.login}.")

        status = self.api.status()
        last_deal = parse_iso(status.get("last_deal_at"))
        now = datetime.now(timezone.utc)
        date_from = (last_deal - HISTORY_OVERLAP) if last_deal else now - timedelta(days=self.cfg.history_days)
        # Server time can be ahead of UTC, so look a little into the "future" too.
        deals = self.mt5.history_deals_get(date_from.replace(tzinfo=None), (now + timedelta(days=2)).replace(tzinfo=None))
        if deals is None:
            raise BridgeError(f"Could not read deal history: {self.mt5.last_error()}")
        positions = self.mt5.positions_get() or ()

        deal_items = [deal_to_payload(d) for d in deals]
        position_items = [position_to_payload(p) for p in positions]
        symbols = [p["symbol"] for p in position_items] + [d["symbol"] for d in deal_items[-5:] if d["symbol"]]
        account = account_to_payload(info, self.utc_offset(symbols))

        results = []
        chunks = list(batches(deal_items))
        for index, chunk in enumerate(chunks):
            body = {
                "trigger": trigger,
                "bridge": {"type": "python", "version": VERSION},
                "account": account,
                "deals": chunk,
            }
            if index == len(chunks) - 1:
                body["positions"] = position_items
            results.append(self.api.push(body))
        log.info("Synced %s deals, %s open positions", len(deal_items), len(position_items))
        return results

    def sync_market_data(self, status: dict[str, Any], force: bool = False) -> int:
        """Send closed candles for the symbols/timeframes chosen in TradePilot. Returns series sent."""
        market = status.get("market_data") or {}
        symbols = [s for s in market.get("symbols") or [] if s]
        timeframes = [t for t in market.get("timeframes") or [] if t in TIMEFRAMES]
        interval = max(60, int(market.get("interval_seconds") or 300))
        if not symbols or not timeframes:
            return 0
        if not force and time.time() - self.last_market_sync < interval:
            return 0

        count = max(50, min(int(market.get("candles") or 300), 1000))
        offset = self.utc_offset(symbols)
        series: list[dict[str, Any]] = []
        for symbol in symbols:
            if not self.mt5.symbol_select(symbol, True):
                log.warning("Symbol %s is not available in this terminal; check the name in Market Watch.", symbol)
                continue
            info = self.mt5.symbol_info(symbol)
            digits = int(getattr(info, "digits", 5)) if info is not None else 5
            for tf in timeframes:
                # Start at position 1: skip the candle that is still forming.
                rates = self.mt5.copy_rates_from_pos(symbol, getattr(self.mt5, TIMEFRAMES[tf]), 1, count)
                if rates is None or len(rates) == 0:
                    log.warning("No %s %s candles: %s", symbol, tf, self.mt5.last_error())
                    continue
                series.append({"symbol": symbol, "timeframe": tf, "candles": rates_to_candles(rates, digits)})

        for start in range(0, len(series), MAX_SERIES_PER_PUSH):
            self.api.push_candles({
                "bridge": {"type": "python", "version": VERSION},
                "utc_offset_seconds": offset,
                "series": series[start:start + MAX_SERIES_PER_PUSH],
            })
        self.last_market_sync = time.time()
        if series:
            log.info("Sent candles for %s series", len(series))
        return len(series)

    def run(self) -> None:
        last_sync = 0.0
        delay = self.cfg.poll_seconds
        while True:
            try:
                status = self.api.status()
                due = time.time() - last_sync >= self.cfg.interval_seconds
                if status.get("sync_requested") or due:
                    self.sync_once("manual" if status.get("sync_requested") else "auto")
                    last_sync = time.time()
                self.sync_market_data(status)
                delay = self.cfg.poll_seconds
            except BridgeError as exc:
                log.error("%s", exc)
                self.api.report_error(str(exc))
                delay = min(delay * 2, 600)
            except Exception as exc:  # noqa: BLE001 - keep the service alive
                log.exception("Unexpected error")
                self.api.report_error(f"Unexpected bridge error: {type(exc).__name__}")
                delay = min(delay * 2, 600)
            time.sleep(delay)


def init_mt5(cfg: Config) -> Any:
    try:
        import MetaTrader5 as mt5
    except ImportError as exc:
        raise BridgeError("The MetaTrader5 package is missing (Windows only). Run: pip install -r requirements.txt") from exc
    # Attach to the running, already logged-in terminal. No login or password is passed.
    ok = mt5.initialize(path=cfg.terminal_path) if cfg.terminal_path else mt5.initialize()
    if not ok:
        raise BridgeError(f"Could not connect to MetaTrader 5: {mt5.last_error()}. Is the terminal running?")
    return mt5


# --------------------------------------------------------------------------
# CLI
# --------------------------------------------------------------------------

def cmd_setup(args: argparse.Namespace) -> None:
    print("TradePilot MT5 bridge setup (read-only). Your MT5 password is never needed.\n")
    url = check_url(input("TradePilot URL (e.g. https://app.example.com): "), args.allow_http)
    login = input("MT5 account number: ").strip()
    if not login.isdigit():
        raise BridgeError("The account number must be digits only.")
    token = getpass.getpass("Bridge token (starts with tp_, input hidden): ").strip()
    if not token.startswith("tp_"):
        raise BridgeError("That does not look like a TradePilot bridge token.")

    status = Api(url, token, args.allow_http).status()
    if status.get("account") != login:
        raise BridgeError(f"This token belongs to account {status.get('account')}, not {login}.")

    store_token(login, token)
    Config(url=url, login=login, allow_http=args.allow_http).save()
    print(f"\nSaved. The token is in Windows Credential Manager, settings in {CONFIG_FILE}.")
    print(f"Start syncing with: python {Path(__file__).name} run")


def main(argv: list[str] | None = None) -> int:
    parser = argparse.ArgumentParser(description="TradePilot read-only MT5 bridge")
    parser.add_argument("command", choices=["setup", "run", "once", "forget-token"])
    parser.add_argument("--allow-http", action="store_true", help="allow http:// for localhost testing only")
    parser.add_argument("-v", "--verbose", action="store_true")
    args = parser.parse_args(argv)
    logging.basicConfig(level=logging.DEBUG if args.verbose else logging.INFO, format="%(asctime)s %(levelname)s %(message)s")

    try:
        if args.command == "setup":
            cmd_setup(args)
            return 0
        cfg = Config.load()
        if args.command == "forget-token":
            import keyring

            keyring.delete_password(KEYRING_SERVICE, cfg.login)
            print("Token removed.")
            return 0
        api = Api(cfg.url, get_token(cfg.login), cfg.allow_http)
        bridge = Bridge(init_mt5(cfg), api, cfg)
        if args.command == "once":
            bridge.sync_once("manual")
            bridge.sync_market_data(api.status(), force=True)
        else:
            log.info("TradePilot bridge %s running for account %s. Press Ctrl+C to stop.", VERSION, cfg.login)
            bridge.run()
    except BridgeError as exc:
        log.error("%s", exc)
        return 1
    except KeyboardInterrupt:
        return 0
    return 0


if __name__ == "__main__":
    sys.exit(main())
