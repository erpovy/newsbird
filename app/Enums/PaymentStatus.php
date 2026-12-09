<?php

namespace App\Enums;

enum PaymentStatus: string
{
    case Paid = 'paid';
    case Failed = 'failed';

    /**
     * Human readable label shown in the UI.
     */
    public function label(): string
    {
        return match ($this) {
            self::Paid => 'Ödendi',
            self::Failed => 'Alınamadı',
        };
    }
}
