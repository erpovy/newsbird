<?php

namespace App\Http\Controllers;

use App\Models\Plan;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PlanController extends Controller
{
    /**
     * Show available plans, the user's current plan and subscription.
     */
    public function index(Request $request): View
    {
        $user = $request->user();

        return view('plans', [
            'plans' => Plan::orderBy('sort_order')->get(),
            'currentPlan' => $user->currentPlan(),
            'trackerCount' => $user->account()->trackers()->count(),
            'activeSubscription' => $user->activeSubscription(),
            'latestSubscription' => $user->subscriptions()->with('plan')->where('status', '!=', 'pending')->latest()->first(),
            'payments' => $user->payments()->latest()->latest('id')->limit(24)->get(),
        ]);
    }
}
