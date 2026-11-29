<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Key/value platform settings (JSON-encoded values). Use App\Services\PlatformSettings. */
class PlatformSetting extends Model
{
    protected $primaryKey = 'key';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['key', 'value'];
}
