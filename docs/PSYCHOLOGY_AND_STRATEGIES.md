# Psychology journal and strategies (Phase 7)

## Psychology journal

Recorded per trade, on the add/edit form (manual trades) or on the review page
`/journal/{trade}/review` (any trade, including MT5 and CSV):

| Field | Column | Values |
|---|---|---|
| Emotion before entry | `emotion` | `Trade::EMOTIONS` |
| Emotion after exit | `emotion_after` | `Trade::EMOTIONS` |
| Confidence | `confidence` | 1–10 |
| Followed the plan? | `followed_plan` | yes / no / not answered (NULL) |
| Mistakes made | `mistake_tags` | JSON list of `App\Enums\TradingMistake` values, stored in catalogue order |
| Execution rating | `rating` | 1–5 |
| Entry reason, exit reason, mistake details, lessons learned, personal notes | text columns | free text |

The review page never changes execution data (prices, volume, times, P&L).
MT5 re-syncs only write execution fields, so psychology entries survive them.

## Psychology statistics (`PsychologyAnalytics`)

Same trade selection as the dashboard: closed trades, one account currency
at a time, dates on the close time in the user's time zone.

- **Journaled trades**: trades with any psychology field set; coverage = journaled ÷ closed trades.
- **Plan adherence** = trades that followed the plan ÷ trades where the question was answered.
- **Trades with mistakes**: net P&L of trades with at least one mistake tag.
- **Confidence on wins vs losses**: mean confidence of winning and of losing trades (breakeven trades left out).
- Groups (emotion before/after, confidence band Low 1–3 / Medium 4–6 / High 7–10, plan, rating, each mistake tag) show trades, win rate, average R and net P&L, using the `TradeStats` definitions in `docs/ANALYTICS.md`.
- A trade only counts in a group when that field was recorded. A trade with several mistake tags counts once in each. "Mistakes vs clean trades" compares journaled trades only.

## Strategies

`/strategies`: create, edit, archive/activate, delete and restore.

- Fields: name (unique per user, including deleted strategies), description, main timeframe, symbols, entry rules, exit rules, risk rules, active.
- Archived strategies keep their statistics and are hidden from the strategy picker when journaling (a trade's current strategy is still shown).
- Delete is a soft delete: trades keep their strategy so past statistics stay correct. Creating a strategy inline in the journal with a deleted strategy's name restores it.

## Strategy statistics (`StrategyAnalytics`)

Per strategy (and a "No strategy" row): trades, win rate, profit factor, net
P&L and average R, filtered by account, date range and currency. A deleted
strategy appears only when it has trades in the selection. The strategy detail
page uses `PerformanceAnalytics::report` with the strategy filter, so its KPIs
and charts match the dashboard filtered to that strategy.
