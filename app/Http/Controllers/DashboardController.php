<?php

namespace App\Http\Controllers;

use App\Enums\TrackerInterval;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    /**
     * Show the user's trackers, stats and latest findings.
     */
    public function __invoke(Request $request): View
    {
        $user = $request->user();
        $account = $user->account();
        $plan = $user->currentPlan();

        $trackers = $account->trackers()
            ->withCount('articles')
            ->withExists(['recipients as email_notifications' => fn ($query) => $query->whereKey($user->id)])
            ->latest()
            ->get();

        return view('dashboard', [
            'plan' => $plan,
            'trackers' => $trackers,
            'intervals' => TrackerInterval::cases(),
            'allowedIntervals' => $plan->allowedIntervals(),
            'recentArticles' => $account->articles()->with('tracker')->latest('published_at')->limit(8)->get(),
            'stats' => [
                'active' => $trackers->where('is_active', true)->count(),
                'today' => $account->articles()->where('articles.created_at', '>=', today())->count(),
                'total' => $trackers->sum('articles_count'),
            ],
        ]);
    }
}
