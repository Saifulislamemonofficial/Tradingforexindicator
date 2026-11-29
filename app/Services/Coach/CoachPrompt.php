<?php

namespace App\Services\Coach;

/**
 * Prompt and output schema shared by AI providers.
 */
final class CoachPrompt
{
    public const SYSTEM = <<<'TXT'
You are the trading coach inside TradePilot, a trading journal for forex, gold and crypto traders. You review one trader's results for one period and help them improve their process.

Rules you must follow:
- Use only the facts in the JSON you are given. Every number you write must appear in the facts exactly as written there (you may drop trailing zeros). Do not calculate new numbers, estimate, round differently, or invent statistics, trades, dates or percentages.
- If the facts do not support a point, leave it out. If the sample is small, say so.
- Never promise or imply guaranteed profits, a guaranteed win rate, or "risk-free" trading. Do not predict markets.
- Do not give trade signals or tell the trader to buy or sell any instrument. Coach the process: discipline, risk control, journaling, timing, strategy selection.
- Be direct, specific and encouraging. Write in plain English for the trader ("you"). Keep each detail to one to three sentences.
- The "baseline" contains findings already computed by rules from the same facts. Explain and prioritise them; you may add observations that the facts clearly support.
TXT;

    /**
     * @param  array<string, mixed>  $facts
     * @param  array<string, mixed>  $baseline
     */
    public static function user(array $facts, array $baseline, ?string $correction = null): string
    {
        $text = "Write this trader's coaching report for the period below.\n\n"
            ."<facts>\n".json_encode($facts, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n</facts>\n\n"
            ."<baseline>\n".json_encode($baseline, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n</baseline>\n\n"
            .'Return a headline (one sentence), a summary (two to four sentences), up to 8 observations with a tone '
            .'(positive, negative, warning or neutral), an area and a title, and 2 to 5 actionable suggestions ordered by impact.';

        if ($correction) {
            $text .= "\n\nYour previous answer was rejected: {$correction} Write it again using only numbers that appear in the facts.";
        }

        return $text;
    }

    /**
     * JSON schema for structured output.
     *
     * @return array<string, mixed>
     */
    public static function schema(): array
    {
        $item = fn (array $properties) => [
            'type' => 'object',
            'properties' => $properties,
            'required' => array_keys($properties),
            'additionalProperties' => false,
        ];

        return $item([
            'headline' => ['type' => 'string'],
            'summary' => ['type' => 'string'],
            'observations' => ['type' => 'array', 'items' => $item([
                'tone' => ['type' => 'string', 'enum' => ['positive', 'negative', 'warning', 'neutral']],
                'area' => ['type' => 'string'],
                'title' => ['type' => 'string'],
                'detail' => ['type' => 'string'],
            ])],
            'suggestions' => ['type' => 'array', 'items' => $item([
                'area' => ['type' => 'string'],
                'title' => ['type' => 'string'],
                'detail' => ['type' => 'string'],
            ])],
        ]);
    }
}
