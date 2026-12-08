<?php

namespace App\Http\Controllers;

use App\Models\Article;
use App\Services\NewsSearch;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ArchiveSearchController extends Controller
{
    /**
     * Search trusted sources for news published between two past dates (premium plans only).
     */
    public function __invoke(Request $request, NewsSearch $search): View
    {
        $isPremium = $request->user()->currentPlan()->isPremium();
        $articles = null;

        if ($isPremium && $request->filled('q')) {
            $validated = $request->validate([
                'q' => ['required', 'string', 'max:200'],
                'from' => ['required', 'date', 'before_or_equal:to'],
                'to' => ['required', 'date', 'before_or_equal:today'],
            ]);

            $articles = $search->search(
                trim($validated['q']),
                CarbonImmutable::parse($validated['from'])->startOfDay(),
                CarbonImmutable::parse($validated['to'])->endOfDay(),
            )->map(fn (array $item): Article => new Article($item));
        }

        return view('articles.archive', [
            'isPremium' => $isPremium,
            'articles' => $articles,
        ]);
    }
}
