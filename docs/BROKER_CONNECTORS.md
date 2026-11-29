# Broker Connectors

All broker data sources implement `App\Services\Brokers\Contracts\BrokerConnector` and are resolved through `App\Services\Brokers\ConnectorRegistry`.

```php
interface BrokerConnector
{
    public function type(): ConnectorType;            // mt5 | exness_api | csv
    public function label(): string;
    public function capabilities(): ConnectorCapabilities; // readOnly is always true
    public function isEnabled(): bool;
    public function supports(TradingAccount $account): bool;
    public function connect(TradingAccount $account): ConnectionResult;
    public function disconnect(TradingAccount $account): void; // keeps history
    public function status(TradingAccount $account): ConnectionStatus;
}
```

Pull-style connectors (a future official API) also implement `PullsAccountData` (`fetchSnapshot`, `fetchTrades`). Sync input is normalised into the `AccountSnapshotData` and `TradeData` DTOs (decimal strings only), which the Phase 5 sync pipeline consumes.

## Hard rules

- **Read-only.** No connector has, or may add, a method to place, modify or close orders. `ConnectorRegistryTest` fails if a public method name looks like a trading action.
- **No broker passwords.** The account form has no password field (tested). The MT5 bridge runs beside the trader's logged-in terminal and authenticates with a per-account token that is shown once and stored only as a SHA-256 hash.
- **No assumed APIs.** XM has no API connector. The Exness proprietary API connector is separate, optional, disabled by default (`TRADEPILOT_EXNESS_API_ENABLED=false`) and currently throws `ConnectorUnavailableException`; it is offered only for Exness accounts once enabled.

## Connectors

| Connector | Brokers | Platforms | Mode | Status |
|---|---|---|---|---|
| `Mt5BridgeConnector` | Exness, XM, any MT5 broker | MT5 | push (bridge → API) | live: `/api/v1/sync`, Python service + MQL5 EA (see `docs/MT5_SYNC.md`) |
| `CsvImportConnector` | all | MT5, MT4 | manual upload | live: Sync & import page (see `docs/MT5_SYNC.md`) |
| `ExnessApiConnector` | Exness only (opt-in) | MT5 | pull | disabled placeholder |

MT4 has no automated bridge, so MT4 accounts can only use CSV.

## Connection lifecycle (`trading_accounts.connection_status`)

```
csv account ─────────────────────────────▶ manual
mt5 account ─▶ not_connected ─connect()─▶ pending ─first sync─▶ connected
                       ▲                     │                    │
                       └──── disconnected ◀──┴── disconnect() ────┘
                                    error ◀── failed push, login mismatch or bridge-reported error
                                              (next successful push → connected)
```

- **Disconnect** revokes the token; account and trades stay.
- **Delete** revokes the token and soft-deletes the account (its trades are hidden). Adding the same broker + number + server again restores it with its history.
- Changing an account's connector revokes any issued token.
- Balances of a `connected` automatic account cannot be edited manually.

## Exness proprietary API: eligibility check (2026-11-29)

Checked against the official Exness API portal (https://www.exness-api.com/):

- Exness documents a **Trading API** ("connect external systems to account data, market data, and trading workflows"), covering balance, equity, open positions, orders and deal history.
- Prerequisites stated by Exness: an Exness platform-based account and **full KYC** (proof of identity and address) before API access is enabled.
- Keys are created by the client in **Personal Area → Key Management** (name, expiry, trading account, allowed IPs). Requests are signed with **Ed25519** (`EXN-*` headers); the account Access Point host is discovered per account.
- Keys carry product/operation permissions, but the pages read do **not** document a read-only scope, and the API also exposes trading operations. Limits come from `GET /v1/configuration/accounts/{account_id}/limits`, including deal-history age/range limits.
- The separate **Partnership API** is for IB/affiliate partners (rebates, campaigns, reports) and is not a trading-history source for traders.

Decision: the `ExnessApiConnector` stays **disabled**. It is not needed for Exness MT5 accounts, which sync through the MT5 bridge. Before enabling it: confirm in Key Management that a key can be limited to read operations, implement request signing and only the account, positions and deals-history read endpoints, store the private key encrypted (never the trading password), and never call order endpoints. MT5 accounts are never assumed to be API-eligible.

## Adding a new connector

1. Add a `ConnectorType` case and a `config/tradepilot.php` connector entry.
2. Implement `BrokerConnector` (extend `AbstractConnector`), plus `PullsAccountData` for API-based sources.
3. Register it in `ConnectorRegistry` and flag broker support in the `brokers` table.
4. Add tests for `supports()`, read-only behaviour and tenant isolation.
