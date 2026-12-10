<?php

namespace App\Http\Controllers;

use App\Enums\TrackerInterval;
use App\Http\Requests\StoreTrackerRequest;
use App\Http\Requests\UpdateTrackerRequest;
use App\Jobs\RunTracker;
use App\Models\Tracker;
use App\Services\DailyBriefing;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class TrackerController extends Controller
{
    /**
     * Create a tracker and run its first search right after the response is sent.
     */
    public function store(StoreTrackerRequest $request): RedirectResponse
    {
        $user = $request->user();
        $tracker = $user->account()->trackers()->create([
            ...$request->safe()->except('email_notifications'),
            'next_run_at' => now()->addHours((int) $request->validated('interval_hours')),
        ]);

        if ($request->boolean('email_notifications')) {
            $tracker->recipients()->attach($user->id);
        }

        RunTracker::dispatchAfterResponse($tracker);

        return to_route('dashboard')->with('status', 'Arama görevi oluşturuldu. İlk tarama başladı, haberler birazdan görünecek.');
    }

    /**
     * Show a tracker's article history.
     */
    public function show(Request $request, Tracker $tracker, DailyBriefing $briefing): View
    {
        Gate::authorize('view', $tracker);

        $search = trim((string) $request->query('q'));
        $tracker->loadExists(['recipients as email_notifications' => fn ($query) => $query->whereKey($request->user()->id)]);

        return view('trackers.show', [
            'tracker' => $tracker,
            'showBrief' => $tracker->daily_brief !== null && $briefing->isEnabled(),
            'search' => $search,
            'allowedIntervals' => $request->user()->currentPlan()->allowedIntervals(),
            'intervals' => TrackerInterval::cases(),
            'canSearchArchive' => $request->user()->currentPlan()->allowsArchiveSearch(),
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
        $data = $request->safe()->except('email_notifications');

        // E-mails are each member's own choice, not a setting of the shared tracker.
        if ($request->has('email_notifications')) {
            $request->boolean('email_notifications')
                ? $tracker->recipients()->syncWithoutDetaching([$request->user()->id])
                : $tracker->recipients()->detach($request->user()->id);
        }

        // A new interval starts counting from now.
        if (isset($data['interval_hours']) && (int) $data['interval_hours'] !== $tracker->interval_hours->value) {
            $data['next_run_at'] = now()->addHours((int) $data['interval_hours']);
        }

        // A resumed tracker or a new query is searched on the next scheduler tick instead of waiting a full interval.
        $isResumed = ($data['is_active'] ?? false) && ! $tracker->is_active;
        $isNewQuery = isset($data['query']) && $data['query'] !== $tracker->query;

        if ($isResumed || $isNewQuery) {
            $data['next_run_at'] = null;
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
