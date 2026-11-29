<?php

namespace App\Livewire\Forms\Concerns;

use App\Enums\TradingMistake;
use App\Models\Trade;
use App\Models\TradingStrategy;
use Closure;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/**
 * Journal and psychology fields shared by the full trade form and the
 * journal-only review form (used for synced trades, whose execution data
 * comes from the broker and must not be edited).
 */
trait HasJournalFields
{
    public ?int $trading_strategy_id = null;

    public string $new_strategy = '';

    public string $emotion = '';

    public string $emotion_after = '';

    public ?int $confidence = null;

    /** '' = not answered, '1' = yes, '0' = no */
    public string $followed_plan = '';

    /** @var list<string> */
    public array $mistake_tags = [];

    public ?int $rating = null;

    public string $tags = '';

    public string $entry_reason = '';

    public string $exit_reason = '';

    public string $mistakes = '';

    public string $lessons_learned = '';

    public string $personal_notes = '';

    protected function fillJournalFields(Trade $trade): void
    {
        $this->trading_strategy_id = $trade->trading_strategy_id;
        $this->emotion = (string) $trade->emotion;
        $this->emotion_after = (string) $trade->emotion_after;
        $this->confidence = $trade->confidence;
        $this->followed_plan = $trade->followed_plan === null ? '' : ($trade->followed_plan ? '1' : '0');
        $this->mistake_tags = array_map(fn (TradingMistake $m) => $m->value, $trade->mistakeList());
        $this->rating = $trade->rating;
        $this->tags = implode(', ', $trade->tags ?? []);
        foreach (['entry_reason', 'exit_reason', 'mistakes', 'lessons_learned', 'personal_notes'] as $field) {
            $this->{$field} = (string) $trade->{$field};
        }
    }

    /**
     * @return array<string, list<mixed>>
     */
    protected function journalRules(): array
    {
        return [
            'trading_strategy_id' => ['nullable', 'integer', $this->ownedStrategy()],
            'new_strategy' => ['nullable', 'string', 'max:100'],
            'emotion' => ['nullable', Rule::in(Trade::EMOTIONS)],
            'emotion_after' => ['nullable', Rule::in(Trade::EMOTIONS)],
            'confidence' => ['nullable', 'integer', 'between:1,10'],
            'followed_plan' => ['nullable', Rule::in(['', '0', '1'])],
            'mistake_tags' => ['array', 'max:12'],
            'mistake_tags.*' => ['distinct', Rule::enum(TradingMistake::class)],
            'rating' => ['nullable', 'integer', 'between:1,5'],
            'tags' => ['nullable', 'string', 'max:255'],
            'entry_reason' => ['nullable', 'string', 'max:5000'],
            'exit_reason' => ['nullable', 'string', 'max:5000'],
            'mistakes' => ['nullable', 'string', 'max:5000'],
            'lessons_learned' => ['nullable', 'string', 'max:5000'],
            'personal_notes' => ['nullable', 'string', 'max:10000'],
        ];
    }

    /**
     * Normalises validated journal values for storage.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function normaliseJournal(array $data): array
    {
        $data['tags'] = collect(explode(',', (string) ($data['tags'] ?? '')))
            ->map(fn ($t) => trim(mb_strtolower($t)))->filter()->unique()->take(10)->values()->all() ?: null;
        $data['followed_plan'] = match ((string) ($data['followed_plan'] ?? '')) {
            '1' => true,
            '0' => false,
            default => null,
        };
        // Stored in catalogue order so the same selection always looks the same.
        $selected = array_flip($data['mistake_tags'] ?? []);
        $data['mistake_tags'] = array_values(array_filter(TradingMistake::values(), fn ($v) => isset($selected[$v]))) ?: null;

        return $data;
    }

    private function ownedStrategy(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) {
            if ($value && ! TradingStrategy::query()->ownedBy(Auth::user())->whereKey($value)->exists()) {
                $fail('Choose one of your strategies.');
            }
        };
    }
}
