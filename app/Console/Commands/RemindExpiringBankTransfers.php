<?php

namespace App\Console\Commands;

use App\Enums\PaymentMethod;
use App\Enums\SubscriptionStatus;
use App\Models\Subscription;
use App\Notifications\BankTransferExpiring;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('billing:remind-expiring')]
#[Description('Email customers whose prepaid bank transfer period ends within a week')]
class RemindExpiringBankTransfers extends Command
{
    public const DAYS_BEFORE = 7;

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $subscriptions = Subscription::query()
            ->with(['user', 'plan'])
            ->where('payment_method', PaymentMethod::BankTransfer)
            ->where('status', SubscriptionStatus::Active)
            ->whereNull('reminded_at')
            ->whereBetween('current_period_end', [now(), now()->addDays(self::DAYS_BEFORE)])
            // Someone who already placed a renewal order does not need a nudge.
            ->whereDoesntHave('user.subscriptions', fn ($query) => $query
                ->where('payment_method', PaymentMethod::BankTransfer)
                ->where('status', SubscriptionStatus::Pending))
            ->get();

        foreach ($subscriptions as $subscription) {
            $subscription->user->notify(new BankTransferExpiring($subscription));
            $subscription->update(['reminded_at' => now()]);
        }

        $this->info("{$subscriptions->count()} hatırlatma gönderildi.");

        return self::SUCCESS;
    }
}
