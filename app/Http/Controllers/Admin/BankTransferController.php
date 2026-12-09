<?php

namespace App\Http\Controllers\Admin;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\SubscriptionStatus;
use App\Http\Controllers\Controller;
use App\Models\Subscription;
use App\Notifications\BankTransferApproved;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class BankTransferController extends Controller
{
    /**
     * Bank transfer orders waiting for confirmation, plus the latest decided ones.
     */
    public function index(): View
    {
        $orders = Subscription::query()
            ->with(['user', 'plan'])
            ->where('payment_method', PaymentMethod::BankTransfer);

        return view('admin.bank-transfers', [
            'pending' => (clone $orders)->where('status', SubscriptionStatus::Pending)->oldest('id')->get(),
            'recent' => (clone $orders)->where('status', '!=', SubscriptionStatus::Pending)->latest('updated_at')->limit(20)->get(),
        ]);
    }

    /**
     * The money arrived: open the plan for the paid months, extending any running prepaid period.
     */
    public function approve(Subscription $subscription): RedirectResponse
    {
        $this->ensurePending($subscription);
        $user = $subscription->user;

        DB::transaction(function () use ($subscription, $user) {
            $running = $user->subscriptions()
                ->where('payment_method', PaymentMethod::BankTransfer)
                ->where('status', SubscriptionStatus::Active)
                ->get();

            $start = $running->max('current_period_end')?->max(now()) ?? now();
            $running->each->update(['status' => SubscriptionStatus::Ended]);

            $subscription->update([
                'status' => SubscriptionStatus::Active,
                'current_period_end' => $start->copy()->addMonths($subscription->months),
            ]);
            $subscription->recordPayment(PaymentStatus::Paid, amount: $subscription->amount);
            $user->applyPlan($subscription->plan);
        });

        $user->notify(new BankTransferApproved($subscription));

        return back()->with('status', "{$user->email} için {$subscription->plan->name} planı {$subscription->current_period_end->format('d.m.Y')} tarihine kadar açıldı.");
    }

    /**
     * The transfer never arrived or did not match.
     */
    public function reject(Subscription $subscription): RedirectResponse
    {
        $this->ensurePending($subscription);
        $subscription->update(['status' => SubscriptionStatus::Ended]);

        return back()->with('status', "{$subscription->bank_reference} siparişi reddedildi.");
    }

    private function ensurePending(Subscription $subscription): void
    {
        abort_unless(
            $subscription->payment_method === PaymentMethod::BankTransfer && $subscription->status === SubscriptionStatus::Pending,
            404,
        );
    }
}
