# AI Trading Coach (Phase 11)

The coach reviews one trader's closed trades for a **week** (Monday–Sunday) or a **calendar month**, in the user's timezone, for one account currency at a time. It finds recurring mistakes, compares strategies, sessions, symbols and weekdays, detects overtrading and revenge trading, and gives concrete next steps.

Pages: `/coach` (generate, allowance, report list) and `/coach/{report}` (one report).

## How a report is built

1. **Facts** (`App\Services\Coach\CoachAnalyzer`): every number, computed from the user's own trades with exact decimal maths, using the same trade selection as the dashboard (closed trades, by close time). Stored in `coach_reports.facts`.
2. **Rule-based findings** (`CoachInsights`): observations and suggestions written by rules from the facts. Always produced, on every plan, with or without an AI key. Stored in `coach_reports.insights`.
3. **AI narrative** (optional, `Contracts\CoachModel`): the provider receives only the facts and the findings (no names, emails, account numbers or tickets) and writes a headline, summary, observations and suggestions as structured JSON.
4. **Guard** (`CoachOutputGuard`) before anything is shown:
   - shape and length checks;
   - **grounding**: every number in the text must appear in the facts (trailing zeros and rounding to 0 or 1 decimal allowed; small counts 0–10 allowed);
   - **no promises**: phrases like "guaranteed", "risk-free" or "can't lose" are rejected (a disclaimer such as "no strategy can guarantee profit" is allowed).
   A rejected answer is retried once with the reason; if it fails again it is discarded and the report shows the rule-based findings with a notice.

The system prompt forbids invented statistics, predictions, trade signals and profit promises.

## Definitions

| Finding | Rule |
|---|---|
| Overtrading day | More trades opened that day than the user's default risk rule `max_trades_per_day`; without a rule, more than max(5, 2 × median trades per active day). The report compares win rate and net on those days with the other days. |
| Revenge candidate | A trade opened within 30 minutes after a losing trade closed. "Larger volume" when its volume exceeds the losing trade's. Trades the user tagged as revenge (emotion or mistake tag) are counted separately. Only trades within the period are considered. |
| Recurring mistake | A mistake tag on at least 2 trades in the period. |
| Best / weakest session, strategy, symbol | Groups with at least 3 trades, by net P/L. |
| Small sample | Fewer than 10 closed trades: flagged in the report. |
| Streaks | Consecutive wins / losses in close order; breakeven ends a streak. |

Thresholds live in `config/tradepilot.php` under `coach`.

## Plans and usage limits

- A report with an AI narrative uses **one AI review** from the plan's `ai_reviews_per_month` (Free 0, Pro 50, Premium unlimited; editable in /admin/plans). The month is the calendar month in the user's timezone.
- Usage is reserved in `ai_usage` under a row lock on the user before the call, so parallel jobs cannot exceed the limit. Only `success` rows count; `failed` and `rejected` calls are not charged to the user.
- Free plan, a used-up allowance, no API key or a provider error never block the report: it is still generated with the rule-based findings and a clear notice.
- Generating (or regenerating) is limited to 10 per user per hour (`TRADEPILOT_AI_GENERATIONS_PER_HOUR`).

## Background processing

`App\Jobs\GenerateCoachReport` runs on the queue (`QUEUE_CONNECTION=database` by default), so a queue worker must run in production:

```bash
php artisan queue:work --tries=1 --timeout=600
```

The report page polls every 2 seconds while the report is queued or processing. The job is not retried automatically (a retry could spend another review); the user can regenerate.

## Configuration

| Variable | Default | Meaning |
|---|---|---|
| `TRADEPILOT_AI_PROVIDER` | `anthropic` | `anthropic` or `none` (findings only) |
| `ANTHROPIC_API_KEY` | (empty) | Without a key the coach runs in findings-only mode |
| `TRADEPILOT_AI_MODEL` | `claude-opus-5-5` | Model id |
| `TRADEPILOT_AI_EFFORT` | `medium` | `low`, `medium` or `high` |
| `TRADEPILOT_AI_MAX_TOKENS` | `16000` | Output token cap |
| `TRADEPILOT_AI_TIMEOUT` | `180` | Seconds per request (SDK retries twice on transient errors) |

The Anthropic driver (`Models\AnthropicCoachModel`) uses the official `anthropic-ai/sdk` with structured JSON output. Refusals, truncated output, invalid JSON and API errors (authentication, unknown model, rate limit, connection) become a `CoachModelException`; details go to the log, users only see a generic notice.

### Adding another provider

Implement `App\Services\Coach\Contracts\CoachModel` (`key`, `isConfigured`, `write`) and add it to the binding in `AppServiceProvider`. The guard, limits and fallback apply to every provider.

## Tables

- `coach_reports`: one row per user, period type, period start and currency (unique). `status` pending/processing/ready/failed, `facts`, `insights`, `ai_output`, `ai_status`, provider, model, token counts.
- `ai_usage`: one row per provider call: status pending/success/failed/rejected, tokens, error.

## Tests

`tests/Feature/Coach`: analyzer figures worked out by hand (summary, previous-period change, streaks, sessions, mistakes, plan adherence, overtrading with and without a risk rule, revenge trading, empty period), rule-based findings pass the guard, AI flow with a fake model (validated narrative, Free plan, monthly limit, invented numbers rejected after one retry, profit promises, provider errors, missing key, empty period), pages (validation, rate limit, polling, delete), tenant isolation, and the Anthropic driver against a mocked HTTP transport.
