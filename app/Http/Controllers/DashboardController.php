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
        $plan = $user->currentPlan();

        $trackers = $user->trackers()
            ->withCount('articles')
            ->latest()
            ->get();

        return view('dashboard', [
            'plan' => $plan,
            'trackers' => $trackers,
            'intervals' => TrackerInterval::cases(),
            'allowedIntervals' => $plan->allowedIntervals(),
            'recentArticles' => $user->articles()->with('tracker')->latest('published_at')->limit(8)->get(),
            'stats' => [
                'active' => $trackers->where('is_active', true)->count(),
                'today' => $user->articles()->where('articles.created_at', '>=', today())->count(),
                'total' => $trackers->sum('articles_count'),
            ],
        ]);
    }
}
