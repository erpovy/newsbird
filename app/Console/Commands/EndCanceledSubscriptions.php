<?php

namespace App\Console\Commands;

use App\Enums\SubscriptionStatus;
use App\Models\Subscription;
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
            ->where('status', SubscriptionStatus::Canceled)
            ->where('current_period_end', '<=', now())
            ->get();

        $subscriptions->each->end();

        $this->info("{$subscriptions->count()} abonelik sonlandırıldı.");

        return self::SUCCESS;
    }
}
