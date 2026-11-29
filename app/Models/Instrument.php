<?php

namespace App\Models;

use App\Enums\AssetClass;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;

/**
 * Contract specification. Global rows (user_id NULL) are defaults; a user's
 * own row with the same symbol overrides it for that user only.
 *
 * Not tenant-scoped with BelongsToUser because global rows must be visible
 * to everyone; use visibleTo() / resolveFor() instead.
 */
class Instrument extends Model
{
    use HasFactory;

    protected $fillable = [
        'symbol', 'name', 'asset_class', 'base_currency', 'quote_currency', 'contract_size',
        'pip_size', 'price_digits', 'min_lot', 'lot_step', 'is_active',
    ];

    protected function casts(): array
    {
        return [
            'asset_class' => AssetClass::class,
            'contract_size' => 'decimal:4',
            'pip_size' => 'decimal:10',
            'min_lot' => 'decimal:4',
            'lot_step' => 'decimal:4',
            'price_digits' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Instrument $instrument) {
            $instrument->symbol = strtoupper(trim($instrument->symbol));
            $instrument->quote_currency = strtoupper($instrument->quote_currency);
            $instrument->base_currency = $instrument->base_currency ? strtoupper($instrument->base_currency) : null;
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isGlobal(): bool
    {
        return $this->user_id === null;
    }

    /**
     * Global instruments plus the user's own overrides.
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return $query->where(fn ($q) => $q->whereNull('user_id')->orWhere('user_id', $user->getKey()));
    }

    /**
     * Effective instrument list for a user: their override wins over the global row.
     *
     * @return Collection<int, Instrument>
     */
    public static function effectiveFor(User $user)
    {
        return static::query()->visibleTo($user)->where('is_active', true)
            ->orderByRaw('user_id is null')
            ->orderBy('symbol')
            ->get()
            ->unique('symbol')
            ->sortBy('symbol')
            ->values();
    }

    /**
     * Find the spec for a broker symbol, tolerating broker suffixes/prefixes
     * such as XAUUSDm (Exness), EURUSD# or GOLD.pro. The longest matching
     * known symbol wins; the user's override wins over the global row.
     */
    public static function resolveFor(User $user, string $brokerSymbol): ?self
    {
        $normalised = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $brokerSymbol));
        if ($normalised === '') {
            return null;
        }

        $aliases = config('tradepilot.symbol_aliases', []);
        foreach ($aliases as $alias => $symbol) {
            if (str_starts_with($normalised, $alias)) {
                $normalised = $symbol.substr($normalised, strlen($alias));
                break;
            }
        }

        return static::effectiveFor($user)
            ->filter(fn (Instrument $i) => str_starts_with($normalised, $i->symbol))
            ->sortByDesc(fn (Instrument $i) => strlen($i->symbol))
            ->first();
    }
}
