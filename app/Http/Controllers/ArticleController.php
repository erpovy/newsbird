<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\View\View;

class ArticleController extends Controller
{
    /**
     * Show every article found for the user, with search and tracker filters.
     */
    public function index(Request $request): View
    {
        $user = $request->user();
        $search = trim((string) $request->query('q'));
        $trackerId = $request->integer('tracker') ?: null;

        return view('articles.index', [
            'search' => $search,
            'trackerId' => $trackerId,
            'trackers' => $user->account()->trackers()->orderBy('query')->get(['id', 'query']),
            'articles' => $user->account()->articles()
                ->with('tracker:id,query')
                ->when($search !== '', fn ($query) => $query->where('title', 'like', "%{$search}%"))
                ->when($trackerId, fn ($query) => $query->where('tracker_id', $trackerId))
                ->latest('published_at')
                ->paginate(25)
                ->withQueryString(),
        ]);
    }
}
