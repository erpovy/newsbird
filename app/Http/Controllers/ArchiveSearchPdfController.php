<?php

namespace App\Http\Controllers;

use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class ArchiveSearchPdfController extends Controller
{
    /**
     * Download a saved date-range search as a PDF with clickable article links (plans with archive search only).
     */
    public function __invoke(Request $request, int $archiveSearch): Response
    {
        $user = $request->user();

        abort_unless($user->currentPlan()->allowsArchiveSearch(), 403);

        $search = $user->archiveSearches()->findOrFail($archiveSearch);
        $fileName = 'newsbird-'.Str::slug($search->query).'-'.$search->from_date->format('Ymd').'-'.$search->to_date->format('Ymd').'.pdf';

        return Pdf::loadView('articles.archive-pdf', ['search' => $search])->download($fileName);
    }
}
