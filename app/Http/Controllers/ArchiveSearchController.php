<?php

namespace App\Http\Controllers;

use App\Jobs\FillArchiveSearchDetails;
use App\Models\ArchiveSearch;
use App\Models\Article;
use App\Models\FeedItem;
use App\Models\User;
use App\Services\NewsSearch;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\View\View;

class ArchiveSearchController extends Controller
{
    /**
     * Saved searches kept per user; older ones are deleted.
     */
    private const MAX_SAVED_SEARCHES = 50;

    private const REFRESH_AFTER_HOURS = 24;

    /**
     * Results per page the reader can choose; the first is the default.
     */
    private const PER_PAGE_OPTIONS = [50, 100, 200];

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

            // The index keeps growing and correcting dates, so an old saved list is searched again when reopened.
            if ($current->updated_at->lt(now()->subHours(self::REFRESH_AFTER_HOURS))) {
                $current = $this->save($user, $search, $current->query, $current->from_date->toImmutable()->startOfDay(), $current->to_date->toImmutable()->endOfDay());
            }
        }

        $perPage = in_array($request->integer('per_page'), self::PER_PAGE_OPTIONS, true) ? $request->integer('per_page') : self::PER_PAGE_OPTIONS[0];

        return view('articles.archive', [
            'isAllowed' => $isAllowed,
            'current' => $current,
            'articles' => $current === null ? null : $this->paginate($current, $perPage),
            'perPage' => $perPage,
            'perPageOptions' => self::PER_PAGE_OPTIONS,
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

    /**
     * One page of the saved results; page links reopen the saved search instead of running it again.
     *
     * @return LengthAwarePaginator<int, Article>
     */
    private function paginate(ArchiveSearch $search, int $perPage): LengthAwarePaginator
    {
        $page = LengthAwarePaginator::resolveCurrentPage();

        return new LengthAwarePaginator($search->articles()->forPage($page, $perPage)->values(), count($search->results), $perPage, $page, [
            'path' => route('articles.archive'),
            'query' => ['saved' => $search->id, 'per_page' => $perPage],
        ]);
    }

    private function runAndSave(Request $request, User $user, NewsSearch $search): ArchiveSearch
    {
        $validated = $request->validate([
            'q' => ['required', 'string', 'max:200'],
            'from' => ['required', 'date', 'before_or_equal:to'],
            'to' => ['required', 'date', 'before_or_equal:today'],
        ]);

        return $this->save($user, $search, trim($validated['q']), CarbonImmutable::parse($validated['from'])->startOfDay(), CarbonImmutable::parse($validated['to'])->endOfDay());
    }

    private function save(User $user, NewsSearch $search, string $query, CarbonImmutable $from, CarbonImmutable $to): ArchiveSearch
    {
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
