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
    /**
     * List the trusted sources whitelist.
     */
    public function index(): View
    {
        return view('admin.sources', ['sources' => Source::orderBy('name')
            ->withCount(['sitemapFiles', 'sitemapFiles as crawled_sitemap_files_count' => fn ($q) => $q->whereNotNull('crawled_at')])
            ->get()]);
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
