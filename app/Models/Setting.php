<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Site-wide key/value switches managed from the admin panel.
 */
#[Fillable(['key', 'value'])]
class Setting extends Model
{
    public const AI_BRIEF_ENABLED = 'ai_brief_enabled';

    protected $primaryKey = 'key';

    protected $keyType = 'string';

    public $incrementing = false;

    /**
     * Read a setting, falling back to the default when it was never saved.
     */
    public static function read(string $key, ?string $default = null): ?string
    {
        return static::find($key)?->value ?? $default;
    }

    /**
     * Save a setting.
     */
    public static function write(string $key, ?string $value): void
    {
        static::updateOrCreate(['key' => $key], ['value' => $value]);
    }
}
