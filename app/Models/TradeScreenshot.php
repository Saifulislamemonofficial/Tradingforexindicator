<?php

namespace App\Models;

use App\Enums\ScreenshotType;
use App\Models\Concerns\BelongsToUser;
use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/**
 * Chart screenshot stored on a private disk under users/{user_id}/.
 */
class TradeScreenshot extends Model
{
    use BelongsToUser, HasFactory, HasPublicId;

    public const ALLOWED_MIME_TYPES = ['image/png', 'image/jpeg', 'image/webp'];

    public const MAX_SIZE_BYTES = 5 * 1024 * 1024;

    protected $fillable = ['trade_id', 'type', 'disk', 'path', 'original_name', 'mime_type', 'size_bytes', 'caption'];

    protected $hidden = ['disk', 'path'];

    protected function casts(): array
    {
        return ['type' => ScreenshotType::class, 'size_bytes' => 'integer'];
    }

    protected static function booted(): void
    {
        static::deleted(function (TradeScreenshot $screenshot) {
            Storage::disk($screenshot->disk)->delete($screenshot->path);
        });
    }

    public function tenantRelations(): array
    {
        return ['trade_id' => Trade::class];
    }

    public function trade(): BelongsTo
    {
        return $this->belongsTo(Trade::class);
    }

    public static function directoryFor(User $user): string
    {
        return 'users/'.$user->getKey().'/screenshots';
    }
}
