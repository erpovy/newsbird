<?php

namespace App\Console\Commands;

use App\Enums\PaymentMethod;
use App\Enums\SubscriptionStatus;
use App\Models\Subscription;
use App\Services\PaymentMethods;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('billing:end-canceled')]
#[Description('Downgrade users whose cancelled subscription period has ended')]
class EndCanceledSubscriptions extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $subscriptions = Subscription::query()
            ->with(['user', 'plan'])
            // Bank transfers are prepaid and never renew, so they end like a cancelled card subscription.
            ->where(fn ($query) => $query->where('status', SubscriptionStatus::Canceled)->orWhere(fn ($query) => $query
                ->where('status', SubscriptionStatus::Active)
                ->where('payment_method', PaymentMethod::BankTransfer)))
            ->where('current_period_end', '<=', now())
            ->get();

        $subscriptions->each->end();

        // Unpaid transfer orders never opened a plan, so closing them changes nothing else.
        $staleOrders = Subscription::query()
            ->where('payment_method', PaymentMethod::BankTransfer)
            ->where('status', SubscriptionStatus::Pending)
            ->where('created_at', '<=', now()->subDays(PaymentMethods::BANK_ORDER_VALID_DAYS))
            ->update(['status' => SubscriptionStatus::Ended]);

        $this->info("{$subscriptions->count()} abonelik sonlandırıldı, {$staleOrders} ödenmemiş havale siparişi kapatıldı.");

        return self::SUCCESS;
    }
}
