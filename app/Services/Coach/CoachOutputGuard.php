<?php

namespace App\Services\Coach;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Checks an AI narrative before it is shown:
 *  - shape: required fields, sane lengths, known tones
 *  - grounding: every number in the text must exist in the facts (or the
 *    rule-based baseline built from them), allowing dropped trailing zeros
 *    and rounding to 0 or 1 decimal place
 *  - safety: no promises of guaranteed or risk-free profit
 */
class CoachOutputGuard
{
    private const PROMISE = '/\b(guarantee[ds]?|guaranteeing|risk[- ]free|sure[- ](?:profit|win|thing)|can(?:no|\')t lose|cannot lose|will (?:make|earn) you|easy money|100\s?% (?:win|success|accurate|sure))\b/i';

    /** Disclaimers such as "no strategy can guarantee profit" are allowed. */
    private const DISCLAIMER = '/\b(?:no|not|never|cannot|can\'t|doesn\'t|does not|don\'t|do not|won\'t|will not)\b[\w\s]{0,30}?\bguarantee\w*/i';

    /**
     * @param  array<string, mixed>  $output
     * @param  array<string, mixed>  $facts
     * @param  array<string, mixed>  $baseline
     * @return array{ok: bool, problem: ?string, output: array<string, mixed>}
     */
    public function check(array $output, array $facts, array $baseline): array
    {
        $clean = $this->shape($output);
        if ($clean === null) {
            return ['ok' => false, 'problem' => 'The answer did not match the required format.', 'output' => []];
        }

        $text = $this->text($clean);

        $withoutDisclaimers = preg_replace(self::DISCLAIMER, '', $text);
        if (preg_match(self::PROMISE, (string) $withoutDisclaimers, $m)) {
            return ['ok' => false, 'problem' => 'It contained a profit promise ("'.$m[0].'").', 'output' => []];
        }

        $allowed = $this->allowedNumbers([$facts, $baseline]);
        $unknown = [];
        foreach ($this->numbersIn($text) as $number) {
            if (! isset($allowed[$number])) {
                $unknown[$number] = true;
            }
        }
        if ($unknown !== []) {
            return ['ok' => false, 'problem' => 'It used numbers that are not in the facts: '.implode(', ', array_slice(array_keys($unknown), 0, 8)).'.', 'output' => []];
        }

        return ['ok' => true, 'problem' => null, 'output' => $clean];
    }

    /**
     * @param  array<string, mixed>  $output
     * @return array<string, mixed>|null
     */
    private function shape(array $output): ?array
    {
        $str = fn ($v, int $max) => is_string($v) && trim($v) !== '' && mb_strlen($v) <= $max ? trim($v) : null;

        $headline = $str($output['headline'] ?? null, 200);
        $summary = $str($output['summary'] ?? null, 1500);
        if ($headline === null || $summary === null || ! is_array($output['observations'] ?? null) || ! is_array($output['suggestions'] ?? null)) {
            return null;
        }

        $observations = [];
        foreach (array_slice($output['observations'], 0, 10) as $o) {
            $tone = $o['tone'] ?? null;
            $title = $str($o['title'] ?? null, 160);
            $detail = $str($o['detail'] ?? null, 800);
            if (! in_array($tone, ['positive', 'negative', 'warning', 'neutral'], true) || $title === null || $detail === null) {
                return null;
            }
            $observations[] = ['tone' => $tone, 'area' => mb_substr((string) ($o['area'] ?? 'general'), 0, 40), 'title' => $title, 'detail' => $detail];
        }

        $suggestions = [];
        foreach (array_slice($output['suggestions'], 0, 6) as $t) {
            $title = $str($t['title'] ?? null, 160);
            $detail = $str($t['detail'] ?? null, 800);
            if ($title === null || $detail === null) {
                return null;
            }
            $suggestions[] = ['area' => mb_substr((string) ($t['area'] ?? 'general'), 0, 40), 'title' => $title, 'detail' => $detail];
        }
        if ($suggestions === []) {
            return null;
        }

        return compact('headline', 'summary', 'observations', 'suggestions');
    }

    /**
     * @param  array<string, mixed>  $output
     */
    private function text(array $output): string
    {
        $parts = [$output['headline'], $output['summary']];
        foreach ([...$output['observations'], ...$output['suggestions']] as $item) {
            $parts[] = $item['title'];
            $parts[] = $item['detail'];
        }

        return implode("\n", $parts);
    }

    /**
     * Normalised absolute numbers found in free text ("1,250.50" → "1250.5").
     *
     * @return list<string>
     */
    public function numbersIn(string $text): array
    {
        preg_match_all('/\d{1,3}(?:,\d{3})+(?:\.\d+)?|\d+(?:\.\d+)?/', $text, $matches);

        return array_values(array_unique(array_map(fn ($n) => self::normalise(str_replace(',', '', $n)), $matches[0])));
    }

    /**
     * @param  array<int, mixed>  $sources
     * @return array<string, true>
     */
    private function allowedNumbers(array $sources): array
    {
        // Small counts and list numbering ("two", "3 trades", "top 5") are always allowed.
        $allowed = array_fill_keys(array_map('strval', range(0, 10)), true);
        $allowed['100'] = true;

        array_walk_recursive($sources, function ($value) use (&$allowed) {
            if (is_bool($value) || $value === null) {
                return;
            }
            foreach ($this->numbersIn((string) $value) as $n) {
                $allowed[$n] = true;
                $decimal = BigDecimal::of($n);
                $allowed[self::normalise((string) $decimal->toScale(0, RoundingMode::HALF_UP))] = true;
                $allowed[self::normalise((string) $decimal->toScale(1, RoundingMode::HALF_UP))] = true;
            }
        });

        return $allowed;
    }

    private static function normalise(string $number): string
    {
        $value = BigDecimal::of($number)->abs()->stripTrailingZeros();

        return (string) ($value->getScale() < 0 ? $value->toScale(0) : $value);
    }
}
