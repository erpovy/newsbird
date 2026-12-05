<?php

namespace App\Enums;

enum SubscriptionStatus: string
{
    /** Checkout form opened, payment not completed yet. */
    case Pending = 'pending';
    case Active = 'active';
    /** A recurring charge failed; the user is back on the default plan. */
    case Unpaid = 'unpaid';
    /** Cancelled by the user; paid features last until the period ends. */
    case Canceled = 'canceled';
    /** Period over (after cancel) or superseded by another subscription. */
    case Ended = 'ended';

    /**
     * Human readable label shown in the UI.
     */
    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Ödeme bekleniyor',
            self::Active => 'Aktif',
            self::Unpaid => 'Ödeme alınamadı',
            self::Canceled => 'İptal edildi',
            self::Ended => 'Sona erdi',
        };
    }
}
