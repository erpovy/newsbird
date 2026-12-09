<?php

namespace App\Enums;

enum PaymentMethod: string
{
    /** Recurring card charge through iyzico. */
    case Iyzico = 'iyzico';
    /** Prepaid for a fixed number of months; an admin confirms the transfer. */
    case BankTransfer = 'bank_transfer';

    /**
     * Human readable label shown in the UI.
     */
    public function label(): string
    {
        return match ($this) {
            self::Iyzico => 'Kredi kartı',
            self::BankTransfer => 'Banka havalesi',
        };
    }
}
