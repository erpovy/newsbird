<?php

namespace App\Services;

use App\Models\Setting;

/**
 * Which payment methods an admin switched on, and the bank account shown for transfers.
 */
class PaymentMethods
{
    /**
     * Prepaid periods a customer may pick when paying by bank transfer.
     */
    public const BANK_TRANSFER_MONTHS = [1, 3, 12];

    /**
     * Days a customer has to send the money before an unpaid order is closed.
     */
    public const BANK_ORDER_VALID_DAYS = 7;

    /**
     * Card payments are on unless an admin switched them off.
     */
    public function iyzicoEnabled(): bool
    {
        return Setting::read(Setting::PAYMENT_IYZICO_ENABLED, '1') === '1';
    }

    /**
     * Bank transfer needs both the switch and an IBAN to send money to.
     */
    public function bankTransferEnabled(): bool
    {
        return Setting::read(Setting::PAYMENT_BANK_ENABLED, '0') === '1' && filled($this->bankDetails()['iban']);
    }

    /**
     * @return array{name: ?string, holder: ?string, iban: ?string, note: ?string}
     */
    public function bankDetails(): array
    {
        return [
            'name' => Setting::read(Setting::BANK_NAME),
            'holder' => Setting::read(Setting::BANK_ACCOUNT_HOLDER),
            'iban' => Setting::read(Setting::BANK_IBAN),
            'note' => Setting::read(Setting::BANK_NOTE),
        ];
    }

    /**
     * IBAN in groups of four for reading, e.g. "TR33 0006 1005 ...".
     */
    public static function formatIban(?string $iban): string
    {
        return trim(chunk_split((string) $iban, 4, ' '));
    }
}
