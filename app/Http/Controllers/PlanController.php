<?php

namespace App\Http\Controllers;

use App\Enums\PaymentMethod;
use App\Enums\SubscriptionStatus;
use App\Models\Plan;
use App\Services\PaymentMethods;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PlanController extends Controller
{
    /**
     * Show available plans, the user's current plan and subscription.
     */
    public function index(Request $request, PaymentMethods $methods): View
    {
        $user = $request->user();

        return view('plans', [
            'plans' => Plan::orderBy('sort_order')->get(),
            'currentPlan' => $user->currentPlan(),
            'trackerCount' => $user->account()->trackers()->count(),
            'activeSubscription' => $user->activeSubscription(),
            'latestSubscription' => $user->subscriptions()->with('plan')->where('status', '!=', 'pending')->latest()->latest('id')->first(),
            'pendingBankOrder' => $user->subscriptions()->with('plan')
                ->where('payment_method', PaymentMethod::BankTransfer)
                ->where('status', SubscriptionStatus::Pending)
                ->latest('id')
                ->first(),
            'payments' => $user->payments()->latest()->latest('id')->limit(24)->get(),
            'iyzicoEnabled' => $methods->iyzicoEnabled(),
            'bankTransferEnabled' => $methods->bankTransferEnabled(),
            'bank' => $methods->bankDetails(),
            'bankMonths' => PaymentMethods::BANK_TRANSFER_MONTHS,
        ]);
    }
}
