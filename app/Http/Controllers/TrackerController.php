<?php

namespace App\Http\Controllers;

use App\Enums\TrackerInterval;
use App\Http\Requests\StoreTrackerRequest;
use App\Http\Requests\UpdateTrackerRequest;
use App\Models\Tracker;
use App\Services\DailyBriefing;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class TrackerController extends Controller
{
    /**
     * Create a tracker; it runs on the next scheduler tick.
     */
    public function store(StoreTrackerRequest $request): RedirectResponse
    {
        $request->user()->trackers()->create([
            ...$request->validated(),
            'email_notifications' => $request->boolean('email_notifications'),
        ]);

        return to_route('dashboard')->with('status', 'Arama görevi oluşturuldu. İlk tarama birkaç dakika içinde yapılacak.');
    }

    /**
     * Show a tracker's article history.
     */
    public function show(Request $request, Tracker $tracker, DailyBriefing $briefing): View
    {
        Gate::authorize('view', $tracker);

        $search = trim((string) $request->query('q'));

        return view('trackers.show', [
            'tracker' => $tracker,
            'showBrief' => $tracker->daily_brief !== null && $briefing->isEnabled(),
            'search' => $search,
            'allowedIntervals' => $request->user()->currentPlan()->allowedIntervals(),
            'intervals' => TrackerInterval::cases(),
            'articles' => $tracker->articles()
                ->when($search !== '', fn ($query) => $query->where('title', 'like', "%{$search}%"))
                ->latest('published_at')
                ->paginate(20)
                ->withQueryString(),
        ]);
    }

    /**
     * Update tracker settings (query, interval, active and notification toggles).
     */
    public function update(UpdateTrackerRequest $request, Tracker $tracker): RedirectResponse
    {
        $data = $request->validated();

        // A new interval starts counting from now.
        if (isset($data['interval_hours']) && (int) $data['interval_hours'] !== $tracker->interval_hours->value) {
            $data['next_run_at'] = now()->addHours((int) $data['interval_hours']);
        }

        $tracker->update($data);

        return back()->with('status', 'Görev güncellendi.');
    }

    /**
     * Delete a tracker and its saved articles.
     */
    public function destroy(Tracker $tracker): RedirectResponse
    {
        Gate::authorize('delete', $tracker);

        $tracker->delete();

        return to_route('dashboard')->with('status', 'Görev ve kayıtlı haberleri silindi.');
    }
}
