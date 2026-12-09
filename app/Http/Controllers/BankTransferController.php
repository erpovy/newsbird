<?php

namespace App\Http\Controllers;

use App\Enums\PaymentMethod;
use App\Enums\SubscriptionStatus;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Notifications\BankTransferOrdered;
use App\Services\PaymentMethods;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class BankTransferController extends Controller
{
    /**
     * Place a bank transfer order. The plan opens once an admin confirms the money arrived.
     */
    public function store(Request $request, Plan $plan, PaymentMethods $methods): RedirectResponse
    {
        $user = $request->user();

        $problem = match (true) {
            ! $methods->bankTransferEnabled() => 'Banka havalesi şu anda kullanılamıyor.',
            $plan->is_default || $plan->price_monthly <= 0 => 'Bu plan için ödeme gerekmiyor.',
            $user->isTeamGuest() => 'Takım planını yalnızca takım sahibi değiştirebilir.',
            $user->activeSubscription() !== null => 'Kartla ödenen aktif bir aboneliğiniz var. Havaleye geçmek için önce onu iptal edin.',
            default => null,
        };

        if ($problem !== null) {
            return to_route('plans.index')->withErrors(['payment' => $problem]);
        }

        $months = (int) $request->validate([
            'months' => ['required', 'integer', Rule::in(PaymentMethods::BANK_TRANSFER_MONTHS)],
        ])['months'];

        // One open order at a time: a new choice replaces the unpaid one.
        $user->subscriptions()
            ->where('payment_method', PaymentMethod::BankTransfer)
            ->where('status', SubscriptionStatus::Pending)
            ->update(['status' => SubscriptionStatus::Ended]);

        $order = $user->subscriptions()->create([
            'plan_id' => $plan->id,
            'status' => SubscriptionStatus::Pending,
            'payment_method' => PaymentMethod::BankTransfer,
            'months' => $months,
            'amount' => $plan->price_monthly * $months,
            'bank_reference' => $this->newReference(),
        ]);

        Notification::send(User::where('is_admin', true)->get(), new BankTransferOrdered($order));

        return to_route('plans.index')->with('status', 'Siparişiniz alındı. Havaleyi aşağıdaki bilgilerle yapın; ödeme onaylanınca planınız açılır.');
    }

    /**
     * Cancel an unpaid bank transfer order.
     */
    public function destroy(Request $request, Subscription $subscription): RedirectResponse
    {
        abort_unless(
            $subscription->user_id === $request->user()->id
                && $subscription->payment_method === PaymentMethod::BankTransfer
                && $subscription->status === SubscriptionStatus::Pending,
            403,
        );

        $subscription->update(['status' => SubscriptionStatus::Ended]);

        return to_route('plans.index')->with('status', 'Havale siparişiniz iptal edildi.');
    }

    /**
     * Short code the customer writes in the transfer description, e.g. "NB-7KQ2XD".
     */
    private function newReference(): string
    {
        do {
            $reference = 'NB-'.Str::upper(Str::random(6));
        } while (Subscription::where('bank_reference', $reference)->exists());

        return $reference;
    }
}
