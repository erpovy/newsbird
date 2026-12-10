<?php

namespace App\Http\Controllers;

use App\Jobs\FillArchiveSearchDetails;
use App\Models\ArchiveSearch;
use App\Models\FeedItem;
use App\Models\User;
use App\Services\NewsSearch;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ArchiveSearchController extends Controller
{
    /**
     * Saved searches kept per user; older ones are deleted.
     */
    private const MAX_SAVED_SEARCHES = 50;

    /**
     * Search trusted sources for news published between two past dates (plans with archive search only).
     * Every search is saved so its results can be reopened from the list without searching again.
     */
    public function __invoke(Request $request, NewsSearch $search): View
    {
        $user = $request->user();
        $isAllowed = $user->currentPlan()->allowsArchiveSearch();
        $current = null;

        if ($isAllowed && $request->filled('q')) {
            $current = $this->runAndSave($request, $user, $search);
        } elseif ($isAllowed && $request->filled('saved')) {
            $current = $user->archiveSearches()->findOrFail($request->integer('saved'));
        }

        return view('articles.archive', [
            'isAllowed' => $isAllowed,
            'current' => $current,
            'savedSearches' => $isAllowed ? $user->archiveSearches()->latest('updated_at')->limit(20)->get() : collect(),
        ]);
    }

    /**
     * Delete one of the user's saved searches.
     */
    public function destroy(Request $request, int $archiveSearch): RedirectResponse
    {
        $request->user()->archiveSearches()->findOrFail($archiveSearch)->delete();

        return to_route('articles.archive')->with('status', 'Kayıtlı arama silindi.');
    }

    private function runAndSave(Request $request, User $user, NewsSearch $search): ArchiveSearch
    {
        $validated = $request->validate([
            'q' => ['required', 'string', 'max:200'],
            'from' => ['required', 'date', 'before_or_equal:to'],
            'to' => ['required', 'date', 'before_or_equal:today'],
        ]);

        $query = trim($validated['q']);
        $from = CarbonImmutable::parse($validated['from'])->startOfDay();
        $to = CarbonImmutable::parse($validated['to'])->endOfDay();

        $results = $search->search($query, $from, $to)
            ->map(fn (array $item): array => [...$item, 'published_at' => $item['published_at']->toIso8601String()])
            ->all();

        // Repeating a search refreshes the saved one instead of adding a duplicate.
        $saved = $user->archiveSearches()
            ->where('query', $query)
            ->whereDate('from_date', $from)
            ->whereDate('to_date', $to)
            ->firstOrNew();
        // shortcut: Bing results count toward the limit, so an index just under it may be flagged; exact only if search() reports the cut.
        $isTruncated = count($results) >= NewsSearch::MAX_INDEX_RESULTS;
        $saved->fill(['query' => $query, 'from_date' => $from, 'to_date' => $to, 'results' => $results, 'is_truncated' => $isTruncated])->save();
        $saved->touch();

        $hasGuessedTitles = FeedItem::query()
            ->whereIn('url_hash', array_map(fn (array $result): string => sha1($result['url']), $results))
            ->where('needs_details', true)
            ->exists();

        if ($hasGuessedTitles) {
            FillArchiveSearchDetails::dispatch($saved);
        }

        $oldIds = $user->archiveSearches()->latest('updated_at')->pluck('id')->slice(self::MAX_SAVED_SEARCHES);

        if ($oldIds->isNotEmpty()) {
            $user->archiveSearches()->whereIn('id', $oldIds)->delete();
        }

        return $saved;
    }
}
