<?php

namespace App\Http\Controllers\Admin;

use App\Enums\PaymentStatus;
use App\Enums\SubscriptionStatus;
use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Source;
use App\Models\Subscription;
use App\Models\Tracker;
use App\Models\User;
use Illuminate\View\View;

class OverviewController extends Controller
{
    /**
     * Business at a glance: recurring revenue, subscriptions, users and feed health.
     */
    public function __invoke(): View
    {
        $since = now()->subDays(30);

        return view('admin.overview', [
            'stats' => [
                // Canceled subscriptions still run until period end but will not renew, so they stay out of MRR.
                'mrr' => (int) Subscription::query()
                    ->where('subscriptions.status', SubscriptionStatus::Active)
                    ->join('plans', 'plans.id', '=', 'subscriptions.plan_id')
                    ->sum('plans.price_monthly'),
                'activeSubscriptions' => Subscription::where('status', SubscriptionStatus::Active)->count(),
                'canceledSubscriptions' => Subscription::where('status', SubscriptionStatus::Canceled)->count(),
                'unpaidSubscriptions' => Subscription::where('status', SubscriptionStatus::Unpaid)->count(),
                'revenueLast30Days' => (int) Payment::where('status', PaymentStatus::Paid)->where('created_at', '>=', $since)->sum('amount'),
                'failedPaymentsLast30Days' => Payment::where('status', PaymentStatus::Failed)->where('created_at', '>=', $since)->count(),
                'cancellationsLast30Days' => Subscription::where('canceled_at', '>=', $since)->count(),
                'users' => User::count(),
                'newUsersLast30Days' => User::where('created_at', '>=', $since)->count(),
                'activeTrackers' => Tracker::where('is_active', true)->count(),
                'failingFeeds' => Source::whereNotNull('feed_url')->where('feed_failures', '>', 0)->count(),
            ],
            'planCounts' => Plan::withCount('users')->orderBy('sort_order')->get(),
        ]);
    }
}
