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

    public const PAYMENT_IYZICO_ENABLED = 'payment_iyzico_enabled';

    public const PAYMENT_BANK_ENABLED = 'payment_bank_enabled';

    public const BANK_NAME = 'bank_name';

    public const BANK_ACCOUNT_HOLDER = 'bank_account_holder';

    public const BANK_IBAN = 'bank_iban';

    public const BANK_NOTE = 'bank_note';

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
