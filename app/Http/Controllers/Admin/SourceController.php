<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Source;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class SourceController extends Controller
{
    /** Filters the list offers, by query-string value. */
    private const FILTERS = ['all', 'failing', 'inactive'];

    /**
     * List the trusted sources whitelist, optionally searched and filtered.
     */
    public function index(Request $request): View
    {
        // shortcut: the whitelist holds tens of rows, so counts and filters run on the loaded collection; move to queries past a few thousand.
        $sources = Source::orderBy('name')
            ->withCount(['sitemapFiles', 'sitemapFiles as crawled_sitemap_files_count' => fn ($q) => $q->whereNotNull('crawled_at')])
            ->get();

        $search = trim((string) $request->query('q', ''));
        $filter = in_array($request->query('filter'), self::FILTERS, true) ? $request->query('filter') : 'all';
        $isFailing = fn (Source $source): bool => ($source->feed_url || $source->listing_url) && ! $source->isFeedHealthy();

        $shown = $sources
            ->filter(fn (Source $source): bool => $search === ''
                || str_contains(mb_strtolower($source->name.' '.$source->domain), mb_strtolower($search)))
            ->filter(fn (Source $source): bool => match ($filter) {
                'failing' => $isFailing($source),
                'inactive' => ! $source->is_active,
                default => true,
            });

        return view('admin.sources', [
            'sources' => $shown,
            'search' => $search,
            'filter' => $filter,
            'counts' => [
                'all' => $sources->count(),
                'active' => $sources->where('is_active', true)->count(),
                'failing' => $sources->filter($isFailing)->count(),
                'inactive' => $sources->where('is_active', false)->count(),
                'archived' => $sources->filter(fn (Source $source): bool => $source->crawl_sitemaps && $source->sitemap_files_count > 0)->count(),
            ],
            'isFailing' => $isFailing,
        ]);
    }

    /**
     * Add a trusted source.
     */
    public function store(Request $request): RedirectResponse
    {
        // "www.ornek.com" and "ornek.com" are one source; store the bare domain so subdomain matching works.
        $request->merge(['domain' => Source::bareDomain((string) $request->input('domain'))]);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'domain' => ['required', 'string', 'max:150', 'regex:/^[a-z0-9.-]+\.[a-z]{2,}$/i', Rule::unique(Source::class)],
            'feed_url' => ['nullable', 'url:http,https', 'max:500'],
            'sitemap_url' => ['nullable', 'url:http,https', 'max:500'],
        ]);

        Source::create($data);

        return back()->with('status', 'Kaynak eklendi.');
    }

    /**
     * Toggle a source on or off.
     */
    public function update(Source $source): RedirectResponse
    {
        $source->update(['is_active' => ! $source->is_active]);

        return back()->with('status', $source->is_active ? 'Kaynak etkinleştirildi.' : 'Kaynak devre dışı bırakıldı.');
    }

    /**
     * Remove a source from the whitelist.
     */
    public function destroy(Source $source): RedirectResponse
    {
        $source->delete();

        return back()->with('status', 'Kaynak silindi.');
    }
}
