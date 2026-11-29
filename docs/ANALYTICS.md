# Performance Dashboard

The dashboard (`/dashboard`) is built by `App\Services\Analytics\PerformanceAnalytics` from the user's own **closed** trades. No number is estimated or seeded into the page.

## Filters

Broker, account, date range (trade close time, user's time zone), symbol, market session, strategy. Filters live in the URL. When a user has accounts in more than one currency, a currency selector appears: amounts in different currencies are never added together.

## Metrics (`App\Services\Analytics\TradeStats`)

Exact decimal maths (`brick/math`), 2 dp half up.

| Metric | Definition |
|---|---|
| Winning / losing / breakeven trades | net profit > 0 / < 0 / = 0 |
| Win rate | wins ÷ all closed trades × 100 |
| Gross profit / gross loss | Σ net of winners / \|Σ net of losers\| |
| Net profit | gross profit − gross loss |
| Profit factor | gross profit ÷ gross loss; shown as "—" when there are no losses |
| Average R | mean R-multiple of trades with an initial risk (count shown) |
| Average win / average loss | gross profit ÷ wins / −gross loss ÷ losses |
| Trading equity | starting balances + cumulative closed net P&L, in close order |
| Max drawdown | largest peak-to-trough fall of trading equity, amount and % of the peak |
| Current equity | sum of the latest `current_equity` of the selected accounts (from MT5 sync or manual entry) |

Deposits and withdrawals are not part of trading equity, so the curve and drawdown show trading results only. With a start date, equity starts from the starting balance plus matching trades closed before that date.

## Charts

1. Equity curve (end-of-day trading equity)
2. Daily P&L
3. Monthly P&L
4. Win rate per month
5. Symbols (top 11 by trade count, the rest folded into "Other")
6. Brokers (plus the comparison table)
7. Trading session
8. Buy vs sell
9. Strategies
10. Drawdown (% below the running peak)

Market sessions use the trade **open** time in fixed UTC windows (no daylight-saving shift): Asia 00–07, London 07–12, London/New York overlap 12–16, New York 16–21, Off hours 21–24.

## Broker comparison

Each broker's accounts are measured on their own (e.g. Exness vs XM) with every filter except the broker filter applied: trades, win rate, net/gross profit and loss, profit factor, average R, average win/loss and max drawdown.

## Chart colours

P&L bars use a teal/rose pair validated for colour-vision deficiency (deutan ΔE 10.2, ≥ 3:1 contrast on light and dark surfaces). Bars also sit above or below the zero line and tooltips carry the sign, trade count and win rate, so colour is never the only cue.
