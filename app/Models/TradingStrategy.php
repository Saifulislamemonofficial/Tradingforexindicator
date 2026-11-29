<?php

namespace App\Models;

use App\Models\Concerns\BelongsToUser;
use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class TradingStrategy extends Model
{
    use BelongsToUser, HasFactory, HasPublicId, SoftDeletes;

    protected $fillable = ['name', 'description', 'entry_rules', 'exit_rules', 'risk_rules', 'timeframe', 'symbols', 'is_active'];

    protected function casts(): array
    {
        return ['symbols' => 'array', 'is_active' => 'boolean'];
    }

    public function trades(): HasMany
    {
        return $this->hasMany(Trade::class);
    }
}
