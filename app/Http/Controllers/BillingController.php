<?php

namespace App\Http\Controllers;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\SubscriptionStatus;
use App\Http\Requests\StartCheckoutRequest;
use App\Models\Plan;
use App\Models\Subscription;
use App\Services\Iyzico\BillingDetails;
use App\Services\Iyzico\IyzicoException;
use App\Services\Iyzico\IyzicoGateway;
use App\Services\PaymentMethods;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\View\View;

class BillingController extends Controller
{
    public function __construct(private IyzicoGateway $iyzico, private PaymentMethods $methods) {}

    /**
     * Ask for the billing details iyzico needs before opening the payment form.
     */
    public function checkout(Request $request, Plan $plan): View|RedirectResponse
    {
        if ($redirect = $this->guardPurchase($request, $plan)) {
            return $redirect;
        }

        return view('billing.checkout', ['plan' => $plan, 'user' => $request->user()]);
    }

    /**
     * Open iyzico's hosted subscription form.
     */
    public function start(StartCheckoutRequest $request, Plan $plan): View|RedirectResponse
    {
        if ($redirect = $this->guardPurchase($request, $plan)) {
            return $redirect;
        }

        $user = $request->user();

        try {
            $form = $this->iyzico->initializeCheckout(
                $plan,
                BillingDetails::fromArray([...$request->validated(), 'email' => $user->email]),
                route('billing.callback'),
                (string) Str::uuid(),
            );
        } catch (IyzicoException $e) {
            Log::error('iyzico checkout initialize failed', ['user' => $user->id, 'error' => $e->getMessage()]);

            return back()->withInput()->withErrors(['payment' => 'Ödeme formu açılamadı: '.$e->getMessage()]);
        }

        $user->subscriptions()->create([
            'plan_id' => $plan->id,
            'status' => SubscriptionStatus::Pending,
            'checkout_token' => $form['token'],
        ]);

        return view('billing.pay', ['plan' => $plan, 'checkoutFormContent' => $form['content']]);
    }

    /**
     * iyzico posts the form token here once the customer finishes paying.
     * The session cookie is not sent on this cross-site POST, so the token identifies the subscription.
     */
    public function callback(Request $request): RedirectResponse
    {
        $subscription = Subscription::query()
            ->where('status', SubscriptionStatus::Pending)
            ->where('checkout_token', (string) $request->input('token'))
            ->first();

        if ($subscription === null) {
            return to_route('plans.index')->withErrors(['payment' => 'Ödeme oturumu bulunamadı veya zaten tamamlandı.']);
        }

        try {
            $result = $this->iyzico->retrieveCheckout($subscription->checkout_token);
        } catch (IyzicoException $e) {
            $subscription->update(['status' => SubscriptionStatus::Ended, 'checkout_token' => null]);

            return to_route('plans.index')->withErrors(['payment' => 'Ödeme tamamlanamadı: '.$e->getMessage()]);
        }

        if ($result['subscription_status'] !== 'ACTIVE') {
            $subscription->update(['status' => SubscriptionStatus::Ended, 'checkout_token' => null]);

            return to_route('plans.index')->withErrors(['payment' => 'Ödeme onaylanmadı. Lütfen tekrar deneyin.']);
        }

        $subscription->markPaid($result['subscription_reference'], $result['customer_reference']);
        $subscription->recordPayment(PaymentStatus::Paid);

        return to_route('plans.index')->with('status', "{$subscription->plan->name} aboneliğiniz başladı. Teşekkürler!");
    }

    /**
     * Move an active subscription to another paid plan.
     */
    public function upgrade(Request $request, Plan $plan): RedirectResponse
    {
        $subscription = $request->user()->activeSubscription();

        if ($subscription === null || ! $plan->isPurchasable() || $subscription->plan_id === $plan->id) {
            return to_route('plans.index');
        }

        try {
            $this->iyzico->upgrade($subscription->iyzico_subscription_reference, $plan);
        } catch (IyzicoException $e) {
            return to_route('plans.index')->withErrors(['payment' => 'Plan değiştirilemedi: '.$e->getMessage()]);
        }

        $subscription->update(['plan_id' => $plan->id]);
        $request->user()->applyPlan($plan);

        return to_route('plans.index')->with('status', "Planınız {$plan->name} olarak değiştirildi.");
    }

    /**
     * Stop future charges; paid features stay until the current period ends.
     */
    public function cancel(Request $request): RedirectResponse
    {
        $subscription = $request->user()->activeSubscription();

        if ($subscription === null) {
            return to_route('plans.index');
        }

        try {
            $this->iyzico->cancel($subscription->iyzico_subscription_reference);
        } catch (IyzicoException $e) {
            return to_route('plans.index')->withErrors(['payment' => 'Abonelik iptal edilemedi: '.$e->getMessage()]);
        }

        $subscription->update(['status' => SubscriptionStatus::Canceled, 'canceled_at' => now()]);

        return to_route('plans.index')->with(
            'status',
            'Aboneliğiniz iptal edildi. '.$subscription->plan->name.' özellikleri '.$subscription->current_period_end?->format('d.m.Y').' tarihine kadar devam edecek.',
        );
    }

    /**
     * Redirect away when the plan cannot be bought by this user right now.
     */
    private function guardPurchase(Request $request, Plan $plan): ?RedirectResponse
    {
        if (! $plan->isPurchasable() || ! $this->methods->iyzicoEnabled()) {
            return to_route('plans.index')->withErrors(['payment' => 'Bu plan şu anda online satın alınamıyor.']);
        }

        if ($request->user()->isTeamGuest()) {
            return to_route('plans.index')->withErrors(['payment' => 'Takım planını yalnızca takım sahibi değiştirebilir.']);
        }

        $prepaid = $request->user()->subscriptions()
            ->where('payment_method', PaymentMethod::BankTransfer)
            ->where('status', SubscriptionStatus::Active)
            ->first();

        if ($prepaid !== null) {
            return to_route('plans.index')->withErrors(['payment' => 'Havaleyle ödenen planınız '.$prepaid->current_period_end->format('d.m.Y').' tarihine kadar sürüyor. Bu tarihten sonra kartla abone olabilirsiniz.']);
        }

        if ($request->user()->activeSubscription() !== null) {
            return to_route('plans.index')->withErrors(['payment' => 'Zaten aktif bir aboneliğiniz var; planı bu sayfadan değiştirebilirsiniz.']);
        }

        return null;
    }
}
